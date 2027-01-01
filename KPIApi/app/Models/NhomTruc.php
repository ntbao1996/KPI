<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một người trong một nhóm trực điều dưỡng. */
class NhomTruc extends Model
{
    protected $table = 'duty_group_members';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return list<list<int>> người của từng nhóm, theo thứ tự trong vòng */
    public static function groups(): array
    {
        return self::orderBy('group_no')->orderBy('id')->get()->groupBy('group_no')->map(fn ($list) => $list->pluck('employee_id')->all())->values()->all();
    }
}
