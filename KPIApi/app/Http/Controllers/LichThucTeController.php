<?php

namespace App\Http\Controllers;

use App\Models\LichLamViec;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Services\BangCongService;
use App\Services\LichThucTeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Lịch thực tế từng tuần, từ thứ Hai đến Chủ nhật. */
class LichThucTeController extends Controller
{
    public function __construct(private readonly LichThucTeService $service) {}

    public function index(Request $request, BangCongService $daily): JsonResponse
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d'], [], ['date' => 'ngày']);
        $first = Carbon::parse($data['date'] ?? today())->startOfWeek(Carbon::MONDAY);
        $last = $first->copy()->addDays(6);
        $marks = NgayLich::whereBetween('date', [$first->format('Y-m-d'), $last->format('Y-m-d')])->get()->keyBy('date');
        $people = $daily->people($first, $last);
        $schedule = $this->service->between($people, $first, $last);

        $days = [];
        for ($day = $first->copy(); $day <= $last; $day->addDay()) {
            $date = $day->format('Y-m-d');
            $days[] = ['date' => $date, 'weekday' => $day->dayOfWeekIso, 'is_holiday' => $marks[$date]->is_holiday ?? false, 'has_surgery' => $marks[$date]->has_surgery ?? null];
        }

        return response()->json([
            'week' => $first->format('Y-m-d'), 'previous' => $first->copy()->subWeek()->format('Y-m-d'), 'next' => $first->copy()->addWeek()->format('Y-m-d'), 'days' => $days,
            'people' => $people->map(fn (NhanVien $e) => [
                'id' => $e->id, 'name' => $e->name, 'group' => $e->workGroup?->name,
                'hours' => round(array_sum(array_map(fn ($d) => array_sum(array_map(fn ($s) => $s[1] - $s[0], $d['slots'])), $schedule[$e->id])) / 60, 2),
                'days' => array_map(fn ($d) => ['changed' => $d['changed'], 'working' => $d['working'],
                    'slots' => (object) array_map(fn ($s) => ['from' => LichLamViec::clock($s[0]), 'to' => LichLamViec::clock($s[1])], $d['slots'])], $schedule[$e->id]),
            ]),
        ]);
    }

    public function update(Request $request, NhanVien $employee, string $date): JsonResponse
    {
        $data = $request->validate(['s' => 'required|array', 's.*.from' => 'nullable|date_format:H:i', 's.*.to' => 'nullable|date_format:H:i'], [], ['s' => 'lịch', 's.*.from' => 'giờ vào', 's.*.to' => 'giờ ra']);
        $day = $this->day($date);
        $this->service->save($employee, $day, $data['s']);

        return response()->json(['message' => "Đã sửa lịch ngày {$day->format('d/m/Y')} của {$employee->name}."]);
    }

    public function reset(NhanVien $employee, string $date): JsonResponse
    {
        $day = $this->day($date);
        $this->service->reset($employee, $day);

        return response()->json(['message' => "Ngày {$day->format('d/m/Y')} của {$employee->name} đã trở về lịch cố định."]);
    }

    private function day(string $date): Carbon
    {
        abort_unless(Carbon::hasFormat($date, 'Y-m-d'), 404);

        return Carbon::parse($date);
    }
}
