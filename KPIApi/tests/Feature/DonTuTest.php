<?php

namespace Tests\Feature;

use App\Models\CaTruc;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\LuotDuyet;
use App\Models\MayChamCong;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Người 1 chấm ABC cho người 2. Người 3, 4 làm Nhân sự, không có người chấm. Hôm nay là thứ Năm 10/12/2026. */
class DonTuTest extends TestCase
{
    use RefreshDatabase;

    private User $evaluator;

    private User $staff;

    private User $hr;

    private User $hr2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 12:00:00');
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach ([1 => null, 2 => 1, 3 => null, 4 => null] as $id => $evaluator) {
            NhanVien::create(['hr_id' => $id, 'code' => "1{$id}", 'name' => "Người {$id}", 'evaluator_id' => $evaluator, 'hired_on' => '2026-12-01']);
            foreach (range(1, 7) as $weekday) {
                foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
                    if ($weekday < 7 || $session === 'pm') {
                        LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $id, 'weekday' => $weekday,
                            'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
                    }
                }
            }
        }
        [$this->evaluator, $this->staff] = [$this->account('employee', 1), $this->account('employee', 2)];
        [$this->hr, $this->hr2] = [$this->account('hr', 3), $this->account('hr', 4)];
    }

    private function punches(string $date, string ...$clocks): void
    {
        $device = MayChamCong::first() ?? MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        LuotCham::insert(array_map(fn ($c) => ['device_id' => $device->id, 'code' => '12', 'punched_at' => "{$date} {$c}:00"], $clocks));
    }

    private function send(User $user, array $data)
    {
        return $this->signIn($user)->postJson('/api/requests', $data + ['reason' => 'Việc nhà']);
    }

    private function decide(User $user, int $id, string $decision, ?string $note = null)
    {
        return $this->signIn($user)->postJson("/api/requests/{$id}/decide", ['decision' => $decision, 'note' => $note]);
    }

    /** Gửi rồi duyệt đủ hai cấp. */
    private function approved(array $data): DonTu
    {
        $this->send($this->staff, $data)->assertCreated();
        $entry = DonTu::latest('id')->first();
        $this->decide($this->evaluator, $entry->id, 'approve')->assertOk();
        if ($entry->refresh()->status === 'level2') {
            $this->decide($this->hr, $entry->id, 'approve')->assertOk();
        }
        $this->assertSame('approved', $entry->refresh()->status);

        return $entry;
    }

    private function day(string $date): ?array
    {
        return $this->signIn($this->staff)->getJson("/api/timesheets?from={$date}&to={$date}")->assertOk()->json('rows.0');
    }

    private function month(): array
    {
        return $this->signIn($this->staff)->getJson('/api/timesheets/monthly/2?month=2026-12')->assertOk()->json('result');
    }

    private const LEAVE = ['kind' => 'leave', 'date' => '2026-12-14', 'session' => 'am', 'leave_type' => 'P'];

    public function test_two_levels_and_only_approved_counts(): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        $this->punches('2026-12-14', '13:00', '17:00');
        $this->send($this->staff, self::LEAVE)->assertCreated();
        $status = fn () => DonTu::first()->status;
        $this->assertSame(['level1', true], [$status(), DonTu::first()->is_late]);
        $this->assertSame(['absent', 240], [$this->day('2026-12-14')['sessions']['am']['status'], $this->day('2026-12-14')['work_minutes']]);
        $this->assertSame(1, $this->month()['requests_pending']);

        $this->decide($this->hr, 1, 'approve')->assertForbidden(); // chưa tới lượt
        $this->decide($this->evaluator, 1, 'approve')->assertOk();
        $this->assertSame(['level2', 240], [$status(), $this->day('2026-12-14')['work_minutes']]);
        $this->decide($this->evaluator, 1, 'approve')->assertForbidden();
        $this->decide($this->hr, 1, 'approve')->assertOk();
        $this->assertSame(['approved', 480], [$status(), $this->day('2026-12-14')['work_minutes']]);
        $this->assertSame([['P' => 1], 240, 0], [$this->month()['leaves'], $this->month()['credited'], $this->month()['requests_pending']]);

        // Hủy phải có lý do, sau đó hết tính.
        $this->decide($this->staff, 1, 'withdraw')->assertForbidden();
        $this->decide($this->hr2, 1, 'cancel')->assertJsonValidationErrors('note');
        $this->decide($this->hr2, 1, 'cancel', 'Vẫn đi làm')->assertOk();
        $this->assertSame(['cancelled', 240], [$status(), $this->day('2026-12-14')['work_minutes']]);
        $this->assertSame([[1, 'approve'], [2, 'approve'], [null, 'cancel']], LuotDuyet::orderBy('id')->get()->map(fn ($a) => [$a->level, $a->decision])->all());
    }

    public function test_reject_withdraw_and_send_again(): void
    {
        $this->send($this->staff, self::LEAVE)->assertCreated();
        $this->send($this->staff, self::LEAVE)->assertJsonValidationErrors('session');
        $this->decide($this->evaluator, 1, 'reject')->assertJsonValidationErrors('note');
        $this->decide($this->evaluator, 1, 'reject', 'Thiếu người')->assertOk();
        $this->decide($this->evaluator, 1, 'approve')->assertForbidden();
        $this->send($this->staff, self::LEAVE)->assertCreated();
        $this->decide($this->evaluator, 2, 'withdraw')->assertForbidden();
        $this->decide($this->staff, 2, 'withdraw')->assertOk();
        $this->assertSame(['rejected', 'withdrawn'], DonTu::orderBy('id')->pluck('status')->all());
        $this->send($this->staff, self::LEAVE)->assertCreated();
    }

    public function test_nobody_approves_own_or_out_of_scope(): void
    {
        // Người chấm và Nhân sự gửi đơn của chính mình: không có người chấm nên thẳng cấp 2.
        $this->send($this->evaluator, self::LEAVE)->assertCreated();
        $this->send($this->hr, self::LEAVE)->assertCreated();
        $this->assertSame(['level2', 'level2'], DonTu::orderBy('id')->pluck('status')->all());
        $this->decide($this->evaluator, 1, 'approve')->assertForbidden();
        $this->decide($this->hr, 2, 'approve')->assertForbidden();
        $this->decide($this->account('hr'), 2, 'approve')->assertForbidden(); // tài khoản chưa gắn nhân viên
        $this->decide($this->hr2, 2, 'approve')->assertOk();
        $this->decide($this->hr, 2, 'cancel', 'Tự hủy')->assertForbidden();

        // Người không liên quan không xem, không gửi hộ được.
        $this->signIn($this->staff)->getJson('/api/requests/1')->assertForbidden();
        $this->signIn($this->staff)->getJson('/api/requests?view=all')->assertForbidden();
        $this->signIn($this->staff)->getJson('/api/requests/options?employee_id=1')->assertForbidden();
        $this->send($this->staff, ['employee_id' => 1, 'date' => '2026-12-15'] + self::LEAVE)->assertForbidden();
        $this->signIn($this->staff)->getJson('/api/requests?month=2026-12')->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_same_person_cannot_approve_both_levels(): void
    {
        NhanVien::whereKey(2)->update(['evaluator_id' => 3]);
        $this->send($this->staff, self::LEAVE)->assertCreated();
        $this->decide($this->hr, 1, 'approve')->assertOk();
        $this->decide($this->hr, 1, 'approve')->assertForbidden();
        $this->decide($this->hr2, 1, 'approve')->assertOk();
        // Bỏ người chấm ABC giữa chừng thì đơn chuyển cho Nhân sự.
        $this->send($this->staff, ['date' => '2026-12-15'] + self::LEAVE)->assertCreated();
        NhanVien::whereKey(2)->update(['evaluator_id' => null]);
        $this->decide($this->hr, 2, 'approve')->assertOk();
        $this->assertSame('approved', DonTu::find(2)->status);
    }

    public function test_hr_enters_for_someone(): void
    {
        $this->send($this->hr, ['employee_id' => 2] + self::LEAVE)->assertCreated();
        $this->assertSame('level1', DonTu::first()->status);
        $this->signIn($this->evaluator)->getJson('/api/requests?view=todo')->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.entered_by', 'hr')->assertJsonPath('rows.0.actions', ['approve', 'reject']);
        $this->signIn($this->hr)->getJson('/api/requests?view=todo')->assertJsonCount(0, 'rows');
        $this->signIn($this->hr)->getJson('/api/requests?view=all&month=2026-12&q=12')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.status_text', 'Chờ Người 1 duyệt');
        $this->evaluator->update(['is_active' => false]);
        $this->signIn($this->hr)->getJson('/api/requests?view=all&month=2026-12')->assertJsonPath('rows.0.status_text', 'Chờ Người 1 duyệt (người này chưa có tài khoản)');
    }

    public function test_weekly_rest_has_one_level_and_must_be_early(): void
    {
        $off = ['leave_type' => 'off'] + self::LEAVE;
        $this->send($this->staff, ['date' => '2026-12-10'] + $off)->assertJsonValidationErrors('date'); // buổi sáng đã qua
        $this->send($this->staff, ['date' => '2026-12-10', 'session' => 'pm'] + $off)->assertCreated();
        $this->send($this->staff, ['session' => 'all'] + $off)->assertCreated();
        $this->assertSame(['am', 'pm'], DonTu::where('date', '2026-12-14')->orderBy('id')->pluck('session')->all());
        $this->decide($this->evaluator, 2, 'approve')->assertOk();
        $this->assertSame('approved', DonTu::find(2)->status);
        $day = $this->day('2026-12-14');
        $this->assertSame(['leave', 'off', 0], [$day['sessions']['am']['status'], $day['sessions']['am']['leave'], $day['work_minutes']]);
        // Sáng Chủ nhật không có lịch.
        $this->send($this->staff, ['date' => '2026-12-13'] + $off)->assertJsonValidationErrors('session');
    }

    public function test_overtime_counts_declared_minutes_present(): void
    {
        $this->punches('2026-12-09', '07:00', '11:00', '13:00', '18:40');
        $data = ['kind' => 'overtime', 'date' => '2026-12-09', 'from' => '17:00', 'to' => '19:00'];
        $this->send($this->staff, $data)->assertCreated();
        // Người duyệt thấy trước số phút được công nhận, bảng công thì chưa đổi.
        $this->signIn($this->evaluator)->getJson('/api/requests/1')->assertOk()->assertJsonPath('day.overtime.minutes', 100)->assertJsonPath('exempt_and_overtime', false);
        $this->assertNull($this->day('2026-12-09')['overtime']);
        $this->send($this->staff, ['from' => '18:00', 'to' => '20:00'] + $data)->assertJsonValidationErrors('from');
        $this->send($this->staff, ['from' => '20:00', 'to' => '19:00'] + $data)->assertJsonValidationErrors('to');
        $this->send($this->staff, ['kind' => 'exempt', 'date' => '2026-12-09', 'session' => 'am', 'fault' => 'late'])->assertCreated();
        $this->signIn($this->evaluator)->getJson('/api/requests/1')->assertJsonPath('exempt_and_overtime', true);
        $this->decide($this->evaluator, 1, 'approve')->assertOk();
        $this->decide($this->hr, 1, 'approve')->assertOk();
        $this->assertSame([100, 100], [$this->day('2026-12-09')['overtime']['minutes'], $this->month()['outside']]);
    }

    public function test_missing_punch_is_added_without_touching_punches(): void
    {
        $this->punches('2026-12-09', '07:00', '13:00', '17:00');
        $this->assertSame('missing', $this->day('2026-12-09')['sessions']['am']['status']);
        $this->send($this->staff, ['kind' => 'punch', 'date' => '2026-12-10', 'from' => '12:30'])->assertJsonValidationErrors('from');
        $this->approved(['kind' => 'punch', 'date' => '2026-12-09', 'from' => '11:00']);
        $day = $this->day('2026-12-09');
        $this->assertSame(['ok', 480, ['11:00']], [$day['sessions']['am']['status'], $day['work_minutes'], $day['corrections']]);
        $this->assertSame(3, LuotCham::count());
    }

    public function test_one_session_exemption(): void
    {
        $this->punches('2026-12-09', '07:10', '10:50', '13:10', '17:00');
        $this->approved(['kind' => 'exempt', 'date' => '2026-12-09', 'session' => 'am', 'fault' => 'late']);
        $this->approved(['kind' => 'exempt', 'date' => '2026-12-09', 'session' => 'am', 'fault' => 'early']);
        $sessions = $this->day('2026-12-09')['sessions'];
        $this->assertSame(['exempt', 'exempt', 'heavy'], [$sessions['am']['late_level'], $sessions['am']['early_level'], $sessions['pm']['late_level']]);
        $this->assertSame(1, $this->month()['heavy']);
    }

    private function comp(string $type, string $from, string $date, string $session = 'pm'): array
    {
        return ['kind' => 'comp', 'source_type' => $type, 'source_date' => $from, 'date' => $date, 'session' => $session];
    }

    public function test_compensation_for_duty(): void
    {
        foreach (['2026-11-30', '2026-12-12', '2026-12-14', '2026-12-31'] as $date) {
            CaTruc::create(['employee_id' => 2, 'date' => $date]);
        }
        NhanVien::whereKey(2)->update(['hired_on' => '2026-11-16']);
        $this->punches('2026-11-30', '07:00', '11:00', '13:00', '17:00');
        $this->punches('2026-12-01', '07:00', '11:00', '13:00', '17:00');
        // Ca 30/11 dùng trong tháng 12. Ca 12/12 ra Chủ nhật, ca 31/12 ra tháng 1: không có trong tháng 12.
        $sources = $this->signIn($this->staff)->getJson('/api/requests/options?month=2026-12')->assertOk()->json('sources');
        $this->assertSame(['2026-11-30', '2026-12-14'], collect($sources)->where('type', 'duty')->pluck('date')->values()->all());

        $this->send($this->staff, $this->comp('duty', '2026-12-12', '2026-12-15'))->assertJsonValidationErrors('source_date');
        $this->send($this->staff, $this->comp('duty', '2026-11-30', '2027-01-04'))->assertJsonValidationErrors('source_date'); // hết tháng thì mất
        $this->send($this->staff, $this->comp('duty', '2026-12-14', '2026-12-11'))->assertJsonValidationErrors('date');
        $this->send($this->staff, $this->comp('duty', '2026-11-30', '2026-12-09'))->assertJsonValidationErrors('date'); // đã qua
        $this->send($this->staff, $this->comp('duty', '2026-11-30', '2026-12-11', 'all'))->assertJsonValidationErrors('source_date'); // một ca một buổi
        $this->approved($this->comp('duty', '2026-11-30', '2026-12-11'));
        $this->send($this->staff, $this->comp('duty', '2026-11-30', '2026-12-16'))->assertJsonValidationErrors('source_date'); // dùng rồi
        $this->approved($this->comp('duty', '2026-12-14', '2026-12-15'));

        // Ca 14/12 không trực: buổi nghỉ 15/12 mất giờ. Ca 30/11 đã trực: vẫn được cộng, dù chỉ xem một ngày.
        $this->travelTo('2026-12-20 12:00:00');
        $good = $this->day('2026-12-11');
        $this->assertSame(['comp_duty', 240], [$good['sessions']['pm']['leave'], $good['sessions']['pm']['minutes']]);
        $bad = $this->day('2026-12-15');
        $this->assertSame(['comp_unearned', 0, ['comp_unearned']], [$bad['sessions']['pm']['leave'], $bad['work_minutes'], $bad['notes']]);
        $this->assertSame(['comp_duty' => 1, 'comp_unearned' => 1], $this->month()['leaves']);
    }

    public function test_compensation_for_sunday_afternoon(): void
    {
        $this->punches('2026-12-06', '13:00', '17:00');
        $this->approved($this->comp('sunday', '2026-12-06', '2026-12-11', 'am'));
        $this->assertSame(240, $this->day('2026-12-11')['sessions']['am']['minutes']);
        $this->send($this->staff, $this->comp('sunday', '2026-12-07', '2026-12-12', 'am'))->assertJsonValidationErrors('source_date');
    }

    public function test_holiday_gives_rest_or_overtime_but_not_both(): void
    {
        $this->send($this->staff, ['kind' => 'holiday', 'date' => '2026-12-08'])->assertJsonValidationErrors('date');
        NgayLich::insert([['date' => '2026-12-08', 'is_holiday' => true], ['date' => '2026-12-09', 'is_holiday' => true]]);
        $this->punches('2026-12-08', '07:00', '11:00');
        $this->punches('2026-12-09', '07:00', '11:00', '13:00', '17:00');

        // Làm một buổi thì bù một buổi, không cộng giờ.
        $this->send($this->staff, $this->comp('holiday', '2026-12-08', '2026-12-11', 'all'))->assertJsonValidationErrors('source_date');
        $this->approved($this->comp('holiday', '2026-12-08', '2026-12-11'));
        $this->send($this->staff, ['kind' => 'holiday', 'date' => '2026-12-08'])->assertJsonValidationErrors('date');
        $this->assertSame(1, $this->month()['holiday_unchosen']);

        $this->approved(['kind' => 'holiday', 'date' => '2026-12-09']);
        $this->send($this->staff, $this->comp('holiday', '2026-12-09', '2026-12-12'))->assertJsonValidationErrors('source_date');
        $month = $this->month();
        $this->assertSame([480, 0, 240, 0], [$month['holiday_overtime'], $month['holiday_unchosen'], $month['total'], $month['credited']]);
    }

    public function test_requests_are_validated(): void
    {
        $this->send($this->staff, ['kind' => 'sai', 'date' => 'x'])->assertJsonValidationErrors(['kind', 'date']);
        foreach (['leave' => ['session', 'leave_type'], 'comp' => ['session', 'source_type', 'source_date'], 'overtime' => ['from', 'to'], 'punch' => ['from'], 'exempt' => ['session', 'fault']] as $kind => $fields) {
            $this->send($this->staff, ['kind' => $kind, 'date' => '2026-12-14'])->assertJsonValidationErrors($fields);
        }
        $this->send($this->staff, ['date' => '2026-11-10'] + self::LEAVE)->assertJsonValidationErrors('session');
        $this->send($this->account('employee'), self::LEAVE)->assertUnprocessable();
        $this->assertSame(0, DonTu::count());
    }
}
