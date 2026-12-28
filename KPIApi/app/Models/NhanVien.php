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

class NhanVien extends Model
{
    protected $table = 'employees';

    protected $fillable = [
        'code', 'name', 'hr_id', 'nickname', 'position', 'department_id', 'work_group_id', 'evaluator_id',
        'punches_per_day', 'hired_on', 'left_on', 'note',
    ];

    protected function casts(): array
    {
        return ['hired_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d'];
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

    /** Người tương ứng trong hệ thống khác. */
    public function link(): HasOne
    {
        return $this->hasOne(AnhXaNhanVien::class, 'employee_id');
    }

    /** Người đã biết là ai: có trong file nhân sự, hoặc đã ghép với hệ thống khác. */
    public function scopeIdentified(Builder $query): void
    {
        $query->where(fn ($w) => $w->whereNotNull('hr_id')->orWhereHas('link'));
    }

    /** Dòng tự sinh khi tải máy, chưa biết là ai trong danh sách nhân sự. */
    public function scopeUnidentified(Builder $query): void
    {
        $query->whereNull('hr_id')->whereNull('department_id')->whereNull('work_group_id')->whereDoesntHave('schedules')->whereDoesntHave('link');
    }

    /** Số lượt phải chấm mỗi ngày: của người, rồi nhóm, rồi khoa/phòng, cuối cùng là 4. */
    public function dailyPunches(): int
    {
        return $this->punches_per_day ?? $this->workGroup?->punches_per_day ?? $this->department?->punches_per_day ?? 4;
    }

    /** Dòng tự sinh đang giữ mã này, nếu có. Lỗi khi mã thuộc về một nhân viên đã xác định. */
    public function codeHolder(string $code): ?self
    {
        $holder = self::where('code', $code)->whereKeyNot($this->id ?? 0)->first();
        if ($holder && ! self::unidentified()->whereKey($holder->id)->exists()) {
            throw new DomainException("Mã {$code} đang thuộc về {$holder->name}.");
        }

        return $holder;
    }

    /** Gắn mã chấm công. Lượt chấm nối theo mã nên không phải sửa bảng punches. */
    public function assignCode(?string $code): void
    {
        DB::transaction(function () use ($code) {
            if ($code !== null) {
                $this->codeHolder($code)?->delete();
            }
            $this->forceFill(['code' => $code])->save();
        });
    }

    /** Tên không dấu, bỏ tiền tố "BS.", để so với tên trên máy. */
    public static function plainName(string $name): string
    {
        $plain = Str::squish(preg_replace('/[^A-Z ]+/', ' ', Str::upper(Str::ascii($name))));

        return preg_replace('/^BS /', '', $plain);
    }
}
