<?php

namespace App\Services;

use App\Models\LichThucTe;
use App\Models\NhanVien;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ca trực đổi sau khi đã chốt tuần thì đổi luôn ký hiệu ngày hôm sau của người bớt ca và người thêm ca. */
final readonly class DoiTheoCaTrucService
{
    /** Đầu lý do trong nhật ký sửa, để phân biệt với lần sửa tay. */
    private const REASON = 'Tự đổi theo ca trực ngày ';

    public function __construct(private LichThucTeService $week, private KhoaThangService $lock) {}

    /**
     * @template T
     *
     * @param  string  $from  ngày trực đầu, Y-m-d
     * @param  string  $to  ngày trực cuối, Y-m-d
     * @param  Closure(): T  $change  việc thêm, xóa ca trực trong khoảng này
     * @return array{T, string} kết quả của $change và câu báo thêm, trống nếu lịch tuần không đổi
     */
    public function run(User $user, string $from, string $to, Closure $change): array
    {
        return DB::transaction(function () use ($user, $from, $to, $change) {
            // Ngày ra trực là ngày hôm sau.
            [$first, $last] = [Carbon::parse($from)->addDay(), Carbon::parse($to)->addDay()];
            $range = [$first->format('Y-m-d'), $last->format('Y-m-d')];
            $rows = LichThucTe::whereBetween('date', $range)->whereNotNull('fixed')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                return [$change(), ''];
            }
            $people = NhanVien::whereIn('id', $rows->pluck('employee_id')->unique())->get()->keyBy('id');
            $before = $this->week->days($people->values(), $first, $last);
            $result = $change();
            $after = $this->week->days($people->values(), $first, $last);
            $edits = DB::table('actual_schedule_changes')->whereBetween('date', $range)->orderBy('id')->get(['employee_id', 'date', 'reason'])
                ->keyBy(fn ($c) => "{$c->employee_id} {$c->date}");

            $changed = $kept = [];
            foreach ($rows->sortBy('date') as $row) {
                $old = $before[$row->employee_id][$row->date] ?? null;
                $mark = $after[$row->employee_id][$row->date]['default'] ?? null;
                if ($old === null || $mark === null || $old['default'] === $mark || $row->mark === $mark) {
                    continue;
                }
                $label = Carbon::parse($row->date)->format('d/m').' '.$people[$row->employee_id]->name;
                $edit = $edits["{$row->employee_id} {$row->date}"] ?? null;
                $byHand = $row->mark !== $old['default'] || ($edit !== null && ! str_starts_with($edit->reason, self::REASON));
                if ($byHand || $this->closed($row->date)) {
                    $kept[] = $label;

                    continue;
                }
                $sessions = count($old['fixed']['normal']);
                DB::table('actual_schedule_changes')->insert(['employee_id' => $row->employee_id, 'date' => $row->date, 'before' => $this->week->describe($row->mark, null, $sessions),
                    'after' => $this->week->describe($mark, null, $sessions), 'reason' => self::REASON.Carbon::parse($row->date)->subDay()->format('d/m'), 'user_id' => $user->id, 'created_at' => now()]);
                $row->update(['mark' => $mark]);
                $changed[] = "{$label} thành {$this->week->describe($mark, null, $sessions)}";
            }

            return [$result, ($changed ? ' Lịch tuần đã chốt đổi theo: '.$this->list($changed).'.' : '')
                .($kept ? ' Giữ nguyên ngày đã sửa tay hoặc thuộc tháng đã chốt, cần xem lại ở Lịch làm việc: '.$this->list($kept).'.' : '')];
        });
    }

    private function closed(string $date): bool
    {
        try {
            $this->lock->assertOpen($date);
        } catch (ValidationException) {
            return true;
        }

        return false;
    }

    private function list(array $items): string
    {
        return implode('; ', array_slice($items, 0, 5)).(count($items) > 5 ? '; và '.(count($items) - 5).' chỗ khác' : '');
    }
}
