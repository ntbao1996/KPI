<?php

namespace Tests\Feature;

use App\Http\Middleware\DaDangNhap;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class NghiViecTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 12:00:00');
        foreach ([1, 2, 3, 4] as $id) {
            NhanVien::create(['hr_id' => $id, 'name' => "Người {$id}"]);
        }
        NhanVien::whereKey(2)->update(['evaluator_id' => 3]);
        $this->admin = $this->account('admin', 1, ['username' => 'sep']);
        $this->staff = $this->account('employee', 2, ['username' => 'an']);
    }

    private function leave(User $by, int $id, ?string $date)
    {
        return $this->signIn($by)->putJson("/api/employees/{$id}", ['name' => "Người {$id}", 'left_on' => $date]);
    }

    private function login(string $username)
    {
        Auth::forgetGuards();

        return $this->postJson('/api/auth/login', ['username' => $username, 'password' => 'mat-khau-thu']);
    }

    private function state(string $username): array
    {
        return $this->signIn($this->admin)->getJson('/api/accounts')->assertOk()->collect('accounts')->firstWhere('username', $username);
    }

    public function test_account_locks_after_the_last_day_and_opens_again(): void
    {
        $this->leave($this->admin, 2, '2026-12-10')->assertOk()->assertJsonPath('message', 'Đã lưu Người 2. Tài khoản an sẽ tự khóa sau ngày 10/12/2026.');
        $this->login('an')->assertOk();
        $this->assertNull($this->state('an')['left_on']);

        $session = [DaDangNhap::SESSION_KEY => $this->staff->passwordMark()];
        $this->travelTo('2026-12-11 00:00:01');
        $this->actingAs($this->staff)->withSession($session)->getJson('/api/auth/me')->assertUnauthorized();
        $this->login('an')->assertUnprocessable();
        $this->assertGuest();
        $this->assertSame('2026-12-10', $this->state('an')['left_on']);
        $this->signIn($this->admin)->postJson("/api/accounts/{$this->staff->id}/password")->assertUnprocessable();

        $this->leave($this->admin, 2, null)->assertOk();
        $this->login('an')->assertOk();
    }

    public function test_admin_lock_stays_when_the_person_returns(): void
    {
        $this->staff->update(['is_active' => false]);
        $this->leave($this->admin, 2, '2026-12-01')->assertOk()->assertJsonPath('message', 'Đã lưu Người 2. Tài khoản an đã khóa.');
        $this->leave($this->admin, 2, null)->assertOk();
        $this->login('an')->assertUnprocessable();
    }

    public function test_nobody_locks_self_and_only_admin_locks_admin(): void
    {
        $hr = $this->account('hr', 4, ['username' => 'nhansu']);
        $this->leave($this->admin, 1, '2026-12-01')->assertJsonValidationErrors('left_on');
        $this->leave($hr, 4, '2026-12-31')->assertJsonValidationErrors('left_on');
        $this->leave($hr, 1, '2026-12-01')->assertJsonValidationErrors('left_on');
        $this->leave($hr, 1, null)->assertOk(); // không đổi trạng thái thì vẫn sửa được thông tin khác
        $this->leave($hr, 2, '2026-12-01')->assertOk();
        $this->leave($this->admin, 4, '2026-12-01')->assertOk();
    }

    public function test_saving_without_the_field_keeps_the_status(): void
    {
        NhanVien::whereKey(1)->update(['left_on' => '2026-12-31']);
        $hr = $this->account('hr', 4, ['username' => 'nhansu']);
        $this->signIn($hr)->putJson('/api/employees/1', ['name' => 'Người 1'])->assertOk();
        $this->assertSame('2026-12-31', NhanVien::find(1)->left_on->format('Y-m-d'));
    }

    public function test_account_cannot_move_to_someone_who_left(): void
    {
        NhanVien::whereKey(3)->update(['left_on' => '2026-12-01']);
        $this->signIn($this->admin)->putJson("/api/accounts/{$this->admin->id}", ['name' => 'Sếp', 'role' => 'admin', 'employee_id' => 3, 'is_active' => true])->assertJsonValidationErrors('employee_id');
        $this->postJson('/api/accounts', ['username' => 'moi', 'name' => 'Mới', 'role' => 'employee', 'employee_id' => 3])->assertJsonValidationErrors('employee_id');
    }

    public function test_requests_skip_an_evaluator_who_left(): void
    {
        $hr = $this->account('hr', 4, ['username' => 'nhansu']);
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => 2, 'weekday' => 1, 'session' => 'am', 'kind' => 'normal', 'starts_min' => 420, 'ends_min' => 660]);
        $entry = ['kind' => 'leave', 'date' => '2026-12-14', 'session' => 'am', 'leave_type' => 'P', 'reason' => 'Việc nhà'];
        $this->signIn($this->staff)->postJson('/api/requests', $entry)->assertCreated();
        $todo = fn () => $this->signIn($hr)->getJson('/api/requests?view=todo')->assertOk()->json('rows');
        $this->assertSame([], $todo());

        NhanVien::whereKey(3)->update(['left_on' => '2026-12-09']);
        $this->assertSame('Chờ Nhân sự duyệt', $todo()[0]['status_text']);
        $this->postJson('/api/requests/'.$todo()[0]['id'].'/decide', ['decision' => 'approve'])->assertOk();
    }

    public function test_list_filters_by_status_and_email(): void
    {
        NhanVien::whereKey(2)->update(['left_on' => '2026-12-09', 'email' => 'an@example.com']);
        NhanVien::whereKey(3)->update(['left_on' => '2026-12-10']);
        $ids = fn (string $show) => $this->signIn($this->admin)->getJson("/api/employees?show={$show}")->assertOk()->collect('employees')->pluck('id')->all();
        $this->assertSame([2], $ids('left'));
        $this->assertSame([1, 3, 4], $ids('working'));
        $this->assertSame([1, 3, 4], $ids('no_email'));
    }
}
