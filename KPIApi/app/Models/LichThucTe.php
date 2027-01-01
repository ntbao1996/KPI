<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một buổi của ngày làm khác lịch cố định. Ngày không có dòng nào thì theo lịch cố định. */
class LichThucTe extends Model
{
    protected $table = 'actual_schedules';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_min' => 'integer', 'ends_min' => 'integer'];
    }
}
