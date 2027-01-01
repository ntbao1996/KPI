<?php

namespace App\Http\Controllers;

use App\KetNoiApi\LoiKetNoiApi;
use App\KetNoiApi\TaiTuApi;
use App\Models\KetNoiApi;
use App\Models\KhoaPhong;
use App\Models\LuotCham;
use App\Models\NhanVien;
use App\Models\NhomLich;
use App\NhanSu\DocNhanVien;
use App\NhanSu\FileMau;
use App\NhanSu\NhapFileNhanVien;
use App\Services\AnhXaService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class NhanVienController extends Controller
{
    private const FILTERS = ['' => 'Tất cả', 'no_code' => 'Chưa có mã chấm công', 'no_staff_code' => 'Chưa có mã nhân viên', 'no_schedule' => 'Chưa có lịch'];

    private const FIELDS = ['staff_code', 'code', 'name', 'gender', 'birthday', 'phone', 'email', 'job_title', 'nickname', 'position', 'department_id', 'work_group_id', 'evaluator_id',
        'punches_per_day', 'hired_on', 'left_on', 'note'];

    public function index(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->value();
        $show = $request->string('show')->value();

        $employees = NhanVien::with(['department', 'workGroup', 'evaluator'])
            ->when($q !== '', fn ($b) => $b->matching($q))
            ->when($show === 'no_code', fn ($b) => $b->whereRelation('account', 'code', null))
            ->when($show === 'no_staff_code', fn ($b) => $b->whereNull('staff_code'))
            ->when($show === 'no_schedule', fn ($b) => $b->whereDoesntHave('schedules'))
            ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderBy('id')->get();

        return response()->json([
            'filters' => self::FILTERS,
            'employees' => $employees->map(fn (NhanVien $e) => [
                'id' => $e->id, 'staff_code' => $e->staff_code, 'code' => $e->code, 'job_title' => $e->job_title, 'name' => $e->name, 'left_on' => $e->left_on?->format('Y-m-d'),
                'department' => $e->department?->name, 'group' => $e->workGroup?->name,
                'daily_punches' => $e->dailyPunches(), 'evaluator' => $e->evaluator?->name,
            ]),
            'unknown_codes' => $this->unknownCodes(),
            'apis' => KetNoiApi::choices('staff'),
        ]);
    }

    public function show(NhanVien $employee): JsonResponse
    {
        return response()->json([
            'employee' => $employee->append('code')->setVisible(['id', ...self::FIELDS]),
            'departments' => KhoaPhong::orderBy('name')->get(['id', 'name']),
            'groups' => NhomLich::orderBy('name')->get(['id', 'name']),
            'people' => NhanVien::whereKeyNot($employee->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, NhanVien $employee): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[0-9A-Za-z_-]+$/'],
            'staff_code' => ['nullable', 'string', 'max:50', 'regex:/^[0-9A-Za-z_-]+$/', Rule::unique('employees')->ignore($employee)],
            'gender' => 'nullable|in:male,female',
            'birthday' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'phone' => ['nullable', 'string', 'regex:/^0\d{9,10}$/'],
            'email' => 'nullable|email|max:150',
            'job_title' => 'nullable|string|max:150',
            'nickname' => 'nullable|string|max:50',
            'position' => 'nullable|string|max:100',
            'department_id' => 'nullable|exists:departments,id',
            'work_group_id' => 'nullable|exists:work_groups,id',
            'evaluator_id' => ['nullable', 'exists:employees,id', Rule::notIn([$employee->id])],
            'punches_per_day' => 'nullable|in:2,4',
            'hired_on' => 'nullable|date_format:Y-m-d',
            'left_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('hired_on') ? ['after_or_equal:hired_on'] : [])],
            'note' => 'nullable|string|max:255',
        ], ['staff_code.unique' => 'Mã nhân viên này đã có người dùng.', 'phone.regex' => 'Số điện thoại phải bắt đầu bằng 0 và có 10 hoặc 11 số.']);
        try {
            DB::transaction(function () use ($employee, $data) {
                $employee->update($data + ['code' => null]);
            });
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        return response()->json(['message' => "Đã lưu {$employee->name}."]);
    }

    public function template(FileMau $template): BinaryFileResponse
    {
        return $template->download(FileMau::STAFF, 'Mau-nhan-vien.xlsx');
    }

    /** Nạp file nhân sự. Gọi lần đầu chỉ xem trước; gửi lại kèm choices thì mới lưu. */
    public function import(Request $request, NhapFileNhanVien $import): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:40960']);
        try {
            $source = new DocNhanVien(file_get_contents($data['file']->getRealPath()));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return $this->previewOrSave($request, $import, $source);
    }

    /** Như nạp file, nhưng lấy danh mục nhân viên từ API. Lúc lưu thì tải lại để không giữ dữ liệu cá nhân ở chỗ tạm. */
    public function fetch(Request $request, NhapFileNhanVien $import, TaiTuApi $client): JsonResponse
    {
        try {
            $source = $client->staff(KetNoiApi::forFetch('staff', $request->integer('api_id')));
        } catch (LoiKetNoiApi $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->previewOrSave($request, $import, $source);
    }

    private function previewOrSave(Request $request, NhapFileNhanVien $import, DocNhanVien $source): JsonResponse
    {
        $choices = $request->validate(['choices' => 'nullable|json'], [], ['choices' => 'lựa chọn'])['choices'] ?? null;
        if ($choices === null) {
            return response()->json($import->preview($source));
        }
        $choices = Validator::make((array) json_decode($choices, true), [
            'people' => 'array', 'people.*' => ['regex:/^(new|\d{1,18})$/'], 'overwrite' => 'array', 'overwrite.*' => 'array', 'overwrite.*.*' => Rule::in(NhapFileNhanVien::CHANGEABLE),
        ], [], ['people.*' => 'nhân viên', 'overwrite.*.*' => 'thông tin'])->validate();

        return response()->json(['message' => $import->save($source, $choices['people'] ?? [], $choices['overwrite'] ?? [])]);
    }

    public function destroy(NhanVien $employee, AnhXaService $links): JsonResponse
    {
        $links->deleteEmployee($employee);

        return response()->json(['message' => "Đã xóa {$employee->name}."]);
    }

    /** Mã có lượt chấm nhưng chưa gắn với ai trong danh sách nhân sự. */
    private function unknownCodes()
    {
        return LuotCham::leftJoin('users', 'users.code', '=', 'punches.code')
            ->whereNull('users.employee_id')
            ->groupBy('punches.code', 'users.device_name')
            ->selectRaw('punches.code, users.device_name as name, count(*) as total, max(punched_at) as last_at')
            ->orderByDesc('total')->get();
    }
}
