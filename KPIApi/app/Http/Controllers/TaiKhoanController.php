<?php

namespace App\Http\Controllers;

use App\Models\NhanVien;
use App\Models\User;
use App\Services\CapTaiKhoanService;
use App\Services\DanhMucQuyen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Quản trị cấp tài khoản. Không xóa tài khoản, chỉ khóa. */
class TaiKhoanController extends Controller
{
    public function __construct(private readonly CapTaiKhoanService $auto) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'roles' => User::ROLES,
            'has_default_password' => $this->auto->hash() !== null,
            'proposals' => $this->auto->proposals()->values()->map(fn ($p) => $p['employee']->only(['id', 'name', 'staff_code', 'job_title']) + ['department' => $p['employee']->department?->name, 'username' => $p['username']]),
            'permissions' => array_map(fn ($g) => ['label' => $g[0], 'actions' => $g[1]], DanhMucQuyen::GROUPS),
            'templates' => array_map(DanhMucQuyen::template(...), array_combine(array_keys(User::ROLES), array_keys(User::ROLES))),
            'accounts' => User::with('employee:id,name,left_on')->whereNotNull('username')->orderBy('username')->get()
                ->map(fn ($u) => $u->only(['id', 'username', 'name', 'role', 'employee_id', 'is_active', 'must_change_password']) + ['employee' => $u->employee?->name, 'left_on' => $u->employee?->hasLeft() ? $u->employee->left_on->format('Y-m-d') : null, 'permissions' => $u->permissionList(), 'expires_at' => $u->isUnclaimed() ? $u->password_expires_at->format('Y-m-d H:i:s') : null, 'expired' => $u->isUnclaimed() && $u->password_expires_at->isPast()]),
            'people' => NhanVien::orderBy('name')->get(['id', 'name', 'left_on'])
                ->map(fn ($e) => $e->only(['id', 'name']) + ['left' => $e->hasLeft()]),
        ]);
    }

    /** Mật khẩu chung cho tài khoản được duyệt. Chỉ lưu bản băm nên không xem lại được. */
    public function setDefaultPassword(Request $request): JsonResponse
    {
        $password = $request->validate(['password' => User::PASSWORD_RULES], User::PASSWORD_MESSAGES, ['password' => 'mật khẩu chung'])['password'];
        $changed = $this->auto->setDefault($password);
        Log::channel('thao_tac')->info('Đặt mật khẩu chung', ['user' => $request->user()->username, 'accounts' => $changed]);

        return response()->json(['message' => 'Đã đặt mật khẩu chung.'.($changed ? " {$changed} tài khoản chưa đăng nhập lần đầu cũng dùng mật khẩu này, hạn tính lại ".CapTaiKhoanService::DAYS.' ngày.' : '')]);
    }

    /** Duyệt tài khoản được đề xuất cho nhân viên chưa có. */
    public function approve(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => 'required|array|max:1000', 'ids.*' => 'integer|distinct'], ['ids.required' => 'Chưa chọn ai.'], ['ids' => 'nhân viên', 'ids.*' => 'nhân viên'])['ids'];
        $usernames = $this->auto->approve($request->user(), $ids);

        return response()->json(['message' => 'Đã tạo '.count($usernames).' tài khoản. Hạn đăng nhập lần đầu: '.CapTaiKhoanService::DAYS.' ngày.'], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['username' => is_string($request->input('username')) ? Str::lower($request->input('username')) : null]);
        $data = $request->validate(['username' => User::USERNAME_RULES] + $this->rules(), $this->messages(), $this->labels());
        $data['permissions'] = $this->permissions($data);
        $password = $this->temporaryPassword();
        $user = User::grantLogin($data + ['password' => $password, 'is_active' => true, 'must_change_password' => true]);

        $this->logPermissions($request, $user, null, []);

        return response()->json(['message' => "Đã tạo tài khoản {$user->username}.", 'username' => $user->username, 'temporary_password' => $password]);
    }

    public function update(Request $request, User $account): JsonResponse
    {
        $this->onlyLogins($account);
        $data = $request->validate($this->rules($account) + ['is_active' => 'required|boolean'], $this->messages(), $this->labels());
        if ($account->is($request->user()) && ($data['role'] !== $account->role || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => 'Không tự khóa hoặc tự đổi vai trò của mình được. Nhờ quản trị khác.']);
        }
        $data['permissions'] = $this->permissions($data, $account);
        [$role, $before] = [$account->role, $account->permissionList()];
        // Nhiều người biết mật khẩu chung, nên tài khoản còn dùng nó không được có thêm quyền.
        if ($account->isUnclaimed() && ($data['role'] !== 'employee' || $data['permissions'])) {
            throw ValidationException::withMessages(['permissions' => 'Tài khoản này còn dùng mật khẩu chung. Bấm Cấp mật khẩu trước, rồi mới thêm quyền.']);
        }
        DB::transaction(function () use ($account, $data) {
            $account->changeEmployee($data['employee_id']);
            $account->update($data);
        });
        $this->logPermissions($request, $account, $role, $before);

        return response()->json(['message' => "Đã lưu tài khoản {$account->username}."]);
    }

    public function resetPassword(Request $request, User $account): JsonResponse
    {
        $this->onlyLogins($account);
        abort_if($account->is($request->user()), 422, 'Dùng mục Đổi mật khẩu cho tài khoản của mình.');
        abort_if($account->hasLeft(), 422, 'Nhân viên của tài khoản này đã nghỉ việc. Chuyển lại thành Còn làm ở trang Nhân viên trước.');
        $password = $this->temporaryPassword();
        $account->update(['password' => $password, 'must_change_password' => true, 'password_expires_at' => null]);

        return response()->json(['message' => "Đã đặt lại mật khẩu của {$account->username}.", 'username' => $account->username, 'temporary_password' => $password]);
    }

    /** Dòng chỉ giữ mã chấm công thì chưa phải tài khoản đăng nhập. */
    private function onlyLogins(User $account): void
    {
        abort_if($account->username === null, 404, 'Không có tài khoản này.');
    }

    /**
     * Quyền sẽ lưu; null là theo mẫu của vai trò. Không gửi quyền thì giữ như cũ, trừ khi đổi vai trò.
     *
     * @return list<string>|null
     */
    private function permissions(array $data, ?User $account = null): ?array
    {
        return match (true) {
            $data['role'] === 'admin' => null,
            isset($data['permissions']) => DanhMucQuyen::withView($data['permissions']),
            default => $account?->role === $data['role'] ? $account->permissions : null,
        };
    }

    private function logPermissions(Request $request, User $account, ?string $role, array $before): void
    {
        $after = $account->permissionList();
        [$added, $removed] = [array_diff($after, $before), array_diff($before, $after)];
        if ($role === $account->role && ! $added && ! $removed) {
            return;
        }
        Log::channel('thao_tac')->info('Đổi quyền', [
            'user' => $request->user()->username, 'account' => $account->username,
            'role' => $role === null || $role === $account->role ? $account->role : "{$role} -> {$account->role}",
            'added' => DanhMucQuyen::describe($added), 'removed' => DanhMucQuyen::describe($removed),
        ]);
    }

    private function rules(?User $account = null): array
    {
        return [
            'name' => 'required|string|max:150',
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'permissions' => 'sometimes|array',
            'permissions.*' => ['string', 'distinct', Rule::in(DanhMucQuyen::all())],
            // Tài khoản nhân viên không gắn với ai thì không xem được gì.
            'employee_id' => ['present', 'required_if:role,employee', 'nullable', 'integer', 'exists:employees,id', Rule::unique('users')->ignore($account)->whereNotNull('username'),
                fn ($attribute, $value, $fail) => $value != $account?->employee_id && NhanVien::left()->whereKey($value)->exists() && $fail('Nhân viên này đã nghỉ việc.')],
        ];
    }

    private function messages(): array
    {
        return [
            'username.unique' => 'Tên đăng nhập này đã có người dùng.', 'username.regex' => User::USERNAME_MESSAGE,
            'employee_id.required_if' => 'Tài khoản nhân viên phải chọn nhân viên.', 'employee_id.unique' => 'Nhân viên này đã có tài khoản.',
        ];
    }

    private function labels(): array
    {
        return ['username' => 'tên đăng nhập', 'name' => 'tên hiển thị', 'role' => 'vai trò', 'employee_id' => 'nhân viên', 'is_active' => 'trạng thái', 'permissions' => 'quyền', 'permissions.*' => 'quyền'];
    }

    /** Bỏ các ký tự dễ đọc nhầm như 0 và o, 1 và l. */
    private function temporaryPassword(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz23456789';

        return implode('', array_map(fn () => $letters[random_int(0, strlen($letters) - 1)], range(1, 12)));
    }
}
