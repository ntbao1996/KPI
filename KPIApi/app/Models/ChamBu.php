<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lượt chấm thêm cho người chấm thiếu, hoặc giờ đúng của một lượt chấm. Lượt gốc trong punches không bao giờ bị sửa. */
class ChamBu extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'punch_corrections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['punched_at' => 'datetime:Y-m-d H:i:s', 'original_at' => 'datetime:Y-m-d H:i:s', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('punch_corrections.cancelled_at');
    }
}
