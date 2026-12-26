<?php

namespace Tests\Feature;

use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BangCongTest extends TestCase
{
    use RefreshDatabase;

    private NhanVien $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn($this->account('admin'));
        $this->travelTo('2026-12-20 12:00:00');
        $this->person = NhanVien::create(['hr_id' => 1, 'code' => '11', 'name' => 'Trần A']);
        NhanVien::create(['hr_id' => 2, 'name' => 'Lê B']);
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach (range(1, 6) as $weekday) {
            foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
                LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $this->person->id, 'weekday' => $weekday,
                    'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
            }
        }
    }

    private function punches(string $date, string ...$clocks): void
    {
        $device = MayChamCong::first() ?? MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        LuotCham::insert(array_map(fn ($c) => ['device_id' => $device->id, 'code' => '11', 'punched_at' => "{$date} {$c}"], $clocks));
    }

    public function test_daily_table_from_database(): void
    {
        $this->punches('2026-12-01', '07:06:30', '11:00:00', '13:00:00', '17:00:00');
        $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-02')->assertOk()
            ->assertJsonCount(2, 'rows')->assertJsonPath('no_code', ['Lê B'])->assertJsonPath('has_schedule', true)
            ->assertJsonPath('rows.0.work_minutes', 480)->assertJsonPath('rows.0.sessions.am.late', 6)->assertJsonPath('rows.0.sessions.am.late_level', 'heavy')
            ->assertJsonPath('rows.0.punches', ['07:06', '11:00', '13:00', '17:00'])
            ->assertJsonPath('rows.1.sessions.am.status', 'absent');
        $this->assertSame(4, LuotCham::count());
    }

    public function test_only_days_of_employment_are_calculated(): void
    {
        $this->person->update(['hired_on' => '2026-12-02', 'left_on' => '2026-12-03']);
        $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-05')->assertJsonPath('rows.*.date', ['2026-12-02', '2026-12-03']);
        // Trước khi có đợt lịch.
        $this->getJson('/api/timesheets?from=2026-11-02&to=2026-11-02')->assertJsonPath('has_schedule', false)->assertJsonCount(0, 'rows');
    }

    public function test_filters_are_checked(): void
    {
        $this->getJson('/api/timesheets')->assertOk()->assertJsonPath('from', '2026-12-19')->assertJsonPath('to', '2026-12-19');
        $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-31')->assertOk();
        foreach (['from=2026-12-01&to=2027-01-01', 'from=2026-12-02&to=2026-12-01', 'from=sai'] as $bad) {
            $this->getJson("/api/timesheets?{$bad}")->assertJsonValidationErrors('from');
        }
        $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-01&q=khongco')->assertJsonCount(0, 'rows');
    }

    public function test_duty_crosses_the_edge_of_the_range(): void
    {
        $this->postJson('/api/duties', ['employee_id' => $this->person->id, 'date' => '2026-12-01'])->assertCreated();
        $this->punches('2026-12-01', '07:00:00', '11:00:00', '13:00:00', '17:01:00');
        $this->punches('2026-12-02', '07:02:00', '11:00:00', '13:00:00', '17:00:00');
        $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-01')->assertJsonPath('rows.0.duty.status', 'ok')->assertJsonPath('rows.0.duty.out', '07:02');
        // Hôm ra trực: 07:02 là lượt giao ca, không trễ, dù ca trực nằm ngoài khoảng đang xem.
        $this->getJson('/api/timesheets?from=2026-12-02&to=2026-12-02')->assertJsonPath('rows.0.sessions.am.late', 0)->assertJsonPath('rows.0.sessions.am.status', 'ok');
    }

    public function test_calendar_marks_and_duties(): void
    {
        $this->getJson('/api/calendar?month=2026-12')->assertOk()->assertJsonCount(31, 'days')->assertJsonPath('days.3.has_surgery', null)->assertJsonPath('days.5.duty_type', 'sunday');
        $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-05')->assertJsonPath('unmarked_fridays', ['2026-12-04']);

        $this->putJson('/api/calendar/2026-12-04', ['is_holiday' => false, 'has_surgery' => true, 'note' => ''])->assertOk();
        $this->putJson('/api/calendar/2026-12-04', ['is_holiday' => false, 'has_surgery' => false])->assertOk();
        $this->assertSame(1, DB::table('calendar_days')->count());
        $this->getJson('/api/calendar?month=2026-12')->assertJsonPath('days.3.has_surgery', false);
        $this->getJson('/api/timesheets?from=2026-12-04&to=2026-12-04')->assertJsonPath('unmarked_fridays', [])->assertJsonPath('rows.0.notes', ['no_friday_schedule']);

        $this->putJson('/api/calendar/2026-12-02', ['is_holiday' => true, 'has_surgery' => null])->assertOk();
        $this->getJson('/api/timesheets?from=2026-12-02&to=2026-12-02')->assertJsonPath('rows.0.sessions.am.status', 'holiday');
        $this->putJson('/api/calendar/2026-13-40', ['is_holiday' => true, 'has_surgery' => null])->assertNotFound();
        $this->putJson('/api/calendar/2026-12-02', ['is_holiday' => 'sai'])->assertJsonValidationErrors(['is_holiday', 'has_surgery']);

        $duty = ['employee_id' => $this->person->id, 'date' => '2026-12-02'];
        $this->postJson('/api/duties', $duty)->assertCreated();
        $this->postJson('/api/duties', $duty)->assertJsonValidationErrors('employee_id');
        $this->postJson('/api/duties', ['date' => 'sai'])->assertJsonValidationErrors(['date', 'employee_id']);
        $day = $this->getJson('/api/calendar?month=2026-12')->assertJsonPath('days.1.duty_type', 'holiday')->assertJsonPath('days.1.duties.0.name', 'Trần A')->json('days.1');
        $this->postJson("/api/duties/{$day['duties'][0]['id']}/delete")->assertOk();
        $this->assertSame(0, DB::table('duties')->count());
    }

    public function test_exemption_applies_only_within_its_dates(): void
    {
        foreach (['2026-12-01', '2026-12-02'] as $date) {
            $this->punches($date, '07:10:00', '11:00:00', '13:10:00', '17:00:00');
        }
        $form = ['employee_id' => $this->person->id, 'session' => 'pm', 'starts_on' => '2026-12-02', 'ends_on' => '', 'reason' => 'Giờ ăn linh hoạt'];
        $this->postJson('/api/exemptions', $form)->assertOk();
        $levels = fn () => $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-02')->json('rows.*.sessions.*.late_level');
        $this->assertSame(['heavy', 'heavy', 'heavy', 'exempt'], $levels());

        $id = $this->getJson('/api/exemptions')->assertOk()->assertJsonPath('exemptions.0.name', 'Trần A')->json('exemptions.0.id');
        $this->putJson("/api/exemptions/{$id}", ['session' => 'all', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-01'] + $form)->assertOk();
        $this->assertSame(['exempt', 'exempt', 'heavy', 'heavy'], $levels());
        $this->putJson("/api/exemptions/{$id}", ['ends_on' => '2026-12-01'] + $form)->assertJsonValidationErrors('ends_on');
        $this->postJson('/api/exemptions', [])->assertJsonValidationErrors(['employee_id', 'session', 'starts_on', 'reason']);
        $this->postJson("/api/exemptions/{$id}/delete")->assertOk();
        $this->assertSame(['heavy', 'heavy', 'heavy', 'heavy'], $levels());
    }

    public function test_monthly_table_and_detail(): void
    {
        $this->travelTo('2027-01-05 08:00:00');
        $this->person->update(['hired_on' => '2026-12-01', 'left_on' => '2026-12-02']);
        $this->punches('2026-12-01', '07:06:00', '11:00:00', '13:00:00', '16:55:00');
        $this->punches('2026-12-02', '07:00:00', '11:00:00', '13:00:00');
        $this->getJson('/api/timesheets/monthly?month=2026-12')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('no_code', ['Lê B'])
            ->assertJsonPath('rows.0.standard', 960)->assertJsonPath('rows.0.total', 720)->assertJsonPath('rows.0.shortage_left', 240)
            ->assertJsonPath('rows.0.light', 1)->assertJsonPath('rows.0.heavy', 1)->assertJsonPath('rows.0.points', -2)->assertJsonPath('rows.0.missing', 1)
            ->assertJsonPath('rows.0.open', [])->assertJsonMissingPath('rows.0.faults')->assertJsonCount(4, 'unmarked_fridays');

        $this->getJson("/api/timesheets/monthly/{$this->person->id}?month=2026-12")->assertOk()->assertJsonCount(2, 'days')
            ->assertJsonPath('result.faults.*.kind', ['late', 'early'])->assertJsonPath('days.0.work_minutes', 480);
    }

    public function test_month_is_not_concluded_when_open(): void
    {
        // Hôm nay là 20/12: tháng 12 chưa hết. Tháng 11 chỉ có lịch từ 16/11.
        $this->getJson('/api/timesheets/monthly')->assertJsonPath('month', '2026-12')->assertJsonPath('rows.0.open', ['unfinished'])->assertJsonPath('rows.0.shortage', null)->assertJsonPath('rows.0.points', null);
        $this->getJson('/api/timesheets/monthly?month=2026-11')->assertJsonPath('rows.0.open', ['no_schedule'])->assertJsonPath('rows.0.points', null);
        $this->person->update(['hired_on' => '2026-11-16']);
        $this->putJson('/api/calendar/2026-11-24', ['is_holiday' => true, 'has_surgery' => null])->assertOk();
        $this->getJson('/api/timesheets/monthly?month=2026-11')->assertJsonPath('rows.0.open', [])->assertJsonPath('rows.0.standard', 96 * 60);
    }

    public function test_monthly_requests_are_checked(): void
    {
        $this->getJson('/api/timesheets/monthly?month=sai')->assertJsonValidationErrors('month');
        $this->getJson('/api/timesheets/monthly/'.NhanVien::firstWhere('hr_id', 2)->id)->assertUnprocessable()->assertJsonPath('message', 'Người này chưa có mã chấm công nên chưa tính được.');
        $this->getJson('/api/timesheets/monthly/999')->assertNotFound();
    }

    public function test_other_computers_are_refused(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20']);
        foreach (['timesheets', 'timesheets/monthly', 'calendar', 'exemptions'] as $path) {
            $this->getJson("/api/{$path}")->assertForbidden();
        }
    }
}
