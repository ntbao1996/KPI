<?php

namespace App\TinhCong;

/**
 * Lập các khối giờ phải có mặt trong một ngày. Mỗi khối có một lượt vào và một lượt ra.
 * Mọi mốc là số phút tính từ 00:00 của ngày đầu kỳ, nên ca trực qua đêm không cần xử lý riêng.
 */
final readonly class LapKeHoachNgay
{
    /** @param  array<string, int>  $rules */
    public function __construct(private array $rules) {}

    /**
     * @param  int  $offset  00:00 của ngày này
     * @param  array<string, array{int, int}>  $slots  am, pm => [phút bắt đầu, phút kết thúc] trong ngày
     * @return list<array{kind: string, start: int, end: int, sessions: array<string, array{int, int}>}>
     */
    public function blocks(int $offset, array $slots, int $punchesPerDay, bool $dutyToday, bool $dutyBefore): array
    {
        $dutyStart = $this->rules['duty_start'];
        $dutyEnd = $dutyStart + $this->rules['duty_minutes'] - 1440;

        $sessions = [];
        foreach (['am', 'pm'] as $name) {
            if (! isset($slots[$name])) {
                continue;
            }
            [$start, $end] = $slots[$name];
            $start = $dutyBefore ? max($start, $dutyEnd) : $start;
            $end = $dutyToday ? min($end, $dutyStart) : $end;
            if ($start < $end) {
                $sessions[$name] = [$offset + $start, $offset + $end];
            }
        }

        // Người chấm 2 lượt: cả ngày là một khối. Người chấm 4 lượt: mỗi buổi một khối.
        $groups = $punchesPerDay === 2 ? [$sessions] : array_map(fn ($name) => [$name => $sessions[$name]], array_keys($sessions));
        $blocks = [];
        foreach (array_filter($groups) as $group) {
            $blocks[] = ['kind' => 'work', 'start' => min(array_column($group, 0)), 'end' => max(array_column($group, 1)), 'sessions' => $group];
        }
        if ($dutyToday) {
            $start = $offset + $dutyStart;
            $blocks[] = ['kind' => 'duty', 'start' => $start, 'end' => $start + $this->rules['duty_minutes'], 'sessions' => []];
        }

        return $blocks;
    }
}
