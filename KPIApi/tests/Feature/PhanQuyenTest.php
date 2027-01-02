<?php

namespace Tests\Feature;

use App\Models\NhanVien;
use App\Models\User;
use App\Services\DanhMucQuyen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PhanQuyenTest extends TestCase
{
    use RefreshDatabase;

    private function with(array $permissions, ?int $employeeId = null): User
    {
        return $this->account('employee', $employeeId, ['permissions' => array_values($permissions)]);
    }

    public function test_every_endpoint_needs_exactly_its_permission(): void
    {
        $all = DanhMucQuyen::all();
        $used = [];
        $users = [];
        foreach ($this->endpoints() as [$method, $path, $need]) {
            if (in_array($need, ['self', 'employee'], true)) {
                $this->assertContains(explode('/', $path)[2], $need === 'self' ? ['auth'] : ['timesheets', 'requests'], $path);

                continue;
            }
            if ($need === 'admin') {
                $this->assertContains(explode('/', $path)[2], ['accounts', 'api-endpoints'], $path);
                $users['all'] ??= $this->with($all);
                $this->assertSame(403, $this->signIn($users['all'])->json($method, $path)->getStatusCode(), "{$method} {$path}");

                continue;
            }
            $this->assertContains($need, $all, "{$path}: quyền lạ");
            $used[$need] = true;
            // Có mọi quyền khác vẫn bị chặn; chỉ có đúng quyền này thì vào được.
            $users["-{$need}"] ??= $this->with(array_diff($all, [$need]));
            $users[$need] ??= $this->with([$need]);
            $this->assertSame(403, $this->signIn($users["-{$need}"])->json($method, $path)->getStatusCode(), "{$method} {$path} thiếu {$need}");
            $this->assertNotContains($this->signIn($users[$need])->json($method, $path)->getStatusCode(), [401, 403, 500], "{$method} {$path} có {$need}");
        }
        // Quyền trong đơn từ xét theo từng đơn, quyền xử lý phản hồi xét theo từng người, nên không nằm ở đường dẫn.
        $this->assertEqualsCanonicalizing($all, [...array_keys($used), 'requests.view', 'requests.edit', 'requests.approve', 'timesheets.waive']);
    }

    public function test_templates_keep_the_old_roles(): void
    {
        $this->assertSame([], DanhMucQuyen::template('employee'));
        $this->assertSame([], DanhMucQuyen::template('root'));
        $this->assertEqualsCanonicalizing(['timesheets.reopen', 'timesheets.rules', 'timesheets.marks', 'employees.device', 'schedules.override', 'devices.view', 'devices.edit', 'devices.delete', 'devices.sync'], array_values(array_diff(DanhMucQuyen::all(), DanhMucQuyen::template('hr'))));
        $this->signIn($this->account('hr'))->getJson('/api/auth/me')->assertJsonPath('permissions', DanhMucQuyen::template('hr'));
    }

    public function test_request_permissions(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        foreach ([1, 2, 3, 4] as $id) {
            NhanVien::create(['hr_id' => $id, 'name' => "Người {$id}"]);
        }
        $entry = ['kind' => 'overtime', 'date' => '2026-12-19', 'from' => '17:00', 'to' => '18:00', 'reason' => 'Việc gấp'];
        [$view, $edit, $approve] = [$this->with(['requests.view'], 1), $this->with(['requests.view', 'requests.edit'], 2), $this->with(['requests.view', 'requests.approve'], 3)];

        $this->signIn($view)->postJson('/api/requests', ['employee_id' => 4] + $entry)->assertForbidden();
        $this->signIn($approve)->postJson('/api/requests', ['employee_id' => 4] + $entry)->assertForbidden();
        $this->signIn($edit)->postJson('/api/requests', ['employee_id' => 4] + $entry)->assertCreated();
        $this->assertCount(4, $this->getJson('/api/requests/options')->json('people'));
        $this->assertSame([], $this->signIn($view)->getJson('/api/requests/options')->json('people'));

        $this->getJson('/api/requests?view=all&month=2026-12')->assertJsonCount(1, 'rows');
        $this->getJson('/api/requests/1')->assertOk()->assertJsonPath('entry.actions', []);
        $this->signIn($this->with([], 4)->fresh())->getJson('/api/requests?view=all')->assertForbidden();
        foreach ([$view, $edit] as $user) {
            $this->signIn($user)->postJson('/api/requests/1/decide', ['decision' => 'approve'])->assertForbidden();
        }
        $this->signIn($approve)->getJson('/api/requests?view=todo')->assertJsonCount(1, 'rows');
        $this->postJson('/api/requests/1/decide', ['decision' => 'approve'])->assertOk();
    }

    public function test_timesheets_of_everyone(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        foreach ([1, 2] as $id) {
            NhanVien::create(['hr_id' => $id, 'code' => "1{$id}", 'name' => "Người {$id}"]);
        }
        $count = fn (User $user) => count($this->signIn($user)->getJson('/api/timesheets/monthly?month=2026-12')->assertOk()->json('rows'));
        $this->assertSame([2, 1], [$count($this->with(['timesheets.view'], 1)), $count($this->with(['punches.view'], 2))]);
    }

    public function test_admin_ticks_permissions(): void
    {
        NhanVien::create(['hr_id' => 1, 'name' => 'Người 1']);
        $this->signIn($this->account('admin', null, ['username' => 'sep']));
        $body = ['name' => 'A', 'role' => 'employee', 'employee_id' => 1, 'is_active' => true];
        foreach ([['la.view'], ['accounts.view'], ['employees.view', 'employees.view'], [['x']], 'employees.view'] as $bad) {
            $this->postJson('/api/accounts', ['username' => 'a', 'permissions' => $bad] + $body)->assertUnprocessable();
        }
        $this->postJson('/api/accounts', ['username' => 'a', 'permissions' => ['employees.edit']] + $body)->assertOk();
        $user = User::firstWhere('username', 'a');
        $this->assertSame(['employees.view', 'employees.edit'], $user->permissions); // tự thêm quyền xem

        $put = fn (array $change) => $this->putJson("/api/accounts/{$user->id}", $change + $body)->assertOk() && $user->refresh();
        $put([]); // không gửi quyền thì giữ nguyên
        $this->assertSame(['employees.view', 'employees.edit'], $user->permissionList());
        $put(['permissions' => []]);
        $this->assertSame([], $user->permissionList());
        $put(['role' => 'hr']); // đổi vai trò mà không tick thì theo mẫu
        $this->assertSame(DanhMucQuyen::template('hr'), $user->permissionList());
        $put(['role' => 'hr', 'permissions' => []]); // bỏ hết thì không còn gì, không quay về mẫu
        $this->assertSame([], $user->permissionList());
        $put(['role' => 'admin', 'permissions' => ['units.view']]);
        $this->assertSame([null, DanhMucQuyen::all()], [$user->permissions, $user->permissionList()]);

        $logs = array_values(array_filter(Log::channel('thao_tac')->getLogger()->getHandlers()[0]->getRecords(), fn ($r) => $r->message === 'Đổi quyền'));
        $this->assertCount(5, $logs); // lần lưu không đổi gì thì không ghi
        $this->assertSame(['user' => 'sep', 'account' => 'a', 'role' => 'employee', 'added' => ['Nhân viên: Xem', 'Nhân viên: Thêm, sửa'], 'removed' => []], $logs[0]->context);
        $this->assertSame(['employee -> hr', []], [$logs[2]->context['role'], $logs[2]->context['removed']]);
    }

    public function test_change_applies_to_open_session(): void
    {
        $user = $this->with(['units.view']);
        $this->signIn($user)->getJson('/api/units')->assertOk();
        $user->update(['permissions' => []]);
        Auth::forgetGuards();
        $this->signIn($user->fresh())->getJson('/api/units')->assertForbidden();
    }
}
