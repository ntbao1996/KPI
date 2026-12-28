<?php

namespace App\Http\Controllers;

use App\Models\AnhXaNhanVien;
use App\Models\NguoiNgoai;
use App\Models\NhanVien;
use App\NhanSu\DocNguoiNgoai;
use App\Services\AnhXaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Ánh xạ nhân viên với hệ thống khác. */
class AnhXaController extends Controller
{
    private const GROUPS = ['suggested' => 'Gợi ý theo tên', 'missing' => 'Nhân viên chưa ghép', 'external' => 'Từ file, chưa ghép', 'linked' => 'Đã ghép', 'ignored' => 'Không chấm công'];

    private const LIMIT = 200;

    public function __construct(private readonly AnhXaService $service) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['group' => 'nullable|in:'.implode(',', array_keys(self::GROUPS)), 'q' => 'nullable|string|max:150'], [], ['group' => 'nhóm', 'q' => 'tên']);
        $q = trim($data['q'] ?? '');
        $pairs = $this->service->suggestions();
        $free = $this->service->freeEmployees();
        $missing = $free->whereNotIn('id', $pairs);
        $lastSeen = NguoiNgoai::max('seen_at');
        $external = fn () => NguoiNgoai::whereDoesntHave('link')->where('ignored', false)->whereKeyNot(array_keys($pairs));
        $ignored = fn () => NguoiNgoai::whereDoesntHave('link')->where('ignored', true);
        $counts = ['suggested' => count($pairs), 'missing' => $missing->count(), 'external' => $external()->count(), 'linked' => AnhXaNhanVien::count(), 'ignored' => $ignored()->count()];
        $group = $data['group'] ?? array_key_first(array_filter($counts) ?: $counts);

        // So tên không dấu, vì tên đọc từ máy chấm công không có dấu.
        $plain = NhanVien::plainName($q);
        $named = fn ($name) => $plain !== '' && str_contains(NhanVien::plainName((string) $name), $plain);
        $search = fn ($query) => $query->get()->filter(fn ($p) => $q === '' || $p->staff_code === $q || $named($p->name) || mb_stripos((string) $p->username, $q) !== false);
        $person = fn (NguoiNgoai $p) => $p->only(['id', 'name', 'username', 'staff_code', 'position', 'department_code', 'is_locked'])
            + ['gone' => $p->getRawOriginal('seen_at') !== $lastSeen];
        $stats = $group === 'linked' ? collect() : $this->service->punchStats($free->where('from_device', true)->pluck('code'));
        $employee = fn ($e) => ['from_device' => (bool) $e->from_device, 'punches' => $stats[$e->code]->total ?? null, 'last_at' => $stats[$e->code]->last_at ?? null, 'id' => $e->id, 'name' => $e->name, 'code' => $e->code, 'position' => $e->position, 'department' => $e->department?->name];
        $matches = fn ($e) => $q === '' || $e->code === $q || $named($e->name);

        $rows = match ($group) {
            'suggested' => $search(NguoiNgoai::whereKey(array_keys($pairs))->orderBy('name'))
                ->map(fn ($p) => ['person' => $person($p), 'employee' => $employee($free->firstWhere('id', $pairs[$p->id]))]),
            'missing' => $missing->filter($matches)->map(fn ($e) => ['employee' => $employee($e)])->values(),
            'linked' => AnhXaNhanVien::with(['person', 'employee.department', 'linker:id,name'])->get()
                ->filter(fn ($l) => $matches($l->employee) || $named($l->person->name) || $l->person->staff_code === $q)->sortBy('employee.name')
                ->map(fn ($l) => ['link_id' => $l->id, 'person' => $person($l->person), 'employee' => $employee($l->employee), 'differences' => (object) $this->service->differences($l),
                    'by' => $l->linker->name, 'at' => $l->linked_at->format('Y-m-d H:i')])->values(),
            default => $search(($group === 'external' ? $external() : $ignored())->orderBy('is_locked')->orderBy('name'))->map(fn ($p) => ['person' => $person($p)]),
        };

        return response()->json([
            'groups' => self::GROUPS, 'counts' => $counts, 'group' => $group, 'q' => $q, 'loaded_at' => $lastSeen,
            'total' => $rows->count(), 'rows' => $rows->take(self::LIMIT)->values(),
            'free' => $group === 'external' ? $free->map($employee)->values() : [],
            'no_code' => $group === 'missing' ? NhanVien::identified()->whereNull('code')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:40960']);
        try {
            $message = $this->service->import(new DocNguoiNgoai(file_get_contents($data['file']->getRealPath())));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        // Mở ngay nhóm có người vừa nạp cần xử lý.
        $group = match (true) {
            $this->service->suggestions() !== [] => 'suggested',
            NguoiNgoai::whereDoesntHave('link')->where('ignored', false)->exists() => 'external',
            default => 'linked',
        };

        return response()->json(['message' => $message, 'group' => $group]);
    }

    public function link(Request $request): JsonResponse
    {
        $data = $request->validate(['pairs' => 'required|array|max:500', 'pairs.*.employee_id' => 'required|integer|distinct', 'pairs.*.person_id' => 'required|integer|distinct'],
            ['distinct' => 'Có người bị chọn hai lần.', 'pairs.required' => 'Chưa chọn cặp nào.'], ['pairs.*.employee_id' => 'nhân viên', 'pairs.*.person_id' => 'người bên hệ thống kia']);

        return response()->json(['message' => "Đã ghép {$this->service->link($request->user(), $data['pairs'])} người."], 201);
    }

    public function assignCode(Request $request): JsonResponse
    {
        $data = $request->validate(['employee_id' => 'required|integer', 'code' => 'required|string|max:50'], [], ['employee_id' => 'nhân viên', 'code' => 'mã']);
        $employee = $this->service->assignCode($data['employee_id'], $data['code']);

        return response()->json(['message' => "Đã gắn mã {$data['code']} cho {$employee->name}."]);
    }

    public function add(Request $request): JsonResponse
    {
        ['added' => $added, 'skipped' => $skipped] = $this->service->add($request->user(), $this->ids($request));
        if ($added === 0) {
            throw ValidationException::withMessages(['ids' => $skipped ?: 'Người này không còn trong danh sách.']);
        }

        return response()->json(['message' => "Đã thêm {$added} nhân viên.".($skipped ? ' Chưa thêm '.count($skipped).' người: '.implode('; ', $skipped).'.' : '')], 201);
    }

    /** Đánh dấu tài khoản không phải người chấm công, hoặc bỏ đánh dấu. */
    public function ignore(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $ignored = $request->validate(['ignored' => 'required|boolean'])['ignored'];
        $count = NguoiNgoai::whereKey($ids)->whereDoesntHave('link')->update(['ignored' => $ignored]);

        return response()->json(['message' => $ignored ? "Đã đánh dấu {$count} người không chấm công." : "Đã đưa {$count} người trở lại danh sách."]);
    }

    /** Xóa người đã nạp nhưng chưa ghép: theo danh sách chọn, hoặc tất cả. */
    public function deletePeople(Request $request): JsonResponse
    {
        $count = $this->service->deletePeople($request->boolean('all') ? null : $this->ids($request));

        return response()->json(['message' => "Đã xóa {$count} người khỏi danh sách đã nạp."]);
    }

    public function unlink(AnhXaNhanVien $link): JsonResponse
    {
        return response()->json(['message' => $this->service->unlink($link)]);
    }

    /** Lấy một thông tin theo hệ thống kia, khi người dùng chọn. */
    public function apply(Request $request, AnhXaNhanVien $link): JsonResponse
    {
        $field = $request->validate(['field' => 'required|in:name,position'], [], ['field' => 'thông tin'])['field'];
        $change = $this->service->differences($link)[$field] ?? null;
        abort_if($change === null, 422, 'Hai bên đã giống nhau.');
        $link->employee->update([$field => $change['theirs']]);

        return response()->json(['message' => "Đã cập nhật {$link->employee->name}."]);
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        return $request->validate(['ids' => 'required|array|max:500', 'ids.*' => 'integer|distinct'], ['ids.required' => 'Chưa chọn người nào.'])['ids'];
    }
}
