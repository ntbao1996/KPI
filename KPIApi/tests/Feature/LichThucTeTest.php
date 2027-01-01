<?php

namespace Tests\Feature;

use App\Models\ChotThang;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LichThucTe;
use App\Models\NgayLich;
use App\Models\NhanVien;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LichThucTeTest extends TestCase
{
    use RefreshDatabase;

    private NhanVien $person;

    /** 2026-12-07 là thứ Hai. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 06:00:00');
        $this->person = NhanVien::create(['name' => 'Trần A', 'code' => '11']);
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach ([[1, 'am', 'normal', 420, 660], [1, 'pm', 'normal', 780, 1020], [5, 'am', 'normal', 420, 660], [5, 'am', 'no_surgery', 405, 660]] as [$weekday, $session, $kind, $from, $to]) {
            LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $this->person->id, 'weekday' => $weekday, 'session' => $session, 'kind' => $kind, 'starts_min' => $from, 'ends_min' => $to]);
        }
        $this->signIn($this->account('admin'));
    }

    private function change(string $date, ?array $am, ?array $pm)
    {
        $slot = fn (?array $s) => ['from' => $s[0] ?? null, 'to' => $s[1] ?? null];

        return $this->putJson("/api/actual-schedules/{$this->person->id}/{$date}", ['s' => ['am' => $slot($am), 'pm' => $slot($pm)]]);
    }

    public function test_week_inherits_fixed_schedule(): void
    {
        NgayLich::create(['date' => '2026-12-11', 'has_surgery' => false]);
        $this->getJson('/api/actual-schedules?date=2026-12-09')->assertOk()
            ->assertJsonPath('week', '2026-12-07')->assertJsonPath('people.0.hours', 12.25)
            ->assertJsonPath('people.0.days.2026-12-07', ['changed' => false, 'working' => true, 'slots' => ['am' => ['from' => '07:00', 'to' => '11:00'], 'pm' => ['from' => '13:00', 'to' => '17:00']]])
            ->assertJsonPath('people.0.days.2026-12-11.slots.am.from', '06:45'); // thứ Sáu không mổ
    }

    public function test_changed_day_drives_timesheet_and_can_be_reset(): void
    {
        $this->change('2026-12-07', ['08:00', '11:00'], null)->assertOk();
        $this->change('2026-12-08', ['07:00', '11:00'], null)->assertOk(); // thứ Ba vốn nghỉ
        $this->change('2026-12-08', ['07:00', '10:00'], null)->assertOk(); // sửa lại lần nữa
        $this->assertSame(4, LichThucTe::count());
        $this->getJson('/api/actual-schedules?date=2026-12-07')->assertJsonPath('people.0.days.2026-12-07.changed', true)->assertJsonPath('people.0.hours', 10);
        $this->travelTo('2026-12-20 12:00:00');
        $rows = collect($this->getJson('/api/timesheets?from=2026-12-07&to=2026-12-08')->assertOk()->json('rows'))->keyBy('date');
        $this->assertSame(['am'], array_keys($rows['2026-12-07']['sessions']));
        $this->assertSame(['am'], array_keys($rows['2026-12-08']['sessions']));
        $this->postJson("/api/actual-schedules/{$this->person->id}/2026-12-07/delete")->assertOk();
        $rows = collect($this->getJson('/api/timesheets?from=2026-12-07&to=2026-12-08')->json('rows'))->keyBy('date');
        $this->assertSame(['am', 'pm'], array_keys($rows['2026-12-07']['sessions']));
    }

    public function test_day_off_removes_the_day(): void
    {
        $this->change('2026-12-07', null, null)->assertOk();
        $this->travelTo('2026-12-20 12:00:00');
        $this->getJson('/api/timesheets?from=2026-12-07&to=2026-12-07')->assertJsonCount(0, 'rows');
    }

    public function test_requests_follow_actual_schedule(): void
    {
        $leave = fn (string $date) => $this->postJson('/api/requests', ['kind' => 'leave', 'employee_id' => $this->person->id, 'date' => $date, 'sessions' => ['am'], 'session' => 'am', 'leave_type' => 'P', 'reason' => 'Việc nhà']);
        $leave('2026-12-08')->assertUnprocessable();
        $this->change('2026-12-08', ['07:00', '11:00'], null)->assertOk();
        $leave('2026-12-08')->assertSuccessful();
    }

    public function test_bad_input_leave_and_closed_month(): void
    {
        $this->change('2026-12-07', ['11:00', '07:00'], null)->assertJsonValidationErrors('s');
        $this->change('2026-12-07', ['07:00', null], null)->assertJsonValidationErrors('s');
        $this->change('2026-12-07', ['07:00', '13:30'], ['13:00', '17:00'])->assertJsonValidationErrors('s');
        $this->change('2026-13-07', ['07:00', '11:00'], null)->assertNotFound();
        $this->getJson('/api/actual-schedules?date=x')->assertJsonValidationErrors('date');
        DonTu::forceCreate(['employee_id' => $this->person->id, 'kind' => 'leave', 'date' => '2026-12-07', 'session' => 'pm', 'leave_type' => 'P', 'status' => 'approved', 'reason' => 'x', 'created_by' => auth()->id()]);
        $this->change('2026-12-07', ['07:00', '11:00'], null)->assertJsonValidationErrors('s'); // mất buổi đang nghỉ phép
        $this->change('2026-12-07', null, ['13:00', '17:00'])->assertOk();
        $this->person->update(['left_on' => '2026-12-10']);
        $this->change('2026-12-11', ['07:00', '11:00'], null)->assertJsonValidationErrors('s');
        ChotThang::forceCreate(['month' => '2026-12', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $this->change('2026-12-08', ['07:00', '11:00'], null)->assertJsonValidationErrors('date');
        $this->postJson("/api/actual-schedules/{$this->person->id}/2026-12-07/delete")->assertJsonValidationErrors('date');
    }

    public function test_rights_and_deleting_employee(): void
    {
        $this->change('2026-12-08', ['07:00', '11:00'], null)->assertOk();
        LichLamViec::query()->delete();
        $remove = fn (bool $with) => $this->postJson('/api/employees/delete', ['ids' => [$this->person->id], 'with_schedules' => $with]);
        $this->assertStringContainsString('có lịch thực tế', $remove(false)->assertUnprocessable()->json('message'));
        $this->signIn($this->account('employee', $this->person->id));
        $this->change('2026-12-08', ['07:00', '11:00'], null)->assertForbidden();
        $this->getJson('/api/actual-schedules')->assertForbidden();
        $this->person->account->delete();
        $this->signIn($this->account('admin'));
        $remove(true)->assertOk();
        $this->assertSame(0, LichThucTe::count());
    }
}
