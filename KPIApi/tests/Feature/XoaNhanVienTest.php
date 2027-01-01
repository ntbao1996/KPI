<?php

namespace Tests\Feature;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class XoaNhanVienTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['A', 'B', 'C', 'D'] as $i => $name) {
            NhanVien::create(['name' => "Người {$name}", 'code' => '10'.$i]);
        }
        $period = DB::table('schedule_periods')->insertGetId(['name' => 'Đợt 1', 'starts_on' => '2026-12-01']);
        DB::table('schedules')->insert(['schedule_period_id' => $period, 'employee_id' => 1, 'weekday' => 1, 'session' => 'am', 'kind' => 'work', 'starts_min' => 420, 'ends_min' => 660]);
        $device = MayChamCong::create(['name' => 'Cổng', 'driver' => 'zk', 'host' => 'h', 'port' => 1, 'machine_number' => 1]);
        LuotCham::insert(['device_id' => $device->id, 'code' => '100', 'punched_at' => '2026-12-02 07:00:00']);
        $this->signIn($this->account('hr'));
    }

    private function remove(array $ids, bool $schedules = false)
    {
        return $this->postJson('/api/employees/delete', ['ids' => $ids, 'with_schedules' => $schedules]);
    }

    public function test_deletes_one_or_many_and_keeps_punches(): void
    {
        $this->getJson('/api/employees')->assertJsonPath('employees.0.has_schedule', true)->assertJsonPath('employees.1.has_schedule', false);
        $this->remove([2])->assertOk()->assertJsonPath('message', 'Đã xóa 1 nhân viên.');
        $this->assertStringContainsString('Người A (có lịch làm việc)', $this->remove([1, 3])->assertUnprocessable()->json('message'));
        $this->assertSame([3, 1], [NhanVien::count(), DB::table('schedules')->count()]); // không xóa ai
        $this->remove([1, 3], true)->assertOk()->assertJsonPath('message', 'Đã xóa 2 nhân viên.');
        $this->assertSame([4], NhanVien::pluck('id')->all());
        $this->assertSame([0, 1], [DB::table('schedules')->count(), LuotCham::count()]);
        $this->assertTrue(User::unknownCodes()->where('code', '100')->exists()); // mã trở lại nhóm chưa biết của ai
    }

    public function test_people_with_history_are_kept(): void
    {
        $this->account('employee', 2);
        DB::table('duties')->insert(['employee_id' => 3, 'date' => '2026-12-05']);
        NhanVien::find(1)->update(['evaluator_id' => 4]);
        $message = $this->remove([2, 3, 4], true)->assertUnprocessable()->json('message');
        foreach (['Người B (có tài khoản đăng nhập)', 'Người C (có lịch trực)', 'Người D (đang chấm ABC cho 1 người khác)'] as $part) {
            $this->assertStringContainsString($part, $message);
        }
        $this->assertSame(4, NhanVien::count());
        $this->remove([1, 4], true)->assertOk(); // xóa cả người chấm lẫn người được chấm
        $this->assertSame(2, NhanVien::count());
    }

    public function test_input_and_roles(): void
    {
        $this->remove([])->assertJsonValidationErrors('ids');
        $this->remove([2, 99])->assertUnprocessable();
        $this->remove([2, 2])->assertUnprocessable();
        $this->remove(['x'])->assertUnprocessable();
        $this->assertSame(4, NhanVien::count());
        $this->signIn($this->account('employee', 2));
        $this->remove([3])->assertForbidden();
    }
}
