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
     * Giờ từng buổi sau khi cắt phần trùng ca trực hôm nay hoặc ca trực vừa ra.
     *
     * @param  int  $offset  00:00 của ngày này
     * @param  array<string, array{int, int}>  $slots  am, pm => [phút bắt đầu, phút kết thúc] trong ngày
     * @return array<string, array{int, int}>
     */
    public function sessions(int $offset, array $slots, bool $dutyToday, bool $dutyBefore): array
    {
        $sessions = [];
        foreach (['am', 'pm'] as $name) {
            if (! isset($slots[$name])) {
                continue;
            }
            [$start, $end] = $slots[$name];
            $start = $dutyBefore ? max($start, $this->dutyEnd()) : $start;
            $end = $dutyToday ? min($end, $this->rules['duty_start']) : $end;
            if ($start < $end) {
                $sessions[$name] = [$offset + $start, $offset + $end];
            }
        }

        return $sessions;
    }

    /**
     * in_from..in_to và out_from..out_to là khoảng chờ lượt vào, lượt ra; chỉ khác start, end khi có giờ làm thêm nối liền.
     *
     * @param  array<string, array{int, int}>  $sessions  các buổi phải làm, đã bỏ buổi nghỉ
     * @param  list<array{int, int}>  $extra  giờ làm thêm khai, đã bỏ phần trùng lịch và trùng ca trực
     * @return list<array{kind: string, start: int, end: int, in_from: int, in_to: int, out_from: int, out_to: int, sessions: array}>
     */
    public function blocks(int $offset, array $sessions, int $punchesPerDay, bool $dutyToday, array $extra = []): array
    {
        // Người chấm 2 lượt: cả ngày là một khối. Người chấm 4 lượt: mỗi buổi một khối.
        $groups = $punchesPerDay === 2 ? [$sessions] : array_map(fn ($name) => [$name => $sessions[$name]], array_keys($sessions));
        $blocks = [];
        foreach (array_filter($groups) as $group) {
            $blocks[] = $this->block('work', min(array_column($group, 0)), max(array_column($group, 1)), $group);
        }
        if ($dutyToday) {
            $start = $offset + $this->rules['duty_start'];
            $blocks[] = $this->block('duty', $start, $start + $this->rules['duty_minutes']);
        }
        foreach ($extra as [$start, $end]) {
            array_push($blocks, ...$this->attach($blocks, $start, $end));
        }
        usort($blocks, fn ($a, $b) => $a['start'] <=> $b['start']);

        return $blocks;
    }

    /** Các khoảng đã thuộc ca trực trong ngày này. */
    public function dutyRanges(int $offset, bool $dutyToday, bool $dutyBefore): array
    {
        $start = $this->rules['duty_start'];

        return [
            ...($dutyBefore ? [[$offset, $offset + $this->dutyEnd()]] : []),
            ...($dutyToday ? [[$offset + $start, $offset + $start + $this->rules['duty_minutes']]] : []),
        ];
    }

    /** Làm thêm nối liền một khối thì dời mốc của khối đó; đứng riêng thì thành khối mới. */
    private function attach(array &$blocks, int $start, int $end): array
    {
        $before = $after = null;
        foreach ($blocks as $i => $b) {
            if ($b['kind'] !== 'overtime') {
                $before = $b['end'] === $start ? $i : $before;
                $after = $b['start'] === $end ? $i : $after;
                // Nằm giữa hai buổi của người chấm 2 lượt: đã trong khối.
                if ($b['start'] < $start && $end < $b['end']) {
                    return [];
                }
            }
        }
        if ($before !== null && $after !== null) {
            return []; // làm xuyên giờ nghỉ: hai mốc giữa giờ giữ nguyên, phần có mặt tính theo lượt chấm
        }
        if ($before !== null) {
            $blocks[$before]['out_to'] = $end;
        } elseif ($after !== null) {
            $blocks[$after]['in_from'] = $start;
        } else {
            return [$this->block('overtime', $start, $end)];
        }

        return [];
    }

    private function block(string $kind, int $start, int $end, array $sessions = []): array
    {
        return compact('kind', 'start', 'end', 'sessions') + ['in_from' => $start, 'in_to' => $start, 'out_from' => $end, 'out_to' => $end];
    }

    private function dutyEnd(): int
    {
        return $this->rules['duty_start'] + $this->rules['duty_minutes'] - 1440;
    }
}
