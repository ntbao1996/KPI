<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một lần duyệt, từ chối, rút hoặc hủy đơn. Chỉ thêm, không sửa. */
class LuotDuyet extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = ['approve' => 'duyệt', 'reject' => 'từ chối', 'withdraw' => 'rút đơn', 'cancel' => 'hủy'];

    protected $table = 'approvals';

    protected $fillable = ['request_id', 'user_id', 'level', 'decision', 'note'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
