<?php

namespace App\TinhCong;

use DateTimeImmutable;

/** Cộng kết quả từng ngày của một người thành công tháng. Đơn vị phút. */
final readonly class TinhThang
{
    /** @param  array<string, mixed>  $rules  config('cham_cong.rules') */
    public function __construct(private array $rules) {}

    /**
     * Mức chuẩn: số ngày còn làm việc trong khoảng, trừ Chủ nhật và ngày lễ, nhân 8 giờ.
     *
     * @param  list<string>  $holidays  Y-m-d
     */
    public function standard(string $from, string $to, array $holidays, ?string $hiredOn = null, ?string $leftOn = null): int
    {
        $days = 0;
        $end = min($to, $leftOn ?? $to);
        for ($day = new DateTimeImmutable(max($from, $hiredOn ?? $from)); $day->format('Y-m-d') <= $end; $day = $day->modify('+1 day')) {
            $days += $day->format('N') !== '7' && ! in_array($day->format('Y-m-d'), $holidays, true) ? 1 : 0;
        }

        return $days * $this->rules['standard_day_minutes'];
    }

    /**
     * @param  array<string, array>  $days  kết quả của TinhNgay, khóa Y-m-d, xếp theo ngày
     * @param  list<string>  $holidays
     * @param  array<string, string>  $holidayChoices  ngày lễ => overtime (ghi làm thêm lễ) hoặc comp (nghỉ bù)
     * @param  bool  $conclude  false: tháng chưa đủ dữ liệu, chưa kết luận vượt, thiếu và điểm trừ
     */
    public function run(array $days, int $standard, array $holidays = [], array $holidayChoices = [], bool $conclude = true): array
    {
        $r = ['standard' => $standard, 'total' => 0, 'credited' => 0, 'excess' => null, 'shortage' => null,
            'outside' => 0, 'outside_early' => 0, 'outside_shortage' => 0, 'outside_left' => 0, 'shortage_left' => null, 'holiday_overtime' => 0,
            'duties' => ['normal' => 0, 'surgery' => 0, 'sunday' => 0, 'holiday' => 0], 'duty_issues' => 0, 'leaves' => [],
            'light' => 0, 'heavy' => 0, 'points' => null,
            'missing' => 0, 'absent' => 0, 'review' => 0, 'unknown' => 0, 'pending' => 0, 'holiday_unchosen' => 0, 'faults' => []];
        $early = [];

        foreach ($days as $date => $day) {
            $worked = 0;
            foreach ($day['sessions'] as $name => $s) {
                if ($s['status'] === 'leave') {
                    $r['leaves'][$s['leave']] = ($r['leaves'][$s['leave']] ?? 0) + 1;
                    $r['credited'] += $s['minutes'];
                } else {
                    $worked += $s['minutes'];
                    isset($r[$s['status']]) && $r[$s['status']]++;
                }
                foreach (['late', 'early'] as $kind) {
                    $fault = ['date' => $date, 'session' => $name, 'kind' => $kind, 'minutes' => $s[$kind], 'level' => $s["{$kind}_level"]] + (isset($s["{$kind}_name"]) ? ['name' => $s["{$kind}_name"]] : []);
                    match (true) {
                        $fault['level'] === 'unknown' => $r['unknown']++,
                        // Về sớm nhẹ còn được trừ vào làm thêm, nên để tính sau.
                        $kind === 'early' && in_array($fault['level'], ['ignored', 'light'], true) => $early[] = $fault,
                        in_array($fault['level'], ['light', 'heavy'], true) => $r['faults'][] = $fault,
                        default => null,
                    };
                }
            }
            if ($worked > 0 && in_array($date, $holidays, true)) {
                $choice = $holidayChoices[$date] ?? null;
                $r['holiday_unchosen'] += $choice === null ? 1 : 0;
                if ($choice === 'overtime') {
                    $r['holiday_overtime'] += $worked;
                    $worked = 0; // đã ghi cột riêng thì không tính lại ở phần vượt mức
                }
            }
            $r['total'] += $worked;
            $r['outside'] += $day['overtime']['minutes'] ?? 0;
            $r['review'] += $day['review'] ? 1 : 0;
            if ($day['duty']) {
                $day['duty']['status'] === 'ok' ? $r['duties'][$day['duty']['type']]++ : $r['duty_issues'] += $day['duty']['status'] === 'pending' ? 0 : 1;
            }
        }
        $r['total'] += $r['credited'];

        $left = $r['outside'];
        foreach ($early as $fault) {
            if ($fault['minutes'] <= $left) {
                $left -= $fault['minutes'];
                $r['outside_early'] += $fault['minutes'];
                $fault['level'] = 'deducted';
            }
            $fault['level'] === 'ignored' || $r['faults'][] = $fault;
        }
        usort($r['faults'], fn ($a, $b) => [$a['date'], $a['session'], $a['kind']] <=> [$b['date'], $b['session'], $b['kind']]);
        $levels = array_count_values(array_column($r['faults'], 'level'));
        [$r['light'], $r['heavy']] = [$levels['light'] ?? 0, $levels['heavy'] ?? 0];

        if ($conclude) {
            $r['excess'] = max(0, $r['total'] - $standard);
            $r['shortage'] = max(0, $standard - $r['total']);
            $r['outside_shortage'] = min($left, $r['shortage']);
            $r['shortage_left'] = $r['shortage'] - $r['outside_shortage'];
            $left -= $r['outside_shortage'];
            $r['points'] = (new TinhDiemTru($this->rules['penalties']))->points($r['light'], $r['heavy']);
        }
        $r['outside_left'] = $left;

        return $r;
    }
}
