<?php

namespace Tests\Feature;

use App\Models\ChotThang;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MocTreTest extends TestCase
{
    use RefreshDatabase;

    /** Hai thứ Tư 02/12 và 09/12: vào trễ 5 phút, về sớm 5 phút. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        NhanVien::create(['code' => '11', 'name' => 'Trần A']);
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => 1, 'weekday' => 3, 'session' => 'am', 'kind' => 'normal', 'starts_min' => 420, 'ends_min' => 660]);
        $device = MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        foreach (['2026-12-02', '2026-12-09'] as $date) {
            LuotCham::insert([['device_id' => $device->id, 'code' => '11', 'punched_at' => "{$date} 07:05:00"], ['device_id' => $device->id, 'code' => '11', 'punched_at' => "{$date} 10:55:00"]]);
        }
        $this->signIn($this->account('admin'));
    }

    /** @return list<string|null> tên mức trễ của hai ngày */
    private function names(): array
    {
        return array_map(fn ($r) => $r['sessions']['am']['late_name'] ?? null, $this->getJson('/api/timesheets?from=2026-12-02&to=2026-12-09')->json('rows'));
    }

    /** @param  array  ...$levels  [tên, từ, đến, cách tính điểm, màu] */
    private function rule(string $from, array ...$levels)
    {
        return $this->putJson('/api/timesheets/late-rule', ['from' => $from, 'levels' => array_map(fn ($l) => ['name' => $l[0], 'from' => $l[1], 'to' => $l[2], 'count' => $l[3] ?? 'heavy', 'color' => $l[4] ?? 'do'], $levels)]);
    }

    /** @return list<string> mức trễ của hai ngày */
    private function levels(string $kind = 'late'): array
    {
        return array_column(array_column(array_column($this->getJson('/api/timesheets?from=2026-12-02&to=2026-12-09')->assertOk()->json('rows'), 'sessions'), 'am'), "{$kind}_level");
    }

    public function test_levels_apply_from_a_date_for_late_only(): void
    {
        $this->getJson('/api/timesheets/late-rule')->assertOk()->assertJsonPath('history', [])->assertJsonPath('today', [
            ['name' => 'Trễ nhẹ', 'from' => 4, 'to' => 5, 'color' => 'vang', 'count' => 'light'], ['name' => 'Trễ nặng', 'from' => 6, 'to' => null, 'color' => 'do', 'count' => 'heavy'],
        ]);
        $this->assertSame([['light', 'light'], ['Trễ nhẹ', 'Trễ nhẹ']], [$this->levels(), $this->names()]);

        // Ba mức: 5 phút vào mức giữa, chỉ từ 05/12; về sớm 5 phút vẫn là nhẹ.
        $this->rule('2026-12-05', ['Nhắc nhở', 1, 4, 'light', 'xanh_duong'], ['Đi trễ', 5, 10, 'heavy', 'cam'], ['Trễ nghiêm trọng', 11, null, 'heavy', 'tim'])
            ->assertOk()->assertJsonPath('message', 'Đã lưu 3 mức đi trễ, áp dụng từ 05/12/2026.');
        $this->assertSame([['light', 'heavy'], ['Trễ nhẹ', 'Đi trễ'], ['light', 'light']], [$this->levels(), $this->names(), $this->levels('early')]);
        $month = $this->getJson('/api/timesheets/monthly/1?month=2026-12')->assertOk()->json('result');
        $this->assertSame([3, 1, 'Đi trễ'], [$month['light'], $month['heavy'], collect($month['faults'])->where('date', '2026-12-09')->firstWhere('kind', 'late')['name']]);

        // Lần lưu sau cùng thắng, kể cả khi áp dụng từ ngày sớm hơn; mức không tính điểm vẫn có tên, dưới mức đầu thì bỏ qua.
        $this->rule('2026-12-01', ['Ghi nhận', 2, 5, 'none'], ['Trễ', 6, null])->assertOk();
        $this->assertSame([['ignored', 'ignored'], ['Ghi nhận', 'Ghi nhận']], [$this->levels(), $this->names()]);
        $this->rule('2026-12-01', ['Trễ', 6, null, 'heavy', '#7b1fa2'])->assertOk();
        $this->assertSame([['ignored', 'ignored'], [null, null]], [$this->levels(), $this->names()]);
        $this->getJson('/api/timesheets/late-rule')->assertJsonCount(3, 'history')->assertJsonPath('history.0.levels.0.name', 'Trễ')->assertJsonPath('today.0.from', 6)->assertJsonPath('today.0.color', '#7b1fa2');
    }

    public function test_early_levels_are_separate_from_late_levels(): void
    {
        $names = fn () => array_map(fn ($r) => [$r['sessions']['am']['late_name'] ?? null, $r['sessions']['am']['early_name'] ?? null, $r['sessions']['am']['early_color'] ?? null, $r['sessions']['am']['early_level']],
            $this->getJson('/api/timesheets?from=2026-12-02&to=2026-12-09')->assertOk()->json('rows'));
        $this->assertSame(array_fill(0, 2, ['Trễ nhẹ', 'Về sớm nhẹ', 'vang', 'light']), $names());
        $this->getJson('/api/timesheets/early-rule')->assertOk()->assertJsonPath('today.0.name', 'Về sớm nhẹ')->assertJsonPath('today.1.name', 'Về sớm nặng');

        $save = fn (string $count) => $this->putJson('/api/timesheets/early-rule', ['from' => '2026-12-05', 'levels' => [
            ['name' => 'Ra sớm', 'from' => 1, 'to' => 4, 'color' => 'xam', 'count' => 'none'], ['name' => 'Bỏ về', 'from' => 5, 'to' => null, 'color' => '#7b1fa2', 'count' => $count],
        ]]);
        $save('heavy')->assertOk()->assertJsonPath('message', 'Đã lưu 2 mức về sớm, áp dụng từ 05/12/2026.');
        $this->assertSame([['Trễ nhẹ', 'Về sớm nhẹ', 'vang', 'light'], ['Trễ nhẹ', 'Bỏ về', '#7b1fa2', 'heavy']], $names());
        $month = fn () => $this->getJson('/api/timesheets/monthly/1?month=2026-12')->assertOk()->json('result');
        $this->assertSame([3, 1], [$month()['light'], $month()['heavy']]);
        $this->assertSame('Bỏ về', collect($month()['faults'])->where('date', '2026-12-09')->firstWhere('kind', 'early')['name']);
        $save('none')->assertOk();
        $this->assertSame([3, 0], [$month()['light'], $month()['heavy']]);

        $this->getJson('/api/timesheets/late-rule')->assertJsonCount(0, 'history');
        $this->getJson('/api/timesheets/early-rule')->assertJsonCount(2, 'history');
        $this->getJson('/api/timesheets/other-rule')->assertNotFound();
        $this->signIn($this->account('hr'));
        $save('heavy')->assertForbidden();
    }

    public function test_bad_input_and_closed_month(): void
    {
        foreach ([
            [[]], [[['A', 1, 4], ['B', 6, null]]], [[['A', 1, 4], ['B', 4, null]]], [[['A', 1, 10]]], [[['A', 1, null], ['B', 5, null]]], [[['A', 5, 4], ['B', 5, null]]],
        ] as [$levels]) {
            $this->rule('2026-12-01', ...$levels)->assertJsonValidationErrors('levels');
        }
        foreach ([[['', 1, null], 'name'], [['A', 0, null], 'from'], [['A', 'x', null], 'from'], [['A', 1, null, 'sai'], 'count'], [['A', 1, null, 'heavy', 'red; x'], 'color'], [['A', 1, null, 'heavy', '#12345'], 'color'], [['A', 1, null, 'heavy', '#12345g'], 'color']] as [$level, $field]) {
            $this->rule('2026-12-01', $level)->assertJsonValidationErrors("levels.0.{$field}");
        }
        $this->rule('2026-12-01', ['Trễ', 1, 4], ['trễ', 5, null])->assertJsonValidationErrors('levels.0.name');
        $this->putJson('/api/timesheets/late-rule', ['from' => '2026-12-01', 'levels' => ['x', 'y']])->assertUnprocessable();
        $this->putJson('/api/timesheets/late-rule', ['from' => '2026-12-01', 'levels' => 'x'])->assertJsonValidationErrors('levels');
        $this->rule('01/12/2026', ['A', 1, null])->assertJsonValidationErrors('from');
        ChotThang::create(['month' => '2026-11', 'version' => 1, 'closed_by' => 1, 'closed_at' => now()]);
        $this->rule('2026-11-30', ['A', 1, null])->assertJsonValidationErrors('date');
        $this->getJson('/api/timesheets/late-rule')->assertJsonCount(0, 'history');
    }

    public function test_only_permitted_accounts_change_it(): void
    {
        $this->rule('2026-12-01', ['Trễ', 5, null])->assertOk();
        $this->signIn($this->account('hr'))->rule('2026-12-01', ['A', 1, null])->assertForbidden();
        $this->signIn($this->account('employee', 1))->rule('2026-12-01', ['A', 1, null])->assertForbidden();
        $this->getJson('/api/timesheets/late-rule')->assertOk()->assertJsonPath('today.0.name', 'Trễ')->assertJsonPath('history', []);
        $this->signIn($this->account('employee', null, ['permissions' => ['timesheets.view', 'timesheets.rules']]))->rule('2026-12-01', ['A', 1, null])->assertOk();
    }
}
