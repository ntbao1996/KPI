<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Chức danh: nhóm trong bảng giờ làm việc, khác cách chia khoa/phòng. */
class NhomLich extends Model
{
    protected $table = 'work_groups';

    protected $fillable = ['name', 'punches_per_day'];

    public function employees(): HasMany
    {
        return $this->hasMany(NhanVien::class, 'work_group_id');
    }
}
