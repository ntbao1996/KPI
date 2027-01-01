<?php

namespace App\Services;

use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Support\Collection;

/** Tài khoản được xem bảng công của những ai. */
final readonly class PhamViXem
{
    /** Có quyền xem bảng công của mọi người thì xem tất cả; người khác xem mình và những người mình chấm ABC. */
    public function allows(User $user, NhanVien $employee): bool
    {
        return $user->mayDo('timesheets.view')
            || ($user->employee_id !== null && in_array($user->employee_id, [$employee->id, $employee->evaluator_id], true));
    }

    /**
     * @param  Collection<int, NhanVien>  $employees
     * @return Collection<int, NhanVien>
     */
    public function filter(User $user, Collection $employees): Collection
    {
        return $employees->filter(fn ($e) => $this->allows($user, $e));
    }
}
