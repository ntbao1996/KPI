<?php

namespace App\Services;

use App\Models\DonTu;
use App\Models\NgayLich;
use App\Models\NhanVien;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Các buổi nghỉ bù một người có trong tháng. Mỗi nguồn chỉ dùng được trong đúng tháng của nó. */
final readonly class NghiBuService
{
    public function __construct(private BangCongService $daily) {}

    /**
     * Ca trực thuộc tháng của ngày ra trực; ra trực Chủ nhật thì không có nghỉ bù.
     *
     * @return list<array{type: string, date: string, earned: int, used: int}>
     */
    public function sources(NhanVien $employee, Carbon $first): array
    {
        if ($employee->code === null) {
            return [];
        }
        $last = $first->copy()->endOfMonth()->startOfDay();
        $before = $first->copy()->subDay();
        $days = $this->daily->days(Collection::make([$employee]), $before, $last)[$employee->id];
        $range = [$before->format('Y-m-d'), $last->format('Y-m-d')];
        $holidays = NgayLich::whereBetween('date', $range)->where('is_holiday', true)->pluck('date')->all();
        $used = DonTu::active()->where('employee_id', $employee->id)->where('kind', 'comp')->whereBetween('source_date', $range)
            ->get()->countBy(fn ($r) => "{$r->source_type} {$r->source_date}");

        // Nghỉ đã xếp trong lịch tuần cũng là đã dùng: chiều hôm ra trực, và các buổi ghi LỄ.
        $weekly = LichThucTeService::finalized(collect([$employee->id]), ...$range)[$employee->id] ?? [];
        $holidayUsed = LichThucTeService::holidayUsed(collect([$employee->id]), $first->format('Y-m-d'), $range[1])[$employee->id] ?? 0;

        $sources = [];
        foreach ($days as $date => $row) {
            $day = Carbon::parse($date);
            $exit = $day->copy()->addDay();
            $inMonth = $day->isSameMonth($first);
            $holiday = in_array($date, $holidays, true);
            $types = [
                ...($exit->isSameMonth($first) && ! $exit->isSunday() ? ['duty'] : []),
                // Chủ nhật trùng ngày lễ thì tính là ngày lễ, không bù hai lần.
                ...($inMonth && $holiday ? ['holiday'] : []),
                ...($inMonth && $day->isSunday() && ! $holiday ? ['sunday'] : []),
            ];
            foreach ($types as $type) {
                $earned = BangCongService::earned($row, $type);
                if ($earned > 0) {
                    $taken = 0;
                    if ($type === 'duty' && $rest = $weekly[$exit->format('Y-m-d')] ?? null) {
                        $taken = in_array($rest->mark, ['am', 'off'], true) ? 1 : 0;
                    } elseif ($type === 'holiday') {
                        $taken = min($holidayUsed, $earned);
                        $holidayUsed -= $taken;
                    }
                    $sources[] = ['type' => $type, 'date' => $date, 'earned' => $earned, 'used' => min($earned, ($used["{$type} {$date}"] ?? 0) + $taken)];
                }
            }
        }

        return $sources;
    }
}
