<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Đơn của nhân viên. Chỉ đơn ở trạng thái approved mới được tính công. */
class DonTu extends Model
{
    public const KINDS = ['leave' => 'Nghỉ', 'comp' => 'Nghỉ bù', 'overtime' => 'Làm thêm', 'holiday' => 'Làm ngày lễ', 'punch' => 'Bổ sung giờ', 'exempt' => 'Miễn một buổi'];

    public const LEAVES = ['off' => 'Nghỉ tuần', 'P' => 'Nghỉ phép', 'CD' => 'Nghỉ chế độ', 'KL' => 'Nghỉ không lương'];

    public const SOURCES = ['duty' => 'ca trực', 'sunday' => 'chiều Chủ nhật', 'holiday' => 'ngày lễ'];

    public const SESSIONS = ['am' => 'sáng', 'pm' => 'chiều'];

    public const FAULTS = ['late' => 'đi trễ', 'early' => 'về sớm'];

    /** Đơn còn hiệu lực hoặc đang chờ. */
    public const ACTIVE = ['level1', 'level2', 'approved'];

    public const WAITING = ['level1', 'level2'];

    protected $table = 'requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_late' => 'boolean', 'starts_min' => 'integer', 'ends_min' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(LuotDuyet::class, 'request_id')->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE);
    }

    /** Loại nghỉ theo cách gọi của TinhNgay. */
    public function leaveCode(): string
    {
        return $this->kind === 'comp' ? "comp_{$this->source_type}" : $this->leave_type;
    }

    /** Nội dung đơn trên một dòng. */
    public function summary(): string
    {
        $day = fn (string $date) => implode('/', array_reverse(explode('-', $date)));
        $at = $day($this->date);
        $session = self::SESSIONS[$this->session] ?? '';

        return match ($this->kind) {
            'leave' => self::LEAVES[$this->leave_type].": {$session} {$at}",
            'comp' => "Nghỉ bù: {$session} {$at}, bù cho ".self::SOURCES[$this->source_type].' '.$day($this->source_date),
            'overtime' => 'Làm thêm: '.LichLamViec::clock($this->starts_min).'–'.LichLamViec::clock($this->ends_min)." {$at}",
            'holiday' => "Ghi làm thêm ngày lễ {$at}",
            'punch' => 'Bổ sung giờ chấm: '.LichLamViec::clock($this->starts_min)." {$at}",
            'exempt' => 'Miễn '.self::FAULTS[$this->fault].": {$session} {$at}",
        };
    }
}
