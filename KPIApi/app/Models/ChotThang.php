<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Một lần chốt công tháng. Đang có hiệu lực khi chưa bị mở lại. */
class ChotThang extends Model
{
    protected $table = 'month_closings';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'closed_at' => 'datetime', 'reopened_at' => 'datetime'];
    }

    public function results(): HasMany
    {
        return $this->hasMany(KetQuaThang::class, 'month_closing_id')->orderBy('id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    /** Lần chốt đang có hiệu lực của tháng Y-m. */
    public static function active(string $month): ?self
    {
        return self::where('month', $month)->whereNull('reopened_at')->first();
    }
}
