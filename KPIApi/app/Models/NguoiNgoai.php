<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Một người trong hệ thống khác. */
class NguoiNgoai extends Model
{
    protected $table = 'external_people';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_locked' => 'boolean', 'ignored' => 'boolean', 'source_updated_at' => 'datetime', 'seen_at' => 'datetime'];
    }

    public function link(): HasOne
    {
        return $this->hasOne(AnhXaNhanVien::class, 'external_person_id');
    }

    /** Tên đã bỏ phần trong ngoặc, ví dụ "(Leo)". */
    public function cleanName(): string
    {
        return Str::squish(preg_replace('/\([^)]*\)/u', ' ', $this->name)) ?: $this->name;
    }
}
