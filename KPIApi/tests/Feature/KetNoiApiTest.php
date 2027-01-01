<?php

namespace Tests\Feature;

use App\Models\KetNoiApi;
use App\Models\KhoaPhongNgoai;
use App\Models\NhanVien;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KetNoiApiTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'mat-khau-api-bi-mat';

    private const LOGIN = ['type' => 'token', 'name' => 'Đăng nhập', 'network' => 'internal', 'url' => 'https://he-thong.test/api/login', 'timeout' => 20, 'enabled' => true, 'login_format' => 'json', 'username_field' => 'tendangnhap', 'password_field' => 'matkhau',
        'username' => 'ketnoi', 'password' => self::SECRET, 'token_path' => 'data.token', 'token_header' => 'Authorization', 'token_prefix' => 'Bearer'];

    private const STAFF = ['type' => 'data', 'name' => 'Nhân viên', 'network' => 'internal', 'url' => 'https://he-thong.test/api/users?all=1', 'timeout' => 20, 'enabled' => true, 'token_endpoint_id' => 1, 'provides' => 'staff', 'method' => 'GET', 'list_path' => ''];

    private const DEPARTMENTS = ['name' => 'Khoa phòng', 'url' => 'https://he-thong.test/api/khoa', 'provides' => 'departments'] + self::STAFF;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->signIn($this->account('admin'));
    }

    /** Thêm ba API: 1 đăng nhập, 2 nhân viên, 3 khoa phòng. */
    private function addAll(array $login = [], array $staff = []): void
    {
        foreach ([$login + self::LOGIN, $staff + self::STAFF, self::DEPARTMENTS] as $row) {
            $this->postJson('/api/api-endpoints', $row)->assertOk();
        }
    }

    private function person(string $id, array $extra = []): array
    {
        return $extra + ['manv' => "NV{$id}", 'hovaten' => "Người {$id}", 'didong' => '0912345678', 'makhoaphong' => 'KP1', 'tenkhoaphong' => 'Khoa Bên Kia', 'cccd' => 'CCCD-BI-MAT'];
    }

    private function fake(mixed $list, mixed $login = ['data' => ['token' => 'token-bi-mat']], int $loginStatus = 200, int $listStatus = 200, mixed $departments = [['makhoaphong' => 'KP1', 'tenkhoaphong' => 'Khoa Bên Kia', 'makhoa' => 'K01', 'anhien_khoaphong' => 1]]): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['he-thong.test/api/login' => Http::response($login, $loginStatus), 'he-thong.test/api/users*' => Http::response($list, $listStatus), 'he-thong.test/api/khoa' => Http::response($departments)]);
    }

    public function test_password_is_encrypted_hidden_and_needed_again_for_another_server(): void
    {
        $this->postJson('/api/api-endpoints', ['password' => ''] + self::LOGIN)->assertJsonValidationErrors('password');
        $this->addAll();
        $this->assertStringNotContainsString(self::SECRET, DB::table('api_endpoints')->value('password'));
        $this->getJson('/api/api-endpoints')->assertOk()->assertJsonCount(3, 'endpoints')->assertJsonPath('endpoints.0.name', 'Đăng nhập')->assertDontSee(self::SECRET)->assertJsonMissingPath('endpoints.0.password');

        $login = fn (array $change) => $this->putJson('/api/api-endpoints/1', $change + ['password' => ''] + self::LOGIN);
        $login(['url' => 'https://he-thong.test/api/v2/login'])->assertOk(); // cùng máy chủ
        $this->assertSame(self::SECRET, KetNoiApi::find(1)->password);
        foreach (['https://noi-khac.test/login', 'http://he-thong.test/api/login', 'https://he-thong.test:8443/api/login'] as $url) {
            $login(['url' => $url])->assertJsonValidationErrors('password');
        }

        // Token cũng không được gửi sang máy chủ khác nếu không biết mật khẩu.
        $staff = fn (array $change) => $this->putJson('/api/api-endpoints/2', $change + self::STAFF);
        foreach ([[], ['password' => 'sai']] as $wrong) {
            $staff($wrong + ['url' => 'https://noi-khac.test/users'])->assertJsonValidationErrors('password');
            $this->postJson('/api/api-endpoints', $wrong + ['name' => 'Mới', 'url' => 'https://noi-khac.test/users'] + self::STAFF)->assertJsonValidationErrors('password');
        }
        $staff(['password' => self::SECRET, 'url' => 'https://noi-khac.test/users'])->assertOk();
        $this->assertNull(DB::table('api_endpoints')->where('id', 2)->value('password'));
        $staff(['url' => 'https://noi-khac.test/users?all=1'])->assertOk(); // đã cho phép máy chủ này
        $this->postJson('/api/api-endpoints', ['name' => 'Đăng nhập 2', 'password' => 'khac'] + self::LOGIN)->assertOk();
        $staff(['url' => 'https://noi-khac.test/users', 'token_endpoint_id' => 4])->assertJsonValidationErrors('password'); // token khác thì hỏi lại
    }

    public function test_settings_are_validated(): void
    {
        $this->postJson('/api/api-endpoints', ['type' => 'x'] + self::LOGIN)->assertJsonValidationErrors('type');
        $this->addAll();
        $bad = [
            [self::LOGIN, ['name' => ['', 'Nhân viên'], 'url' => ['ftp://a.test', 'file:///c:/a', 'https://a:b@c.test', 'abc', ''], 'token_path' => ['a b', ''], 'token_header' => ["A\r\nB", 'A:B'], 'password_field' => ['tendangnhap'], 'timeout' => [1, 999], 'login_format' => ['xml']]],
            [self::STAFF, ['token_endpoint_id' => ['', 99, 2], 'provides' => ['', 'x'], 'method' => ['DELETE'], 'list_path' => ['a b'], 'url' => ['']]],
        ];
        foreach ($bad as [$row, $fields]) {
            foreach ($fields as $field => $values) {
                foreach ($values as $value) {
                    $this->postJson('/api/api-endpoints', [$field => $value, 'name' => $field === 'name' ? $value : 'Tên khác'] + $row)->assertJsonValidationErrors($field);
                }
            }
        }
        $this->putJson('/api/api-endpoints/2', ['type' => 'token'] + self::STAFF)->assertOk();
        $this->assertSame(['data', 3], [KetNoiApi::find(2)->type, KetNoiApi::count()]); // loại không đổi được
    }

    public function test_internal_and_online_addresses(): void
    {
        $this->addAll();
        $save = fn (array $change) => $this->putJson('/api/api-endpoints/1', $change + self::LOGIN);
        $save(['network' => 'x'])->assertJsonValidationErrors('network');
        $save(['network' => 'online', 'url' => 'http://he-thong.test/api/login'])->assertJsonValidationErrors(['url' => 'https://']);
        $save(['url' => 'http://he-thong.test/api/login'])->assertOk();
        Http::swap(new Factory);
        Http::fake(fn () => Http::failedConnection('cURL error 6: Could not resolve host: he-thong.test (see https://curl.se)'));
        $this->assertStringContainsString('DNS nội bộ', $this->postJson('/api/api-endpoints/1/test')->assertStatus(422)->json('message'));
        $save(['network' => 'online'])->assertOk();
        $this->assertStringContainsString('Internet', $this->postJson('/api/api-endpoints/1/test')->assertStatus(422)->json('message'));
    }

    public function test_token_api_in_use_cannot_be_deleted(): void
    {
        $this->addAll();
        $this->assertStringContainsString('Khoa phòng, Nhân viên', $this->postJson('/api/api-endpoints/1/delete')->assertStatus(422)->json('message'));
        foreach ([2, 3, 1] as $id) {
            $this->postJson("/api/api-endpoints/{$id}/delete")->assertOk();
        }
        $this->assertSame(0, KetNoiApi::count());
    }

    public function test_test_saves_nothing_then_fetch_previews_and_saves(): void
    {
        $employee = NhanVien::create(['name' => 'Tên Trên Web', 'staff_code' => 'NV1']);
        $this->addAll();
        $this->fake(['status' => 200, 'data' => [$this->person('1'), $this->person('2', ['makhoaphong' => 'KP-LA'])]]);
        $this->postJson('/api/api-endpoints/1/test')->assertOk()->assertExactJson(['message' => 'Đăng nhập: Lấy được token.']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === self::LOGIN['url'] && $r->isJson() && $r->data() === ['tendangnhap' => 'ketnoi', 'matkhau' => self::SECRET]);
        $message = $this->postJson('/api/api-endpoints/2/test')->assertOk()->json('message');
        $this->assertStringContainsString('Nhân viên: Nhận được 2 nhân viên. Không có dữ liệu ở trường: gioitinh', $message);
        $this->assertStringContainsString('Nhận được 1 khoa phòng', $this->postJson('/api/api-endpoints/3/test')->assertOk()->json('message'));
        $this->assertSame([1, 0], [NhanVien::count(), KhoaPhongNgoai::count()]);
        Http::assertSent(fn (Request $r) => $r->url() === self::STAFF['url'] && $r->method() === 'GET' && $r->hasHeader('Authorization', 'Bearer token-bi-mat'));
        $this->assertSame(3, KetNoiApi::whereNotNull('last_run_at')->count());

        $this->signIn($this->account('hr'));
        $this->getJson('/api/employees')->assertJsonPath('apis', [['id' => 2, 'name' => 'Nhân viên']])->assertDontSee('he-thong.test');
        $this->getJson('/api/external-departments')->assertJsonPath('apis', [['id' => 3, 'name' => 'Khoa phòng']]);
        $this->postJson('/api/employees/fetch', ['api_id' => ''])->assertOk()->assertJsonPath('rows.0.status', 'known')->assertJsonPath('rows.1.status', 'unknown')->assertDontSee('BI-MAT');
        $this->assertSame(1, NhanVien::count()); // xem trước không lưu
        $this->postJson('/api/external-departments/fetch', ['api_id' => 3])->assertOk()->assertJsonPath('message', 'Đã nạp 1 khoa phòng, 1 khoa phòng mới.');
        $this->postJson('/api/employees/fetch', ['choices' => json_encode(['people' => ['NV2' => 'new']])])->assertOk();
        $this->assertSame(['Tên Trên Web', '0912345678', 2], [$employee->refresh()->name, $employee->phone, NhanVien::count()]);
        $this->assertStringNotContainsString('BI-MAT', json_encode(DB::table('employees')->get()));
        $this->assertStringNotContainsString('token-bi-mat', json_encode([DB::table('api_endpoints')->get(), DB::table('employees')->get()]));

        $this->signIn($this->account('admin'));
        $this->assertStringContainsString('1 mã khoa phòng không có trong danh mục', $this->postJson('/api/api-endpoints/2/test')->assertOk()->json('message'));
    }

    public function test_form_login_custom_header_post_and_list_path(): void
    {
        $this->addAll(['login_format' => 'form', 'token_path' => 'token', 'token_header' => 'X-Token', 'token_prefix' => ''], ['method' => 'POST', 'list_path' => 'result.items']);
        $this->fake(['result' => ['items' => [$this->person('1')], 'x' => [1]], 'other' => [['a' => 1]]], ['token' => 'abc']);
        $this->postJson('/api/api-endpoints/2/test')->assertOk();
        Http::assertSent(fn (Request $r) => $r->isForm() && $r['matkhau'] === self::SECRET);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->hasHeader('X-Token', 'abc'));
    }

    public function test_errors_are_clear_and_never_show_secrets(): void
    {
        $this->postJson('/api/employees/fetch')->assertStatus(422); // chưa cấu hình
        $this->addAll();
        $token = ['data' => ['token' => 'token-bi-mat']];
        $cases = [
            'API trả lỗi 401, "Sai tài khoản"' => [[], ['message' => 'Sai tài khoản'], 401],
            'API trả lỗi 400.' => [[], ['message' => 'Sai: '.self::SECRET], 400],
            'không thấy token ở vị trí "data.token". Kết quả có: data.access_token, ok' => [[], ['data' => ['access_token' => 'token-bi-mat'], 'ok' => 1]],
            'API không cấp token, báo "Sai mật khẩu". Kiểm tra' => [[], ['status' => 0, 'data' => ['token' => null], 'message' => 'Sai mật khẩu']],
            'API không cấp token. Kiểm tra' => [[], ['data' => ['token' => ''], 'message' => 'Sai: '.self::SECRET]],
            'không thấy token ở vị trí "data.token". Kết quả có: data.token.' => [[], ['data' => ['token' => ['x' => 1]]]],
            'chuyển sang địa chỉ khác' => [[], '', 302],
            'không phải JSON' => ['<html>', $token],
            'API trả lỗi 500.' => [['message' => 'hỏng token-bi-mat'], $token, 200, 500],
            'thiếu trường hovaten' => [[['manv' => '1']], $token],
            'API chia trang, mới nhận 1 dòng' => [['data' => [$this->person('1')], 'meta' => ['last_page' => 3]], $token],
            'chia trang' => [['data' => [$this->person('1')], 'total' => 50], $token],
        ];
        foreach ($cases as $expected => $answer) {
            $this->fake(...$answer);
            foreach (['/api/api-endpoints/2/test', '/api/employees/fetch'] as $url) {
                $message = $this->postJson($url)->assertStatus(422)->json('message');
                $this->assertStringContainsString($expected, $message);
                $this->assertDoesNotMatchRegularExpression('/bi-mat/', $message);
            }
            $this->assertStringContainsString($expected, KetNoiApi::find(2)->last_error);
        }
        $this->assertSame(0, NhanVien::count());

        foreach (['thiếu trường tenkhoaphong' => [['makhoaphong' => '1']], 'hai lần' => [['makhoaphong' => '1', 'tenkhoaphong' => 'A'], ['makhoaphong' => '1', 'tenkhoaphong' => 'B']]] as $expected => $departments) {
            $this->fake([$this->person('1')], $token, departments: $departments);
            foreach (['/api/api-endpoints/3/test', '/api/external-departments/fetch'] as $url) {
                $this->assertStringContainsString($expected, $this->postJson($url)->assertStatus(422)->json('message'));
            }
        }
        $this->assertSame(0, KhoaPhongNgoai::count());

        Http::swap(new Factory);
        Http::fake(fn () => Http::failedConnection('cURL error 6: Could not resolve host (see https://curl.se) for https://he-thong.test'));
        $this->assertStringContainsString('không kết nối được', $this->postJson('/api/api-endpoints/1/test')->assertStatus(422)->json('message'));

        $this->fake([$this->person('1')]);
        $lock = Cache::lock('api_connection', 60);
        $lock->get();
        $this->postJson('/api/employees/fetch')->assertStatus(422);
        $lock->release();
        DB::table('api_endpoints')->where('id', 1)->update(['password' => 'hong']);
        $this->assertStringContainsString('nhập lại mật khẩu', $this->postJson('/api/api-endpoints/2/test')->assertStatus(422)->json('message'));
    }

    public function test_choosing_an_api_disabled_apis_and_roles(): void
    {
        $this->addAll();
        $this->postJson('/api/api-endpoints', ['name' => 'Nhân viên 2'] + self::STAFF)->assertOk();
        $this->fake([$this->person('1')]);
        $this->getJson('/api/employees')->assertJsonCount(2, 'apis');
        $this->assertStringContainsString('hãy chọn một', $this->postJson('/api/employees/fetch')->assertStatus(422)->json('message'));
        $this->postJson('/api/employees/fetch', ['api_id' => 4])->assertOk();
        $this->postJson('/api/employees/fetch', ['api_id' => 3])->assertStatus(422); // API khoa phòng

        $this->putJson('/api/api-endpoints/4', ['name' => 'Nhân viên 2', 'enabled' => false] + self::STAFF)->assertOk();
        $this->postJson('/api/api-endpoints/4/test')->assertOk(); // vẫn thử được khi đang tắt
        $this->postJson('/api/employees/fetch', ['api_id' => 4])->assertStatus(422);
        $this->postJson('/api/employees/fetch')->assertOk();
        KetNoiApi::find(1)->update(['enabled' => false]);
        $this->getJson('/api/employees')->assertJsonPath('apis', []);
        $this->assertStringContainsString('đang tắt', $this->postJson('/api/api-endpoints/2/test')->assertStatus(422)->json('message'));

        $this->signIn($this->account('hr'));
        $this->getJson('/api/api-endpoints')->assertForbidden();
        $this->postJson('/api/api-endpoints', self::LOGIN)->assertForbidden();
        $this->postJson('/api/api-endpoints/1/test')->assertForbidden();
        $this->postJson('/api/api-endpoints/1/delete')->assertForbidden();
        $this->signIn($this->account('employee', NhanVien::create(['name' => 'A'])->id));
        $this->postJson('/api/employees/fetch')->assertForbidden();
    }

    public function test_migration_keeps_the_old_connection_both_ways(): void
    {
        $this->addAll();
        $cipher = DB::table('api_endpoints')->value('password');
        $migration = require database_path('migrations/2027_01_03_000000_tach_api_va_cho_xoa_may.php');
        $migration->down();
        $old = DB::table('api_connections')->sole();
        $this->assertSame([self::LOGIN['url'], self::STAFF['url'], self::DEPARTMENTS['url'], $cipher], [$old->login_url, $old->list_url, $old->department_url, $old->password]);
        $migration->up();
        $this->assertSame(['Lấy token', 'Nhân viên', 'Khoa phòng'], KetNoiApi::orderBy('id')->pluck('name')->all());
        $this->assertSame(self::SECRET, KetNoiApi::find(1)->password);
        $this->fake([$this->person('1')]);
        $this->postJson('/api/employees/fetch')->assertOk();
    }
}
