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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Lịch tuần, từ thứ Hai đến Chủ nhật. */
class LichThucTeController extends Controller
{
    public function __construct(private readonly LichThucTeService $service, private readonly BangCongService $daily, private readonly NghiTrenLichService $rest) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d'], [], ['date' => 'ngày']);
        $first = Carbon::parse($data['date'] ?? today())->startOfWeek(Carbon::MONDAY);
        $last = $first->copy()->addDays(6);
        $range = [$first->format('Y-m-d'), $last->format('Y-m-d')];
        $marks = NgayLich::whereBetween('date', $range)->get()->keyBy('date');
        $people = $this->daily->people($first, $last);
        $schedule = $this->service->days($people, $first, $last);
        $done = TuanThucTe::with('finalizer:id,name')->where('starts_on', $range[0])->first();
        $next = today()->startOfWeek(Carbon::MONDAY)->addWeek();

        $days = [];
        for ($day = $first->copy(); $day <= $last; $day->addDay()) {
            $date = $day->format('Y-m-d');
            $days[] = ['date' => $date, 'weekday' => $day->dayOfWeekIso, 'is_holiday' => $marks[$date]->is_holiday ?? false, 'has_surgery' => $marks[$date]->has_surgery ?? null];
        }
        $clocks = fn (array $slots) => (object) array_map(fn ($s) => ['from' => LichLamViec::clock($s[0]), 'to' => LichLamViec::clock($s[1])], $slots);

        return response()->json([
            'week' => $range[0], 'previous' => $first->copy()->subWeek()->format('Y-m-d'), 'next' => $first->copy()->addWeek()->format('Y-m-d'), 'days' => $days,
            'marks' => LichThucTeService::marks(), 'roles' => CaTruc::ROLES, 'locked' => $this->service->isLocked($first), 'started' => $first <= today(),
            // Vì sao không xếp nghỉ được trên lịch, null là được; không ai tự xếp cho mình.
            'leave_blocked' => $this->rest->blocked($request->user()), 'me' => $request->user()->employee_id,
            'finalized' => $done ? ['by' => $done->finalizer->name, 'at' => $done->finalized_at] : null,
            // Từ thứ Năm thì nhắc chốt tuần sau.
            'remind' => today()->dayOfWeekIso >= 4 && ! TuanThucTe::where('starts_on', $next->format('Y-m-d'))->exists() ? $next->format('Y-m-d') : null,
            'people' => $people->map(fn (NhanVien $e) => [
                'id' => $e->id, 'name' => $e->name, 'group' => $e->workGroup?->name, 'department' => $e->department?->name,
                'hours' => round(array_sum(array_map(fn ($d) => array_sum(array_map(fn ($s) => $s[1] - $s[0], $d['slots'])), $schedule[$e->id])) / 60, 2),
                'days' => (object) array_map(fn ($d) => ['slots' => $clocks($d['slots']), 'sessions' => count($d['fixed']['normal'])] + collect($d)->only(['mark', 'default', 'duty', 'after_duty', 'leave_lock'])->all() + ['leave' => (object) array_intersect_key($d['leave'], $d['fixed']['normal'] + $d['slots'])], $schedule[$e->id]),
            ]),
            'changes' => DB::table('actual_schedule_changes as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->join('users as u', 'u.id', '=', 'c.user_id')
                ->whereBetween('c.date', $range)->orderByDesc('c.id')->get(['c.id', 'c.date', 'c.before', 'c.after', 'c.reason', 'c.created_at', 'e.name as employee', 'u.name as user']),
        ]);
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
