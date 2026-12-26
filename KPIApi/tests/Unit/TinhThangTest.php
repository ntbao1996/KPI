<?php

namespace Tests\Unit;

use App\TinhCong\TinhDiemTru;
use App\TinhCong\TinhThang;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TinhThangTest extends TestCase
{
    private function month(): TinhThang
    {
        return new TinhThang(config('cham_cong.rules'));
    }

    private function day(int $minutes, array $am = [], array $day = []): array
    {
        $session = $am + ['status' => 'ok', 'minutes' => $minutes, 'late' => 0, 'late_level' => null, 'early' => 0, 'early_level' => null];

        return $day + ['sessions' => ['am' => $session], 'duty' => null, 'overtime' => null, 'review' => []];
    }

    private function early(int $minutes): array
    {
        return ['early' => $minutes, 'early_level' => $minutes <= 3 ? 'ignored' : ($minutes <= 5 ? 'light' : 'heavy')];
    }

    /** Các ngày về sớm, cộng giờ làm thêm ngoài lịch ở ngày đầu. */
    private function total(array $early, int $overtime, int $shortage = 0): array
    {
        $days = ['2026-12-01' => $this->day(480, [], ['overtime' => ['minutes' => $overtime]])];
        foreach ($early as $i => $minutes) {
            $days['2026-12-'.sprintf('%02d', $i + 2)] = $this->day(480, $this->early($minutes));
        }

        return $this->month()->run($days, count($days) * 480 + $shortage);
    }

    public function test_standard_hours(): void
    {
        $hours = fn (...$args) => $this->month()->standard(...$args) / 60;
        $this->assertSame(192, $hours('2026-11-01', '2026-11-30', ['2026-11-24']));
        $this->assertSame(216, $hours('2026-12-01', '2026-12-31', []));
        $this->assertSame(200, $hours('2026-11-01', '2026-11-30', ['2026-11-22'])); // lễ trùng Chủ nhật
        $this->assertSame(96, $hours('2026-11-01', '2026-11-30', ['2026-11-24'], '2026-11-16'));
        $this->assertSame(8, $hours('2026-12-01', '2026-12-31', [], null, '2026-12-01'));
        $this->assertSame(0, $hours('2026-12-01', '2026-12-31', [], '2027-01-05'));
    }

    public function test_excess_and_shortage(): void
    {
        $r = $this->month()->run(['2026-11-02' => $this->day(200 * 60)], 192 * 60);
        $this->assertSame([480, 0, 0], [$r['excess'], $r['shortage'], $r['shortage_left']]);

        $r = $this->total([], 180, shortage: 300);
        $this->assertSame([0, 120, 180], [$r['outside_left'], $r['shortage_left'], $r['outside_shortage']]);
    }

    /** @return array<string, array> [các lần về sớm, làm thêm, thiếu, làm thêm còn lại, số lần nhẹ, thiếu còn lại] */
    public static function earlyLeaves(): array
    {
        return [
            'trừ được' => [[5], 60, 0, 55, 0, 0],
            'không có làm thêm' => [[5], 0, 0, 0, 1, 0],
            '3 phút thì bỏ qua' => [[3], 0, 0, 0, 0, 0],
            '3 phút vẫn trừ khi có làm thêm' => [[3], 60, 0, 57, 0, 0],
            'chỉ đủ trừ lần đầu' => [[5, 5, 5], 8, 0, 3, 2, 0],
            'lần sau nhỏ hơn thì vẫn trừ được' => [[5, 5, 3], 8, 0, 0, 1, 0],
            'về sớm trừ trước giờ thiếu' => [[5], 60, 60, 0, 0, 5],
        ];
    }

    #[DataProvider('earlyLeaves')]
    public function test_early_leave_is_taken_from_overtime(array $early, int $overtime, int $shortage, int $left, int $light, int $shortageLeft): void
    {
        $r = $this->total($early, $overtime, $shortage);
        $this->assertSame([$left, $light, $shortageLeft], [$r['outside_left'], $r['light'], $r['shortage_left']]);
    }

    public function test_heavy_early_leave_is_never_taken_from_overtime(): void
    {
        $r = $this->total([6], 60);
        $this->assertSame([60, 0, 1, -2], [$r['outside_left'], $r['light'], $r['heavy'], $r['points']]);
    }

    public function test_leave_and_holiday_hours(): void
    {
        $leave = fn (string $type, int $minutes) => $this->day($minutes, ['status' => 'leave', 'leave' => $type]);
        $r = $this->month()->run(['2026-12-01' => $leave('P', 240), '2026-12-02' => $leave('KL', 0), '2026-12-03' => $this->day(240)], 480);
        $this->assertSame([480, 240, 0, ['P' => 1, 'KL' => 1]], [$r['total'], $r['credited'], $r['excess'], $r['leaves']]);

        $days = ['2026-11-23' => $this->day(480), '2026-11-24' => $this->day(480)];
        $run = fn (array $choices) => $this->month()->run($days, 480, ['2026-11-24'], $choices);
        $pick = fn (array $r) => [$r['total'], $r['excess'], $r['holiday_overtime'], $r['holiday_unchosen']];
        $this->assertSame([480, 0, 480, 0], $pick($run(['2026-11-24' => 'overtime'])));
        $this->assertSame([960, 480, 0, 0], $pick($run(['2026-11-24' => 'comp'])));
        $this->assertSame([960, 480, 0, 1], $pick($run([])));
    }

    public function test_counts_duties_and_open_issues(): void
    {
        $r = $this->month()->run([
            '2026-12-01' => $this->day(0, ['status' => 'missing', 'late' => 60, 'late_level' => 'unknown'], ['review' => ['20:30'], 'duty' => ['type' => 'normal', 'status' => 'ok']]),
            '2026-12-02' => $this->day(0, ['status' => 'absent'], ['duty' => ['type' => 'sunday', 'status' => 'missing']]),
            '2026-12-03' => $this->day(0, ['status' => 'pending'], ['duty' => ['type' => 'normal', 'status' => 'pending']]),
        ], 0);
        $this->assertSame([1, 1, 1, 1, 1, 1], [$r['missing'], $r['absent'], $r['pending'], $r['review'], $r['unknown'], $r['duty_issues']]);
        $this->assertSame(['normal' => 1, 'surgery' => 0, 'sunday' => 0, 'holiday' => 0], $r['duties']);
        $this->assertSame([0, 0, 0], [$r['light'], $r['heavy'], $r['points']]);
    }

    public function test_no_conclusion_before_the_month_is_complete(): void
    {
        $r = $this->month()->run(['2026-12-01' => $this->day(240, ['late' => 6, 'late_level' => 'heavy'])], 480, conclude: false);
        $this->assertSame([240, 1, null, null, null, null], [$r['total'], $r['heavy'], $r['excess'], $r['shortage'], $r['shortage_left'], $r['points']]);
    }

    public function test_penalty_points(): void
    {
        $points = fn (int $light, int $heavy) => (new TinhDiemTru(config('cham_cong.rules.penalties')))->points($light, $heavy);
        $this->assertSame([0, -2, -3, -3, -7], array_map(fn ($n) => $points($n, 0), [4, 5, 6, 10, 11]));
        $this->assertSame([0, -2, -3, -7, -7], array_map(fn ($n) => $points(0, $n), [0, 1, 2, 3, 9]));
        $this->assertSame([-7, -4], [$points(6, 3), $points(5, 1)]);
    }
}
