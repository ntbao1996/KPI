<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Thông tin nhân viên. Mã chấm công và ánh xạ nằm ở tài khoản (User). */
class NhanVien extends Model
{
    protected $table = 'employees';

    protected $fillable = [
        'code', 'name', 'hr_id', 'staff_code', 'gender', 'birthday', 'phone', 'email', 'job_title', 'nickname', 'position', 'department_id', 'work_group_id', 'evaluator_id',
        'punches_per_day', 'hired_on', 'left_on', 'note',
    ];

    protected $with = ['account'];

    protected $hidden = ['account'];

    /** Mã vừa gán, chưa lưu; false là không đổi. */
    private string|false|null $newCode = false;

    protected static function booted(): void
    {
        static::saved(function (self $employee) {
            if ($employee->newCode !== false || ! $employee->account) {
                $employee->assignCode($employee->code);
            }
        });
    }

    protected function casts(): array
    {
        return ['birthday' => 'date:Y-m-d', 'hired_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d'];
    }

    /** Đã nghỉ việc: qua ngày làm cuối cùng. Trong ngày đó vẫn tính là còn làm. */
    public function hasLeft(): bool
    {
        return $this->left_on !== null && $this->left_on->format('Y-m-d') < today()->format('Y-m-d');
    }

    public function scopeLeft(Builder $query): void
    {
        $query->where('left_on', '<', today()->format('Y-m-d'));
    }

    public function scopeWorking(Builder $query): void
    {
        $query->where(fn ($w) => $w->whereNull('left_on')->orWhere('left_on', '>=', today()->format('Y-m-d')));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(KhoaPhong::class);
    }

    public function workGroup(): BelongsTo
    {
        return $this->belongsTo(NhomLich::class);
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(self::class, 'evaluator_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(LichLamViec::class, 'employee_id');
    }

    /** Dòng tài khoản giữ mã chấm công và ánh xạ. Nhân viên nào cũng có, kể cả khi chưa được cấp đăng nhập. */
    public function account(): HasOne
    {
        return $this->hasOne(User::class, 'employee_id');
    }

    /** Mã chấm công nằm ở tài khoản; gán ở đây thì lưu cùng nhân viên. */
    public function getCodeAttribute(): ?string
    {
        return $this->newCode === false ? $this->account?->code : $this->newCode;
    }

    public function setCodeAttribute(?string $code): void
    {
        $this->newCode = $code;
    }

    /** Đúng mã chấm công, đúng mã nhân viên, hoặc tên có chứa chữ này. */
    public function scopeMatching(Builder $query, string $q): void
    {
        $query->where(fn ($w) => $w->where('staff_code', $q)->orWhereLike('name', "%{$q}%")->orWhereHas('account', fn ($a) => $a->where('code', $q)));
    }

    /** Số lượt phải chấm mỗi ngày: của người, rồi nhóm, rồi khoa/phòng, cuối cùng là 4. */
    public function dailyPunches(): int
    {
        return $this->punches_per_day ?? $this->workGroup?->punches_per_day ?? $this->department?->punches_per_day ?? 4;
    }

    /** Dòng mã chưa biết của ai đang giữ mã này, nếu có. Lỗi khi mã thuộc về nhân viên khác. */
    public function codeHolder(string $code): ?User
    {
        $holder = User::with('employee')->where('code', $code)->where(fn ($w) => $w->whereNull('employee_id')->orWhere('employee_id', '<>', $this->id ?? 0))->first();
        if ($holder?->employee) {
            throw new DomainException("Mã {$code} đang thuộc về {$holder->employee->name}.");
        }

        return $holder;
    }

    /** Gắn mã chấm công. Lượt chấm nối theo mã nên không phải sửa bảng punches. */
    public function assignCode(?string $code): void
    {
        DB::transaction(function () use ($code) {
            $account = $this->account()->firstOrCreate([], User::NO_LOGIN + ['name' => $this->name]);
            if ($account->code !== $code) {
                $holder = $code === null ? null : $this->codeHolder($code);
                $account->detach(User::DEVICE);
                $holder ? $account->absorb($holder, User::DEVICE) : $account->forceFill(['code' => $code])->save();
            }
            $this->newCode = false;
            $this->setRelation('account', $account);
        });
    }

    /** Tên không dấu, bỏ tiền tố "BS.", để so với tên trên máy. */
    public static function plainName(string $name): string
    {
        $plain = Str::squish(preg_replace('/[^A-Z ]+/', ' ', Str::upper(Str::ascii($name))));

        return preg_replace('/^BS /', '', $plain);
    }
}
