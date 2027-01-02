<?php

namespace App\Http\Controllers;

use App\LichTruc\TenGon;
use App\Models\CaTruc;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\NhomTruc;
use App\Services\DoiTheoCaTrucService;
use App\Services\KhoaThangService;
use App\Services\LichMoService;
use App\Services\TaoLichTrucService;
use App\TinhCong\XepLoaiTruc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Lịch tháng: ngày lễ, ngày mổ và người trực. */
class LichTrucController extends Controller
{
    public function __construct(private readonly KhoaThangService $lock, private readonly DoiTheoCaTrucService $week) {}

    public function index(Request $request, LichMoService $surgery): JsonResponse
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m'], [], ['month' => 'tháng']);
        $first = Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));
        $range = [$first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')];
        $calendar = NgayLich::whereBetween('date', $range)->get()->keyBy('date');
        $duties = CaTruc::with('employee:id,name')->whereBetween('date', $range)->orderBy('id')->get()->groupBy('date');

        $short = TenGon::of(NhanVien::get(['id', 'name']));
        $days = [];
        for ($day = $first->copy(); $day->month === $first->month; $day->addDay()) {
            $date = $day->format('Y-m-d');
            $marks = $calendar[$date] ?? null;
            $days[] = [
                'date' => $date, 'weekday' => $day->dayOfWeekIso,
                'is_holiday' => $marks->is_holiday ?? false, 'has_surgery' => $marks->has_surgery ?? null, 'note' => $marks->note ?? null,
                'duty_type' => XepLoaiTruc::classify($day, $marks->is_holiday ?? false, $marks->has_surgery ?? false),
                'duties' => ($duties[$date] ?? collect())->map(fn ($d) => ['id' => $d->id, 'name' => $d->employee->name, 'short' => TenGon::forRole($short[$d->employee_id], $d->role), 'role' => $d->role])->values(),
            ];
        }

        return response()->json([
            'month' => $first->format('Y-m'), 'days' => $days, 'roles' => CaTruc::ROLES, 'surgery_weekdays' => $surgery->weekdays(),
            'totals' => $duties->flatten()->groupBy('employee_id')->map(fn ($list) => ['name' => $list[0]->employee->name] + array_map(fn ($role) => $list->where('role', $role)->count(), array_combine(array_keys(CaTruc::ROLES), array_keys(CaTruc::ROLES))))->sortBy('name')->values(),
            'people' => NhanVien::whereNull('left_on')->orWhereDate('left_on', '>=', $range[0])->orWhereIn('id', NhomTruc::select('employee_id'))->with('workGroup:id,name')->orderBy('name')->get(['id', 'name', 'job_title', 'work_group_id', 'left_on'])
                ->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'nurse' => NhomTruc::isNurse($e), 'left' => $e->left_on?->format('Y-m-d')]),
        ]);
    }

    public function updateDay(Request $request, string $date): JsonResponse
    {
        abort_unless(Carbon::hasFormat($date, 'Y-m-d'), 404);
        $data = $request->validate([
            'is_holiday' => 'required|boolean', 'has_surgery' => 'present|nullable|boolean', 'note' => 'nullable|string|max:255',
        ], ['boolean' => ':Attribute không hợp lệ.', 'present' => 'Thiếu :attribute.'], ['is_holiday' => 'ngày lễ', 'has_surgery' => 'ngày mổ']);
        $this->lock->assertOpen($date);
        NgayLich::updateOrCreate(['date' => $date], $data + ['note' => null]);

        return response()->json(['message' => 'Đã lưu ngày '.Carbon::parse($date)->format('d/m/Y').'.']);
    }

    /** Các thứ có mổ trong tuần, dùng khi tạo lịch tháng. */
    public function updateSurgeryWeekdays(Request $request, LichMoService $surgery): JsonResponse
    {
        $data = $request->validate(['weekdays' => 'present|array', 'weekdays.*' => 'integer|between:1,7|distinct'], [], ['weekdays' => 'ngày mổ', 'weekdays.*' => 'ngày mổ']);
        $weekdays = array_map('intval', $data['weekdays']);
        $surgery->save($weekdays);
        sort($weekdays);
        $names = [1 => 'thứ Hai', 'thứ Ba', 'thứ Tư', 'thứ Năm', 'thứ Sáu', 'thứ Bảy', 'Chủ nhật'];

        return response()->json(['message' => 'Đã lưu lịch mổ: '.(implode(', ', array_map(fn ($n) => $names[$n], $weekdays)) ?: 'không có ngày nào').'.']);
    }

    public function storeDuty(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'role' => ['sometimes', Rule::in(array_keys(CaTruc::ROLES))],
            'employee_id' => ['required', 'exists:employees,id', Rule::unique('duties')->where('date', $request->string('date')->value())],
        ], ['employee_id.unique' => 'Người này đã có ca trực ngày đó.'], ['date' => 'ngày trực', 'employee_id' => 'người trực', 'role' => 'loại trực']);
        $this->lock->assertOpen($data['date']);
        [$duty, $note] = $this->week->run($request->user(), $data['date'], $data['date'], fn () => CaTruc::create($data));

        return response()->json(['message' => "Đã thêm ca trực của {$duty->employee->name}.{$note}"], 201);
    }

    /** Các nhóm trực và nhóm trực ngày 1 của từng loại. */
    public function plan(Request $request, TaoLichTrucService $service): JsonResponse
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m'], [], ['month' => 'tháng']);

        return response()->json($service->plan(Carbon::createFromFormat('!Y-m', $data['month'])));
    }

    /** mode: auto tự nối vòng của từng loại; continue như auto nhưng phải có lịch tháng trước; manual theo nhóm đã chọn. */
    public function createMonth(Request $request, TaoLichTrucService $service, LichMoService $surgery): JsonResponse
    {
        $data = $request->validate([
            'month' => 'required|date_format:Y-m', 'mode' => 'required|in:auto,continue,manual', 'replace' => 'boolean',
            'starts' => 'required_if:mode,manual|array:'.implode(',', array_keys(CaTruc::ROLES)), 'starts.*' => 'nullable|integer|min:0',
        ], [], ['month' => 'tháng', 'mode' => 'cách tạo', 'starts' => 'nhóm trực ngày 1', 'starts.*' => 'nhóm trực ngày 1']);
        $replace = $request->boolean('replace');
        abort_if($replace && ! $request->user()->mayDo('calendar.delete'), 403, 'Xếp lại từ đầu phải có quyền xóa lịch trực.');
        $first = Carbon::createFromFormat('!Y-m', $data['month']);
        [[$done, $marked], $note] = $this->week->run($request->user(), $first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d'), fn () => [
            $data['mode'] === 'manual' ? $service->create($first, $data['starts'], $replace) : $service->auto($first, $replace, $data['mode'] === 'continue'),
            $surgery->mark($first),
        ]);

        $message = "Đã tạo {$done['added']} ca trực tháng {$first->format('m/Y')}.".(array_sum($marked) ? " Đã đánh dấu {$marked['surgery']} ngày có mổ, {$marked['none']} ngày không mổ." : '');
        if ($n = count($done['skipped'])) {
            $message .= " Không xếp được {$n} ca, vì người đó đã có ca cùng đêm, chưa vào làm hoặc đã nghỉ: ".implode('; ', array_slice($done['skipped'], 0, 5)).($n > 5 ? '…' : '').'.';
        }
        if ($done['missing'] ?? []) {
            $message .= ' Chưa có nhóm nên không xếp: '.implode(', ', $done['missing']).'.';
        }

        return response()->json(['message' => $message.$note]);
    }

    /** Thay toàn bộ nhóm của một loại trực. */
    public function updateGroups(Request $request, TaoLichTrucService $service): JsonResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(CaTruc::ROLES))], 'groups' => 'present|array|max:31', 'groups.*' => 'array|max:10', 'groups.*.*' => 'nullable|integer|exists:employees,id'],
            [], ['role' => 'loại trực', 'groups' => 'nhóm trực', 'groups.*.*' => 'người trực']);
        $count = $service->saveGroups($data['role'], $data['groups']);

        return response()->json(['message' => "Đã lưu {$count} nhóm trực ".CaTruc::ROLES[$data['role']].'.']);
    }

    public function destroyDuty(Request $request, CaTruc $duty): JsonResponse
    {
        $this->lock->assertOpen($duty->date);
        [, $note] = $this->week->run($request->user(), $duty->date, $duty->date, fn () => $duty->delete());

        return response()->json(['message' => "Đã xóa ca trực của {$duty->employee->name}.{$note}"]);
    }
}
