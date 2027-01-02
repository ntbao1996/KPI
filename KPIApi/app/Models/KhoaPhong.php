<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KhoaPhong extends Model
{
    protected $table = 'departments';

    protected $fillable = ['name', 'punches_per_day', 'head_id'];

    /** Trưởng khoa phòng. */
    public function head(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'head_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(NhanVien::class, 'department_id');
    }

    public function external(): HasMany
    {
        return $this->hasMany(KhoaPhongNgoai::class, 'department_id');
    }
}
