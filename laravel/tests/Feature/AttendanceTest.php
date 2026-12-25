<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Employee;
use App\Models\Punch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function device(string $driver = 'demo', array $extra = []): Device
    {
        return Device::create(['name' => 'Cổng', 'driver' => $driver, 'host' => '10.0.0.1', 'port' => 4370, 'machine_number' => 1, 'enabled' => true, ...$extra]);
    }

    private function fakeBridge(array $result): void
    {
        config(['attendance.bridge_path' => __FILE__]); // chỉ cần file tồn tại, tiến trình là giả
        Process::fake(['*' => Process::result("rác của SDK\n@@RESULT ".json_encode($result + [
            'Ok' => true, 'Error' => null, 'Serial' => 'S1', 'InvalidLogs' => 0, 'Users' => [], 'Logs' => [],
        ]))]);
    }

    public function test_sync_twice_does_not_duplicate_and_keeps_edited_name(): void
    {
        $d = $this->device();
        $this->post("/devices/{$d->id}/sync")->assertSessionHas('ok', 'Cổng: Đọc 70 lượt, thêm mới 70, nhân viên mới 5.');
        $this->put('/employees/'.Employee::firstWhere('code', '1')->id, ['name' => 'Nguyễn Văn A', 'department' => 'KT'])->assertSessionHasNoErrors();
        $this->post("/devices/{$d->id}/sync")->assertSessionHas('ok', 'Cổng: Đọc 70 lượt, thêm mới 0, nhân viên mới 0.');

        $this->assertSame(70, Punch::count());
        $this->assertSame('Nguyễn Văn A', Employee::firstWhere('code', '1')->name);
    }

    public function test_bridge_result_is_stored_and_request_goes_through_stdin(): void
    {
        $this->fakeBridge([
            'Users' => [['Code' => '007', 'Name' => 'Bảy']],
            'Logs' => [['Code' => '007', 'Time' => '2024-07-16T01:30:36', 'Verify' => 15, 'InOut' => 1, 'WorkCode' => 2]],
        ]);
        $d = $this->device('zk', ['comm_password' => 1234]);
        $this->post("/devices/{$d->id}/sync")->assertSessionHas('ok');

        $this->assertDatabaseHas('punches', ['code' => '007', 'punched_at' => '2024-07-16 01:30:36', 'verify_mode' => 15, 'in_out_mode' => 1, 'work_code' => 2]);
        $this->assertSame('S1', $d->refresh()->serial_number);
        Process::assertRan(fn ($p) => count($p->command) === 1 && json_decode($p->input, true)['Password'] === 1234);
    }

    public function test_bridge_error_is_shown_and_recorded(): void
    {
        $this->fakeBridge(['Ok' => false, 'Error' => 'Không kết nối được']);
        $d = $this->device('zk');
        $this->post("/devices/{$d->id}/sync")->assertSessionHas('error', 'Cổng: Không kết nối được');
        $this->assertSame('Không kết nối được', $d->refresh()->last_error);
        $this->artisan('attendance:sync')->assertFailed();
    }

    public function test_busy_device_is_refused(): void
    {
        $d = $this->device();
        Cache::lock("device:{$d->id}", 60)->get();
        $this->post("/devices/{$d->id}/sync")->assertSessionHas('error');
        $this->assertSame(0, Punch::count());
    }

    public function test_import_attlog_file_skips_bad_and_duplicate_lines(): void
    {
        $d = $this->device();
        $file = UploadedFile::fake()->createWithContent('attlog.dat', implode("\r\n", [
            "    1\t2024-07-16 01:30:36\t1\t0\t1\t0", "    1\t2024-07-16 01:30:36\t1\t0\t1\t0",
            "   77\t2024-07-16 08:00:00\t1\t1\t15\t0", "5\t2024-02-31 08:00:00\t1\t0\t1\t0", 'rác', '',
        ]));
        $this->post('/devices/import', ['device_id' => $d->id, 'file' => $file])
            ->assertSessionHas('ok', 'Cổng: Đọc 3 lượt, thêm mới 2, nhân viên mới 2, bỏ qua 2 dòng lỗi.');
        $this->assertDatabaseHas('punches', ['code' => '77', 'in_out_mode' => 1, 'verify_mode' => 15]);
    }

    public function test_device_password_is_encrypted_and_kept_when_left_blank(): void
    {
        $form = ['name' => 'A', 'driver' => 'zk', 'host' => 'h', 'port' => 4370, 'machine_number' => 1];
        $this->post('/devices', $form + ['comm_password' => 987654])->assertSessionHasNoErrors();
        $d = Device::first();
        $this->assertStringNotContainsString('987654', DB::table('devices')->value('comm_password'));

        $this->put("/devices/{$d->id}", ['name' => 'B', 'comm_password' => ''] + $form)->assertSessionHasNoErrors();
        $this->assertEquals(987654, $d->refresh()->comm_password);
        $this->assertSame('B', $d->name);
        $this->get("/devices/{$d->id}/edit")->assertOk()->assertDontSee('987654');
        $this->post('/devices', ['driver' => 'xxx'] + $form)->assertSessionHasErrors('driver');
    }

    public function test_filter_and_csv_export(): void
    {
        $d = $this->device();
        Employee::create(['code' => '1', 'name' => '=1+1']);
        foreach (['2024-07-01 00:00:00', '2024-07-02 23:59:59', '2024-07-03 00:00:00'] as $t) {
            Punch::insert(['device_id' => $d->id, 'code' => '1', 'punched_at' => $t]);
        }
        $this->get('/?from=2024-07-01&to=2024-07-02')->assertOk()->assertSee('2 lượt chấm công');
        $this->get('/?from=sai&to=2024-13-99')->assertOk();
        $csv = $this->get('/export?from=2024-07-01&to=2024-07-02')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}Ngày", $csv);
        $this->assertStringContainsString("2024-07-02,23:59:59,1,'=1+1,,Cổng", $csv);
        $this->assertStringNotContainsString('2024-07-03', $csv);
    }

    public function test_other_computers_are_refused(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->get('/')->assertForbidden();
    }
}
