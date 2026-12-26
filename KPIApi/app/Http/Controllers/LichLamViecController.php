<?php

namespace App\Http\Controllers;

use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LichLamViecController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $periods = DotLich::orderByDesc('starts_on')->get();
        $period = $periods->find($request->integer('period')) ?? $periods->first();

        $employees = $period ? NhanVien::where(fn ($w) => $w->whereNotNull('hr_id')
            ->orWhereHas('schedules', fn ($s) => $s->where('schedule_period_id', $period->id)))
            ->with(['workGroup', 'schedules' => fn ($s) => $s->where('schedule_period_id', $period->id)])
            ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderBy('id')->get() : collect();

        return response()->json([
            'periods' => $periods->map->setVisible(['id', 'name', 'starts_on']), 'period_id' => $period?->id, 'rows' => $this->rows(),
            'employees' => $employees->map(fn (NhanVien $e) => [
                'id' => $e->id, 'name' => $e->name, 'group' => $e->workGroup?->name,
                'slots' => (object) $e->schedules->mapWithKeys(fn ($s) => [$s->slot() => $s->label()])->all(),
                'hours' => round($e->schedules->where('kind', 'normal')->sum(fn ($s) => $s->ends_min - $s->starts_min) / 60, 2),
            ]),
        ]);
    }

    /** Dòng của bảng tuần; key ghép với -am hoặc -pm thành mã buổi. */
    private function rows(): array
    {
        return array_map(fn ($r) => ['key' => "{$r[0]}-{$r[1]}", 'label' => $r[2]], LichLamViec::rows());
    }

    /** Đợt mới chép từ một đợt có sẵn, để chỉ phải sửa người đổi giờ. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'starts_on' => 'required|date_format:Y-m-d',
            'copy_from' => 'nullable|exists:schedule_periods,id',
        ]);
        if (DotLich::whereDate('starts_on', $data['starts_on'])->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'Đã có đợt lịch bắt đầu ngày này.']);
        }
        $period = DB::transaction(function () use ($data) {
            $period = DotLich::create(['name' => $data['name'], 'starts_on' => $data['starts_on']]);
            $columns = ['employee_id', 'weekday', 'session', 'kind', 'starts_min', 'ends_min'];
            if ($data['copy_from'] ?? null) {
                LichLamViec::insertUsing(['schedule_period_id', ...$columns],
                    LichLamViec::where('schedule_period_id', $data['copy_from'])->selectRaw('?, '.implode(', ', $columns), [$period->id]));
            }

            return $period;
        });

        return response()->json(['message' => "Đã tạo đợt {$period->name}.", 'period_id' => $period->id], 201);
    }

    public function show(DotLich $period, NhanVien $employee): JsonResponse
    {
        $slots = $employee->schedules()->where('schedule_period_id', $period->id)->get();

        return response()->json([
            'period' => $period->only(['id', 'name']), 'employee' => $employee->only(['id', 'name']), 'rows' => $this->rows(),
            'slots' => (object) $slots->mapWithKeys(fn ($s) => [$s->slot() => [
                'from' => LichLamViec::clock($s->starts_min), 'to' => LichLamViec::clock($s->ends_min),
            ]])->all(),
        ]);
    }

    public function update(Request $request, DotLich $period, NhanVien $employee): JsonResponse
    {
        $data = $request->validate(['s' => 'required|array', 's.*.from' => 'nullable|date_format:H:i', 's.*.to' => 'nullable|date_format:H:i']);
        $insert = [];
        foreach (LichLamViec::rows() as [$weekday, $kind, $label]) {
            $morningEnds = 0;
            foreach (['am' => 'sáng', 'pm' => 'chiều'] as $session => $name) {
                $from = $data['s']["{$weekday}-{$kind}-{$session}"]['from'] ?? null;
                $to = $data['s']["{$weekday}-{$kind}-{$session}"]['to'] ?? null;
                if ($from === null && $to === null) {
                    continue;
                }
                $error = match (true) {
                    $from === null || $to === null => 'phải có cả giờ vào và giờ ra',
                    LichLamViec::minutes($to) <= LichLamViec::minutes($from) => 'giờ ra phải sau giờ vào',
                    LichLamViec::minutes($from) < $morningEnds => 'chồng lên buổi sáng',
                    default => null,
                };
                if ($error) {
                    throw ValidationException::withMessages(['s' => "{$label}, buổi {$name}: {$error}."]);
                }
                $morningEnds = LichLamViec::minutes($to);
                $insert[] = [
                    'schedule_period_id' => $period->id, 'employee_id' => $employee->id, 'weekday' => $weekday, 'session' => $session,
                    'kind' => $kind, 'starts_min' => LichLamViec::minutes($from), 'ends_min' => LichLamViec::minutes($to),
                ];
            }
        }
        DB::transaction(function () use ($period, $employee, $insert) {
            $employee->schedules()->where('schedule_period_id', $period->id)->delete();
            LichLamViec::insert($insert);
        });

        return response()->json(['message' => "Đã lưu lịch của {$employee->name}."]);
    }
}
