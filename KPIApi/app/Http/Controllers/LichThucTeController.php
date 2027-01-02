<?php

namespace App\Http\Controllers;

use App\Models\CaTruc;
use App\Models\LichLamViec;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\TuanThucTe;
use App\Services\BangCongService;
use App\Services\LichThucTeService;
use App\Services\NghiTrenLichService;
use App\Services\XuatLichLamViecService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Lịch tuần, từ thứ Hai đến Chủ nhật; xem và xuất được cả tháng. */
class LichThucTeController extends Controller
{
    public function __construct(private readonly LichThucTeService $service, private readonly BangCongService $daily, private readonly NghiTrenLichService $rest) {}

    public function index(Request $request): JsonResponse
    {
        [$first, $last, $monthly] = $this->span($request);
        if ($monthly) {
            return $this->month($first, $last);
        }
        $range = [$first->format('Y-m-d'), $last->format('Y-m-d')];
        $people = $this->daily->people($first, $last);
        $schedule = $this->service->days($people, $first, $last);
        $done = TuanThucTe::with('finalizer:id,name')->where('starts_on', $range[0])->first();
        $next = today()->startOfWeek(Carbon::MONDAY)->addWeek();

        $clocks = fn (array $slots) => (object) array_map(fn ($s) => ['from' => LichLamViec::clock($s[0]), 'to' => LichLamViec::clock($s[1])], $slots);

        return response()->json([
            'week' => $range[0], 'previous' => $first->copy()->subWeek()->format('Y-m-d'), 'next' => $first->copy()->addWeek()->format('Y-m-d'), 'days' => $this->calendar($first, $last),
            'marks' => LichThucTeService::marks(), 'roles' => CaTruc::ROLES, 'locked' => $this->service->isLocked($first), 'started' => $first <= today(),
            // Vì sao không xếp nghỉ được trên lịch, null là được; không ai tự xếp cho mình.
            'leave_blocked' => $this->rest->blocked($request->user()), 'me' => $request->user()->employee_id,
            'finalized' => $done ? ['by' => $done->finalizer->name, 'at' => $done->finalized_at] : null,
            // Từ thứ Năm thì nhắc chốt tuần sau.
            'remind' => today()->dayOfWeekIso >= 4 && ! TuanThucTe::where('starts_on', $next->format('Y-m-d'))->exists() ? $next->format('Y-m-d') : null,
            'people' => $people->map(fn (NhanVien $e) => [
                'id' => $e->id, 'name' => $e->name, 'group' => $e->workGroup?->name, 'department' => $e->department?->name,
                'hours' => XuatLichLamViecService::hours($schedule[$e->id]),
                'days' => (object) array_map(fn ($d) => ['slots' => $clocks($d['slots']), 'sessions' => count($d['fixed']['normal']), 'parts' => XuatLichLamViecService::parts($d)] + collect($d)->only(['mark', 'default', 'duty', 'after_duty', 'leave_lock'])->all() + ['leave' => (object) array_intersect_key($d['leave'], $d['fixed']['normal'] + $d['slots'])], $schedule[$e->id]),
            ]),
            'changes' => DB::table('actual_schedule_changes as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->join('users as u', 'u.id', '=', 'c.user_id')
                ->whereBetween('c.date', $range)->orderByDesc('c.id')->get(['c.id', 'c.date', 'c.before', 'c.after', 'c.reason', 'c.created_at', 'e.name as employee', 'u.name as user']),
        ]);
    }

    /** Lịch cả tháng, chỉ để xem; sửa thì mở từng tuần. */
    private function month(Carbon $first, Carbon $last): JsonResponse
    {
        $people = $this->daily->people($first, $last);
        $schedule = $this->service->days($people, $first, $last);

        return response()->json([
            'month' => $first->format('Y-m'), 'previous' => $first->copy()->subMonth()->format('Y-m'), 'next' => $first->copy()->addMonth()->format('Y-m'),
            'days' => $this->calendar($first, $last), 'open_weeks' => $this->openWeeks($first, $last),
            'people' => $people->map(fn (NhanVien $e) => [
                'id' => $e->id, 'name' => $e->name, 'group' => $e->workGroup?->name, 'department' => $e->department?->name, 'hours' => XuatLichLamViecService::hours($schedule[$e->id]),
                'days' => (object) array_map(fn ($d) => ['parts' => XuatLichLamViecService::parts($d, true)], $schedule[$e->id]),
            ]),
        ]);
    }

    /** Excel của tuần hoặc tháng đang xem. ids: chỉ những người đang lọc trên web. */
    public function export(Request $request, XuatLichLamViecService $file): BinaryFileResponse
    {
        [$first, $last, $monthly] = $this->span($request);
        $data = $request->validate(['ids' => ['nullable', 'string', 'max:20000', 'regex:/^\d{1,18}(,\d{1,18})*$/'], 'department' => 'nullable|string|max:150'], [], ['ids' => 'nhân viên', 'department' => 'khoa phòng']);
        $people = $this->daily->people($first, $last);
        if (isset($data['ids'])) {
            $people = $people->whereIn('id', array_map(intval(...), explode(',', $data['ids'])));
        }
        $open = $this->openWeeks($first, $last);
        $titles = [
            $monthly ? 'LỊCH LÀM VIỆC THÁNG '.$first->format('m/Y') : 'LỊCH LÀM VIỆC TUẦN '.$first->format('d/m/Y').' – '.$last->format('d/m/Y'),
            ...(isset($data['department']) ? [$data['department']] : []),
            ...($open ? [$monthly ? 'Lịch dự kiến ở các tuần chưa chốt, bắt đầu: '.implode(', ', array_map(fn ($d) => Carbon::parse($d)->format('d/m'), $open)) : 'Lịch dự kiến, tuần chưa chốt'] : []),
        ];
        $path = $file->write($monthly ? 'Thang '.$first->format('m-Y') : 'Tuan '.$first->format('d-m-Y'), $titles, $people, $this->service->days($people, $first, $last), $this->calendar($first, $last), $monthly);

        return response()->download($path, 'lich_lam_viec_'.($monthly ? 'thang_'.$first->format('m-Y') : 'tuan_'.$first->format('d-m-Y')).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** @return array{Carbon, Carbon, bool} ngày đầu, ngày cuối, có phải xem cả tháng không */
    private function span(Request $request): array
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d', 'month' => 'nullable|date_format:Y-m'], [], ['date' => 'ngày', 'month' => 'tháng']);
        if (isset($data['month'])) {
            $first = Carbon::createFromFormat('!Y-m', $data['month']);

            return [$first, $first->copy()->endOfMonth()->startOfDay(), true];
        }
        $first = Carbon::parse($data['date'] ?? today())->startOfWeek(Carbon::MONDAY);

        return [$first, $first->copy()->addDays(6), false];
    }

    /** @return list<array{date: string, weekday: int, is_holiday: bool, has_surgery: bool|null}> */
    private function calendar(Carbon $first, Carbon $last): array
    {
        $marks = NgayLich::whereBetween('date', [$first->format('Y-m-d'), $last->format('Y-m-d')])->get()->keyBy('date');
        $days = [];
        for ($day = $first->copy(); $day <= $last; $day->addDay()) {
            $date = $day->format('Y-m-d');
            $days[] = ['date' => $date, 'weekday' => $day->dayOfWeekIso, 'is_holiday' => $marks[$date]->is_holiday ?? false, 'has_surgery' => $marks[$date]->has_surgery ?? null];
        }

        return $days;
    }

    /** @return list<string> thứ Hai của các tuần chưa chốt, đang tạm theo lịch cố định */
    private function openWeeks(Carbon $first, Carbon $last): array
    {
        $mondays = [];
        for ($day = $first->copy()->startOfWeek(Carbon::MONDAY); $day <= $last; $day->addWeek()) {
            $mondays[] = $day->format('Y-m-d');
        }

        return array_values(array_diff($mondays, TuanThucTe::whereIn('starts_on', $mondays)->pluck('starts_on')->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))->all()));
    }

    public function update(Request $request, NhanVien $employee, string $date): JsonResponse
    {
        return $this->save($request, $employee, $date, false);
    }

    /** Sửa tuần đã chốt hoặc đã bắt đầu. */
    public function override(Request $request, NhanVien $employee, string $date): JsonResponse
    {
        return $this->save($request, $employee, $date, true);
    }

    private function save(Request $request, NhanVien $employee, string $date, bool $override): JsonResponse
    {
        $data = $request->validate([
            'mark' => ['required', Rule::in(LichThucTeService::MARKS)], 's' => 'array', 's.*.from' => 'nullable|date_format:H:i', 's.*.to' => 'nullable|date_format:H:i',
            'leave' => 'sometimes|array:am,pm', 'leave.*' => ['nullable', Rule::in(NghiTrenLichService::types())],
            'reason' => $override ? 'required|string|max:255' : 'prohibited',
        ], [], ['mark' => 'ký hiệu', 's.*.from' => 'giờ vào', 's.*.to' => 'giờ ra', 'leave' => 'buổi nghỉ', 'leave.*' => 'loại nghỉ', 'reason' => 'lý do']);
        $day = $this->day($date);
        $this->service->save($request->user(), $employee, $day, $data['mark'], $data['s'] ?? null, $data['reason'] ?? null,
            $request->has('leave') ? array_filter((array) $request->input('leave')) : null);

        return response()->json(['message' => "Đã lưu lịch ngày {$day->format('d/m/Y')} của {$employee->name}."]);
    }

    public function finalize(Request $request, string $date): JsonResponse
    {
        $day = $this->day($date);
        abort_unless($day->isMonday(), 404);
        $this->service->finalize($request->user(), $day, $this->daily->people($day, $day->copy()->addDays(6)));

        return response()->json(['message' => "Đã chốt lịch tuần {$day->format('d/m')} – {$day->copy()->addDays(6)->format('d/m/Y')}."]);
    }

    private function day(string $date): Carbon
    {
        abort_unless(Carbon::hasFormat($date, 'Y-m-d'), 404);

        return Carbon::parse($date);
    }
}
