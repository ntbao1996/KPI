<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phản hồi của nhân viên và kết quả xử lý cho một lần đi trễ hoặc về sớm. */
class PhanHoi extends Model
{
    public const KINDS = ['late' => 'đi trễ', 'early' => 'về sớm'];

    protected $table = 'fault_feedbacks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'seen_at' => 'datetime', 'history' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Đã phản hồi mà chưa ai xử lý. */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNotNull('reason')->whereNull('decision');
    }

    /** Khóa của một lần trễ hoặc sớm, dùng chung với PhanHoiService::faults(). */
    public function key(): string
    {
        return "{$this->employee_id}-{$this->date}-{$this->session}-{$this->kind}";
    }
}
