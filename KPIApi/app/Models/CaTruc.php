<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ca trực đêm, ghi theo ngày vào trực. */
class CaTruc extends Model
{
    protected $table = 'duties';

    protected $fillable = ['employee_id', 'date', 'note'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }
}
