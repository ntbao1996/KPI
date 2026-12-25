<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Schedule;
use App\Models\SchedulePeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    public function index(Request $request)
    {
        $periods = SchedulePeriod::orderByDesc('starts_on')->get();
        $period = $periods->find($request->integer('period')) ?? $periods->first();

        return view('schedules', [
            'periods' => $periods, 'period' => $period, 'rows' => Schedule::rows(),
            'employees' => $period ? Employee::where(fn ($w) => $w->whereNotNull('hr_id')
                ->orWhereHas('schedules', fn ($s) => $s->where('schedule_period_id', $period->id)))
                ->with(['workGroup', 'schedules' => fn ($s) => $s->where('schedule_period_id', $period->id)])
                ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderBy('id')->get() : collect(),
        ]);
    }

    /** Đợt mới chép từ một đợt có sẵn, để chỉ phải sửa người đổi giờ. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'starts_on' => 'required|date_format:Y-m-d',
            'copy_from' => 'nullable|exists:schedule_periods,id',
        ]);
        if (SchedulePeriod::whereDate('starts_on', $data['starts_on'])->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'Đã có đợt lịch bắt đầu ngày này.']);
        }
        $period = DB::transaction(function () use ($data) {
            $period = SchedulePeriod::create(['name' => $data['name'], 'starts_on' => $data['starts_on']]);
            $columns = ['employee_id', 'weekday', 'session', 'kind', 'starts_min', 'ends_min'];
            if ($data['copy_from'] ?? null) {
                Schedule::insertUsing(['schedule_period_id', ...$columns],
                    Schedule::where('schedule_period_id', $data['copy_from'])->selectRaw('?, '.implode(', ', $columns), [$period->id]));
            }

            return $period;
        });

        return redirect()->route('schedules.index', ['period' => $period->id])->with('ok', "Đã tạo đợt {$period->name}.");
    }

    public function edit(SchedulePeriod $period, Employee $employee)
    {
        return view('schedule', [
            'period' => $period, 'e' => $employee, 'rows' => Schedule::rows(),
            'slots' => $employee->schedules()->where('schedule_period_id', $period->id)->get()->keyBy(fn ($s) => $s->slot()),
        ]);
    }

    public function update(Request $request, SchedulePeriod $period, Employee $employee)
    {
        $data = $request->validate(['s' => 'required|array', 's.*.from' => 'nullable|date_format:H:i', 's.*.to' => 'nullable|date_format:H:i']);
        $insert = [];
        foreach (Schedule::rows() as [$weekday, $kind, $label]) {
            $morningEnds = 0;
            foreach (['am' => 'sáng', 'pm' => 'chiều'] as $session => $name) {
                $from = $data['s']["{$weekday}-{$kind}-{$session}"]['from'] ?? null;
                $to = $data['s']["{$weekday}-{$kind}-{$session}"]['to'] ?? null;
                if ($from === null && $to === null) {
                    continue;
                }
                $error = match (true) {
                    $from === null || $to === null => 'phải có cả giờ vào và giờ ra',
                    Schedule::minutes($to) <= Schedule::minutes($from) => 'giờ ra phải sau giờ vào',
                    Schedule::minutes($from) < $morningEnds => 'chồng lên buổi sáng',
                    default => null,
                };
                if ($error) {
                    throw ValidationException::withMessages(['s' => "{$label}, buổi {$name}: {$error}."]);
                }
                $morningEnds = Schedule::minutes($to);
                $insert[] = [
                    'schedule_period_id' => $period->id, 'employee_id' => $employee->id, 'weekday' => $weekday, 'session' => $session,
                    'kind' => $kind, 'starts_min' => Schedule::minutes($from), 'ends_min' => Schedule::minutes($to),
                ];
            }
        }
        DB::transaction(function () use ($period, $employee, $insert) {
            $employee->schedules()->where('schedule_period_id', $period->id)->delete();
            Schedule::insert($insert);
        });

        return redirect()->route('schedules.edit', [$period, $employee])->with('ok', "Đã lưu lịch của {$employee->name}.");
    }
}
