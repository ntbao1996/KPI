<?php

namespace App\Http\Controllers;

use App\Models\DotLich;
use App\Services\BangCongService;
use App\Services\PhamViXem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Bảng công từng ngày, tính lại mỗi lần xem. */
class BangCongController extends Controller
{
    private const MAX_DAYS = 31;

    public function index(Request $request, BangCongService $service, PhamViXem $scope): JsonResponse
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

        $rows = [];
        $days = $service->days($known->values(), $from, $to);
        foreach ($known as $e) {
            foreach ($days[$e->id] as $day => $row) {
                $rows[] = ['employee_id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'group' => $e->workGroup?->name, 'date' => $day] + $row;
            }
        }

        return response()->json([
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'q' => $q, 'rows' => $rows,
            'no_code' => $noCode->pluck('name')->values(),
            'unmarked_fridays' => $service->unmarkedFridays($from, $to),
            'has_schedule' => DotLich::whereDate('starts_on', '<=', $from)->exists(),
        ]);
    }
}
