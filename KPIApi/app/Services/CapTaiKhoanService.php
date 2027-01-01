<?php

namespace App\Services;

use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Đề xuất tài khoản cho nhân viên chưa có; quản trị duyệt thì mới tạo, bằng mật khẩu chung. Mật khẩu chung chỉ lưu dạng băm, hết hạn nếu không đăng nhập lần đầu. */
final class CapTaiKhoanService
{
    public const DAYS = 7;

    private const SETTING = 'default_password';

    public function hash(): ?string
    {
        return DB::table('settings')->where('name', self::SETTING)->value('value');
    }

    public function isDefault(string $password): bool
    {
        $hash = $this->hash();

        return $hash !== null && Hash::check($password, $hash);
    }

    /** Tài khoản chưa đăng nhập lần đầu cũng chuyển sang mật khẩu mới, hạn tính lại từ đầu. Trả về số tài khoản đó. */
    public function setDefault(string $password): int
    {
        $hash = Hash::make($password);

        return DB::transaction(function () use ($hash) {
            DB::table('settings')->updateOrInsert(['name' => self::SETTING], ['value' => $hash, 'updated_at' => now()]);

            return User::unclaimed()->update(['password' => $hash, 'password_expires_at' => $this->expiry()]);
        });
    }

    /**
     * Nhân viên đang làm mà chưa có tài khoản, kèm tên đăng nhập đề xuất. Tính cho mọi người để tên lúc duyệt đúng như tên đã hiện.
     *
     * @return Collection<int, array{employee: NhanVien, username: string}> theo id nhân viên
     */
    public function proposals(): Collection
    {
        $taken = User::whereNotNull('username')->pluck('username')->flip()->all();

        return NhanVien::with('department:id,name')
            ->working()
            ->whereDoesntHave('account', fn ($q) => $q->whereNotNull('username'))
            ->orderBy('id')->get()->toBase()->mapWithKeys(function (NhanVien $employee) use (&$taken) {
                $username = $this->username($employee, $taken);
                $taken[$username] = true;

                return [$employee->id => ['employee' => $employee, 'username' => $username]];
            });
    }

    /**
     * Quản trị duyệt: tạo tài khoản vai trò Nhân viên cho những người được chọn.
     *
     * @param  list<int>  $employeeIds
     * @return list<string> tên đăng nhập đã tạo
     */
    public function approve(User $admin, array $employeeIds): array
    {
        $hash = $this->hash() ?? throw ValidationException::withMessages(['password' => 'Đặt mật khẩu chung trước khi duyệt.']);

        return DB::transaction(function () use ($admin, $employeeIds, $hash) {
            $chosen = $this->proposals()->only($employeeIds);
            if ($chosen->count() !== count($employeeIds)) {
                throw ValidationException::withMessages(['ids' => 'Có người đã có tài khoản hoặc không còn trong danh sách. Tải lại trang rồi thử lại.']);
            }
            $ids = $chosen->map(fn ($p) => User::grantLogin(['username' => $p['username'], 'name' => $p['employee']->name, 'role' => 'employee', 'employee_id' => $p['employee']->id,
                'permissions' => null, 'is_active' => true, 'must_change_password' => true])->id);
            // Ghi thẳng bản băm có sẵn, không băm lại từng người.
            User::whereKey($ids->values()->all())->update(['password' => $hash, 'password_expires_at' => $this->expiry()]);
            $usernames = $chosen->pluck('username')->all();
            Log::channel('thao_tac')->info('Duyệt tạo tài khoản', ['user' => $admin->username, 'accounts' => $usernames]);

            return $usernames;
        });
    }

    /**
     * Câu báo nối sau thông báo thêm nhân viên.
     *
     * @param  list<int>  $employeeIds  những người vừa thêm
     */
    public function note(array $employeeIds): string
    {
        $mine = $this->proposals()->only($employeeIds);

        return match ($mine->count()) {
            0 => '',
            1 => " Đã đề xuất tài khoản {$mine->first()['username']}, chờ quản trị duyệt.",
            default => " Đã đề xuất {$mine->count()} tài khoản, chờ quản trị duyệt.",
        };
    }

    /** Nguyễn Văn An thành nvan; trùng thì nvan2, nvan3. */
    private function username(NhanVien $employee, array $taken): string
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($employee->name)), -1, PREG_SPLIT_NO_EMPTY);
        $last = array_pop($words) ?? "nv{$employee->id}";
        $base = substr(implode('', array_map(fn ($w) => $w[0], $words)).$last, 0, 40);
        for ($name = $base, $i = 2; isset($taken[$name]); $i++) {
            $name = $base.$i;
        }

        return $name;
    }

    private function expiry(): string
    {
        return now()->addDays(self::DAYS)->format('Y-m-d H:i:s');
    }
}
