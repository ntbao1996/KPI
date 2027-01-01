<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ký hiệu một ngày của một người trong lịch tuần. Tuần đã chốt thì có thêm bản chụp lịch cố định. */
class LichThucTe extends Model
{
    protected $table = 'actual_schedules';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['custom' => 'array', 'fixed' => 'array'];
    }
}
