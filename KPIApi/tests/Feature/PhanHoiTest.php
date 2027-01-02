<?php

namespace Tests\Feature;

use App\Models\ChotThang;
use App\Models\DotLich;
use App\Models\KhoaPhong;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\PhanHoi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhanHoiTest extends TestCase
{
    use RefreshDatabase;

    private const LATE = ['date' => '2027-01-06', 'session' => 'am', 'kind' => 'late'];

    private User $staff;

    private User $head;

    private User $hr;

    /** Người 1 khoa A trễ 20 phút ngày 06/01 và về sớm 10 phút ngày 13/01; 2 là trưởng khoa A; 3 là nhân sự ở khoa B. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-20 12:00:00');
        [$a, $b] = [KhoaPhong::create(['name' => 'Khoa A']), KhoaPhong::create(['name' => 'Khoa B'])];
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach ([1 => $a, 2 => $a, 3 => $b] as $id => $department) {
            NhanVien::create(['code' => "1{$id}", 'name' => "Người {$id}", 'department_id' => $department->id]);
            LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $id, 'weekday' => 3, 'session' => 'am', 'kind' => 'normal', 'starts_min' => 420, 'ends_min' => 660]);
        }
        $a->update(['head_id' => 2]);
        $device = MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        foreach (['11' => ['2026-12-30 07:20', '2026-12-30 11:00', '2027-01-06 07:20', '2027-01-06 11:00', '2027-01-13 07:00', '2027-01-13 10:50'], '12' => ['2027-01-06 07:30', '2027-01-06 11:00'], '13' => ['2027-01-06 07:30', '2027-01-06 11:00']] as $code => $times) {
            foreach ($times as $at) {
                LuotCham::insert(['device_id' => $device->id, 'code' => $code, 'punched_at' => "{$at}:00"]);
            }
        }
        [$this->staff, $this->head, $this->hr] = [$this->account('employee', 1), $this->account('employee', 2), $this->account('hr', 3)];
    }

    private function as(User $user): static
    {
        return $this->signIn($user->fresh());
    }

    private function reply(string $reason = 'Xe hỏng', array $fault = self::LATE)
    {
        return $this->as($this->staff)->postJson('/api/timesheets/notices/reply', ['reason' => $reason] + $fault);
    }

    private function decide(User $user, string $decision, ?string $note = 'Đã xác minh', array $fault = self::LATE, int $employee = 1)
    {
        return $this->as($user)->postJson('/api/timesheets/notices/decide', ['employee_id' => $employee, 'decision' => $decision, 'note' => $note] + $fault);
    }

    private function rows(User $user, string $view): array
    {
        return $this->as($user)->getJson("/api/timesheets/notices?view={$view}&month=2027-01")->assertOk()->json('rows');
    }

    private function badge(User $user): array
    {
        return array_values($this->as($user)->getJson('/api/timesheets/notices/count')->assertOk()->json());
    }

    /** @return array{string, int} mức trễ của ngày 06/01 và số lỗi trong tháng */
    private function outcome(): array
    {
        $month = $this->as($this->hr)->getJson('/api/timesheets/monthly/1?month=2027-01')->assertOk()->json('result');

        return [$this->getJson('/api/timesheets?from=2027-01-06&to=2027-01-06&q=11')->json('rows.0.sessions.am.late_level'), $month['light'] + $month['heavy']];
    }

    public function test_employee_is_notified_and_replies(): void
    {
        $this->assertSame([2, 0], $this->badge($this->staff));
        $rows = $this->rows($this->staff, 'mine');
        $this->assertSame([['2027-01-13', 'early', 10, '11:00', '10:50'], ['2027-01-06', 'late', 20, '07:00', '07:20']], array_map(fn ($r) => [$r['date'], $r['kind'], $r['minutes'], $r['due'], $r['at']], $rows));
        $this->assertSame([true, 'Trễ nặng'], [$rows[1]['is_new'], $rows[1]['label']]);
        $this->getJson('/api/timesheets/notices?month=2026-12')->assertJsonCount(0, 'rows'); // trước ngày bắt đầu
        $this->postJson('/api/timesheets/notices/seen', ['month' => '2027-01'])->assertOk();
        $this->assertSame([0, 0], $this->badge($this->staff));

        $this->reply('')->assertJsonValidationErrors('reason');
        $this->reply('x', ['date' => '2026-12-30'] + self::LATE)->assertUnprocessable();
        $this->reply('x', ['session' => 'pm'] + self::LATE)->assertUnprocessable();
        $this->reply('x', ['kind' => 'early'] + self::LATE)->assertUnprocessable();
        $this->reply()->assertOk();
        $this->reply('Xe hỏng giữa đường')->assertOk();
        $this->assertSame([1, 1, 0], [$this->badge($this->head)[1], $this->badge($this->hr)[1], $this->badge($this->staff)[0]]);
        $this->assertSame(['Xe hỏng giữa đường'], array_column($this->rows($this->head, 'todo'), 'reason'));

        $this->as($this->staff)->postJson('/api/timesheets/notices/withdraw', self::LATE)->assertOk();
        $this->postJson('/api/timesheets/notices/withdraw', self::LATE)->assertUnprocessable();
        $this->assertSame([], $this->rows($this->head, 'todo'));
        $this->assertSame(['Phản hồi', 'Phản hồi', 'Rút phản hồi'], array_column(PhanHoi::whereNotNull('history')->first()->history, 'action'));
        $this->as($this->account('employee'))->postJson('/api/timesheets/notices/reply', ['reason' => 'x'] + self::LATE)->assertUnprocessable();
    }

    public function test_waiving_removes_the_fault_and_can_be_undone(): void
    {
        $this->assertSame(['heavy', 2], $this->outcome());
        $this->decide($this->head, 'kept')->assertUnprocessable(); // chưa có phản hồi
        $this->decide($this->head, 'waived', null)->assertJsonValidationErrors('note');
        $this->decide($this->head, 'waived')->assertOk(); // không cần chờ phản hồi
        $this->assertSame(['waived', 1], $this->outcome());
        $this->decide($this->hr, 'waived')->assertUnprocessable();
        $this->reply()->assertUnprocessable();
        $mine = $this->rows($this->staff, 'mine')[1];
        $this->assertSame(['waived', 'Đã xác minh', true, 20], [$mine['decision'], $mine['note'], $mine['is_new'], $mine['minutes']]);
        $this->assertSame([['2027-01-06', 'Người 1']], array_map(fn ($r) => [$r['date'], $r['name']], $this->rows($this->hr, 'done')));

        $this->decide($this->hr, 'undo', null)->assertOk();
        $this->decide($this->hr, 'undo', null)->assertUnprocessable();
        $this->assertSame(['heavy', 2], $this->outcome());

        $this->reply()->assertOk();
        $this->decide($this->head, 'kept', 'Không đúng')->assertOk();
        $this->assertSame(['heavy', 2], $this->outcome());
        $this->assertSame([], $this->rows($this->hr, 'todo'));
        $this->decide($this->head, 'waived', 'x', ['date' => '2027-01-13', 'kind' => 'early'] + self::LATE)->assertOk();
        $this->assertSame(['heavy', 1], $this->outcome());
    }

    public function test_who_may_decide(): void
    {
        $other = $this->account('employee', null);
        $admin = $this->account('admin');
        $this->decide($this->staff, 'waived')->assertForbidden(); // của mình
        $this->decide($this->head, 'waived', 'x', self::LATE, 2)->assertForbidden(); // trưởng khoa cũng không tự xử lý
        $this->decide($this->head, 'waived', 'x', self::LATE, 3)->assertForbidden(); // khác khoa
        $this->decide($this->hr, 'waived', 'x', self::LATE, 3)->assertForbidden();
        $this->decide($other, 'waived')->assertForbidden();
        $this->decide($admin, 'waived')->assertForbidden(); // chưa gắn nhân viên
        $this->decide($this->hr, 'waived', 'x', self::LATE, 2)->assertOk();

        $this->reply();
        $this->assertSame([], $this->rows($this->staff, 'todo'));
        $this->as($this->staff)->getJson('/api/timesheets/notices')->assertJsonPath('reviewer', false);
        $this->as($this->head)->getJson('/api/timesheets/notices')->assertJsonPath('reviewer', true);
        $between = fn (User $user) => $this->as($user)->getJson('/api/timesheets/notices/between?from=2027-01-01&to=2027-01-20')->assertOk()->json();
        $this->assertSame([[1], [1, 2], []], [$between($this->head)['decidable'], $between($this->hr)['decidable'], $between($this->staff)['decidable']]);
        $this->assertSame([1, 2, 1], [count($between($this->staff)['rows']), count($between($this->head)['rows']), count(array_filter($between($this->hr)['rows'], fn ($r) => $r['decision'] === 'waived'))]);
        // Trưởng khoa xem được bảng công người trong khoa.
        $this->assertSame(['Người 1', 'Người 2'], array_values(array_unique(array_column($this->as($this->head)->getJson('/api/timesheets?from=2027-01-06&to=2027-01-06')->json('rows'), 'name'))));
        KhoaPhong::first()->update(['head_id' => null]);
        $this->decide($this->head, 'waived')->assertForbidden();
    }

    public function test_closed_month_and_vanished_fault(): void
    {
        $this->reply()->assertOk();
        $this->as($this->hr)->getJson('/api/closings/2027-01/check')->assertOk()->assertJsonPath('warnings.0.name', 'Phản hồi trễ, sớm');
        ChotThang::create(['month' => '2027-01', 'version' => 1, 'closed_by' => 1, 'closed_at' => now()]);
        $this->decide($this->head, 'waived')->assertJsonValidationErrors('date');
        $this->reply()->assertJsonValidationErrors('date');
        $this->assertSame([0, 0], $this->badge($this->head));
        ChotThang::query()->delete();

        LuotCham::where('punched_at', '2027-01-06 07:20:00')->where('code', '11')->update(['punched_at' => '2027-01-06 07:00:00']);
        $this->assertSame([], $this->rows($this->head, 'todo'));
        $this->decide($this->head, 'waived')->assertUnprocessable();
    }

    public function test_own_month_shows_only_the_signed_in_person(): void
    {
        $mine = fn (User $user, string $month = '2027-01') => $this->as($user)->getJson("/api/timesheets/mine?month={$month}&employee_id=2")->assertOk();
        $mine($this->staff)->assertJsonPath('employee', ['name' => 'Người 1', 'code' => '11', 'job_title' => null, 'department' => 'Khoa A'])->assertJsonPath('result.heavy', 2)->assertJsonPath('closed', false)
            ->assertJsonPath('days.2027-01-06.punches', ['07:20', '11:00'])->assertJsonPath('days.2027-01-27.sessions.am.status', 'pending')->assertJsonMissingPath('result.faults');
        $mine($this->account('employee'))->assertJsonPath('employee', null)->assertJsonPath('result', null);
        NhanVien::create(['name' => 'Người 4']);
        $mine($this->account('employee', 4))->assertJsonPath('employee.name', 'Người 4')->assertJsonPath('result', null);
        $closing = ChotThang::create(['month' => '2027-01', 'version' => 1, 'closed_by' => 1, 'closed_at' => now()]);
        $closing->results()->create(['employee_id' => 1, 'code' => '11', 'name' => 'Người 1', 'result' => ['total' => 99, 'faults' => []], 'days' => []]);
        $mine($this->staff)->assertJsonPath('closed', true)->assertJsonPath('result', ['total' => 99]);
        $mine($this->hr)->assertJsonPath('result', null);
    }

    public function test_department_head_is_chosen_in_departments(): void
    {
        $this->as($this->hr)->getJson('/api/departments')->assertOk()->assertJsonPath('rows.0.head_name', 'Người 2')->assertJsonCount(3, 'people');
        $this->putJson('/api/departments/2', ['name' => 'Khoa B', 'head_id' => 3])->assertOk();
        $this->putJson('/api/departments/2', ['name' => 'Khoa B'])->assertOk(); // không gửi thì giữ nguyên
        $this->assertSame(3, KhoaPhong::find(2)->head_id);
        $this->putJson('/api/departments/2', ['name' => 'Khoa B', 'head_id' => ''])->assertOk();
        $this->assertNull(KhoaPhong::find(2)->head_id);
        NhanVien::find(1)->update(['left_on' => '2027-01-10']);
        foreach ([1, 99, 'x'] as $bad) {
            $this->putJson('/api/departments/2', ['name' => 'Khoa B', 'head_id' => $bad])->assertJsonValidationErrors('head_id');
        }
        $this->as($this->account('employee', null, ['permissions' => ['departments.view']]))->getJson('/api/departments')->assertJsonPath('people', []);
    }
}
