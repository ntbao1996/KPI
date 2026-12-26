<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một lần chấm công, giữ nguyên như máy ghi nhận. */
class LuotCham extends Model
{
    protected $table = 'punches';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['punched_at' => 'datetime:Y-m-d H:i:s'];
    }
}
