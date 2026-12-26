<?php

namespace App\Http\Controllers;

use App\Models\KhoaPhong;
use App\Models\LuotCham;
use App\Models\NhanVien;
use App\Models\NhomLich;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NhanVienController extends Controller
{
    private const FILTERS = ['' => 'Tất cả', 'no_code' => 'Chưa có mã', 'unidentified' => 'Mã chưa biết của ai', 'no_schedule' => 'Chưa có lịch'];

    private const FIELDS = ['code', 'name', 'nickname', 'position', 'department_id', 'work_group_id', 'evaluator_id',
        'punches_per_day', 'hired_on', 'left_on', 'note'];

    public function index(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->value();
        $show = $request->string('show')->value();

        $employees = NhanVien::with(['department', 'workGroup', 'evaluator'])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('code', $q)->orWhereLike('name', "%{$q}%")))
            ->when($show === 'no_code', fn ($b) => $b->whereNull('code'))
            ->when($show === 'unidentified', fn ($b) => $b->unidentified())
            ->when($show === 'no_schedule', fn ($b) => $b->whereDoesntHave('schedules'))
            ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderByRaw('length(code)')->orderBy('code')->get();

        return response()->json([
            'filters' => self::FILTERS,
            'employees' => $employees->map(fn (NhanVien $e) => [
                'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'left_on' => $e->left_on?->format('Y-m-d'),
                'department' => $e->department?->name, 'group' => $e->workGroup?->name,
                'daily_punches' => $e->dailyPunches(), 'evaluator' => $e->evaluator?->name,
            ]),
            'unknown_codes' => $this->unknownCodes(),
        ]);
    }

    public function show(NhanVien $employee): JsonResponse
    {
        return response()->json([
            'employee' => $employee->setVisible(['id', ...self::FIELDS]),
            'departments' => KhoaPhong::orderBy('name')->get(['id', 'name']),
            'groups' => NhomLich::orderBy('name')->get(['id', 'name']),
            'people' => NhanVien::whereNotNull('hr_id')->whereKeyNot($employee->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, NhanVien $employee): JsonResponse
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
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        return response()->json(['message' => "Đã lưu {$employee->name}."]);
    }

    /** Mã có lượt chấm nhưng chưa gắn với ai trong danh sách nhân sự. */
    private function unknownCodes()
    {
        return LuotCham::leftJoin('employees', 'employees.code', '=', 'punches.code')
            ->where(fn ($w) => $w->whereNull('employees.id')->orWhereIn('employees.id', NhanVien::unidentified()->select('id')))
            ->groupBy('punches.code', 'employees.name')
            ->selectRaw('punches.code, employees.name, count(*) as total, max(punched_at) as last_at')
            ->orderByDesc('total')->get();
    }
}
