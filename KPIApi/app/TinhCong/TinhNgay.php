<?php

namespace App\TinhCong;

use DateTimeImmutable;

/**
 * Tính công từng ngày của một người trong một khoảng ngày liên tục.
 * Không đọc database: nhận lịch, lượt chấm, ca trực; trả về mảng kết quả.
 */
final readonly class TinhNgay
{
    /** Nghỉ được cộng giờ như có làm, khi ngày không ghi credited. Các loại khác (KL, off, comp_duty, comp_holiday) không cộng. */
    private const CREDITED = ['P', 'CD', 'comp_sunday'];

    private LapKeHoachNgay $planner;

    private GhepLuotCham $matcher;

    /** @param  array<string, int>  $rules  config('cham_cong.rules') */
    public function __construct(private array $rules)
    {
        $this->planner = new LapKeHoachNgay($rules);
        $this->matcher = new GhepLuotCham($rules);
    }

    /**
     * Mỗi ngày của $days gồm:
     *  - normal, no_surgery: lịch của thứ đó, dạng [am => [phút, phút], pm => ...]
     *  - holiday (bool), surgery (bool, null = chưa đánh dấu), duty (bool)
     *  - exempt: danh sách buổi được miễn đi trễ; exempt_early: buổi được miễn về sớm, có thể bỏ trống
     *  - late_rules, early_rules: các mức đi trễ, về sớm của ngày đó (MocTreService::on); bỏ trống thì theo rules
     *  - leaves: [am => loại nghỉ, ...]: P, CD, KL, off (nghỉ tuần), comp_duty, comp_sunday, comp_holiday; có thể bỏ trống
     *  - credited: các loại nghỉ được cộng giờ trong ngày đó (KyHieuService::paidOn); bỏ trống thì theo CREDITED
     *  - overtimes: [[phút, phút], ...] giờ làm thêm khai trong ngày; có thể bỏ trống
     *
     * @param  array<string, array>  $days  khóa Y-m-d, liên tục; nên dư một ngày ở hai đầu để đủ ca trực qua đêm
     * @param  list<string>  $punches  Y-m-d H:i:s
     * @param  string  $now  khối chưa kết thúc ở thời điểm này thì chưa kết luận
     * @return array<string, array>
     */
    public function run(array $days, array $punches, int $punchesPerDay, string $now): array
    {
        if (! $days) {
            return [];
        }
        $first = new DateTimeImmutable(array_key_first($days));
        $minute = fn (string $time) => $this->minute($first, $time);

        $plan = $blocks = [];
        $dutyBefore = false;
        foreach ($days as $date => $day) {
            [$slots, $certain, $notes] = $this->slots($date, $day);
            $offset = $minute("{$date} 00:00:00");
            $sessions = $this->planner->sessions($offset, $slots, $day['duty'], $dutyBefore);
            $leaves = array_intersect_key($sessions, $day['leaves'] ?? []);
            $work = array_diff_key($sessions, $leaves);
            $declared = array_map(fn ($o) => [$offset + $o[0], $offset + $o[1]], $day['overtimes'] ?? []);
            $extra = GhepLamThem::free($declared, [...array_values($sessions), ...$this->planner->dutyRanges($offset, $day['duty'], $dutyBefore)]);
            foreach ($this->planner->blocks($offset, $work, $punchesPerDay, $day['duty'], $extra) as $block) {
                $blocks[] = $block + ['date' => $date];
            }
            $plan[$date] = compact('offset', 'certain', 'notes', 'leaves', 'declared', 'extra');
            $dutyBefore = $day['duty'];
        }

        $punches = array_map($minute, $punches);
        $matched = $this->matcher->match($blocks, $punches);
        $blocks = array_map(fn ($b) => $b + ['status' => $this->status($b, $days[$b['date']]['holiday'], $minute($now))], $matched['blocks']);

        $result = [];
        foreach ($days as $date => $day) {
            ['offset' => $offset, 'certain' => $certain, 'notes' => $notes, 'extra' => $extra] = $plan[$date];
            $today = fn (array $list) => array_values(array_filter($list, fn ($p) => $p >= $offset && $p < $offset + 1440));
            $row = ['sessions' => [], 'duty' => null, 'overtime' => null, 'work_minutes' => 0, 'punches' => $this->clocks(array_unique($today($punches)), $offset),
                'review' => $this->clocks($today($matched['review']), $offset), 'notes' => $notes];
            foreach ($blocks as $block) {
                if ($block['date'] !== $date) {
                    continue;
                }
                if ($block['kind'] === 'duty') {
                    $row['duty'] = $this->duty($block, $offset, XepLoaiTruc::classify(new DateTimeImmutable($date), $day['holiday'], (bool) $day['surgery']));
                } elseif ($block['kind'] === 'work') {
                    $row['sessions'] += $this->sessions($block, $offset, $certain, $day['exempt'], $day['exempt_early'] ?? [], $day['late_rules'] ?? null, $day['early_rules'] ?? null);
                }
            }
            foreach ($plan[$date]['leaves'] as $name => [$start, $end]) {
                $row['sessions'][$name] = $this->leave($day['leaves'][$name], $start, $end, $offset, $day['holiday'], $day['credited'] ?? self::CREDITED);
            }
            ksort($row['sessions']);
            if ($plan[$date]['declared']) {
                $row['overtime'] = [
                    'declared' => $this->ranges($plan[$date]['declared'], $offset),
                    'minutes' => GhepLamThem::minutes($extra, $this->presence($blocks)),
                ];
            }
            $row['work_minutes'] = array_sum(array_column($row['sessions'], 'minutes'));
            $result[$date] = $row;
        }
        foreach ($this->longStretches($blocks) as $date) {
            $result[$date]['notes'][] = 'continuous';
        }

        return $result;
    }

    /**
     * Chọn lịch của ngày. Thứ Sáu chưa đánh dấu, hoặc không mổ mà chưa có lịch riêng, thì tạm lấy lịch thường
     * để biết giờ công nhưng không kết luận trễ, sớm.
     *
     * @return array{array, bool, list<string>} lịch, có chắc chắn không, nhắc nhở
     */
    private function slots(string $date, array $day): array
    {
        $isFriday = (new DateTimeImmutable($date))->format('N') === '5';
        if (! $isFriday || $day['surgery'] === true || (! $day['normal'] && ! $day['no_surgery'])) {
            return [$day['normal'], true, []];
        }
        if ($day['surgery'] === null) {
            return [$day['normal'], false, ['friday_unmarked']];
        }

        return $day['no_surgery'] ? [$day['no_surgery'], true, []] : [$day['normal'], false, ['no_friday_schedule']];
    }

    /** Các khoảng có mặt: từ lượt vào đến lượt ra của khối đủ lượt. */
    private function presence(array $blocks): array
    {
        return array_values(array_map(fn ($b) => [$b['in'], $b['out']], array_filter($blocks, fn ($b) => $b['status'] === 'ok')));
    }

    /** @return list<string> dạng 17:00–19:00 */
    private function ranges(array $ranges, int $offset): array
    {
        return array_map(fn ($r) => $this->clock($r[0] - $offset).'–'.$this->clock($r[1] - $offset), $ranges);
    }

    /** Ngày lễ đã trừ khỏi mức chuẩn nên nghỉ vào ngày đó không cộng giờ. */
    private function leave(string $type, int $start, int $end, int $offset, bool $holiday, array $credited): array
    {
        return [
            'from' => $this->clock($start - $offset), 'to' => $this->clock($end - $offset), 'in' => null, 'out' => null,
            'status' => 'leave', 'leave' => $type, 'minutes' => ! $holiday && in_array($type, $credited, true) ? $end - $start : 0,
            'late' => 0, 'late_level' => null, 'early' => 0, 'early_level' => null,
        ];
    }

    private function status(array $block, bool $holiday, int $now): string
    {
        return match (true) {
            $block['in'] !== null && $block['out'] !== null => 'ok',
            $now < $block['out_to'] + $this->rules['match_window'] => 'pending',
            $block['in'] !== null || $block['out'] !== null => 'missing',
            $holiday && $block['kind'] === 'work' => 'holiday',
            default => 'absent',
        };
    }

    private function sessions(array $block, int $offset, bool $certain, array $exempt, array $exemptEarly, ?array $lateRules = null, ?array $earlyRules = null): array
    {
        $names = array_keys($block['sessions']);
        // Khối thiếu lượt thì lượt còn lại có thể là vào hoặc ra, nên chờ bổ sung rồi mới kết luận trễ, sớm.
        $certain = $certain && $block['status'] === 'ok';
        $result = [];
        foreach ($block['sessions'] as $name => [$start, $end]) {
            $in = $name === $names[0] ? $block['in'] : null;
            $out = $name === end($names) ? $block['out'] : null;
            // Lượt chuyển buổi, giao ca chỉ xác nhận có mặt.
            $late = $in === null || $block['in_shared'] ? 0 : max(0, $in - $start);
            $early = $out === null || $block['out_shared'] ? 0 : max(0, $end - $out);
            $result[$name] = [
                'from' => $this->clock($start - $offset), 'to' => $this->clock($end - $offset),
                'in' => $in === null ? null : $this->clock($in - $offset), 'out' => $out === null ? null : $this->clock($out - $offset),
                'status' => $block['status'],
                'minutes' => $block['status'] === 'ok' ? $end - $start : 0,
                'late' => $late, ...$this->graded('late', $late, $this->level($late, $certain, in_array($name, $exempt, true)), $lateRules),
                'early' => $early, ...$this->graded('early', $early, $this->level($early, $certain, in_array($name, $exemptEarly, true)), $earlyRules),
            ];
        }

        return $result;
    }

    private function duty(array $block, int $offset, string $type): array
    {
        return [
            'type' => $type, 'status' => $block['status'],
            'in' => $block['in'] === null ? null : $this->clock($block['in'] - $offset),
            'out' => $block['out'] === null ? null : $this->clock($block['out'] - $offset),
            'minutes' => $block['status'] === 'ok' ? $block['end'] - $block['start'] : 0,
            'late' => $block['in'] === null || $block['in_shared'] ? 0 : max(0, $block['in'] - $block['start']),
            'early' => $block['out'] === null || $block['out_shared'] ? 0 : max(0, $block['end'] - $block['out']),
        ];
    }

    /**
     * Xếp lần trễ hoặc sớm vào mức cài trên web, trừ khi không có, được miễn hoặc chưa kết luận.
     *
     * @return array<string, string|null> {kind}_level, và {kind}_name, {kind}_color nếu thuộc một mức
     */
    private function graded(string $kind, int $minutes, ?string $level, ?array $rules): array
    {
        if ($rules === null || ! in_array($level, ['ignored', 'light', 'heavy'], true)) {
            return ["{$kind}_level" => $level];
        }
        foreach ($rules as $rule) {
            if ($minutes >= $rule['from'] && ($rule['to'] === null || $minutes <= $rule['to'])) {
                return ["{$kind}_level" => $rule['count'] === 'none' ? 'ignored' : $rule['count'], "{$kind}_name" => $rule['name'], "{$kind}_color" => $rule['color']];
            }
        }

        return ["{$kind}_level" => 'ignored'];
    }

    /** null: không có gì; ignored: bỏ qua; light, heavy: được đếm; exempt: miễn; unknown: chưa rõ lịch hoặc thiếu lượt. */
    private function level(int $minutes, bool $certain, bool $exempt): ?string
    {
        return match (true) {
            $minutes === 0 => null,
            ! $certain => 'unknown',
            $exempt => 'exempt',
            $minutes <= $this->rules['ignored_minutes'] => 'ignored',
            $minutes <= $this->rules['light_minutes'] => 'light',
            default => 'heavy',
        };
    }

    /** @return list<string> ngày vào trực của các chuỗi làm liên tục quá dài */
    private function longStretches(array $blocks): array
    {
        $dates = $chain = [];
        $close = function () use (&$chain, &$dates) {
            if ($chain && end($chain)['end'] - $chain[0]['start'] >= $this->rules['continuous_minutes']) {
                array_push($dates, ...array_column(array_filter($chain, fn ($b) => $b['kind'] === 'duty'), 'date'));
            }
            $chain = [];
        };
        foreach ($blocks as $block) {
            if (in_array($block['status'], ['absent', 'holiday'], true)) {
                continue;
            }
            if ($chain && $this->rules['break_minutes'] < $block['start'] - end($chain)['end']) {
                $close();
            }
            $chain[] = $block;
        }
        $close();

        return $dates;
    }

    /** Bỏ phần giây: 07:05:59 là 07:05. */
    private function minute(DateTimeImmutable $first, string $time): int
    {
        $at = new DateTimeImmutable($time);
        $days = (int) $first->diff($at->setTime(0, 0))->format('%r%a');

        return $days * 1440 + (int) $at->format('G') * 60 + (int) $at->format('i');
    }

    private function clocks(array $minutes, int $offset): array
    {
        return array_values(array_map(fn ($m) => $this->clock($m - $offset), $minutes));
    }

    /** Giờ của ngày hôm sau (ra ca trực) vẫn viết dạng 07:01. */
    private function clock(int $minute): string
    {
        $minute = (($minute % 1440) + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
