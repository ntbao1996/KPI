<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'username', 'role', 'employee_id', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Quyền tăng dần: vai trò sau làm được mọi việc của vai trò trước. */
    public const ROLES = ['employee' => 'Nhân viên', 'hr' => 'Nhân sự', 'admin' => 'Quản trị'];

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

    /** Vai trò có bằng hoặc cao hơn mức cần không. */
    public function reaches(string $role): bool
    {
        $order = array_keys(self::ROLES);
        [$mine, $need] = [array_search($this->role, $order, true), array_search($role, $order, true)];

        return $mine !== false && $need !== false && $mine >= $need;
    }

    /** Dấu của mật khẩu hiện tại, giữ trong phiên để biết mật khẩu đã đổi chưa. */
    public function passwordMark(): string
    {
        return hash('sha256', $this->password);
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
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }
}
