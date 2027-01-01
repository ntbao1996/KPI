<?php

namespace Tests\Feature;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TaoMaTest extends TestCase
{
    use RefreshDatabase;

    private MayChamCong $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 12:00:00');
        $this->device = MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h', 'enabled' => true]);
        NhanVien::create(['name' => 'Người Cũ', 'code' => '248']);
        NhanVien::create(['name' => 'BS. Nguyễn Văn An']);
        NhanVien::create(['name' => 'Lê Thị Bình']);
        NhanVien::create(['name' => 'Đã Nghỉ', 'left_on' => '2026-12-01']);
        $this->signIn($this->account('admin', null, ['username' => 'sep']));
    }

    private function send(array $codes)
    {
        $people = array_map(fn ($id, $code) => ['employee_id' => $id, 'code' => $code], array_keys($codes), $codes);

        return $this->postJson("/api/employees/device-codes/{$this->device->id}", ['people' => $people]);
    }

    public function test_lists_people_without_a_code_and_the_next_number(): void
    {
        User::create(User::NO_LOGIN + ['code' => '9999', 'name' => 'THU WEB']);
        MayChamCong::create(['name' => 'Kho', 'driver' => 'zk', 'host' => 'h', 'enabled' => true]);
        MayChamCong::create(['name' => 'Tắt', 'driver' => 'demo', 'host' => 'h', 'enabled' => false]);
        $r = $this->getJson('/api/employees/device-codes')->assertOk()->assertJsonPath('next', 249)->assertJsonPath('unknown', 1);
        $this->assertSame(['NGUYEN VAN AN', 'LE THI BINH'], $r->json('people.*.device_name'));
        $this->assertSame(['Cổng'], $r->json('devices.*.name'));
    }

    public function test_device_gets_the_code_before_the_web_does(): void
    {
        $this->send([2 => '249', 3 => '5'])->assertOk()->assertJsonPath('message', 'Máy đã nhận 1/2 mã. Nhân viên đến máy lấy vân tay đúng mã của mình.')
            ->assertJsonPath('results.*.status', ['added', 'exists']);
        $this->assertSame(['249', 'NGUYEN VAN AN'], array_values(NhanVien::find(2)->account->only(['code', 'device_name'])));
        $this->assertNull(NhanVien::find(3)->code); // mã 5 đã có người trên máy

        $rows = $this->getJson("/api/employees/device-codes/{$this->device->id}")->assertOk()->collect('rows')->keyBy('code');
        $this->assertSame(['waiting', 'BS. Nguyễn Văn An'], [$rows['249']['status'], $rows['249']['employee']]);
        $this->assertSame(['ready', null], [$rows['5']['status'], $rows['5']['employee']]);
        $this->assertSame('missing', $rows['248']['status']);
    }

    public function test_used_codes_and_wrong_people_never_reach_the_device(): void
    {
        LuotCham::insert(['device_id' => $this->device->id, 'code' => '77', 'punched_at' => '2020-01-01 07:00:00']);
        foreach ([[2 => '248'], [2 => '77'], [2 => '0249'], [2 => 'A1'], [2 => '249', 3 => '249'], [1 => '249'], [4 => '249'], [99 => '249'], []] as $codes) {
            $this->send($codes)->assertUnprocessable();
        }
        $this->assertNull(Cache::get("demo_codes:{$this->device->id}"));
    }

    public function test_other_device_types_are_refused(): void
    {
        $this->device->update(['driver' => 'zk']);
        $this->send([2 => '249'])->assertUnprocessable()->assertJsonPath('message', 'Loại máy này chưa tạo mã từ web được.');
        $this->getJson("/api/employees/device-codes/{$this->device->id}")->assertUnprocessable();
    }

    public function test_busy_device_changes_nothing(): void
    {
        Cache::lock("device:{$this->device->id}", 60)->get();
        $this->send([2 => '249'])->assertUnprocessable();
        $this->assertNull(NhanVien::find(2)->code);
    }
}
