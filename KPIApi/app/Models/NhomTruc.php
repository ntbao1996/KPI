<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một người trong một nhóm trực. Mỗi loại trực có danh sách nhóm và vòng riêng. */
class NhomTruc extends Model
{
    protected $table = 'duty_group_members';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** Chỉ điều dưỡng (mọi bậc) và y sĩ được vào nhóm trực điều dưỡng. Xét chức danh nghề nghiệp, chưa có thì xét chức danh trên web. */
    public static function isNurse(NhanVien $employee): bool
    {
        return preg_match('/điều dưỡng|^\s*y s[iĩỹ]/iu', $employee->job_title ?? $employee->workGroup?->name ?? '') === 1;
    }

    /** @return array<string, list<list<int>>> loại trực => người của từng nhóm, theo thứ tự trong vòng */
    public static function groups(): array
    {
        $saved = self::orderBy('group_no')->orderBy('id')->get()->groupBy('role');

        return array_map(fn ($role) => ($saved[$role] ?? collect())->groupBy('group_no')->map(fn ($list) => $list->pluck('employee_id')->all())->values()->all(),
            array_combine(array_keys(CaTruc::ROLES), array_keys(CaTruc::ROLES)));
    }
}
