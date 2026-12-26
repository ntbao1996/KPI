<?php

namespace App\Http\Controllers;

use App\Models\DotLich;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Services\BangCongService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Bảng công từng ngày, tính lại mỗi lần xem. */
class BangCongController extends Controller
{
    private const MAX_DAYS = 31;

    public function index(Request $request, BangCongService $service): JsonResponse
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

        $people = NhanVien::with(['department', 'workGroup'])
            ->where(fn ($w) => $w->whereNotNull('hr_id')->orWhereHas('schedules'))
            ->where(fn ($w) => $w->whereNull('hired_on')->orWhereDate('hired_on', '<=', $to))
            ->where(fn ($w) => $w->whereNull('left_on')->orWhereDate('left_on', '>=', $from))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('code', $q)->orWhereLike('name', "%{$q}%")))
            ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderBy('id')->get();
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
            'unmarked_fridays' => $this->unmarkedFridays($from, $to),
            'has_schedule' => DotLich::whereDate('starts_on', '<=', $from)->exists(),
        ]);
    }

    /** @return list<string> */
    private function unmarkedFridays(Carbon $from, Carbon $to): array
    {
        $marked = NgayLich::whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->whereNotNull('has_surgery')->pluck('date')->all();
        $fridays = [];
        for ($day = $from->copy(); $day <= $to; $day->addDay()) {
            if ($day->isFriday() && ! in_array($day->format('Y-m-d'), $marked, true)) {
                $fridays[] = $day->format('Y-m-d');
            }
        }

        return $fridays;
    }
}
