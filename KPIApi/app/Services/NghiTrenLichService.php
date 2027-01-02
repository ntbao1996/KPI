<?php

namespace App\Services;

use App\Models\DonTu;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Xếp nghỉ ngay trên lịch tuần: tạo đơn nghỉ đã duyệt, hoặc hủy đơn cũ. */
final readonly class NghiTrenLichService
{
    private const NOTE = 'Xếp trên lịch tuần';

    /** @return list<string> loại nghỉ chọn được trên lịch; nghỉ tuần thì dùng ký hiệu Nghỉ */
    public static function types(): array
    {
        return array_values(array_diff(array_keys(KyHieuService::leaves()), ['off']));
    }

    /** Vì sao người này không xếp nghỉ được, null là được. Giống điều kiện duyệt đơn. */
    public function blocked(User $user): ?string
    {
        return match (true) {
            ! $user->mayDo('requests.approve') => 'Bạn không có quyền duyệt đơn nên không xếp nghỉ ở đây được.',
            $user->employee_id === null => 'Tài khoản của bạn chưa gắn với nhân viên nào nên chưa xếp nghỉ được. Vào trang Tài khoản để gắn.',
            default => null,
        };
    }

    /** Đơn này có đổi được ngay trên lịch không, null là được. */
    public function lockedBy(DonTu $entry): ?string
    {
        return match (true) {
            $entry->status !== 'approved' => 'Ngày này có đơn nghỉ đang chờ duyệt. Xử lý ở trang Đơn từ.',
            $entry->ends_on !== null => 'Ngày này thuộc đơn nghỉ nhiều ngày. Đổi ở trang Đơn từ.',
            $entry->kind !== 'leave' || $entry->leave_type === 'off' => 'Ngày này có đơn nghỉ bù hoặc nghỉ tuần. Đổi ở trang Đơn từ.',
            default => null,
        };
    }

    /**
     * Đổi các buổi nghỉ của một ngày cho đúng $wanted. Người gọi đã mở transaction và khóa dòng nhân viên.
     *
     * @param  array<string, string>  $wanted  buổi => loại nghỉ
     * @param  array<string, array{int, int}>  $slots  buổi có trong lịch cố định
     */
    public function apply(User $user, NhanVien $employee, Carbon $day, array $wanted, array $slots, ?string $reason): void
    {
        $date = $day->format('Y-m-d');
        $entries = DonTu::active()->where('employee_id', $employee->id)->whereIn('kind', ['leave', 'comp'])->overlaps($date, $date)->lockForUpdate()->get();
        $wanted = array_intersect_key($wanted, $slots);
        $now = $entries->mapWithKeys(fn ($r) => [$r->session => $r->leaveCode()])->all();
        ksort($wanted);
        ksort($now);
        if ($wanted === $now) {
            return;
        }
        $error = $this->blocked($user) ?? ($user->employee_id === $employee->id ? 'Bạn không tự xếp nghỉ cho mình được, hãy gửi đơn.' : null)
            ?? $entries->map(fn ($r) => $this->lockedBy($r))->filter()->first();
        if ($error !== null) {
            throw ValidationException::withMessages(['leave' => $error]);
        }

        $note = $reason ?? self::NOTE;
        foreach ($entries as $r) {
            if (($wanted[$r->session] ?? null) !== $r->leave_type) {
                $r->update(['status' => 'cancelled']);
                $r->approvals()->create(['user_id' => $user->id, 'decision' => 'cancel', 'note' => $note]);
            }
        }
        foreach (array_diff_assoc($wanted, $now) as $session => $type) {
            $entry = DonTu::create(['employee_id' => $employee->id, 'kind' => 'leave', 'date' => $date, 'session' => $session, 'leave_type' => $type, 'reason' => $note,
                'is_late' => now() >= $day->copy()->addMinutes($slots[$session][0]), 'status' => 'approved', 'created_by' => $user->id]);
            $entry->approvals()->create(['user_id' => $user->id, 'level' => 2, 'decision' => 'approve', 'note' => self::NOTE]);
        }
    }
}
