<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Khoa phòng trong danh mục của hệ thống khác, ghép với khoa/phòng trên web qua department_id. */
class KhoaPhongNgoai extends Model
{
    protected $table = 'external_departments';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'seen_at' => 'datetime'];
    }
}
