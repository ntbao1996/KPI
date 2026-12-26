<?php

namespace Tests\Unit;

use App\TinhCong\TinhNgay;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TinhNgayTest extends TestCase
{
    private const OFFICE = ['am' => [420, 660], 'pm' => [780, 1020]]; // 07:00–11:00, 13:00–17:00

    /** 2026-12-01 là thứ Ba. */
    private function calculate(array $days, array $punches, int $perDay = 4, string $now = '2027-01-31 00:00:00'): array
    {
        $blank = ['normal' => [], 'no_surgery' => [], 'holiday' => false, 'surgery' => null, 'duty' => false, 'exempt' => []];

        return (new TinhNgay(config('cham_cong.rules')))->run(array_map(fn ($d) => $d + $blank, $days), $punches, $perDay, $now);
    }

    private function one(array $clocks, array $day = [], int $perDay = 4, string $date = '2026-12-01'): array
    {
        return $this->calculate([$date => $day + ['normal' => self::OFFICE]], array_map(fn ($c) => "{$date} ".(strlen($c) === 5 ? "{$c}:00" : $c), $clocks), $perDay)[$date];
    }

    public static function lateTimes(): array
    {
        return [
            ['06:50', 0, null], ['07:00', 0, null], ['07:03', 3, 'ignored'], ['07:04', 4, 'light'], ['07:05', 5, 'light'],
            ['07:06', 6, 'heavy'], ['07:03:59', 3, 'ignored'], ['07:05:59', 5, 'light'], ['07:20', 20, 'heavy'],
        ];
    }

    #[DataProvider('lateTimes')]
    public function test_late_levels_do_not_reduce_hours(string $in, int $minutes, ?string $level): void
    {
        $day = $this->one([$in, '11:00', '13:00', '17:00']);
        $this->assertSame([$minutes, $level], [$day['sessions']['am']['late'], $day['sessions']['am']['late_level']]);
        $this->assertSame(480, $day['work_minutes']);
        $this->assertSame([], $day['review']);
    }

    public function test_early_leave_levels(): void
    {
        $pm = fn (string $out) => $this->one(['07:00', '11:00', '13:00', $out])['sessions']['pm'];
        $this->assertSame([[3, 'ignored'], [5, 'light'], [6, 'heavy'], [0, null]],
            array_map(fn ($o) => [$pm($o)['early'], $pm($o)['early_level']], ['16:57', '16:55', '16:54', '17:30']));
    }

    public function test_missing_morning_out_punch(): void
    {
        $day = $this->one(['07:00', '13:00', '17:00']);
        $this->assertSame(['missing', 'ok'], array_column($day['sessions'], 'status'));
        $this->assertSame(240, $day['work_minutes']);

        // Chỉ chấm 2 lượt: 14:00 có thể là giờ về, không kết luận là vào chiều trễ 60 phút.
        $day = $this->one(['07:00', '14:00']);
        $this->assertSame(['missing', 60, 'unknown'], [$day['sessions']['pm']['status'], $day['sessions']['pm']['late'], $day['sessions']['pm']['late_level']]);
    }

    public function test_two_punch_person(): void
    {
        $day = $this->one(['07:06', '16:50'], perDay: 2);
        $this->assertSame([480, 6, 0, 0, 10], [$day['work_minutes'], $day['sessions']['am']['late'], $day['sessions']['am']['early'], $day['sessions']['pm']['late'], $day['sessions']['pm']['early']]);
        // Chấm thừa lúc trưa không phải bất thường.
        $this->assertSame([], $this->one(['07:00', '11:00', '13:00', '17:00'], perDay: 2)['review']);
        $this->assertSame(['missing', 'missing'], array_column($this->one(['07:00'], perDay: 2)['sessions'], 'status'));
    }

    public function test_adjoining_sessions_share_one_punch(): void
    {
        $long = ['normal' => ['am' => [420, 780], 'pm' => [780, 1020]]];
        $day = $this->one(['07:00', '13:04', '17:00'], $long);
        $this->assertSame([600, 0, 0], [$day['work_minutes'], $day['sessions']['am']['early'], $day['sessions']['pm']['late']]);
        $this->assertSame(['missing', 'missing'], array_column($this->one(['07:00', '17:00'], $long)['sessions'], 'status'));
    }

    public function test_punch_goes_to_nearest_mark(): void
    {
        $day = $this->one(['06:55', '07:00', '10:58', '11:59', '12:00', '12:50', '17:00', '17:10']);
        $this->assertSame([['06:55', '11:59'], ['12:00', '17:10']], array_map(fn ($s) => [$s['in'], $s['out']], array_values($day['sessions'])));
        $this->assertSame([], $day['review']);
    }

    public function test_short_or_shifted_break(): void
    {
        $short = ['normal' => ['am' => [435, 690], 'pm' => [720, 990]]]; // nghỉ 11:30–12:00
        $day = $this->one(['07:15', '11:47', '12:12', '16:30'], $short);
        $this->assertSame(['11:47', '12:12', 12, 525], [$day['sessions']['am']['out'], $day['sessions']['pm']['in'], $day['sessions']['pm']['late'], $day['work_minutes']]);

        // Vào lại sớm, trước điểm giữa.
        $day = $this->one(['07:00', '10:58', '11:50', '17:00']);
        $this->assertSame(['10:58', '11:50', 480, []], [$day['sessions']['am']['out'], $day['sessions']['pm']['in'], $day['work_minutes'], $day['review']]);

        // Chấm lặp thì vẫn là thiếu một lượt.
        $day = $this->one(['07:00', '12:50', '12:52', '17:00']);
        $this->assertSame(['missing', 'ok'], array_column($day['sessions'], 'status'));
    }

    public function test_unclear_punches_need_review_and_are_not_used(): void
    {
        $this->assertSame(['20:30'], $this->one(['07:00', '11:00', '13:00', '17:00', '20:30'])['review']);

        // Đến lúc 09:30: gần giờ ra hơn giờ vào, nên không đoán.
        $day = $this->one(['09:30', '11:00', '13:00', '17:00']);
        $this->assertSame([['09:30'], 'missing', 240], [$day['review'], $day['sessions']['am']['status'], $day['work_minutes']]);

        $this->assertSame(['08:00'], $this->one(['08:00'], ['normal' => []])['review']);
    }

    public function test_absent_holiday_and_pending(): void
    {
        $this->assertSame(['absent', 'absent'], array_column($this->one([])['sessions'], 'status'));
        $this->assertSame(['holiday', 'holiday'], array_column($this->one([], ['holiday' => true])['sessions'], 'status'));
        $this->assertSame(480, $this->one(['07:00', '11:00', '13:00', '17:00'], ['holiday' => true])['work_minutes']);
        $day = $this->calculate(['2026-12-01' => ['normal' => self::OFFICE]], ['2026-12-01 07:00:00'], 4, '2026-12-01 14:00:00')['2026-12-01'];
        $this->assertSame(['missing', 'pending'], array_column($day['sessions'], 'status'));
    }

    public function test_night_duty_shares_handover_punches(): void
    {
        $days = $this->calculate([
            '2026-12-01' => ['normal' => ['am' => [420, 660], 'pm' => [780, 1050]], 'duty' => true], // chiều đến 17:30
            '2026-12-02' => ['normal' => ['am' => [390, 660]]], // sáng từ 06:30
        ], ['2026-12-01 07:00:00', '2026-12-01 11:00:00', '2026-12-01 13:00:00', '2026-12-01 17:02:00', '2026-12-02 07:01:00', '2026-12-02 11:00:00']);

        [$first, $second] = array_values($days);
        $this->assertSame(['17:00', 240, 0], [$first['sessions']['pm']['to'], $first['sessions']['pm']['minutes'], $first['sessions']['pm']['early']]);
        $this->assertSame(['type' => 'normal', 'status' => 'ok', 'in' => '17:02', 'out' => '07:01', 'minutes' => 840, 'late' => 0, 'early' => 0], $first['duty']);
        $this->assertSame(['07:00', '07:01', 0, 240], [$second['sessions']['am']['from'], $second['sessions']['am']['in'], $second['sessions']['am']['late'], $second['sessions']['am']['minutes']]);
        $this->assertSame([480, 240], array_column($days, 'work_minutes')); // giờ trực không cộng vào giờ công
        $this->assertSame([['continuous'], []], array_column($days, 'notes'));
    }

    public function test_duty_belongs_to_the_day_it_starts_across_months(): void
    {
        $days = $this->calculate(['2026-11-30' => ['duty' => true], '2026-12-01' => []], ['2026-11-30 16:55:00', '2026-12-01 07:00:00']);
        $this->assertSame([840, null], [$days['2026-11-30']['duty']['minutes'], $days['2026-12-01']['duty']]);
        $this->assertSame([[], []], array_column($days, 'notes'));
        $this->assertSame([[], []], array_column($days, 'review'));
        $this->assertSame('missing', $this->calculate(['2026-11-30' => ['duty' => true], '2026-12-01' => []], ['2026-11-30 16:55:00'])['2026-11-30']['duty']['status']);
    }

    public function test_duty_type_priority(): void
    {
        $type = fn (string $date, array $day) => $this->calculate([$date => $day + ['duty' => true]], [])[$date]['duty']['type'];
        $this->assertSame(['holiday', 'sunday', 'surgery', 'normal'], [
            $type('2026-12-06', ['holiday' => true, 'surgery' => true]), $type('2026-12-06', ['surgery' => true]),
            $type('2026-12-04', ['surgery' => true]), $type('2026-12-01', []),
        ]);
    }

    public function test_exempt_session_shows_minutes_without_counting(): void
    {
        $day = $this->one(['07:10', '11:00', '13:10', '17:00'], ['exempt' => ['pm']]);
        $this->assertSame([[10, 'heavy'], [10, 'exempt']], array_map(fn ($s) => [$s['late'], $s['late_level']], array_values($day['sessions'])));
    }

    public function test_overtime_after_work(): void
    {
        $overtime = fn (array $clocks, array $ranges, array $day = [], int $perDay = 4) => $this->one($clocks, ['overtimes' => $ranges] + $day, $perDay);
        $work = ['07:00', '11:00', '13:00'];
        $this->assertSame(100, $overtime([...$work, '18:40'], [[1020, 1140]])['overtime']['minutes']);

        // Ra lúc 20:00, quá 2 giờ sau ca, vẫn nhận ra nhờ giờ khai.
        $day = $overtime([...$work, '20:00'], [[1020, 1200]]);
        $this->assertSame([180, 480, [], ['17:00–20:00']], [$day['overtime']['minutes'], $day['work_minutes'], $day['review'], $day['overtime']['declared']]);

        // Khai mà về đúng giờ hoặc về sớm: không có làm thêm, về sớm so với giờ lịch.
        $this->assertSame([0, 480], [$overtime([...$work, '17:00'], [[1020, 1200]])['overtime']['minutes'], $overtime([...$work, '17:00'], [[1020, 1200]])['work_minutes']]);
        $this->assertSame(5, $overtime([...$work, '16:55'], [[1020, 1200]])['sessions']['pm']['early']);

        // Phần trùng lịch không tính; khai trùng nhau chỉ tính một lần.
        $this->assertSame(60, $overtime([...$work, '18:00'], [[960, 1080], [1020, 1080]])['overtime']['minutes']);
        $this->assertSame(60, $overtime(['06:00', '11:00', '13:00', '17:00'], [[360, 420]])['overtime']['minutes']);
        $this->assertSame(60, $overtime(['07:00', '18:00'], [[1020, 1080]], perDay: 2)['overtime']['minutes']);

        // Đang trong giờ làm thêm thì chưa kết luận thiếu lượt ra.
        $now = $this->calculate(['2026-12-01' => ['normal' => self::OFFICE, 'overtimes' => [[1020, 1200]]]], array_map(fn ($c) => "2026-12-01 {$c}:00", $work), 4, '2026-12-01 19:30:00');
        $this->assertSame('pending', $now['2026-12-01']['sessions']['pm']['status']);

        // Ra rồi quay lại: tính tạm nhưng phải xem.
        $this->assertSame(['17:00'], $overtime([...$work, '17:00', '20:00'], [[1020, 1200]])['review']);
        // Làm xuyên trưa: chỉ tính phần có mặt.
        $this->assertSame(50, $overtime(['07:00', '11:40', '12:50', '17:00'], [[660, 780]])['overtime']['minutes']);
    }

    public function test_overtime_standing_alone_needs_its_own_punches(): void
    {
        $sunday = fn (array $clocks) => $this->one($clocks, ['normal' => [], 'overtimes' => [[480, 600]]], date: '2026-12-06');
        $this->assertSame([120, 0, []], [$sunday(['07:55', '10:05'])['overtime']['minutes'], $sunday(['07:55', '10:05'])['work_minutes'], $sunday(['07:55', '10:05'])['review']]);
        $this->assertSame(0, $sunday(['07:55'])['overtime']['minutes']);
    }

    public function test_overtime_inside_duty_is_not_counted(): void
    {
        $days = $this->calculate([
            '2026-12-01' => ['normal' => self::OFFICE, 'duty' => true, 'overtimes' => [[1020, 1140]]],
            '2026-12-02' => ['overtimes' => [[360, 480]]], // 06:00–08:00, trùng ca trực đến 07:00
        ], ['2026-12-01 07:00:00', '2026-12-01 11:00:00', '2026-12-01 13:00:00', '2026-12-01 17:00:00', '2026-12-02 07:00:00', '2026-12-02 08:00:00']);
        $this->assertSame([0, 60], array_map(fn ($d) => $d['overtime']['minutes'], array_values($days)));
        $this->assertSame(840, $days['2026-12-01']['duty']['minutes']);
    }

    public function test_leave_sessions(): void
    {
        $pm = fn (string $type, array $day = []) => $this->one(['07:00', '11:00'], ['leaves' => ['pm' => $type]] + $day);
        $this->assertSame(['leave', 'P', 480], [$pm('P')['sessions']['pm']['status'], $pm('P')['sessions']['pm']['leave'], $pm('P')['work_minutes']]);
        $this->assertSame([480, 480, 480, 240, 240, 240], array_map(fn ($t) => $pm($t)['work_minutes'], ['CD', 'comp_duty', 'comp_sunday', 'KL', 'off', 'comp_holiday']));
        $this->assertSame(240, $pm('P', ['holiday' => true])['work_minutes']);
        // Người chấm 2 lượt nghỉ một buổi thì chỉ phải chấm cho buổi còn lại.
        $this->assertSame(480, $this->one(['07:00', '11:00'], ['leaves' => ['pm' => 'P']], 2)['work_minutes']);
        // Có đơn nghỉ mà vẫn chấm: để người xem.
        $this->assertSame(['17:00'], $this->one(['07:00', '11:00', '17:00'], ['leaves' => ['pm' => 'P']])['review']);
    }

    public function test_friday_needs_surgery_mark(): void
    {
        $clocks = ['07:10', '11:00', '13:00', '17:00'];
        $friday = fn (array $day) => $this->one($clocks, $day, date: '2026-12-04');
        $other = ['am' => [405, 660], 'pm' => [780, 1020]]; // không mổ: 06:45

        $this->assertSame([['friday_unmarked'], 'unknown', 480], [$friday([])['notes'], $friday([])['sessions']['am']['late_level'], $friday([])['work_minutes']]);
        $this->assertSame([[], 'heavy', 10], [$friday(['surgery' => true])['notes'], $friday(['surgery' => true])['sessions']['am']['late_level'], $friday(['surgery' => true])['sessions']['am']['late']]);
        $this->assertSame(25, $friday(['surgery' => false, 'no_surgery' => $other])['sessions']['am']['late']);
        $this->assertSame([['no_friday_schedule'], 'unknown'], [$friday(['surgery' => false])['notes'], $friday(['surgery' => false])['sessions']['am']['late_level']]);
        $this->assertSame([], $friday(['normal' => []])['notes']);
    }
}
