<?php

namespace Tests\Feature;

use App\Models\ChamBu;
use App\Models\ChotThang;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChamBuTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    /** Người 1 chấm thiếu lượt ra buổi sáng 09/12 và vào trễ 10 phút; người 2 là nhân sự; mã 99 chưa ghép với ai. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        NhanVien::create(['code' => '11', 'name' => 'Trần A']);
        NhanVien::create(['code' => '12', 'name' => 'Lê B']);
        NhanVien::create(['name' => 'Chưa Mã']);
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
            LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => 1, 'weekday' => 3, 'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
        }
        $device = MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h', 'enabled' => true]);
        foreach ([['11', '07:10:20'], ['11', '13:00:00'], ['11', '17:00:00'], ['12', '07:00:00'], ['99', '07:00:00']] as [$code, $clock]) {
            LuotCham::insert(['device_id' => $device->id, 'code' => $code, 'punched_at' => "2026-12-09 {$clock}"]);
        }
        $this->hr = $this->account('hr', 2);
        $this->signIn($this->hr);
    }

    private function fix(array $data)
    {
        return $this->postJson('/api/punches/corrections', $data + ['reason' => 'Quên chấm ra']);
    }

    private function day(): array
    {
        return collect($this->getJson('/api/timesheets?from=2026-12-09&to=2026-12-09')->assertOk()->json('rows'))->firstWhere('employee_id', 1);
    }

    private function listed(string $show = ''): array
    {
        return $this->getJson("/api/punches?from=2026-12-09&to=2026-12-09&q=11&show={$show}")->assertOk()->json('punches');
    }

    public function test_missing_punch_is_added_and_counted_until_cancelled(): void
    {
        $this->assertSame('missing', $this->day()['sessions']['am']['status']);
        $this->fix(['employee_id' => 1, 'date' => '2026-12-09', 'time' => '11:00'])->assertCreated()->assertJsonPath('message', 'Đã chấm bù cho Trần A lúc 11:00 ngày 09/12/2026.');
        $day = $this->day();
        $this->assertSame(['ok', ['11:00'], []], [$day['sessions']['am']['status'], $day['corrections'], $day['edits']]);
        $row = $this->listed('fixed')[0];
        $this->assertSame([null, '11', 'Trần A', '2026-12-09 11:00:00', null, 'Quên chấm ra', 'hr'], [$row['id'], $row['code'], $row['name'], $row['punched_at'], $row['original_at'], $row['reason'], $row['created_by_name']]);
        $this->assertSame([4, 5], [count($this->listed()), LuotCham::count()]);

        $this->postJson('/api/punches/corrections/1/cancel')->assertOk();
        $this->postJson('/api/punches/corrections/1/cancel')->assertUnprocessable();
        $this->assertSame(['missing', []], [$this->day()['sessions']['am']['status'], $this->day()['corrections']]);
        $this->assertSame([3, 0, 'hr'], [count($this->listed()), count($this->listed('fixed')), $this->listed('cancelled')[0]['cancelled_by_name']]);
        $this->fix(['employee_id' => 1, 'date' => '2026-12-09', 'time' => '11:00'])->assertCreated(); // hủy rồi thì chấm bù lại được
    }

    public function test_time_is_changed_without_touching_the_punch(): void
    {
        $this->assertSame(10, $this->day()['sessions']['am']['late']);
        $this->fix(['punch_id' => 1, 'time' => '07:00', 'reason' => 'Máy sai giờ'])->assertCreated()->assertJsonPath('message', 'Đã chỉnh giờ của Trần A từ 07:10 thành 07:00 ngày 09/12/2026.');
        $day = $this->day();
        $this->assertSame([['07:00', '13:00', '17:00'], ['07:10 → 07:00'], 0], [$day['punches'], $day['edits'], $day['sessions']['am']['late']]);
        $this->assertSame('2026-12-09 07:10:20', DB::table('punches')->where('id', 1)->value('punched_at'));
        $this->assertSame(['2026-12-09 07:00:00', '2026-12-09 07:10:20', 1], [$this->listed()[2]['punched_at'], $this->listed()[2]['original_at'], $this->listed()[2]['id']]);
        $this->fix(['punch_id' => 1, 'time' => '07:05'])->assertJsonValidationErrors('punch_id'); // phải hủy lần trước
        $this->fix(['employee_id' => 1, 'date' => '2026-12-09', 'time' => '07:10'])->assertCreated(); // giờ cũ không còn dùng nên trống chỗ

        $csv = $this->get('/api/punches/export?from=2026-12-09&to=2026-12-09&q=11')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Chỉnh giờ",07:10:20,"Máy sai giờ",hr', $csv);
        $this->postJson('/api/punches/corrections/1/cancel')->assertJsonPath('message', 'Đã hủy chỉnh giờ của Trần A, trở về giờ máy ghi 07:10.');
        $this->assertSame([], $this->day()['edits']);
    }

    public function test_refuses_bad_input(): void
    {
        $add = ['employee_id' => 1, 'date' => '2026-12-09', 'time' => '11:00'];
        foreach ([[['reason' => ''], 'reason'], [['reason' => '  '], 'reason'], [['time' => '25:00'], 'time'], [['time' => '13:00'], 'time'], [['date' => '2026-12-20', 'time' => '12:01'], 'time'],
            [['employee_id' => 3], 'employee_id'], [['employee_id' => 99], 'employee_id'], [['employee_id' => null], 'employee_id'], [['date' => null], 'date']] as [$change, $field]) {
            $this->fix($change + $add)->assertJsonValidationErrors($field);
        }
        $this->fix(['punch_id' => 5, 'time' => '07:30'])->assertJsonValidationErrors('punch_id'); // mã chưa ghép
        $this->fix(['punch_id' => 1, 'time' => '07:10'])->assertJsonValidationErrors('time');
        $this->fix(['punch_id' => 1, 'time' => '13:00'])->assertJsonValidationErrors('time');
        DonTu::create(['employee_id' => 1, 'kind' => 'punch', 'date' => '2026-12-09', 'starts_min' => 660, 'reason' => 'x', 'status' => 'level1', 'created_by' => $this->hr->id]);
        $this->fix($add)->assertJsonValidationErrors('time');
        NhanVien::find(1)->update(['left_on' => '2026-12-08']);
        $this->fix(['time' => '11:30'] + $add)->assertJsonValidationErrors('date');
        $this->assertSame(0, ChamBu::count());
    }

    public function test_not_for_oneself(): void
    {
        $this->fix(['employee_id' => 2, 'date' => '2026-12-09', 'time' => '11:00'])->assertJsonValidationErrors('employee_id');
        $this->fix(['punch_id' => 4, 'time' => '06:50'])->assertJsonValidationErrors('employee_id');
        $this->assertSame([1], $this->getJson('/api/punches/people')->assertOk()->json('people.*.id'));
        $this->signIn($this->account('admin'))->fix(['punch_id' => 4, 'time' => '06:50'])->assertCreated();
        $this->signIn($this->hr)->postJson('/api/punches/corrections/1/cancel')->assertJsonValidationErrors('employee_id');
    }

    public function test_closed_month_is_locked(): void
    {
        $this->fix(['employee_id' => 1, 'date' => '2026-12-09', 'time' => '11:00'])->assertCreated();
        ChotThang::create(['month' => '2026-12', 'version' => 1, 'closed_by' => $this->hr->id, 'closed_at' => now()]);
        $this->fix(['punch_id' => 1, 'time' => '07:00'])->assertJsonValidationErrors('date');
        $this->postJson('/api/punches/corrections/1/cancel')->assertJsonValidationErrors('date');
        $this->assertSame(1, ChamBu::active()->count());
    }

    public function test_permissions_and_employee_is_kept(): void
    {
        $this->fix(['employee_id' => 1, 'date' => '2026-12-09', 'time' => '11:00'])->assertCreated();
        $this->assertStringContainsString('có chấm bù', json_encode($this->postJson('/api/employees/1/delete')->assertUnprocessable()->json(), JSON_UNESCAPED_UNICODE));
        $this->signIn($this->account('employee', 1, ['permissions' => ['punches.view', 'punches.export']]));
        $this->getJson('/api/punches')->assertOk();
        $this->getJson('/api/punches/people')->assertForbidden();
        $this->fix(['employee_id' => 2, 'date' => '2026-12-09', 'time' => '11:00'])->assertForbidden();
        $this->postJson('/api/punches/corrections/1/cancel')->assertForbidden();
        $this->postJson('/api/punches/sync')->assertForbidden();
    }

    public function test_sync_button_stores_only_new_punches(): void
    {
        $this->postJson('/api/punches/sync')->assertOk()->assertJsonPath('message', 'Cổng: thêm 70 lượt mới, 5 mã chưa biết.');
        $last = LuotCham::max('id');
        LuotCham::whereKey($last)->delete();
        $this->postJson('/api/punches/sync')->assertOk()->assertJsonPath('message', 'Cổng: thêm 1 lượt mới.');
        DB::enableQueryLog();
        $this->postJson('/api/punches/sync')->assertOk()->assertJsonPath('message', 'Cổng: không có lượt mới.');
        $this->assertEmpty(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'into "punches"')));
        $this->assertSame(75, LuotCham::count());

        // Một máy lỗi thì máy kia vẫn tải.
        config(['cham_cong.bridge_path' => 'khong-co.exe']);
        MayChamCong::create(['name' => 'Kho', 'driver' => 'zk', 'host' => 'h2', 'enabled' => true]);
        $this->postJson('/api/punches/sync')->assertUnprocessable()->assertJsonPath('message', 'Cổng: không có lượt mới. Kho: Không tìm thấy ChamCong.DeviceBridge.exe.');
        MayChamCong::query()->update(['enabled' => false]);
        $this->postJson('/api/punches/sync')->assertUnprocessable()->assertJsonPath('message', 'Chưa có máy chấm công nào đang bật.');
    }
}
