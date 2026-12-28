<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nhân viên trên web ứng với ai trong hệ thống khác. */
class AnhXaNhanVien extends Model
{
    protected $table = 'employee_links';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(NguoiNgoai::class, 'external_person_id');
    }

    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }
}
