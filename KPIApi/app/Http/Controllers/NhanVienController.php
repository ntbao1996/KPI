<?php

namespace App\Http\Controllers;

use App\KetNoiApi\LoiKetNoiApi;
use App\KetNoiApi\TaiTuApi;
use App\Models\KetNoiApi;
use App\Models\KhoaPhong;
use App\Models\LuotCham;
use App\Models\NhanVien;
use App\Models\NhomLich;
use App\Models\User;
use App\NhanSu\DocNhanVien;
use App\NhanSu\FileMau;
use App\NhanSu\NhapFileNhanVien;
use App\Services\AnhXaService;
use App\Services\CapTaiKhoanService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class NhanVienController extends Controller
{
    private const FILTERS = ['' => 'Tất cả', 'working' => 'Còn làm', 'left' => 'Nghỉ việc', 'no_email' => 'Chưa có email', 'no_code' => 'Chưa có mã chấm công', 'no_staff_code' => 'Chưa có mã nhân viên', 'no_schedule' => 'Chưa có lịch'];

    private const FIELDS = ['staff_code', 'code', 'name', 'gender', 'birthday', 'phone', 'email', 'job_title', 'nickname', 'position', 'department_id', 'work_group_id', 'evaluator_id',
        'punches_per_day', 'hired_on', 'left_on', 'note'];

    public function index(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->value();
        $show = $request->string('show')->value();

        $employees = NhanVien::with(['department', 'workGroup', 'evaluator'])->withExists('schedules')
            ->when($q !== '', fn ($b) => $b->matching($q))
            ->when($show === 'working', fn ($b) => $b->working())
            ->when($show === 'left', fn ($b) => $b->left())
            ->when($show === 'no_email', fn ($b) => $b->whereNull('email'))
            ->when($show === 'no_code', fn ($b) => $b->whereRelation('account', 'code', null))
            ->when($show === 'no_staff_code', fn ($b) => $b->whereNull('staff_code'))
            ->when($show === 'no_schedule', fn ($b) => $b->whereDoesntHave('schedules'))
            ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderBy('id')->get();

        return response()->json([
            'filters' => self::FILTERS,
            'employees' => $employees->map(fn (NhanVien $e) => [
                'id' => $e->id, 'staff_code' => $e->staff_code, 'code' => $e->code, 'job_title' => $e->job_title, 'name' => $e->name, 'left_on' => $e->left_on?->format('Y-m-d'), 'left' => $e->hasLeft(), 'email' => $e->email,
                'department' => $e->department?->name, 'group' => $e->workGroup?->name,
                'daily_punches' => $e->dailyPunches(), 'evaluator' => $e->evaluator?->name, 'has_schedule' => (bool) $e->schedules_exists,
            ]),
            'unknown_codes' => $this->unknownCodes(),
            'apis' => KetNoiApi::choices('staff'),
        ]);
    }

    public function show(NhanVien $employee): JsonResponse
    {
        return response()->json(['employee' => $employee->append('code')->setVisible(['id', ...self::FIELDS])] + $this->options($employee));
    }

    /** Form trống và các danh sách để chọn khi thêm nhân viên. */
    public function create(): JsonResponse
    {
        return response()->json(['employee' => array_fill_keys(self::FIELDS, null)] + $this->options(new NhanVien));
    }

    private function options(NhanVien $employee): array
    {
        return [
            'departments' => KhoaPhong::orderBy('name')->get(['id', 'name']),
            'groups' => NhomLich::orderBy('name')->get(['id', 'name']),
            'people' => NhanVien::where('id', '<>', $employee->id ?? 0)->orderBy('name')->get(['id', 'name', 'left_on'])->map(fn ($e) => $e->only(['id', 'name']) + ['left' => $e->hasLeft()]),
        ];
    }

    public function store(Request $request, CapTaiKhoanService $accounts): JsonResponse
    {
        $employee = new NhanVien;
        $this->save($request, $employee);

        return response()->json(['id' => $employee->id, 'message' => "Đã thêm {$employee->name}. Xếp lịch làm việc để tính được công.".$accounts->note([$employee->id])], 201);
    }

    public function update(Request $request, NhanVien $employee): JsonResponse
    {
        $this->save($request, $employee);

        return response()->json(['message' => "Đã lưu {$employee->name}.".$this->lockNote($employee)]);
    }

    /** Câu báo nối sau khi lưu người nghỉ việc đang có tài khoản đăng nhập. */
    private function lockNote(NhanVien $employee): string
    {
        $username = $employee->account?->username;

        return match (true) {
            $username === null || $employee->left_on === null => '',
            $employee->hasLeft() => " Tài khoản {$username} đã khóa.",
            default => " Tài khoản {$username} sẽ tự khóa sau ngày {$employee->left_on->format('d/m/Y')}.",
        };
    }

    /** Ghi ngày nghỉ việc là khóa tài khoản, nên không tự khóa mình và chỉ quản trị mới khóa được quản trị. */
    private function checkLeaving(User $user, NhanVien $employee, ?string $leftOn): void
    {
        if ($leftOn === $employee->left_on?->format('Y-m-d')) {
            return;
        }
        if ($leftOn !== null && $employee->id === $user->employee_id) {
            throw ValidationException::withMessages(['left_on' => 'Không tự chuyển mình thành nghỉ việc được. Nhờ người khác.']);
        }
        if ($employee->account?->role === 'admin' && $user->role !== 'admin') {
            throw ValidationException::withMessages(['left_on' => 'Người này có tài khoản quản trị. Chỉ quản trị mới đổi được trạng thái làm việc.']);
        }
    }

    private function save(Request $request, NhanVien $employee): void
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
        // Form cũ không gửi ô này thì giữ nguyên.
        $leftOn = array_key_exists('left_on', $data) ? $data['left_on'] : $employee->left_on?->format('Y-m-d');
        $changed = $leftOn !== $employee->left_on?->format('Y-m-d');
        $employee->exists && $this->checkLeaving($request->user(), $employee, $leftOn);
        try {
            DB::transaction(function () use ($employee, $data) {
                $employee->fill($data + ['code' => null])->save();
            });
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }
        if ($changed) {
            Log::channel('thao_tac')->info('Đổi trạng thái làm việc', ['user' => $request->user()->username, 'employee' => $employee->id, 'left_on' => $leftOn]);
        }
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
        $links->deleteEmployees([$employee->id], false);

        return response()->json(['message' => "Đã xóa {$employee->name}."]);
    }

    /** Xóa một hoặc nhiều người chọn ở danh sách. */
    public function destroyMany(Request $request, AnhXaService $links): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array|max:1000', 'ids.*' => 'integer|distinct', 'with_schedules' => 'boolean'], ['ids.required' => 'Chưa chọn nhân viên nào.'], ['ids' => 'nhân viên', 'ids.*' => 'nhân viên']);
        $count = $links->deleteEmployees(array_map(intval(...), $data['ids']), $request->boolean('with_schedules'));
        Log::channel('thao_tac')->info('Xóa nhân viên', ['user' => $request->user()->username, 'ids' => array_values($data['ids'])]);

        return response()->json(['message' => "Đã xóa {$count} nhân viên."]);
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
