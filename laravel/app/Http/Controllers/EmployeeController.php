<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Punch;
use App\Models\WorkGroup;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    private const FILTERS = ['' => 'Tất cả', 'no_code' => 'Chưa có mã', 'unidentified' => 'Mã chưa biết của ai', 'no_schedule' => 'Chưa có lịch'];

    public function index(Request $request)
    {
        $q = $request->string('q')->trim()->value();
        $show = $request->string('show')->value();

        return view('employees', [
            'q' => $q, 'show' => $show, 'filters' => self::FILTERS,
            'employees' => Employee::with(['department', 'workGroup', 'evaluator'])
                ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('code', $q)->orWhereLike('name', "%{$q}%")))
                ->when($show === 'no_code', fn ($b) => $b->whereNull('code'))
                ->when($show === 'unidentified', fn ($b) => $b->unidentified())
                ->when($show === 'no_schedule', fn ($b) => $b->whereDoesntHave('schedules'))
                ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderByRaw('length(code)')->orderBy('code')->get(),
            'unknownCodes' => $this->unknownCodes(),
        ]);
    }

    public function edit(Employee $employee)
    {
        return view('employee', [
            'e' => $employee,
            'departments' => Department::orderBy('name')->get(),
            'groups' => WorkGroup::orderBy('name')->get(),
            'people' => Employee::whereNotNull('hr_id')->whereKeyNot($employee->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[0-9A-Za-z_-]+$/'],
            'nickname' => 'nullable|string|max:50',
            'position' => 'nullable|string|max:100',
            'department_id' => 'nullable|exists:departments,id',
            'work_group_id' => 'nullable|exists:work_groups,id',
            'evaluator_id' => ['nullable', 'exists:employees,id', Rule::notIn([$employee->id])],
            'punches_per_day' => 'nullable|in:2,4',
            'hired_on' => 'nullable|date_format:Y-m-d',
            'left_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('hired_on') ? ['after_or_equal:hired_on'] : [])],
            'note' => 'nullable|string|max:255',
        ]);
        try {
            DB::transaction(function () use ($employee, $data) {
                $employee->update(collect($data)->except('code')->all());
                $employee->assignCode($data['code'] ?? null);
            });
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['code' => $e->getMessage()]);
        }

        return redirect()->route('employees.edit', $employee)->with('ok', "Đã lưu {$employee->name}.");
    }

    /** Mã có lượt chấm nhưng chưa gắn với ai trong danh sách nhân sự. */
    private function unknownCodes()
    {
        return Punch::leftJoin('employees', 'employees.code', '=', 'punches.code')
            ->where(fn ($w) => $w->whereNull('employees.id')->orWhereIn('employees.id', Employee::unidentified()->select('id')))
            ->groupBy('punches.code', 'employees.name')
            ->selectRaw('punches.code, employees.name, count(*) as total, max(punched_at) as last_at')
            ->orderByDesc('total')->get();
    }
}
