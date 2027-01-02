<?php

namespace Tests\Feature;

use App\Models\CaTruc;
use App\Models\ChotThang;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LichThucTe;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\NhanSu\DocBangExcel;
use App\Services\BangCongThangService;
use App\Services\ChotThangService;
use App\Services\NghiBuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LichThucTeTest extends TestCase
{
    use RefreshDatabase;

    private NhanVien $person;

    /** Tuần thử: thứ Hai 2027-01-11 đến 2027-01-17, lập vào thứ Năm tuần trước. Chủ nhật nghỉ. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-07 09:00:00');
        $this->person = NhanVien::create(['name' => 'Trần A', 'code' => '11']);
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach (range(1, 6) as $weekday) {
            foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
                LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $this->person->id, 'weekday' => $weekday, 'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
            }
        }
        NgayLich::create(['date' => '2027-01-15', 'has_surgery' => true]);
        $this->signIn($this->account('admin'));
    }

    private function mark(string $date, string $mark, array $extra = [])
    {
        return $this->putJson("/api/actual-schedules/{$this->person->id}/{$date}", ['mark' => $mark] + $extra);
    }

    private function override(string $date, string $mark, ?string $reason = 'Đổi ca')
    {
        return $this->postJson("/api/actual-schedules/{$this->person->id}/{$date}/override", ['mark' => $mark, 'reason' => $reason]);
    }

    private function finalize(string $monday = '2027-01-11')
    {
        return $this->postJson("/api/actual-weeks/{$monday}/finalize");
    }

    private function day(string $date): array
    {
        return $this->getJson("/api/actual-schedules?date={$date}")->assertOk()->json("people.0.days.{$date}");
    }

    private function timesheet(string $from, string $to): array
    {
        return collect($this->getJson("/api/timesheets?from={$from}&to={$to}")->assertOk()->json('rows'))->keyBy('date')->all();
    }

    private function punches(string $date, string ...$clocks): void
    {
        $device = MayChamCong::first() ?? MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        LuotCham::insert(array_map(fn ($c) => ['device_id' => $device->id, 'code' => '11', 'punched_at' => "{$date} {$c}"], $clocks));
    }

    public function test_week_starts_from_fixed_schedule_and_duties(): void
    {
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-12', 'role' => 'nurse']);
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-14', 'role' => 'leader']);
        $this->getJson('/api/actual-schedules?date=2027-01-13')->assertOk()->assertJsonPath('week', '2027-01-11')->assertJsonPath('locked', false)
            ->assertJsonPath('finalized', null)->assertJsonPath('remind', '2027-01-11')->assertJsonPath('people.0.hours', 44);
        $this->assertSame(['full', 'nurse'], [$this->day('2027-01-12')['mark'], $this->day('2027-01-12')['duty']]);
        $this->assertSame('am', $this->day('2027-01-13')['mark']); // hôm ra trực
        $this->assertSame('full', $this->day('2027-01-15')['mark']); // trực lãnh đạo không có nghỉ bù
    }

    public function test_finalized_week_drives_timesheet_and_keeps_fixed_times(): void
    {
        $this->mark('2027-01-12', 'am')->assertOk();
        $this->mark('2027-01-13', 'off')->assertOk();
        $this->mark('2027-01-17', 'custom', ['s' => ['am' => ['from' => '08:00', 'to' => '10:00']]])->assertOk();
        $this->travelTo('2027-01-20 12:00:00');
        $this->assertSame(['am', 'pm'], array_keys($this->timesheet('2027-01-12', '2027-01-12')['2027-01-12']['sessions'])); // chưa chốt thì theo lịch cố định
        $this->getJson('/api/timesheets?from=2027-01-12&to=2027-01-12')->assertJsonPath('open_weeks', ['2027-01-11']);
        $this->travelTo('2027-01-07 09:00:00');
        $this->finalize()->assertOk();
        $this->finalize()->assertJsonValidationErrors('mark');
        $this->assertSame(7, LichThucTe::whereNotNull('fixed')->count());

        LichLamViec::query()->update(['starts_min' => 400]); // đổi lịch cố định sau khi chốt
        $this->punches('2027-01-12', '07:10:00', '11:00:00');
        $this->travelTo('2027-01-20 12:00:00');
        $rows = $this->timesheet('2027-01-11', '2027-01-17');
        $this->assertSame(['am'], array_keys($rows['2027-01-12']['sessions']));
        $this->assertSame([10, 240], [$rows['2027-01-12']['sessions']['am']['late'], $rows['2027-01-12']['work_minutes']]);
        $this->assertArrayNotHasKey('2027-01-13', $rows);
        $this->assertSame('08:00', $rows['2027-01-17']['sessions']['am']['from']);
        $this->getJson('/api/timesheets?from=2027-01-12&to=2027-01-12')->assertJsonPath('open_weeks', []);
    }

    public function test_locked_week_needs_right_and_reason(): void
    {
        $this->finalize()->assertOk();
        $this->mark('2027-01-12', 'am')->assertJsonValidationErrors('mark');
        $this->override('2027-01-12', 'am', null)->assertJsonValidationErrors('reason');
        $this->override('2027-01-12', 'am')->assertOk();
        $this->assertNotNull(LichThucTe::where('date', '2027-01-12')->value('fixed'));
        $this->getJson('/api/actual-schedules?date=2027-01-12')->assertJsonPath('changes.0.before', 'Cả ngày')->assertJsonPath('changes.0.after', 'S')->assertJsonPath('changes.0.reason', 'Đổi ca');
        $this->mark('2027-01-06', 'am')->assertJsonValidationErrors('mark'); // tuần đã bắt đầu
        NgayLich::create(['date' => '2027-01-08', 'has_surgery' => false]);
        $this->signIn($this->account('hr'));
        $this->override('2027-01-12', 'full')->assertForbidden();
        $this->finalize('2027-01-04')->assertJsonValidationErrors('mark');
        $this->signIn($this->account('admin'));
        $this->finalize('2027-01-04')->assertOk(); // chốt muộn
    }

    public function test_finalize_checks(): void
    {
        $this->finalize('2027-01-12')->assertNotFound();
        $this->finalize('2027-01-18')->assertJsonValidationErrors('mark'); // thứ Sáu chưa đánh dấu mổ
        $this->mark('2027-01-12', 'am')->assertOk();
        $entry = ['employee_id' => $this->person->id, 'kind' => 'leave', 'date' => '2027-01-12', 'session' => 'pm', 'leave_type' => 'P', 'status' => 'approved', 'reason' => 'x', 'created_by' => auth()->id()];
        DonTu::forceCreate($entry);
        $this->assertStringContainsString('đã có đơn nghỉ', $this->finalize()->assertJsonValidationErrors('mark')->json('message'));
        $this->assertSame(0, DB::table('actual_weeks')->count());
        $this->mark('2027-01-12', 'full')->assertOk();
        $this->finalize()->assertOk();
    }

    public function test_marks_must_fit_the_day(): void
    {
        $this->mark('2027-01-17', 'am')->assertJsonValidationErrors('mark'); // Chủ nhật không có lịch
        $this->mark('2027-01-12', 'custom', ['s' => ['am' => ['from' => '08:00', 'to' => '10:00']]])->assertJsonValidationErrors('mark');
        foreach ([[], ['am' => ['from' => '10:00', 'to' => '08:00']], ['am' => ['from' => '10:00']], ['am' => ['from' => '08:00', 'to' => '12:00'], 'pm' => ['from' => '11:00', 'to' => '15:00']]] as $s) {
            $this->mark('2027-01-17', 'custom', ['s' => $s])->assertJsonValidationErrors('mark');
        }
        $this->mark('2027-01-12', 'la')->assertJsonValidationErrors('mark');
        $this->mark('2027-13-12', 'am')->assertNotFound();
        $this->person->update(['left_on' => '2027-01-13']);
        $this->mark('2027-01-14', 'am')->assertJsonValidationErrors('mark');
        ChotThang::forceCreate(['month' => '2027-01', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $this->mark('2027-01-12', 'am')->assertJsonValidationErrors('date');
        $this->finalize()->assertJsonValidationErrors('date');
    }

    public function test_holiday_rest_stays_in_its_month(): void
    {
        $this->mark('2027-01-12', 'holiday')->assertJsonValidationErrors('mark'); // tháng chưa có ngày lễ
        NgayLich::create(['date' => '2027-01-01', 'is_holiday' => true]);
        $this->mark('2027-01-12', 'am_holiday')->assertOk();
        $this->mark('2027-01-13', 'holiday')->assertJsonValidationErrors('mark'); // còn một buổi
        $this->mark('2027-01-13', 'am_holiday')->assertOk();
        $this->mark('2027-01-14', 'am_holiday')->assertJsonValidationErrors('mark');
        $this->mark('2027-02-02', 'holiday')->assertJsonValidationErrors('mark'); // khác tháng
        $this->finalize()->assertOk();

        // Đã làm ngày lễ, bù bằng lịch tuần thì không còn nhắc chọn và không xin bù lần nữa.
        $this->punches('2027-01-01', '07:00', '11:00', '13:00', '17:00');
        $this->travelTo('2027-01-18 12:00:00');
        $source = collect($this->getJson("/api/requests/options?month=2027-01&employee_id={$this->person->id}")->assertOk()->json('sources'))->firstWhere('type', 'holiday');
        $source === null || $this->assertSame([2, 2], [$source['earned'], $source['used']]);
        $months = app(BangCongThangService::class)->months(NhanVien::all(), Carbon::parse('2027-01-01'));
        $this->assertSame(0, $months[$this->person->id]['month']['holiday_unchosen']);
        $sources = app(NghiBuService::class)->sources($this->person, Carbon::parse('2027-01-01'));
        $this->assertSame([2, 2], [$sources[0]['earned'], $sources[0]['used']]);
    }

    public function test_rest_after_duty_uses_the_compensation(): void
    {
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-12', 'role' => 'nurse']);
        $this->finalize()->assertOk();
        $sources = app(NghiBuService::class)->sources($this->person, Carbon::parse('2027-01-01'));
        $this->assertSame([['type' => 'duty', 'date' => '2027-01-12', 'earned' => 1, 'used' => 1]], $sources);
    }

    private function addDuty(int $id, string $date, string $role = 'nurse')
    {
        return $this->postJson('/api/duties', ['employee_id' => $id, 'date' => $date, 'role' => $role])->assertCreated();
    }

    private function markOf(int $id, string $date): string
    {
        return LichThucTe::where('employee_id', $id)->where('date', $date)->value('mark');
    }

    public function test_finalized_week_follows_duty_changes(): void
    {
        $other = NhanVien::create(['name' => 'Lê B', 'code' => '12']);
        LichLamViec::insert(LichLamViec::where('employee_id', $this->person->id)->toBase()->get()->map(fn ($s) => ['id' => null, 'employee_id' => $other->id] + (array) $s)->all());
        $id = $this->addDuty($this->person->id, '2027-01-12') ? CaTruc::value('id') : null;
        $this->assertSame(0, DB::table('actual_schedule_changes')->count()); // tuần chưa chốt thì chưa có gì để đổi
        $this->finalize()->assertOk();

        // Chuyển ca trực từ người này sang người kia.
        $this->assertStringContainsString('13/01 Trần A thành Cả ngày', $this->postJson("/api/duties/{$id}/delete")->assertOk()->json('message'));
        $this->assertStringContainsString('13/01 Lê B thành S', $this->addDuty($other->id, '2027-01-12')->json('message'));
        $this->assertSame(['full', 'am'], [$this->markOf($this->person->id, '2027-01-13'), $this->markOf($other->id, '2027-01-13')]);
        $this->getJson('/api/actual-schedules?date=2027-01-12')->assertJsonPath('changes.0.after', 'S')->assertJsonPath('changes.0.reason', 'Tự đổi theo ca trực ngày 12/01');

        // Trực lãnh đạo và trực đêm trước Chủ nhật không đổi gì.
        $this->assertSame('Đã thêm ca trực của Trần A.', $this->addDuty($this->person->id, '2027-01-13', 'leader')->json('message'));
        $this->assertSame('Đã thêm ca trực của Trần A.', $this->addDuty($this->person->id, '2027-01-16')->json('message'));
        $this->assertSame(2, DB::table('actual_schedule_changes')->count());
    }

    public function test_duty_change_keeps_days_edited_by_hand(): void
    {
        $this->mark('2027-01-13', 'off')->assertOk();
        $this->finalize()->assertOk();
        $this->override('2027-01-15', 'am')->assertOk();
        $this->assertStringContainsString('cần xem lại ở Lịch làm việc: 13/01 Trần A', $this->addDuty($this->person->id, '2027-01-12')->json('message'));
        $this->assertSame('Đã thêm ca trực của Trần A.', $this->addDuty($this->person->id, '2027-01-14')->json('message')); // đã là S sẵn
        $this->postJson('/api/duties/'.CaTruc::where('date', '2027-01-14')->value('id').'/delete')->assertOk();
        $this->assertSame(['off', 'am'], [$this->markOf($this->person->id, '2027-01-13'), $this->markOf($this->person->id, '2027-01-15')]);

        // Ngày hôm sau thuộc tháng đã chốt thì giữ nguyên.
        NgayLich::create(['date' => '2027-02-05', 'has_surgery' => true]);
        $this->finalize('2027-02-01')->assertOk();
        ChotThang::forceCreate(['month' => '2027-02', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $this->assertStringContainsString('01/02 Trần A', $this->addDuty($this->person->id, '2027-01-31')->json('message'));
        $this->assertSame('full', $this->markOf($this->person->id, '2027-02-01'));
    }

    public function test_importing_duties_updates_finalized_week(): void
    {
        $this->finalize()->assertOk();
        $body = ['month' => '2027-01', 'duties' => [['date' => '2027-01-12', 'role' => 'nurse', 'employee_id' => $this->person->id]]];
        $this->assertStringContainsString('13/01 Trần A thành S', $this->postJson('/api/duties/import', $body)->assertOk()->json('message'));
        $this->assertSame('am', $this->markOf($this->person->id, '2027-01-13'));
    }

    public function test_creating_month_updates_finalized_week(): void
    {
        $this->finalize()->assertOk();
        DB::table('duty_group_members')->insert(['group_no' => 1, 'role' => 'nurse', 'employee_id' => $this->person->id]);
        $this->assertStringContainsString('Lịch tuần đã chốt đổi theo', $this->postJson('/api/duties/month', ['month' => '2027-01', 'mode' => 'auto'])->assertOk()->json('message'));
        $this->assertSame('am', $this->markOf($this->person->id, '2027-01-13'));
    }

    public function test_half_day_holiday_is_named_half(): void
    {
        NgayLich::create(['date' => '2027-01-01', 'is_holiday' => true]);
        LichLamViec::where('weekday', 6)->where('session', 'pm')->delete();
        $this->finalize()->assertOk();
        $this->override('2027-01-16', 'holiday')->assertOk();
        $this->getJson('/api/actual-schedules?date=2027-01-12')->assertJsonPath('changes.0.after', 'NL/2');
    }

    public function test_leader_duty_is_only_counted(): void
    {
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-12', 'role' => 'leader']);
        $this->getJson('/api/calendar?month=2027-01')->assertJsonPath('totals.0.leader', 1)->assertJsonPath('totals.0.nurse', 0);
        $this->travelTo('2027-01-20 12:00:00');
        $this->assertNull($this->timesheet('2027-01-12', '2027-01-12')['2027-01-12']['duty']);
    }

    public function test_closing_month_needs_finalized_weeks_and_deleting_employee(): void
    {
        $this->travelTo('2027-02-02 12:00:00');
        $blocking = app(ChotThangService::class)->check(Carbon::parse('2027-01-01'), collect([['name' => 'x', 'result' => null]]))['blocking'];
        $this->assertStringContainsString('04/01, 11/01, 18/01, 25/01', implode(' ', $blocking));
        $this->travelTo('2027-01-07 09:00:00');
        $this->mark('2027-01-12', 'am')->assertOk();
        LichLamViec::query()->delete();
        $remove = fn (bool $with) => $this->postJson('/api/employees/delete', ['ids' => [$this->person->id], 'with_schedules' => $with]);
        $this->assertStringContainsString('có lịch tuần', $remove(false)->assertUnprocessable()->json('message'));
        $remove(true)->assertOk();
        $this->assertSame(0, LichThucTe::count());
    }

    /** Đăng nhập tài khoản quản trị có gắn nhân viên khác. */
    private function asLinkedAdmin(): NhanVien
    {
        $boss = NhanVien::create(['name' => 'Lê B']);
        $this->signIn($this->account('admin', $boss->id));

        return $boss;
    }

    public function test_leave_is_recorded_from_the_week(): void
    {
        $this->asLinkedAdmin();
        $this->mark('2027-01-12', 'full', ['leave' => ['am' => 'P', 'pm' => 'P']])->assertOk();
        $this->mark('2027-01-13', 'full', ['leave' => ['am' => null, 'pm' => 'KL']])->assertOk();
        $this->assertSame([['am', 'P', 'approved'], ['pm', 'P', 'approved'], ['pm', 'KL', 'approved']], DonTu::orderBy('id')->get()->map(fn ($r) => [$r->session, $r->leave_type, $r->status])->all());
        $this->assertSame([3, 3], [DB::table('approvals')->where('decision', 'approve')->count(), DonTu::where('is_late', false)->count()]);
        $this->assertSame(['am' => 'P', 'pm' => 'P'], $this->day('2027-01-12')['leave']);

        // Đổi buổi sáng sang CD, giữ buổi chiều; đơn cũ bị hủy chứ không xóa.
        $this->mark('2027-01-12', 'full', ['leave' => ['am' => 'CD', 'pm' => 'P']])->assertOk();
        $this->assertSame(['am' => 'CD', 'pm' => 'P'], $this->day('2027-01-12')['leave']);
        $this->assertSame([1, 4], [DonTu::where('status', 'cancelled')->count(), DonTu::count()]);
        $this->mark('2027-01-12', 'full', ['leave' => ['am' => 'CD', 'pm' => 'P']])->assertOk(); // lưu lại không tạo thêm
        $this->assertSame(4, DonTu::count());

        // Bảng công sau khi chốt tuần.
        $this->finalize()->assertOk();
        $this->travelTo('2027-01-20 09:00:00');
        $rows = $this->timesheet('2027-01-12', '2027-01-13');
        $this->assertSame([480, 'leave', 0], [$rows['2027-01-12']['work_minutes'], $rows['2027-01-13']['sessions']['pm']['status'], $rows['2027-01-13']['sessions']['pm']['minutes']]);

        // Tuần đã khóa: phải có lý do, và lưu cả ký hiệu trước, sau.
        $this->mark('2027-01-12', 'full', ['leave' => []])->assertUnprocessable();
        $this->assertSame(['am' => 'CD', 'pm' => 'P'], $this->day('2027-01-12')['leave']);
        $this->postJson("/api/actual-schedules/{$this->person->id}/2027-01-12/override", ['mark' => 'am', 'leave' => [], 'reason' => 'Đi làm lại'])->assertOk();
        $this->assertSame(['am', []], [$this->day('2027-01-12')['mark'], $this->day('2027-01-12')['leave']]);
        $this->postJson("/api/actual-schedules/{$this->person->id}/2027-01-14/override", ['mark' => 'full', 'leave' => ['pm' => 'P'], 'reason' => 'Bận'])->assertOk();
        $this->assertSame([['CD/2, P/2', 'S'], ['Cả ngày', 'S, P/2']], DB::table('actual_schedule_changes')->orderBy('id')->get()->map(fn ($c) => [$c->before, $c->after])->all());
        $this->assertSame('Bận', DonTu::latest('id')->value('reason'));
    }

    public function test_leave_after_duty_keeps_the_afternoon_off(): void
    {
        $this->asLinkedAdmin();
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-11', 'role' => 'nurse', 'created_by' => auth()->id()]);
        $this->mark('2027-01-12', 'full', ['leave' => ['am' => 'P']])->assertOk();
        $this->assertSame(['am', ['am' => 'P']], [$this->day('2027-01-12')['mark'], $this->day('2027-01-12')['leave']]);
        $this->mark('2027-01-12', 'full', ['leave' => []])->assertOk();
        $this->assertSame(['full', []], [$this->day('2027-01-12')['mark'], $this->day('2027-01-12')['leave']]);
    }

    public function test_who_and_what_cannot_record_leave_on_the_week(): void
    {
        $leave = ['leave' => ['am' => 'P', 'pm' => 'P']];
        $this->mark('2027-01-12', 'full', $leave)->assertJsonValidationErrors('leave'); // tài khoản chưa gắn nhân viên
        $this->mark('2027-01-12', 'am', ['leave' => []])->assertOk(); // không đụng đơn nghỉ thì vẫn sửa lịch được
        $this->signIn($this->account('admin', $this->person->id));
        $this->mark('2027-01-12', 'full', $leave)->assertJsonValidationErrors('leave'); // tự xếp cho mình
        $this->signIn($this->account('hr', NhanVien::create(['name' => 'Ng C'])->id, ['permissions' => ['schedules.view', 'schedules.edit']]));
        $this->mark('2027-01-12', 'full', $leave)->assertJsonValidationErrors('leave'); // không có quyền duyệt đơn
        $this->assertNotNull($this->getJson('/api/actual-schedules?date=2027-01-12')->json('leave_blocked'));
        $this->assertSame(0, DonTu::count());

        $this->asLinkedAdmin();
        $this->getJson('/api/actual-schedules?date=2027-01-12')->assertJsonPath('leave_blocked', null);
        foreach (['off', 'XX', 'holiday'] as $type) {
            $this->mark('2027-01-12', 'full', ['leave' => ['am' => $type]])->assertUnprocessable();
        }
        $this->mark('2027-01-12', 'full', ['leave' => ['x' => 'P']])->assertUnprocessable();
        $this->mark('2027-01-12', 'full', ['leave' => 'P'])->assertUnprocessable();

        // Đơn chờ duyệt, đơn nhiều ngày thì xử lý ở trang Đơn từ.
        $base = ['employee_id' => $this->person->id, 'kind' => 'leave', 'leave_type' => 'P', 'reason' => 'x', 'created_by' => auth()->id()];
        DonTu::create($base + ['date' => '2027-01-13', 'session' => 'am', 'status' => 'level2']);
        DonTu::create($base + ['date' => '2027-01-14', 'ends_on' => '2027-01-15', 'status' => 'approved']);
        $this->assertStringContainsString('chờ duyệt', $this->day('2027-01-13')['leave_lock']);
        $this->mark('2027-01-13', 'full', ['leave' => []])->assertJsonValidationErrors('leave');
        $this->mark('2027-01-14', 'full', ['leave' => []])->assertJsonValidationErrors('leave');
        $this->assertSame(0, DonTu::where('status', 'cancelled')->count());
    }

    /** @return list<list<string>> các ô trong file Excel tải về */
    private function export(string $query): array
    {
        $response = $this->get("/api/actual-schedules/export?{$query}")->assertOk();

        return DocBangExcel::grids(file_get_contents($response->baseResponse->getFile()->getPathname()))[0];
    }

    public function test_month_view_matches_the_weeks(): void
    {
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-12', 'role' => 'nurse']);
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-20', 'role' => 'leader']);
        DonTu::create(['employee_id' => $this->person->id, 'kind' => 'leave', 'leave_type' => 'P', 'date' => '2027-01-14', 'session' => 'pm', 'reason' => 'Việc nhà', 'status' => 'approved', 'created_by' => $this->account('hr')->id]);
        $this->finalize()->assertOk();
        $month = $this->getJson('/api/actual-schedules?month=2027-01')->assertOk()->assertJsonPath('month', '2027-01')->assertJsonPath('previous', '2026-12')->assertJsonPath('next', '2027-02')
            ->assertJsonCount(31, 'days')->assertJsonPath('open_weeks', ['2026-12-28', '2027-01-04', '2027-01-18', '2027-01-25']);
        $text = fn (string $date) => array_map(fn ($line) => array_column($line, 'text'), $month->json("people.0.days.{$date}.parts"));
        $this->assertSame([['X'], ['T']], $text('2027-01-12'));
        $this->assertSame([['S'], []], $text('2027-01-13')); // hôm ra trực
        $this->assertSame([['S', 'P/2'], []], $text('2027-01-14'));
        $this->assertSame([['-'], []], $text('2027-01-17'));
        $this->assertSame([['X'], ['LĐ']], $text('2027-01-20'));
        $this->assertSame('ra trực', $this->day('2027-01-13')['parts'][1][0]['text']);
    }

    public function test_export_week_and_month(): void
    {
        CaTruc::create(['employee_id' => $this->person->id, 'date' => '2027-01-12', 'role' => 'nurse']);
        $other = NhanVien::create(['name' => '=Lê B & C', 'code' => '12']);
        $this->mark('2027-01-15', 'off')->assertOk();
        $week = $this->export('date=2027-01-13');
        $this->assertSame(['LỊCH LÀM VIỆC TUẦN 11/01/2027 – 17/01/2027', 'Lịch dự kiến, tuần chưa chốt'], [$week[0][0], $week[1][0]]);
        $this->assertSame(['TT', 'Họ và tên', 'Chức danh', "T2\n11/01"], array_slice($week[2], 0, 4));
        $this->assertSame(['Trần A', "Cả ngày\nT", "S\nra trực", 'Nghỉ', '-'], [$week[3][1], $week[3][4], $week[3][5], $week[3][7], $week[3][9]]);
        $this->assertSame('=Lê B & C', $week[4][1]);

        $month = $this->export("month=2027-01&department=Khoa A&ids={$other->id}");
        $this->assertSame(['LỊCH LÀM VIỆC THÁNG 01/2027', 'Khoa A'], [$month[0][0], $month[1][0]]);
        $this->assertSame("CN\n31", $month[3][33]);
        $this->assertCount(5, $month); // chỉ người đang lọc
        $this->getJson('/api/actual-schedules/export?ids=1;2')->assertJsonValidationErrors('ids');
        $this->getJson('/api/actual-schedules?month=2027-13')->assertJsonValidationErrors('month');
        $this->signIn($this->account('employee', 1, ['permissions' => []]))->getJson('/api/actual-schedules/export?month=2027-01')->assertForbidden();
    }
}
