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

    private const FORM = ['login_url' => 'https://he-thong.test/api/login', 'login_format' => 'json', 'username_field' => 'tendangnhap', 'password_field' => 'matkhau', 'username' => 'ketnoi', 'password' => self::SECRET,
        'token_path' => 'data.token', 'token_header' => 'Authorization', 'token_prefix' => 'Bearer', 'list_url' => 'https://he-thong.test/api/users?all=1', 'list_method' => 'GET', 'list_path' => '', 'department_url' => 'https://he-thong.test/api/khoa', 'department_method' => 'GET', 'department_path' => '', 'timeout' => 20, 'enabled' => true];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->signIn($this->account('admin'));
    }

    private function save(array $change = [])
    {
        return $this->putJson('/api/api-connection', $change + self::FORM);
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
        $this->getJson('/api/api-connection')->assertOk()->assertJsonPath('saved', false)->assertJsonPath('connection.token_header', 'Authorization');
        $this->save(['password' => ''])->assertJsonValidationErrors('password');
        $this->save()->assertOk();
        $this->assertStringNotContainsString(self::SECRET, DB::table('api_connections')->value('password'));
        $this->getJson('/api/api-connection')->assertOk()->assertJsonPath('saved', true)->assertDontSee(self::SECRET)->assertJsonMissingPath('connection.password');

        $this->save(['password' => '', 'login_url' => 'https://he-thong.test/api/v2/login'])->assertOk(); // cùng máy chủ
        $this->assertSame(self::SECRET, KetNoiApi::current()->password);
        foreach ([['login_url' => 'https://noi-khac.test/login'], ['list_url' => 'https://noi-khac.test/users'], ['department_url' => 'https://noi-khac.test/khoa'], ['login_url' => 'http://he-thong.test/api/login'], ['login_url' => 'https://he-thong.test:8443/api/login']] as $change) {
            $this->save(['password' => ''] + $change)->assertJsonValidationErrors('password');
        }
        $this->save(['password' => '', 'department_url' => ''])->assertOk(); // bớt địa chỉ thì không cần nhập lại
        $this->save(['password' => 'moi', 'login_url' => 'https://noi-khac.test/login'])->assertOk();
        $this->assertSame([1, 'moi'], [KetNoiApi::count(), KetNoiApi::current()->password]);
    }

    public function test_settings_are_validated(): void
    {
        $bad = ['login_url' => ['ftp://a.test', 'file:///c:/a', 'https://a:b@c.test', 'abc'], 'list_url' => [''], 'department_url' => ['abc', 'https://a:b@c.test'], 'department_method' => ['DELETE'], 'token_path' => ['a b', ''], 'token_header' => ["A\r\nB", 'A:B'], 'password_field' => ['tendangnhap'],
            'timeout' => [1, 999], 'list_method' => ['DELETE'], 'login_format' => ['xml']];
        foreach ($bad as $field => $values) {
            foreach ($values as $value) {
                $this->save([$field => $value])->assertJsonValidationErrors($field);
            }
        }
        $this->assertSame(0, KetNoiApi::count());
    }

    public function test_connection_test_saves_nobody_then_fetch_previews_and_saves(): void
    {
        $employee = NhanVien::create(['name' => 'Tên Trên Web', 'staff_code' => 'NV1']);
        $this->save()->assertOk();
        $this->fake(['status' => 200, 'data' => [$this->person('1'), $this->person('2', ['makhoaphong' => 'KP-LA'])]]);
        $message = $this->postJson('/api/api-connection/test')->assertOk()->json('message');
        $this->assertStringContainsString('Nhân viên: 2 người.', $message);
        $this->assertStringContainsString('chucdanhnghenghiep. Khoa phòng: 1. 1 mã khoa phòng của nhân viên không có trong danh mục', $message);
        $this->assertSame([1, 0], [NhanVien::count(), KhoaPhongNgoai::count()]);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => $r->url() === self::FORM['login_url'] && $r->isJson() && $r->data() === ['tendangnhap' => 'ketnoi', 'matkhau' => self::SECRET]);
        Http::assertSent(fn (Request $r) => $r->url() === self::FORM['list_url'] && $r->method() === 'GET' && $r->hasHeader('Authorization', 'Bearer token-bi-mat'));

        $this->signIn($this->account('hr'));
        $this->getJson('/api/employees')->assertJsonPath('has_api', true);
        $this->postJson('/api/employees/fetch')->assertOk()->assertJsonPath('rows.0.status', 'known')->assertJsonPath('rows.1.status', 'unknown')->assertDontSee('BI-MAT');
        $this->assertSame(1, NhanVien::count()); // xem trước không lưu
        $this->postJson('/api/external-departments/fetch')->assertOk()->assertJsonPath('message', 'Đã nạp 1 khoa phòng, 1 khoa phòng mới.');
        $this->postJson('/api/employees/fetch', ['choices' => json_encode(['people' => ['NV2' => 'new']])])->assertOk();
        $this->assertSame(['Tên Trên Web', '0912345678', 2], [$employee->refresh()->name, $employee->phone, NhanVien::count()]);
        $this->assertStringNotContainsString('BI-MAT', json_encode(DB::table('employees')->get()));
        $this->assertStringNotContainsString('token-bi-mat', json_encode([DB::table('api_connections')->get(), DB::table('employees')->get()]));
    }

    public function test_form_login_custom_header_post_and_list_path(): void
    {
        $this->save(['login_format' => 'form', 'token_path' => 'token', 'token_header' => 'X-Token', 'token_prefix' => '', 'list_method' => 'POST', 'list_path' => 'result.items'])->assertOk();
        $this->fake(['result' => ['items' => [$this->person('1')], 'x' => [1]], 'other' => [['a' => 1]]], ['token' => 'abc']);
        $this->postJson('/api/api-connection/test')->assertOk();
        Http::assertSent(fn (Request $r) => $r->isForm() && $r['matkhau'] === self::SECRET);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->hasHeader('X-Token', 'abc'));
    }

    public function test_errors_are_clear_and_never_show_secrets(): void
    {
        $this->postJson('/api/api-connection/test')->assertStatus(422); // chưa cấu hình
        $this->postJson('/api/employees/fetch')->assertStatus(422);
        $this->save()->assertOk();
        $token = ['data' => ['token' => 'token-bi-mat']];
        $cases = [
            'API trả lỗi 401, "Sai tài khoản"' => [[], ['message' => 'Sai tài khoản'], 401],
            'API trả lỗi 400.' => [[], ['message' => 'Sai: '.self::SECRET], 400],
            'không thấy token ở vị trí "data.token". Kết quả có: data.access_token, ok' => [[], ['data' => ['access_token' => 'token-bi-mat'], 'ok' => 1]],
            'chuyển sang địa chỉ khác' => [[], '', 302],
            'không phải JSON' => ['<html>', $token],
            'API trả lỗi 500.' => [['message' => 'hỏng token-bi-mat'], $token, 200, 500],
            'thiếu trường hovaten' => [[['manv' => '1']], $token],
            'API chia trang, mới nhận 1 dòng' => [['data' => [$this->person('1')], 'meta' => ['last_page' => 3]], $token],
            'chia trang' => [['data' => [$this->person('1')], 'total' => 50], $token],
        ];
        foreach ($cases as $expected => $answer) {
            $this->fake(...$answer);
            foreach (['/api/api-connection/test', '/api/employees/fetch'] as $url) {
                $message = $this->postJson($url)->assertStatus(422)->json('message');
                $this->assertStringContainsString($expected, $message);
                $this->assertDoesNotMatchRegularExpression('/bi-mat/', $message);
            }
            $this->assertStringContainsString($expected, KetNoiApi::current()->last_error);
        }
        $this->assertSame(0, NhanVien::count());

        // Lỗi ở danh mục khoa phòng
        foreach (['thiếu trường tenkhoaphong' => [['makhoaphong' => '1']], 'hai lần' => [['makhoaphong' => '1', 'tenkhoaphong' => 'A'], ['makhoaphong' => '1', 'tenkhoaphong' => 'B']]] as $expected => $departments) {
            $this->fake([$this->person('1')], $token, departments: $departments);
            foreach (['/api/api-connection/test', '/api/external-departments/fetch'] as $url) {
                $this->assertStringContainsString($expected, $this->postJson($url)->assertStatus(422)->json('message'));
            }
        }
        $this->assertSame(0, KhoaPhongNgoai::count());

        Http::swap(new Factory);
        Http::fake(fn () => Http::failedConnection('cURL error 6: Could not resolve host (see https://curl.se) for https://he-thong.test'));
        $this->assertStringContainsString('không kết nối được', $this->postJson('/api/api-connection/test')->assertStatus(422)->json('message'));

        $this->fake([$this->person('1')]);
        $lock = Cache::lock('api_connection', 60);
        $lock->get();
        $this->postJson('/api/employees/fetch')->assertStatus(422);
        $lock->release();
        DB::table('api_connections')->update(['password' => 'hong']);
        $this->assertStringContainsString('nhập lại mật khẩu', $this->postJson('/api/api-connection/test')->assertStatus(422)->json('message'));
    }

    public function test_disabled_connection_and_roles(): void
    {
        $this->save(['enabled' => false])->assertOk();
        $this->fake([$this->person('1')]);
        $this->postJson('/api/api-connection/test')->assertOk(); // vẫn thử được khi đang tắt
        $this->getJson('/api/employees')->assertJsonPath('has_api', false);
        $this->getJson('/api/external-departments')->assertJsonPath('has_api', false);
        $this->postJson('/api/external-departments/fetch')->assertStatus(422);
        $this->postJson('/api/employees/fetch')->assertStatus(422);

        // Chưa khai địa chỉ khoa phòng thì vẫn tải được nhân viên.
        $this->save(['department_url' => ''])->assertOk();
        $this->postJson('/api/employees/fetch')->assertOk();
        $this->assertStringContainsString('Chưa khai địa chỉ', $this->postJson('/api/external-departments/fetch')->assertStatus(422)->json('message'));
        $this->assertStringContainsString('Chưa khai địa chỉ khoa phòng', $this->postJson('/api/api-connection/test')->assertOk()->json('message'));

        $this->signIn($this->account('hr'));
        $this->getJson('/api/api-connection')->assertForbidden();
        $this->save()->assertForbidden();
        $this->postJson('/api/api-connection/test')->assertForbidden();
        $this->signIn($this->account('employee', NhanVien::create(['name' => 'A'])->id));
        $this->postJson('/api/employees/fetch')->assertForbidden();
    }
}
