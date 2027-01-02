<?php

namespace App\Http\Controllers;

use App\Models\DonTu;
use App\Models\LuotDuyet;
use App\Models\NhanVien;
use App\Models\User;
use App\Services\BangCongService;
use App\Services\DuyetDonService;
use App\Services\KyHieuService;
use App\Services\NghiBuService;
use App\Services\TaoDonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Đơn nghỉ, nghỉ bù, làm thêm, ngày lễ, bổ sung giờ, miễn một buổi. */
class DonTuController extends Controller
{
    public function __construct(private readonly DuyetDonService $flow) {}

    /** mine: đơn của mình; todo: đơn chờ mình duyệt; all: mọi đơn, cần quyền xem. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['view' => 'nullable|in:mine,todo,all', 'month' => 'nullable|date_format:Y-m', 'q' => 'nullable|string|max:150'],
            [], ['view' => 'cách xem', 'month' => 'tháng', 'q' => 'mã hoặc tên']);
        $view = $data['view'] ?? 'mine';
        $user = $request->user();
        abort_if($view === 'all' && ! $user->mayDo('requests.view'), 403, 'Bạn không có quyền xem mọi đơn.');
        $first = Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));
        $q = trim($data['q'] ?? '');

        $entries = $this->load(DonTu::query())
            ->when($view === 'todo', fn ($b) => $b->whereIn('status', DonTu::WAITING)
                ->unless($user->mayDo('requests.approve'), fn ($w) => $w->whereHas('employee', fn ($e) => $e->where('evaluator_id', $user->employee_id ?? 0))))
            ->unless($view === 'todo', fn ($b) => $b->overlaps($first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')))
            ->when($view === 'mine', fn ($b) => $b->where('employee_id', $user->employee_id ?? 0))
            ->when($view === 'all' && $q !== '', fn ($b) => $b->whereHas('employee', fn ($e) => $e->matching($q)))
            ->orderBy('date')->orderBy('id')->get();
        if ($view === 'todo') {
            $entries = $entries->filter(fn ($r) => in_array('approve', $this->flow->actions($user, $r), true));
        }
        $accounts = User::where('is_active', true)->whereIn('employee_id', $entries->pluck('employee.evaluator_id')->filter())->pluck('employee_id')->all();

        return response()->json([
            'view' => $view, 'month' => $first->format('Y-m'), 'q' => $q,
            'rows' => $entries->map(fn ($r) => $this->row($user, $r, $accounts))->values(),
            'linked' => $user->employee_id !== null,
        ]);
    }

    /** Những gì cần để điền đơn. */
    public function options(Request $request, NghiBuService $comp): JsonResponse
    {
        $data = $request->validate(['employee_id' => 'nullable|integer', 'month' => 'nullable|date_format:Y-m'], [], ['employee_id' => 'nhân viên', 'month' => 'tháng']);
        $others = $request->user()->mayDo('requests.edit');
        $id = $data['employee_id'] ?? $request->user()->employee_id;
        $employee = $id === null ? null : $this->subject($request, (int) $id);
        $first = Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));

        return response()->json([
            'employee_id' => $employee?->id, 'month' => $first->format('Y-m'),
            'kinds' => DonTu::KINDS, 'leaves' => collect(KyHieuService::leaves())->map(fn ($name, $key) => $key === 'off' ? $name : "{$name} (".KyHieuService::code($key).')'),
            'sources' => $employee ? array_map(fn ($s) => $s + ['label' => DonTu::SOURCES[$s['type']]], $comp->sources($employee, $first)) : [],
            'people' => $others ? NhanVien::orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function store(Request $request, TaoDonService $service): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => 'nullable|integer',
            'kind' => 'required|in:'.implode(',', array_keys(DonTu::KINDS)),
            'date' => 'required|date_format:Y-m-d',
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'prohibited_unless:kind,leave', ...($request->filled('date') ? ['after_or_equal:date'] : [])],
            // Nghỉ nhiều ngày thì luôn là cả ngày.
            'session' => ($request->filled('ends_on') ? '' : 'required_if:kind,leave,comp,exempt|').'nullable|in:am,pm,all',
            'leave_type' => 'required_if:kind,leave|nullable|in:'.implode(',', array_keys(KyHieuService::leaves())),
            'from' => 'required_if:kind,overtime,punch|nullable|date_format:H:i',
            'to' => 'required_if:kind,overtime|nullable|date_format:H:i',
            'source_type' => 'required_if:kind,comp|nullable|in:'.implode(',', array_keys(DonTu::SOURCES)),
            'source_date' => 'required_if:kind,comp|nullable|date_format:Y-m-d',
            'fault' => 'required_if:kind,exempt|nullable|in:late,early',
            'reason' => 'required|string|max:255',
        ], ['required_if' => 'Chưa nhập :attribute.', 'ends_on.prohibited_unless' => 'Chỉ đơn nghỉ mới có đến ngày.', 'ends_on.after_or_equal' => 'Đến ngày không được trước ngày bắt đầu.'], [
            'kind' => 'loại đơn', 'date' => 'ngày', 'ends_on' => 'đến ngày', 'session' => 'buổi', 'leave_type' => 'loại nghỉ', 'from' => 'giờ bắt đầu', 'to' => 'giờ kết thúc',
            'source_type' => 'nguồn nghỉ bù', 'source_date' => 'nguồn nghỉ bù', 'fault' => 'nội dung miễn', 'reason' => 'lý do',
        ]);
        $id = $data['employee_id'] ?? $request->user()->employee_id;
        $data['session'] ??= 'all';
        abort_if($id === null, 422, 'Tài khoản này chưa gắn với nhân viên nào nên không gửi đơn được.');
        $entries = $service->create($request->user(), $this->subject($request, (int) $id), $data);

        return response()->json(['message' => 'Đã gửi đơn. '.implode('; ', array_map(fn ($r) => $r->summary(), $entries)).'.'], 201);
    }

    /** Chi tiết để duyệt: ngày công hôm đó nếu đơn này được duyệt. */
    public function show(Request $request, DonTu $entry, BangCongService $daily): JsonResponse
    {
        $entry = $this->load(DonTu::query())->findOrFail($entry->id);
        $user = $request->user();
        $mine = [$entry->employee_id, $entry->employee->evaluator_id];
        abort_unless($user->mayDo('requests.view') || $user->id === $entry->created_by || ($user->employee_id !== null && in_array($user->employee_id, $mine, true)), 403, 'Bạn không được xem đơn này.');

        $day = null;
        if ($entry->employee->code !== null) {
            $date = Carbon::parse($entry->date);
            $waiting = in_array($entry->status, DonTu::WAITING, true);
            $day = $daily->days(Collection::make([$entry->employee]), $date, $date, $waiting ? $entry : null)[$entry->employee_id][$entry->date] ?? null;
        }

        return response()->json([
            'entry' => $this->row($user, $entry), 'day' => $day,
            // Hôm đã xin miễn trễ hoặc sớm thì thường không tính làm thêm.
            'exempt_and_overtime' => DonTu::active()->where('employee_id', $entry->employee_id)->where('date', $entry->date)->whereIn('kind', ['exempt', 'overtime'])->distinct()->count('kind') === 2,
        ]);
    }

    public function decide(Request $request, DonTu $entry): JsonResponse
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject,withdraw,cancel', 'note' => 'nullable|string|max:255'], [], ['decision' => 'quyết định', 'note' => 'ghi chú']);
        $entry = $this->flow->decide($request->user(), $entry->id, $data['decision'], $data['note'] ?? null);

        return response()->json(['message' => 'Đã '.LuotDuyet::LABELS[$data['decision']].': '.$entry->summary().'.'.($entry->status === 'level2' ? ' Đơn chuyển cho Nhân sự duyệt.' : '')]);
    }

    private function load($query)
    {
        return $query->with(['employee.evaluator:id,name,left_on', 'employee.workGroup', 'employee.department', 'creator:id,name,employee_id', 'approvals.user:id,name']);
    }

    /** Có quyền nhập hộ thì gửi được đơn của người khác. */
    private function subject(Request $request, int $id): NhanVien
    {
        abort_unless($id === $request->user()->employee_id || $request->user()->mayDo('requests.edit'), 403, 'Bạn chỉ gửi được đơn của mình.');

        return NhanVien::findOrFail($id);
    }

    /** @param  list<int>|null  $accounts  id người chấm đang có tài khoản */
    private function row(User $user, DonTu $entry, ?array $accounts = null): array
    {
        $evaluator = $entry->employee->evaluator;
        $status = match ($entry->status) {
            'approved' => 'Đã duyệt', 'rejected' => 'Bị từ chối', 'withdrawn' => 'Đã rút', 'cancelled' => 'Đã hủy',
            default => $this->flow->level($entry) === 1
                ? "Chờ {$evaluator->name} duyệt".($accounts !== null && ! in_array($evaluator->id, $accounts, true) ? ' (người này chưa có tài khoản)' : '')
                : 'Chờ Nhân sự duyệt',
        };

        return [
            'id' => $entry->id, 'name' => $entry->employee->name, 'kind' => $entry->kind, 'date' => $entry->date, 'ends_on' => $entry->ends_on, 'summary' => $entry->summary(), 'reason' => $entry->reason,
            'is_late' => $entry->is_late, 'status' => $entry->status, 'status_text' => $status,
            'entered_by' => $entry->creator->employee_id === $entry->employee_id ? null : $entry->creator->name,
            'sent_at' => $entry->created_at->format('Y-m-d H:i'),
            'history' => $entry->approvals->map(fn ($a) => $a->user->name.' '.LuotDuyet::LABELS[$a->decision].' lúc '.$a->created_at->format('H:i d/m/Y').($a->note ? ": {$a->note}" : '')),
            'actions' => $this->flow->actions($user, $entry),
        ];
    }
}
