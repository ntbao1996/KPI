<?php

namespace Tests\Feature;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class ChamCongTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn($this->account('admin'));
    }

    private function device(string $driver = 'demo', array $extra = []): MayChamCong
    {
        return MayChamCong::create(['name' => 'Cổng', 'driver' => $driver, 'host' => '10.0.0.1', 'port' => 4370, 'machine_number' => 1, 'enabled' => true, ...$extra]);
    }

    private function fakeBridge(array $result): void
    {
        config(['cham_cong.bridge_path' => __FILE__]); // chỉ cần file tồn tại, tiến trình là giả
        Process::fake(['*' => Process::result("rác của SDK\n@@RESULT ".json_encode($result + [
            'Ok' => true, 'Error' => null, 'Serial' => 'S1', 'InvalidLogs' => 0, 'Users' => [], 'Logs' => [],
        ]))]);
    }

    public function test_sync_twice_does_not_duplicate_and_keeps_edited_name(): void
    {
        $d = $this->device();
        $this->postJson("/api/devices/{$d->id}/sync")->assertOk()->assertJsonPath('message', 'Cổng: Đọc 70 lượt, thêm mới 70, mã mới 5.');
        $person = NhanVien::create(['name' => 'Nguyễn Văn A']);
        $this->putJson("/api/employees/{$person->id}", ['name' => 'Nguyễn Văn A', 'code' => '1'])->assertOk();
        $this->postJson("/api/devices/{$d->id}/sync")->assertOk()->assertJsonPath('message', 'Cổng: Đọc 70 lượt, thêm mới 0, mã mới 0.');

        $this->assertSame(70, LuotCham::count());
        $this->assertSame(['Nguyễn Văn A', '1'], [$person->refresh()->name, $person->code]);
        $this->assertSame([5, 4], [User::whereNotNull('code')->count(), User::unknownCodes()->where('is_active', false)->whereNull('password')->count()]);
    }

    public function test_bridge_result_is_stored_and_request_goes_through_stdin(): void
    {
        $this->fakeBridge([
            'Users' => [['Code' => '007', 'Name' => 'Bảy']],
            'Logs' => [['Code' => '007', 'Time' => '2024-07-16T01:30:36', 'Verify' => 15, 'InOut' => 1, 'WorkCode' => 2]],
        ]);
        $d = $this->device('zk', ['comm_password' => 1234]);
        $this->postJson("/api/devices/{$d->id}/sync")->assertOk();

        $this->assertDatabaseHas('punches', ['code' => '007', 'punched_at' => '2024-07-16 01:30:36', 'verify_mode' => 15, 'in_out_mode' => 1, 'work_code' => 2]);
        $this->assertSame('S1', $d->refresh()->serial_number);
        Process::assertRan(fn ($p) => count($p->command) === 1 && json_decode($p->input, true)['Password'] === 1234);
    }

    public function test_bridge_error_is_shown_and_recorded(): void
    {
        $this->fakeBridge(['Ok' => false, 'Error' => 'Không kết nối được']);
        $d = $this->device('zk');
        $this->postJson("/api/devices/{$d->id}/sync")->assertUnprocessable()->assertJsonPath('message', 'Cổng: Không kết nối được');
        $this->assertSame('Không kết nối được', $d->refresh()->last_error);
        $this->artisan('attendance:sync')->assertFailed();
    }

    public function test_busy_device_is_refused(): void
    {
        $d = $this->device();
        Cache::lock("device:{$d->id}", 60)->get();
        $this->postJson("/api/devices/{$d->id}/sync")->assertUnprocessable();
        $this->assertSame(0, LuotCham::count());
    }

    public function test_import_attlog_file_skips_bad_and_duplicate_lines(): void
    {
        $d = $this->device();
        $file = UploadedFile::fake()->createWithContent('attlog.dat', implode("\r\n", [
            "    1\t2024-07-16 01:30:36\t1\t0\t1\t0", "    1\t2024-07-16 01:30:36\t1\t0\t1\t0",
            "   77\t2024-07-16 08:00:00\t1\t1\t15\t0", "5\t2024-02-31 08:00:00\t1\t0\t1\t0", 'rác', '',
        ]));
        $this->postJson('/api/devices/import', ['device_id' => $d->id, 'file' => $file])
            ->assertOk()->assertJsonPath('message', 'Cổng: Đọc 3 lượt, thêm mới 2, mã mới 2, bỏ qua 2 dòng lỗi.');
        $this->assertDatabaseHas('punches', ['code' => '77', 'in_out_mode' => 1, 'verify_mode' => 15]);
    }

    public function test_device_password_is_encrypted_and_kept_when_left_blank(): void
    {
        $form = ['name' => 'A', 'driver' => 'zk', 'host' => 'h', 'port' => 4370, 'machine_number' => 1];
        $this->postJson('/api/devices', $form + ['comm_password' => 987654])->assertOk();
        $d = MayChamCong::first();
        $this->assertStringNotContainsString('987654', DB::table('devices')->value('comm_password'));

        $this->putJson("/api/devices/{$d->id}", ['name' => 'B', 'comm_password' => ''] + $form)->assertOk();
        $this->assertEquals(987654, $d->refresh()->comm_password);
        $this->assertSame('B', $d->name);
        $this->getJson('/api/devices')->assertOk()->assertDontSee('987654');
        $this->postJson('/api/devices', ['driver' => 'xxx'] + $form)->assertJsonValidationErrors('driver');
    }

    public function test_filter_and_csv_export(): void
    {
        $d = $this->device();
        NhanVien::create(['code' => '1', 'name' => '=1+1']);
        foreach (['2024-07-01 00:00:00', '2024-07-02 23:59:59', '2024-07-03 00:00:00'] as $t) {
            LuotCham::insert(['device_id' => $d->id, 'code' => '1', 'punched_at' => $t]);
        }
        $this->getJson('/api/punches?from=2024-07-01&to=2024-07-02')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('punches.0.punched_at', '2024-07-02 23:59:59');
        $this->getJson('/api/punches?from=sai&to=2024-13-99')->assertOk();
        $this->getJson('/api/punches?from=2024-07-01&to=2024-07-02&per_page=1&page=2')->assertOk()->assertJsonPath('last_page', 2)->assertJsonPath('page', 2)->assertJsonCount(1, 'punches');
        foreach (['0', '-5', 'sai', '999999'] as $size) {
            $this->getJson("/api/punches?per_page={$size}")->assertOk();
        }
        $csv = $this->get('/api/punches/export?from=2024-07-01&to=2024-07-02')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}Ngày", $csv);
        $this->assertStringContainsString("2024-07-02,23:59:59,1,'=1+1,,Cổng", $csv);
        $this->assertStringNotContainsString('2024-07-03', $csv);
    }

    public function test_other_computers_are_refused(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->getJson('/api/punches')->assertForbidden();
    }

    public function test_writes_need_the_ajax_header_and_known_origin(): void
    {
        $this->flushHeaders()->post('/api/devices', [])->assertForbidden();

        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/devices', server: [
            'HTTP_ORIGIN' => $origin, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST', 'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-requested-with',
        ])->headers->get('Access-Control-Allow-Origin');
        $this->assertSame('http://127.0.0.1:8080', $preflight('http://127.0.0.1:8080'));
        $this->assertNull($preflight('http://trang-la.example'));
    }
}
