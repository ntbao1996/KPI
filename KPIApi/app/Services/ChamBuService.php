<?php

namespace App\Services;

use App\Models\ChamBu;
use App\Models\DonTu;
use App\Models\LuotCham;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Chấm bù: thêm lượt chấm thiếu hoặc chỉnh giờ một lượt. Có hiệu lực ngay, hủy được, tháng đã chốt thì không sửa được. */
final readonly class ChamBuService
{
    public function __construct(private KhoaThangService $lock) {}

    /** @param  string  $time  H:i */
    public function add(User $by, NhanVien $employee, string $date, string $time, string $reason): ChamBu
    {
        $employee->code ?? $this->fail('employee_id', 'Người này chưa có mã chấm công. Tạo hoặc ghép mã trước.');
        if (($employee->hired_on && $employee->hired_on->format('Y-m-d') > $date) || ($employee->left_on && $employee->left_on->format('Y-m-d') < $date)) {
            $this->fail('date', 'Ngày này người đó chưa vào làm hoặc đã nghỉ việc.');
        }

        return $this->save($by, $employee, $date, $time, $reason);
    }

    public function edit(User $by, LuotCham $punch, string $time, string $reason): ChamBu
    {
        $employee = User::with('employee')->where('code', $punch->code)->first()?->employee
            ?? $this->fail('punch_id', "Mã {$punch->code} chưa ghép với nhân viên nào. Ghép mã trước rồi chỉnh giờ.");

        return $this->save($by, $employee, $punch->punched_at->format('Y-m-d'), $time, $reason, $punch);
    }

    public function cancel(User $by, ChamBu $fix): void
    {
        $this->assertNotSelf($by, $fix->employee);
        DB::transaction(function () use ($by, $fix) {
            $this->lock->assertOpen($fix->punched_at->format('Y-m-d'));
            ChamBu::active()->whereKey($fix->id)->update(['cancelled_by' => $by->id, 'cancelled_at' => now()])
                || $this->fail('correction', 'Lần chấm bù này đã được hủy trước đó.');
        });
        Log::channel('thao_tac')->info('Hủy chấm bù', ['user' => $by->username, 'correction' => $fix->id, 'employee' => $fix->employee_id]);
    }

    private function save(User $by, NhanVien $employee, string $date, string $time, string $reason, ?LuotCham $punch = null): ChamBu
    {
        $this->assertNotSelf($by, $employee);
        $at = Carbon::createFromFormat('!Y-m-d H:i', "{$date} {$time}");
        $at <= now() || $this->fail('time', 'Không chấm bù cho giờ chưa tới.');
        $fix = DB::transaction(function () use ($by, $employee, $date, $reason, $punch, $at) {
            NhanVien::whereKey($employee->id)->lockForUpdate()->first(); // hai người cùng chấm bù cho một người thì lần lượt
            $this->lock->assertOpen($date);
            if ($punch && ChamBu::active()->where('punch_id', $punch->id)->exists()) {
                $this->fail('punch_id', 'Lượt này đã chỉnh giờ. Hủy lần chỉnh trước rồi chỉnh lại.');
            }
            $this->assertNew($employee, $at, $punch);

            return ChamBu::create(['employee_id' => $employee->id, 'punch_id' => $punch?->id, 'original_at' => $punch?->punched_at, 'punched_at' => $at, 'reason' => $reason, 'created_by' => $by->id]);
        });
        Log::channel('thao_tac')->info($punch ? 'Chỉnh giờ chấm' : 'Chấm bù', ['user' => $by->username, 'correction' => $fix->id, 'employee' => $employee->id,
            'from' => $punch?->punched_at->format('Y-m-d H:i:s'), 'to' => $at->format('Y-m-d H:i')]);

        return $fix;
    }

    /** Phút này chưa có lượt chấm, lần chấm bù hay đơn bổ sung giờ nào của người đó. */
    private function assertNew(NhanVien $employee, Carbon $at, ?LuotCham $punch): void
    {
        $minute = [$at, $at->copy()->addSeconds(59)];
        $taken = LuotCham::where('code', $employee->code)->whereBetween('punched_at', $minute)->whereKeyNot($punch->id ?? 0)
            ->whereNotIn('id', ChamBu::active()->whereNotNull('punch_id')->where('employee_id', $employee->id)->select('punch_id'))->exists()
            || ChamBu::active()->where('employee_id', $employee->id)->whereBetween('punched_at', $minute)->exists();
        $taken && $this->fail('time', "{$employee->name} đã có lượt chấm lúc {$at->format('H:i d/m/Y')}.");
        $punch && $punch->punched_at->format('H:i') === $at->format('H:i') && $this->fail('time', 'Giờ mới giống giờ máy đã ghi.');
        DonTu::active()->where(['employee_id' => $employee->id, 'kind' => 'punch', 'date' => $at->format('Y-m-d'), 'starts_min' => $at->hour * 60 + $at->minute])->exists()
            && $this->fail('time', 'Đã có đơn bổ sung giờ này. Duyệt đơn đó thay vì chấm bù.');
    }

    private function assertNotSelf(User $by, NhanVien $employee): void
    {
        $by->employee_id === $employee->id && $this->fail('employee_id', 'Không tự chấm bù cho mình được. Nhờ người khác có quyền Chấm bù.');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
