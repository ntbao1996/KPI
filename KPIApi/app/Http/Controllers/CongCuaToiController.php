<?php

namespace App\Http\Controllers;

use App\Models\ChotThang;
use App\Models\MayChamCong;
use App\Models\NgayLich;
use App\Services\BangCongThangService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/** Công tháng của chính người đăng nhập, cho trang Thông báo. Không nhận mã nhân viên từ ngoài. */
class CongCuaToiController extends Controller
{
    public function __invoke(Request $request, BangCongThangService $monthly): JsonResponse
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m'], [], ['month' => 'tháng']);
        $first = Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));
        $employee = $request->user()->employee;
        $closing = ChotThang::active($first->format('Y-m'));
        [$result, $days] = [null, []];
        if ($employee && $closing) {
            $saved = $closing->results()->where('employee_id', $employee->id)->first();
            [$result, $days] = [$saved?->result, $saved->days ?? []];
        } elseif ($employee?->code !== null) {
            ['month' => $result, 'days' => $days] = $monthly->months(collect([$employee]), $first)[$employee->id];
        }

        return response()->json([
            'month' => $first->format('Y-m'), 'today' => today()->format('Y-m-d'), 'closed' => $closing !== null,
            'employee' => $employee ? $employee->only(['name', 'code', 'job_title']) + ['department' => $employee->department?->name] : null,
            'result' => $result === null ? null : Arr::except($result, 'faults'),
            'days' => (object) $days,
            'holidays' => (object) NgayLich::whereBetween('date', [$first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')])->where('is_holiday', true)->pluck('note', 'date')->all(),
            'synced_at' => MayChamCong::where('enabled', true)->max('last_sync_at'),
        ]);
    }
}
