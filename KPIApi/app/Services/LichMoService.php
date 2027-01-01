<?php

namespace App\Services;

use App\Models\NgayLich;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lịch mổ trong tuần: các thứ có mổ. Tạo lịch tháng thì các ngày này tự ghi có mổ, ngày khác ghi không mổ. */
final class LichMoService
{
    private const SETTING = 'surgery_weekdays';

    /** Dùng khi chưa lưu lần nào: thứ Hai, Tư, Năm, Bảy. */
    private const DEFAULT = [1, 3, 4, 6];

    /** @return list<int> thứ có mổ, 1 là thứ Hai, 7 là Chủ nhật */
    public function weekdays(): array
    {
        $saved = DB::table('settings')->where('name', self::SETTING)->value('value');

        return $saved === null ? self::DEFAULT : json_decode($saved, true);
    }

    /** @param list<int> $weekdays */
    public function save(array $weekdays): void
    {
        sort($weekdays);
        DB::table('settings')->updateOrInsert(['name' => self::SETTING], ['value' => json_encode($weekdays), 'updated_at' => now()]);
    }

    /**
     * Ghi có mổ hoặc không mổ cho ngày chưa đánh dấu trong tháng; ngày đã chọn thì giữ.
     *
     * @return array{surgery: int, none: int} số ngày vừa ghi có mổ, không mổ
     */
    public function mark(Carbon $first): array
    {
        $weekdays = $this->weekdays();
        $marks = NgayLich::whereBetween('date', [$first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')])->lockForUpdate()->get()->keyBy('date');
        $count = ['surgery' => 0, 'none' => 0];
        for ($day = $first->copy(); $day->month === $first->month; $day->addDay()) {
            $mark = $marks[$day->format('Y-m-d')] ?? new NgayLich(['date' => $day->format('Y-m-d'), 'is_holiday' => false]);
            if ($mark->has_surgery === null) {
                $has = in_array($day->dayOfWeekIso, $weekdays, true);
                $mark->fill(['has_surgery' => $has])->save();
                $count[$has ? 'surgery' : 'none']++;
            }
        }

        return $count;
    }
}
