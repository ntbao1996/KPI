<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KhoaPhong extends Model
{
    protected $table = 'departments';

    protected $fillable = ['name', 'punches_per_day'];
}
