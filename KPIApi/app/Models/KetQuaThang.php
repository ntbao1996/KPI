<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kết quả của một người tại lúc chốt. Không sửa sau khi lưu. */
class KetQuaThang extends Model
{
    protected $table = 'month_results';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['result' => 'array', 'days' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }
}
