<?php

namespace App\Services;

use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Support\Collection;

/** Tài khoản được xem bảng công của những ai. */
final readonly class PhamViXem
{
    /** Có quyền xem bảng công của mọi người thì xem tất cả; người khác xem mình, người mình chấm ABC và người trong khoa phòng mình làm trưởng. */
    public function allows(User $user, NhanVien $employee): bool
    {
        return $user->mayDo('timesheets.view')
            || ($user->employee_id !== null && in_array($user->employee_id, [$employee->id, $employee->evaluator_id], true))
            || $this->leads($user, $employee);
    }

    /** Là trưởng khoa phòng của nhân viên này. */
    public function leads(User $user, NhanVien $employee): bool
    {
        return $user->employee_id !== null && $employee->department?->head_id === $user->employee_id;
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
