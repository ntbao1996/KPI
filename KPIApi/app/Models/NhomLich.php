<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Nhóm trong bảng giờ làm việc, khác cách chia khoa/phòng. */
class NhomLich extends Model
{
    protected $table = 'work_groups';

    protected $fillable = ['name', 'punches_per_day'];
}
