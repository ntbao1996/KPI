<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KhoaPhong extends Model
{
    protected $table = 'departments';

    protected $fillable = ['name', 'punches_per_day'];

    public function employees(): HasMany
    {
        return $this->hasMany(NhanVien::class, 'department_id');
    }

    public function external(): HasMany
    {
        return $this->hasMany(KhoaPhongNgoai::class, 'department_id');
    }
}
