<?php

namespace App\Http\Controllers;

use App\Models\ChotThang;
use App\Models\DotLich;
use App\Models\TuanThucTe;
use App\Services\BangCongService;
use App\Services\ChotThangService;
use App\Services\PhamViXem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Bảng công từng ngày, tính lại mỗi lần xem. */
class BangCongController extends Controller
{
    private const MAX_DAYS = 31;

    public function index(Request $request, BangCongService $service, PhamViXem $scope, ChotThangService $months): JsonResponse
    {
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:150',
        ], [], ['from' => 'từ ngày', 'to' => 'đến ngày', 'q' => 'mã hoặc tên']);
        $date = fn (?string $value) => $value ? Carbon::createFromFormat('!Y-m-d', $value) : null;
        $to = $date($data['to'] ?? null) ?? $date($data['from'] ?? null) ?? today()->subDay();
        $from = $date($data['from'] ?? null) ?? $to->copy();
        if ($from > $to) {
            throw ValidationException::withMessages(['from' => 'Từ ngày không được sau đến ngày.']);
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Chỉ xem được tối đa '.self::MAX_DAYS.' ngày mỗi lần.']);
        }
        $q = trim($data['q'] ?? '');

        $people = $scope->filter($request->user(), $service->people($from, $to, $q));
        [$known, $noCode] = $people->partition(fn ($e) => $e->code !== null);

        // Tháng đã chốt thì lấy bản đã lưu, không tính lại.
        $closings = ChotThang::whereNull('reopened_at')->whereIn('month', [$from->format('Y-m'), $to->format('Y-m')])->get()->keyBy('month');
        $open = fn (string $day) => ! $closings->has(substr($day, 0, 7));
        $rows = [];
        $days = $service->days($known->values(), $from, $to);
        foreach ($known as $e) {
            foreach (array_filter($days[$e->id], $open, ARRAY_FILTER_USE_KEY) as $day => $row) {
                $rows[] = ['employee_id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'group' => $e->workGroup?->name, 'date' => $day] + $row;
            }
        }

        foreach ($closings as $month => $closing) {
            foreach ($months->people(Carbon::createFromFormat('!Y-m', $month), $closing, $request->user(), $q) as $p) {
                foreach ($p['days'] as $day => $row) {
                    if ($day >= $from->format('Y-m-d') && $day <= $to->format('Y-m-d')) {
                        $rows[] = collect($p)->only(['employee_id', 'code', 'name', 'group'])->all() + ['date' => $day] + $row;
                    }
                }
            }
        }
        if ($closings->isNotEmpty()) {
            $order = $people->pluck('id')->flip();
            usort($rows, fn ($a, $b) => [$order[$a['employee_id']] ?? PHP_INT_MAX, $a['employee_id'], $a['date']] <=> [$order[$b['employee_id']] ?? PHP_INT_MAX, $b['employee_id'], $b['date']]);
        }

        return response()->json([
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'q' => $q, 'rows' => $rows,
            'no_code' => $noCode->pluck('name')->values(),
            'unmarked_fridays' => array_values(array_filter($service->unmarkedFridays($from, $to), $open)),
            'open_weeks' => TuanThucTe::open($from, $to),
            'closed_months' => $closings->keys()->sort()->values(),
            'has_schedule' => DotLich::whereDate('starts_on', '<=', $from)->exists(),
        ]);
    }
}
