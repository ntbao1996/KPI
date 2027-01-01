<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\DanhMucQuyen;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tài khoản: thông tin đăng nhập và ánh xạ người này với máy chấm công, với hệ thống khác.
 * Dòng không có username thì không đăng nhập được. Dòng không có employee_id là mã máy hoặc người từ hệ thống khác, chưa biết là nhân viên nào.
 */
#[Fillable(['name', 'email', 'password', 'username', 'role', 'employee_id', 'permissions', 'is_active', 'must_change_password', 'password_expires_at', ...User::DEVICE, ...User::EXTERNAL])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Vai trò là mẫu quyền (DanhMucQuyen); quản trị luôn có đủ quyền. */
    public const ROLES = ['employee' => 'Nhân viên', 'hr' => 'Nhân sự', 'admin' => 'Quản trị'];

    /** Cột ánh xạ với máy chấm công; cột đầu là khóa. */
    public const DEVICE = ['code', 'device_name'];

    /** Cột ánh xạ với hệ thống khác; cột đầu là khóa. */
    public const EXTERNAL = ['external_id', 'external_staff_code', 'external_username', 'external_name', 'external_position', 'external_department', 'external_locked', 'external_seen_at', 'ignored'];

    public const NO_LOGIN = ['role' => 'employee', 'is_active' => false];

    public const USERNAME_PATTERN = '/\A[a-z0-9_-]{1,50}\z/i';

    public const USERNAME_RULES = ['required', 'string', 'max:50', 'regex:/\A[a-z0-9_-]+\z/', 'unique:users,username'];

    public const USERNAME_MESSAGE = 'Tên đăng nhập chỉ gồm chữ không dấu, số, gạch nối và gạch dưới.';

    // bcrypt chỉ dùng 72 byte đầu.
    public const PASSWORD_RULES = ['required', 'string', 'min:10', 'max:72', 'confirmed'];

    public const PASSWORD_MESSAGES = ['password.min' => 'Mật khẩu phải có ít nhất 10 ký tự.', 'password.confirmed' => 'Hai lần gõ mật khẩu không giống nhau.'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class);
    }

    /** Nhân viên của tài khoản đã nghỉ việc thì tài khoản coi như bị khóa. Hỏi lại database để có tác dụng ngay. */
    public function hasLeft(): bool
    {
        return $this->employee_id !== null && NhanVien::left()->whereKey($this->employee_id)->exists();
    }

    /** Mã trên máy chưa biết của ai. */
    public function scopeUnknownCodes(Builder $query): void
    {
        $query->whereNull('employee_id')->whereNotNull('code');
    }

    /** Người từ hệ thống khác, chưa ghép với nhân viên. */
    public function scopeUnlinkedExternal(Builder $query): void
    {
        $query->whereNull('employee_id')->whereNotNull('external_id');
    }

    /** Tài khoản tạo từ đề xuất mà người dùng chưa đổi mật khẩu chung. */
    public function scopeUnclaimed(Builder $query): void
    {
        $query->whereNotNull('username')->where('must_change_password', true)->whereNotNull('password_expires_at');
    }

    public function isUnclaimed(): bool
    {
        return $this->username !== null && $this->must_change_password && $this->password_expires_at !== null;
    }

    /** Cấp đăng nhập. Nhân viên đã có dòng giữ ánh xạ thì dùng luôn dòng đó. */
    public static function grantLogin(array $data): self
    {
        $account = isset($data['employee_id']) ? self::where('employee_id', $data['employee_id'])->whereNull('username')->first() : null;
        $account ??= new self;
        $account->fill($data)->save();

        return $account;
    }

    /** Chuyển ánh xạ sang dòng khác; dòng này bỏ trống các cột đó. */
    public function moveMapping(self $to, array $fields): void
    {
        $values = $this->only($fields);
        $blank = array_fill_keys($fields, null);
        $this->forceFill(array_replace($blank, array_intersect_key(['external_locked' => false, 'ignored' => false], $blank)))->save();
        $to->forceFill($values)->save();
    }

    /** Nhận ánh xạ của một dòng chưa biết là ai, rồi xóa dòng đó. */
    public function absorb(self $from, array $fields): void
    {
        $from->moveMapping($this, $fields);
        $from->delete();
    }

    /** Tách ánh xạ thành dòng riêng, trở lại là chưa biết của ai. Mã gõ nhầm, không có trên máy nào, thì bỏ luôn. */
    public function detach(array $fields): void
    {
        if ($this->{$fields[0]} === null) {
            return;
        }
        $name = $fields === self::DEVICE ? $this->device_name : $this->external_name;
        $row = new self(self::NO_LOGIN + ['name' => $name ?? '']);
        $real = $fields !== self::DEVICE || $name !== null || LuotCham::where('code', $this->code)->exists();
        $real ? $this->moveMapping($row, $fields) : $this->forceFill(array_fill_keys($fields, null))->save();
    }

    /** Đổi tài khoản đăng nhập sang nhân viên khác. Ánh xạ đi theo nhân viên, không đi theo tên đăng nhập. */
    public function changeEmployee(?int $employeeId): void
    {
        if ($this->employee_id === $employeeId) {
            return;
        }
        DB::transaction(function () use ($employeeId) {
            $mapping = [...self::DEVICE, ...self::EXTERNAL];
            if ($old = $this->employee) {
                $this->forceFill(['employee_id' => null])->save();
                $this->moveMapping(new self(self::NO_LOGIN + ['name' => $old->name, 'employee_id' => $old->id]), $mapping);
            }
            $holder = $employeeId === null ? null : self::where('employee_id', $employeeId)->first();
            $holder && $this->absorb($holder, $mapping);
            $this->forceFill(['employee_id' => $employeeId])->save();
            $this->unsetRelation('employee');
        });
    }

    /** Tên ở hệ thống khác, đã bỏ phần trong ngoặc, ví dụ "(Leo)". */
    public function externalName(): string
    {
        return mb_substr(Str::squish(preg_replace('/\([^)]*\)/u', ' ', (string) $this->external_name)) ?: (string) $this->external_name, 0, 150);
    }

    /**
     * Quyền đang có. Cột permissions trống thì theo mẫu của vai trò.
     *
     * @return list<string>
     */
    public function permissionList(): array
    {
        return $this->role === 'admin' || $this->permissions === null
            ? DanhMucQuyen::template((string) $this->role)
            : array_values(array_intersect(DanhMucQuyen::all(), $this->permissions));
    }

    /** $need: employee (mọi tài khoản), admin, hoặc tên quyền như "employees.edit". */
    public function mayDo(string $need): bool
    {
        return match ($need) {
            'employee' => isset(self::ROLES[$this->role]),
            'admin' => $this->role === 'admin',
            default => in_array($need, $this->permissionList(), true),
        };
    }

    /** Dấu của mật khẩu hiện tại, giữ trong phiên để biết mật khẩu đã đổi chưa. */
    public function passwordMark(): string
    {
        return hash('sha256', (string) $this->password);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'password_expires_at' => 'datetime',
            'external_locked' => 'boolean',
            'external_seen_at' => 'datetime',
            'ignored' => 'boolean',
        ];
    }
}
