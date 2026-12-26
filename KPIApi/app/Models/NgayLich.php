<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ngày lễ và ngày mổ. Ngày không có dòng là ngày thường, chưa đánh dấu mổ. */
class NgayLich extends Model
{
    protected $table = 'calendar_days';

    protected $fillable = ['date', 'is_holiday', 'has_surgery', 'note'];

    protected function casts(): array
    {
        return ['is_holiday' => 'boolean', 'has_surgery' => 'boolean'];
    }
}
