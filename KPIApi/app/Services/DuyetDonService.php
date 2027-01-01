<?php

namespace App\Services;

use App\Models\DonTu;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ai được làm gì với một đơn, và chuyển trạng thái đơn. */
final readonly class DuyetDonService
{
    public function __construct(private KhoaThangService $lock) {}

    /** Cấp đang chờ. Đơn chờ cấp 1 mà nhân viên không còn người chấm ABC, hoặc người đó đã nghỉ việc, thì chuyển cho Nhân sự. */
    public function level(DonTu $entry): int
    {
        return $entry->status === 'level1' && $this->evaluatorId($entry) !== null ? 1 : 2;
    }

    public function firstStatus(DonTu $entry): string
    {
        return $this->evaluatorId($entry) !== null ? 'level1' : 'level2';
    }

    /** @return list<string> approve, reject, withdraw, cancel */
    public function actions(User $user, DonTu $entry): array
    {
        $own = $user->employee_id === $entry->employee_id;
        // Tài khoản chưa gắn nhân viên thì không biết có đang duyệt đơn của chính mình không.
        $other = $user->employee_id !== null && ! $own;
        $actions = [];
        if (in_array($entry->status, DonTu::WAITING, true)) {
            $mayDecide = $other && ($this->level($entry) === 1
                ? $user->employee_id === $entry->employee->evaluator_id
                : $user->mayDo('requests.approve') && ! $entry->approvals->contains(fn ($a) => $a->user_id === $user->id && $a->decision === 'approve'));
            $actions = [...($mayDecide ? ['approve', 'reject'] : []), ...($own || $user->id === $entry->created_by ? ['withdraw'] : [])];
        } elseif ($entry->status === 'approved' && $other && $user->mayDo('requests.approve')) {
            $actions = ['cancel'];
        }

        return $actions;
    }

    public function decide(User $user, int $id, string $decision, ?string $note): DonTu
    {
        return DB::transaction(function () use ($user, $id, $decision, $note) {
            // Khóa dòng để hai người bấm cùng lúc không duyệt chồng nhau.
            $entry = DonTu::with(['employee', 'approvals'])->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($decision, $this->actions($user, $entry), true), 403, 'Đơn đã đổi trạng thái hoặc bạn không có quyền làm việc này. Tải lại trang để xem.');
            $this->lock->assertOpen($entry->date, $entry->ends_on);
            if (in_array($decision, ['reject', 'cancel'], true) && ! $note) {
                throw ValidationException::withMessages(['note' => 'Phải ghi lý do khi từ chối hoặc hủy đơn.']);
            }
            $deciding = in_array($decision, ['approve', 'reject'], true);
            $level = $this->level($entry);
            $entry->approvals()->create(['user_id' => $user->id, 'level' => $deciding ? $level : null, 'decision' => $decision, 'note' => $note]);
            $entry->update(['status' => match ($decision) {
                'approve' => $level === 1 && ! $this->oneLevel($entry) ? 'level2' : 'approved',
                'reject' => 'rejected', 'withdraw' => 'withdrawn', 'cancel' => 'cancelled',
            }]);

            return $entry;
        });
    }

    /** Nghỉ tuần chỉ qua một cấp. */
    private function oneLevel(DonTu $entry): bool
    {
        return $entry->kind === 'leave' && $entry->leave_type === 'off';
    }

    private function evaluatorId(DonTu $entry): ?int
    {
        $id = $entry->employee->evaluator_id;

        return $id === $entry->employee_id || $entry->employee->evaluator?->hasLeft() ? null : $id;
    }
}
