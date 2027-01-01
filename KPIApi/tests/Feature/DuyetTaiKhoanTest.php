<?php

namespace Tests\Feature;

use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DuyetTaiKhoanTest extends TestCase
{
    use RefreshDatabase;

    private const SHARED = 'mat-khau-chung-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        $this->signIn($this->account('admin', null, ['username' => 'sep']));
    }

    private function share(string $password = self::SHARED)
    {
        return $this->putJson('/api/accounts/default-password', ['password' => $password, 'password_confirmation' => $password]);
    }

    private function add(string $name)
    {
        return $this->postJson('/api/employees', ['name' => $name]);
    }

    private function login(string $username, string $password)
    {
        Auth::forgetGuards();

        return $this->postJson('/api/auth/login', ['username' => $username, 'password' => $password]);
    }

    private function approve(array $ids)
    {
        return $this->postJson('/api/accounts/approve', ['ids' => $ids]);
    }

    private function proposed(): array
    {
        return collect($this->getJson('/api/accounts')->assertOk()->json('proposals'))->pluck('username', 'id')->all();
    }

    public function test_adding_people_only_proposes(): void
    {
        $this->assertStringContainsString('Đã đề xuất tài khoản nvan, chờ quản trị duyệt', $this->add('Nguyễn Văn An')->assertCreated()->json('message'));
        $this->assertSame([1, [1 => 'nvan']], [User::whereNotNull('username')->count(), $this->proposed()]);
        $this->approve([1])->assertJsonValidationErrors('password'); // chưa đặt mật khẩu chung
        $this->share();
        foreach ([[], [99], [1, 1], ['x']] as $bad) {
            $this->approve($bad)->assertUnprocessable();
        }
        $this->approve([1])->assertCreated();
        $this->assertSame([], $this->proposed());
        $this->approve([1])->assertUnprocessable(); // duyệt lần nữa không tạo thêm
        $this->assertSame(['nvan'], User::where('employee_id', 1)->pluck('username')->all());
    }

    public function test_usernames_match_what_was_shown(): void
    {
        $this->share();
        foreach (['Nguyễn Văn An', 'Ngô Viết Ân', 'Đặng  Thị Mỹ-Hà', 'Út', '李', 'nguyễn văn AN'] as $name) {
            $this->add($name);
        }
        $this->assertSame([1 => 'nvan', 2 => 'nvan2', 3 => 'dtmha', 4 => 'ut', 5 => 'nv5', 6 => 'nvan3'], $this->proposed());
        $this->approve([2, 6])->assertCreated(); // duyệt một phần vẫn đúng tên đã hiện
        $this->assertSame([2 => 'nvan2', 6 => 'nvan3'], User::whereNotNull('username')->whereNotNull('employee_id')->orderBy('employee_id')->pluck('username', 'employee_id')->all());
        $this->assertSame('nvan', $this->proposed()[1]);
    }

    public function test_bulk_add_and_existing_people_are_proposed(): void
    {
        $this->share();
        NhanVien::create(['name' => 'Trần Thị Cũ', 'staff_code' => 'NV9']);
        NhanVien::create(['name' => 'Đã Nghỉ', 'left_on' => '2026-12-01']);
        $file = UploadedFile::fake()->createWithContent('a.json', json_encode([
            ['manv' => 'NV1', 'hovaten' => 'Lê Văn Một'], ['manv' => 'NV2', 'hovaten' => 'Lê Văn Hai'], ['manv' => 'NV9', 'hovaten' => 'Trần Thị Cũ'],
        ]));
        $message = $this->post('/api/employees/import', ['file' => $file, 'choices' => json_encode(['people' => ['NV1' => 'new', 'NV2' => 'new']])])->assertOk()->json('message');
        $this->assertStringContainsString('Đã đề xuất 2 tài khoản', $message);
        User::create(User::NO_LOGIN + ['code' => '77', 'name' => '', 'device_name' => 'PHAM VAN BA']);
        $this->postJson('/api/employee-links/add', ['ids' => [User::firstWhere('code', '77')->id]])->assertCreated();
        $this->assertSame(['ttcu', 'lvmot', 'lvhai', 'pvba'], array_values($this->proposed()));
        $this->assertSame(1, User::whereNotNull('username')->count());
        $this->approve(array_keys($this->proposed()))->assertCreated();
        $this->assertSame('77', User::firstWhere('username', 'pvba')->code); // vẫn giữ mã chấm công
    }

    public function test_first_login_and_expiry(): void
    {
        $this->share();
        $this->add('Nguyễn Văn An');
        $this->add('Trần Văn Ba');
        $this->approve([1, 2])->assertCreated();
        $this->login('nvan', self::SHARED)->assertOk()->assertJsonPath('must_change_password', true)->assertJsonPath('permissions', []);
        $this->getJson('/api/timesheets')->assertForbidden();
        $change = fn (string $new) => $this->putJson('/api/auth/password', ['current_password' => self::SHARED, 'password' => $new, 'password_confirmation' => $new]);
        $change(self::SHARED)->assertJsonValidationErrors('password');
        $change('mat-khau-rieng')->assertOk();
        // Đổi rồi vẫn không đặt lại về mật khẩu chung được.
        Auth::forgetGuards();
        $this->putJson('/api/auth/password', ['current_password' => 'mat-khau-rieng', 'password' => self::SHARED, 'password_confirmation' => self::SHARED])->assertJsonValidationErrors('password');

        $this->travel(8)->days();
        $this->login('nvan', 'mat-khau-rieng')->assertOk();
        $this->assertStringContainsString('quá hạn', $this->login('tvba', self::SHARED)->assertUnprocessable()->json('message'));
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->assertStringNotContainsString('quá hạn', $this->login('tvba', 'sai-mat-khau')->json('message')); // gõ sai thì không lộ

        $this->signIn(User::firstWhere('username', 'sep'));
        $this->assertSame([null, true], collect($this->getJson('/api/accounts')->json('accounts'))->whereIn('username', ['nvan', 'tvba'])->map(fn ($a) => $a['expired'] ?: null)->values()->all());
        $user = User::firstWhere('username', 'tvba');
        $temporary = $this->postJson("/api/accounts/{$user->id}/password")->json('temporary_password');
        $this->login('tvba', $temporary)->assertOk();
    }

    public function test_changing_shared_password_moves_unclaimed_accounts(): void
    {
        $this->putJson('/api/accounts/default-password', ['password' => 'ngan', 'password_confirmation' => 'ngan'])->assertUnprocessable();
        $this->putJson('/api/accounts/default-password', ['password' => self::SHARED, 'password_confirmation' => 'khac'])->assertUnprocessable();
        $this->share();
        $this->add('Nguyễn Văn An');
        $this->add('Trần Văn Ba');
        $this->approve([1, 2])->assertCreated();
        User::firstWhere('username', 'tvba')->update(['password' => 'mat-khau-rieng', 'must_change_password' => false, 'password_expires_at' => null]);
        $this->travel(8)->days();
        $this->assertStringContainsString('1 tài khoản', $this->share('mat-khau-chung-2')->assertOk()->json('message'));
        $this->login('nvan', self::SHARED)->assertUnprocessable();
        $this->login('nvan', 'mat-khau-chung-2')->assertOk();
        $this->login('tvba', 'mat-khau-rieng')->assertOk();

        $text = json_encode(Log::channel('thao_tac')->getLogger()->getHandlers()[0]->getRecords()).DB::table('settings')->value('value');
        $this->assertStringNotContainsString('mat-khau-chung', $text);
        $this->assertStringContainsString('nvan', $text);
    }

    public function test_unclaimed_account_gets_no_extra_rights(): void
    {
        $this->share();
        $this->add('Nguyễn Văn An');
        $this->approve([1])->assertCreated();
        $user = User::firstWhere('username', 'nvan');
        $body = ['name' => 'An', 'role' => 'employee', 'employee_id' => $user->employee_id, 'is_active' => true];
        $this->putJson("/api/accounts/{$user->id}", ['role' => 'hr'] + $body)->assertJsonValidationErrors('permissions');
        $this->putJson("/api/accounts/{$user->id}", ['permissions' => ['units.view']] + $body)->assertJsonValidationErrors('permissions');
        $this->putJson("/api/accounts/{$user->id}", ['permissions' => []] + $body)->assertOk();
        $this->postJson("/api/accounts/{$user->id}/password")->assertOk();
        $this->putJson("/api/accounts/{$user->id}", ['role' => 'hr'] + $body)->assertOk();
    }

    public function test_unused_account_is_deleted_with_the_employee(): void
    {
        $this->share();
        $this->add('Nguyễn Văn An');
        $this->add('Trần Văn Ba');
        $this->approve([1, 2])->assertCreated();
        User::firstWhere('username', 'tvba')->update(['must_change_password' => false, 'password_expires_at' => null]);
        $this->postJson('/api/employees/delete', ['ids' => [1, 2], 'with_schedules' => false])->assertUnprocessable();
        $this->postJson('/api/employees/delete', ['ids' => [1], 'with_schedules' => false])->assertOk();
        $this->assertFalse(User::where('username', 'nvan')->exists());
        $this->login('nvan', self::SHARED)->assertUnprocessable();
    }

    public function test_only_admin_sets_shared_password(): void
    {
        $this->signIn($this->account('hr'));
        $this->share()->assertForbidden();
        $this->postJson('/api/accounts/approve', ['ids' => [1]])->assertForbidden();
    }
}
