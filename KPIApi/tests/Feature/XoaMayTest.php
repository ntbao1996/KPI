<?php

namespace Tests\Feature;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class XoaMayTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = ['name' => 'Cổng', 'driver' => 'zk', 'host' => '10.0.0.5', 'port' => 4370, 'machine_number' => 1, 'enabled' => true];

    public function test_device_without_punches_is_removed(): void
    {
        $this->signIn($this->account('admin'));
        $this->postJson('/api/devices', self::FORM)->assertOk();
        $lock = Cache::lock('device:1', 60);
        $lock->get();
        $this->postJson('/api/devices/1/delete')->assertStatus(422); // đang tải dữ liệu
        $lock->release();
        $this->postJson('/api/devices/1/delete')->assertOk()->assertJsonPath('message', 'Cổng: đã xóa.');
        $this->assertSame(0, DB::table('devices')->count());
        $this->postJson('/api/devices/1/delete')->assertNotFound();
        $this->signIn($this->account('hr'));
        $this->postJson('/api/devices/1/delete')->assertForbidden();
    }

    public function test_punches_are_kept_and_the_same_device_is_restored(): void
    {
        $this->signIn($this->account('admin'));
        $this->postJson('/api/devices', self::FORM + ['comm_password' => 123])->assertOk();
        LuotCham::insert(['device_id' => 1, 'code' => '5', 'punched_at' => '2026-12-02 07:00:00']);
        $this->postJson('/api/devices/1/delete')->assertOk()->assertJsonPath('message', 'Cổng: đã xóa khỏi danh sách, lượt chấm đã tải được giữ lại.');
        $this->getJson('/api/devices')->assertJsonCount(0, 'devices');
        $this->assertSame([0, 1, 0], [MayChamCong::where('enabled', true)->count(), LuotCham::count(), (int) DB::table('devices')->value('enabled')]);
        $this->getJson('/api/punches?from=2026-12-01&to=2026-12-03')->assertOk()->assertSee('2026-12-02')->assertSee('C\u1ed5ng', false); // vẫn biết máy nào
        $this->postJson('/api/devices/1/sync')->assertNotFound();
        $this->putJson('/api/devices/1', self::FORM)->assertNotFound();

        $this->postJson('/api/devices', ['host' => '10.0.0.6', 'name' => 'Khác'] + self::FORM)->assertOk();
        $this->assertSame(2, DB::table('devices')->count());
        $this->assertStringContainsString('nối lại', $this->postJson('/api/devices', ['name' => 'Cổng mới'] + self::FORM)->assertOk()->json('message'));
        $device = MayChamCong::find(1);
        $this->assertSame([2, 'Cổng mới', true, null], [DB::table('devices')->count(), $device->name, $device->enabled, $device->comm_password]);
    }
}
