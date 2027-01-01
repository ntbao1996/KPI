<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ca trực đêm, ghi theo ngày vào trực. */
class CaTruc extends Model
{
    protected $table = 'duties';

    /** Trực lãnh đạo là trực từ xa: không chấm, không tính giờ, không nghỉ bù, chỉ đếm số ca. */
    public const ROLES = ['leader' => 'BS lãnh đạo', 'specialist' => 'BS chuyên môn', 'nurse' => 'Điều dưỡng', 'guard' => 'Bảo vệ'];

    protected $fillable = ['employee_id', 'date', 'note', 'role'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }
}
