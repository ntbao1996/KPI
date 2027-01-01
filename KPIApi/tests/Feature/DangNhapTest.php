<?php

namespace Tests\Feature;

use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DangNhapTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{string, string, string}> phương thức, đường dẫn, quyền cần có */
    private function endpoints(): array
    {
        $list = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || $route->uri() === 'api/auth/login') {
                continue;
            }
            $gate = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_contains($m, 'DaDangNhap:')) ?? ':none';
            $list[] = [$route->methods()[0], '/'.preg_replace('/\{\w+\}/', '999', $route->uri()), substr(strrchr($gate, ':'), 1)];
        }

        return $list;
    }

    private function login(string $username, string $password)
    {
        Auth::forgetGuards();

        return $this->postJson('/api/auth/login', ['username' => $username, 'password' => $password]);
    }

    /** Ba người: 1 chấm ABC cho 2; 3 không liên quan. */
    private function people(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach ([1 => null, 2 => 1, 3 => null] as $id => $evaluator) {
            $e = NhanVien::create(['hr_id' => $id, 'code' => "1{$id}", 'name' => "Người {$id}", 'evaluator_id' => $evaluator]);
            LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $e->id, 'weekday' => 2, 'session' => 'am', 'kind' => 'normal', 'starts_min' => 420, 'ends_min' => 660]);
        }
        NhanVien::create(['hr_id' => 4, 'name' => 'Người 4']);
    }

    public function test_every_endpoint_rejects_guests(): void
    {
        $endpoints = $this->endpoints();
        $this->assertGreaterThan(25, count($endpoints));
        foreach ($endpoints as [$method, $path]) {
            $this->assertSame(401, $this->json($method, $path)->status(), "{$method} {$path}");
        }
        $this->flushHeaders()->get('/api/punches/export')->assertUnauthorized(); // mở thẳng bằng trình duyệt
    }

    public function test_every_endpoint_checks_role(): void
    {
        $level = ['self' => 0, 'employee' => 1, 'hr' => 2, 'admin' => 3];
        foreach (['employee' => 1, 'hr' => 2] as $role => $mine) {
            $this->signIn($this->account($role));
            foreach ($this->endpoints() as [$method, $path, $need]) {
                $this->assertArrayHasKey($need, $level, "{$path} không nằm trong nhóm quyền nào");
                if ($level[$need] > $mine) {
                    $this->assertSame(403, $this->json($method, $path)->status(), "{$role}: {$method} {$path}");
                }
            }
        }
        // Vai trò của từng nhóm đường dẫn, như bảng quyền đã duyệt.
        foreach ($this->endpoints() as [, $path, $need]) {
            $expected = match (explode('/', $path)[2]) {
                'auth' => 'self', 'timesheets', 'requests' => 'employee', 'devices', 'accounts', 'api-endpoints' => 'admin',
                'closings' => str_ends_with($path, '/reopen') ? 'admin' : 'hr', default => 'hr',
            };
            $this->assertSame($expected, $need, $path);
        }
    }

    public function test_allowed_roles_get_in(): void
    {
        foreach (['hr' => ['punches', 'employees', 'departments', 'units', 'schedules', 'calendar', 'exemptions', 'timesheets'], 'admin' => ['punches', 'devices', 'accounts']] as $role => $paths) {
            $this->signIn($this->account($role));
            foreach ($paths as $path) {
                $this->getJson("/api/{$path}")->assertOk();
            }
        }
    }

    public function test_timesheets_show_only_people_in_scope(): void
    {
        $this->people();
        $seen = [
            [$this->account('employee', 2), ['Người 2'], []],
            [$this->account('employee', 1), ['Người 1', 'Người 2'], []],
            [$this->account('employee', 4), [], ['Người 4']],
            [$this->account('employee'), [], []], // chưa gắn nhân viên
            [$this->account('hr'), ['Người 1', 'Người 2', 'Người 3'], ['Người 4']],
        ];
        foreach ($seen as [$user, $names, $noCode]) {
            $this->signIn($user);
            foreach (['timesheets?from=2026-12-01&to=2026-12-01', 'timesheets/monthly?month=2026-12'] as $path) {
                $data = $this->getJson("/api/{$path}")->assertOk()->json();
                $this->assertSame([$names, $noCode], [array_column($data['rows'], 'name'), $data['no_code']], "{$user->username} {$path}");
            }
            foreach ([1, 2, 3] as $id) {
                $this->assertSame(in_array("Người {$id}", $names, true) ? 200 : 403, $this->getJson("/api/timesheets/monthly/{$id}?month=2026-12")->status(), "{$user->username} {$id}");
            }
        }
        // Tìm theo tên người khác cũng không ra.
        $this->signIn($seen[0][0]);
        $this->getJson('/api/timesheets?from=2026-12-01&to=2026-12-01&q=13')->assertJsonCount(0, 'rows');
    }

    public function test_login_logout_and_session(): void
    {
        $user = $this->account('hr');
        $this->login('HR0', 'mat-khau-thu')->assertOk()->assertJsonPath('role', 'hr')->assertJsonMissingPath('password');
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('username', 'hr0');
        $this->postJson('/api/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();

        $user->update(['is_active' => false]);
        $this->login('hr0', 'mat-khau-thu')->assertUnprocessable();
        $this->login('khong-co', 'mat-khau-thu')->assertUnprocessable();
    }

    public function test_login_is_limited(): void
    {
        $this->account('hr');
        foreach (range(1, 5) as $i) {
            $this->login('hr0', 'sai')->assertUnprocessable();
        }
        $this->login('hr0', 'mat-khau-thu')->assertTooManyRequests();
        $this->login('HR0', 'mat-khau-thu')->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->login('hr0', 'mat-khau-thu')->assertOk();
    }

    public function test_lookalike_username_cannot_dodge_the_limit(): void
    {
        $this->account('admin', null, ['username' => 'sep']);
        DB::enableQueryLog();
        foreach (['sép', "se\u{200B}p", 'ｓｅｐ'] as $name) {
            $this->login($name, 'mat-khau-thu')->assertUnprocessable()->assertJsonValidationErrors('username');
        }
        $this->assertEmpty(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'from "users" where "username"')));
        $this->login('SEP', 'mat-khau-thu')->assertOk();
    }

    public function test_actions_are_logged_without_secrets(): void
    {
        $this->account('admin', null, ['username' => 'sep']);
        $this->login('sep', 'sai-mat-khau-1')->assertUnprocessable();
        $this->login('go-nham-mat-khau', 'x')->assertUnprocessable();
        $this->login('sep', 'mat-khau-thu')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/accounts')->assertOk();
        $this->postJson('/api/accounts', ['username' => 'moi', 'name' => 'Mới', 'role' => 'hr', 'employee_id' => null])->assertOk();
        $this->get('/api/punches/export')->assertOk();
        $this->postJson('/api/auth/logout')->assertOk();

        $records = Log::channel('thao_tac')->getLogger()->getHandlers()[0]->getRecords();
        $this->assertSame([
            ['POST /api/auth/login', null, 422], ['POST /api/auth/login', null, 422], ['POST /api/auth/login', 'sep', 200],
            ['POST /api/accounts', 'sep', 200], ['GET /api/punches/export', 'sep', 200], ['POST /api/auth/logout', 'sep', 200],
        ], array_map(fn ($r) => [$r->message, $r->context['user'], $r->context['status']], $records));
        $this->assertSame('sep', $records[0]->context['login']);
        $text = json_encode($records);
        foreach (['mat-khau', 'nham'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    public function test_lock_and_reset_end_open_sessions(): void
    {
        $user = $this->account('hr');
        foreach ([['is_active' => false], ['is_active' => true, 'password' => 'mat-khau-khac']] as $change) {
            $this->login('hr0', 'mat-khau-thu')->assertOk();
            $user->update($change);
            Auth::forgetGuards();
            $this->getJson('/api/employees')->assertUnauthorized();
            $user->update(['is_active' => true]);
            Auth::forgetGuards();
            $this->getJson('/api/employees')->assertUnauthorized();
        }
        // Hạ quyền có hiệu lực ngay.
        $this->login('hr0', 'mat-khau-khac')->assertOk();
        $user->update(['role' => 'employee']);
        Auth::forgetGuards();
        $this->getJson('/api/employees')->assertForbidden();
    }

    public function test_temporary_password_must_be_changed(): void
    {
        $this->signIn($this->account('admin'));
        $temporary = $this->postJson('/api/accounts', ['username' => 'Nhan_Su', 'name' => 'A', 'role' => 'hr', 'employee_id' => null])->assertOk()->json('temporary_password');
        $this->assertStringNotContainsString($temporary, $this->getJson('/api/accounts')->getContent());

        $this->login('nhan_su', $temporary)->assertOk()->assertJsonPath('must_change_password', true);
        $this->getJson('/api/employees')->assertForbidden()->assertJsonPath('must_change_password', true);
        $change = fn (string $old, string $new, ?string $again = null) => $this->putJson('/api/auth/password', ['current_password' => $old, 'password' => $new, 'password_confirmation' => $again ?? $new]);
        $change('sai', 'mat-khau-moi')->assertJsonValidationErrors('current_password');
        $change($temporary, 'ngan')->assertJsonValidationErrors('password');
        $change($temporary, 'mat-khau-moi', 'mat-khau-mo')->assertJsonValidationErrors('password');
        $change($temporary, $temporary)->assertJsonValidationErrors('password');
        $change($temporary, 'mat-khau-moi')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/employees')->assertOk(); // phiên này đi tiếp
        $this->login('nhan_su', $temporary)->assertUnprocessable();
    }

    public function test_admin_manages_accounts(): void
    {
        $this->people();
        $admin = $this->account('admin');
        $this->signIn($admin);
        $new = ['username' => 'nguoi2', 'name' => 'Người 2', 'role' => 'employee', 'employee_id' => 2];
        $this->postJson('/api/accounts', ['employee_id' => null] + $new)->assertJsonValidationErrors('employee_id');
        $this->postJson('/api/accounts', ['username' => 'có dấu'] + $new)->assertJsonValidationErrors('username');
        $this->postJson('/api/accounts', ['role' => 'root'] + $new)->assertJsonValidationErrors('role');
        $this->postJson('/api/accounts', $new)->assertOk();
        $this->postJson('/api/accounts', ['username' => 'NGUOI2', 'employee_id' => 3] + $new)->assertJsonValidationErrors('username');
        $this->postJson('/api/accounts', ['username' => 'khac'] + $new)->assertJsonValidationErrors('employee_id');

        $user = User::firstWhere('username', 'nguoi2');
        $this->putJson("/api/accounts/{$user->id}", ['name' => 'B', 'role' => 'hr', 'employee_id' => 2, 'is_active' => false, 'username' => 'doi', 'password' => 'x'])->assertOk();
        $this->assertSame(['nguoi2', 'hr', false], array_values($user->refresh()->only(['username', 'role', 'is_active'])));
        $this->postJson("/api/accounts/{$user->id}/password")->assertOk()->assertJsonPath('username', 'nguoi2');

        // Không tự khóa, tự hạ quyền, tự đặt lại mật khẩu.
        $self = ['name' => 'Tên mới', 'role' => 'admin', 'employee_id' => null, 'is_active' => true];
        $this->putJson("/api/accounts/{$admin->id}", ['is_active' => false] + $self)->assertUnprocessable();
        $this->putJson("/api/accounts/{$admin->id}", ['role' => 'hr'] + $self)->assertUnprocessable();
        $this->postJson("/api/accounts/{$admin->id}/password")->assertUnprocessable();
        $this->putJson("/api/accounts/{$admin->id}", $self)->assertOk();
    }

    public function test_command_creates_admin(): void
    {
        $run = fn (string $name, string $password, string $again) => $this->artisan('account:create-admin', ['username' => $name, 'name' => 'Quản trị'])
            ->expectsQuestion('Mật khẩu (ít nhất 10 ký tự)', $password)->expectsQuestion('Gõ lại mật khẩu', $again);
        $run('Sep', 'ngan', 'ngan')->assertFailed()->run();
        $run('Sep', 'mat-khau-dai', 'mat-khau-dai')->assertSuccessful()->run();
        $run('sep', 'mat-khau-dai', 'mat-khau-dai')->assertFailed()->run();
        $this->login('sep', 'mat-khau-dai')->assertOk()->assertJsonPath('role', 'admin')->assertJsonPath('must_change_password', false);
    }

    public function test_only_known_web_can_send_login_cookie(): void
    {
        $from = fn (string $origin) => $this->withHeader('Origin', $origin)->getJson('/api/auth/me')->headers;
        $known = $from('http://127.0.0.1:8080');
        $this->assertSame(['http://127.0.0.1:8080', 'true'], [$known->get('Access-Control-Allow-Origin'), $known->get('Access-Control-Allow-Credentials')]);
        $this->assertNotContains($from('http://la.example')->get('Access-Control-Allow-Origin'), ['http://la.example', '*']);
        // Trang lạ gửi form đăng nhập hộ.
        $this->flushHeaders()->post('/api/auth/login', ['username' => 'a', 'password' => 'b'])->assertForbidden();
    }

    public function test_rows_without_login_cannot_sign_in(): void
    {
        $this->people();
        $holder = NhanVien::find(3)->account;
        foreach (['', '13', 'Người 3'] as $name) {
            $this->assertContains($this->login($name, '')->status(), [422]);
        }
        $this->signIn($this->account('admin'));
        $this->assertSame(1, count($this->getJson('/api/accounts')->json('accounts'))); // dòng giữ mã không hiện ở trang tài khoản
        $this->postJson("/api/accounts/{$holder->id}/password")->assertNotFound();
        $this->putJson("/api/accounts/{$holder->id}", ['name' => 'x', 'role' => 'admin', 'employee_id' => 3, 'is_active' => true])->assertNotFound();
    }

    public function test_mapping_stays_with_the_employee(): void
    {
        $this->people();
        $this->signIn($this->account('admin'));
        $holder = NhanVien::find(2)->account->id;
        $this->postJson('/api/accounts', ['username' => 'nguoi2', 'name' => 'Người 2', 'role' => 'employee', 'employee_id' => 2])->assertOk();
        $user = User::firstWhere('username', 'nguoi2');
        $this->assertSame([$holder, '12'], [$user->id, $user->code]); // dùng luôn dòng đang giữ mã

        $change = fn (?int $id, string $role) => $this->putJson("/api/accounts/{$user->id}", ['name' => 'X', 'role' => $role, 'employee_id' => $id, 'is_active' => true])->assertOk();
        $codes = fn () => NhanVien::orderBy('id')->get()->pluck('code')->all();
        $change(3, 'employee');
        $this->assertSame([['11', '12', '13', null], '13', 'nguoi2'], [$codes(), $user->refresh()->code, NhanVien::find(3)->account->username]);
        $change(null, 'hr');
        $this->assertSame([['11', '12', '13', null], null], [$codes(), $user->refresh()->code]);
        $change(4, 'hr');
        $this->assertSame([['11', '12', '13', null], 5], [$codes(), User::count()]); // bốn nhân viên và quản trị
    }
}
