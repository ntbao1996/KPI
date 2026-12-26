<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DotLich extends Model
{
    protected $table = 'schedule_periods';

    protected $fillable = ['name', 'starts_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d'];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(LichLamViec::class, 'schedule_period_id');
    }
}
