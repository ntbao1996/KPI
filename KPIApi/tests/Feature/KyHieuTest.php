<?php

namespace Tests\Feature;

use App\Models\CaTruc;
use App\Models\ChotThang;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NgayLich;
use App\Models\NhanVien;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Once;
use Tests\TestCase;

class KyHieuTest extends TestCase
{
    use RefreshDatabase;

    private NhanVien $person;

    /** Lịch 07:00–11:00, 13:00–17:00 từ thứ Hai đến thứ Bảy. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-20 09:00:00');
        $this->person = NhanVien::create(['name' => 'Trần A', 'code' => '11']);
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach (range(1, 6) as $weekday) {
            foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
                LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $this->person->id, 'weekday' => $weekday, 'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
            }
        }
        $this->signIn($this->account('admin'));
    }

    private function rows(): array
    {
        return array_map(fn ($i) => collect($i)->only(['key', 'code', 'name', 'note', 'color', 'paid'])->all(), $this->getJson('/api/timesheets/marks')->assertOk()->json('items'));
    }

    /** Sửa vài ô của một dòng rồi lưu. */
    private function change(string $key, array $values, ?string $from = null)
    {
        return $this->putJson('/api/timesheets/marks', ['from' => $from, 'items' => array_map(fn ($r) => $r['key'] === $key ? [...$r, ...$values] : $r, $this->rows())]);
    }

    private function leave(string $date, string $type, string $session = 'pm'): void
    {
        DonTu::forceCreate(['employee_id' => $this->person->id, 'kind' => 'leave', 'date' => $date, 'session' => $session, 'leave_type' => $type, 'status' => 'approved', 'reason' => 'x', 'created_by' => auth()->id()]);
    }

    private function day(string $date): array
    {
        return $this->getJson("/api/timesheets?from={$date}&to={$date}")->assertOk()->json('rows.0');
    }

    private function punches(string $date, string ...$clocks): void
    {
        $device = MayChamCong::first() ?? MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        LuotCham::insert(array_map(fn ($c) => ['device_id' => $device->id, 'code' => '11', 'punched_at' => "{$date} {$c}:00"], $clocks));
    }

    public function test_defaults_and_who_may_edit(): void
    {
        $this->assertSame(['Cả ngày', 'S', 'Chiều', 'Nghỉ', 'P', 'KL', 'NL', 'CD', 'T', 'TK', 'RT'], array_column($this->rows(), 'code'));
        $this->assertSame([null, null, null, null, true, false, null, true, null, null, null], array_column($this->rows(), 'paid'));
        $rows = $this->rows();
        foreach (['hr', 'employee'] as $role) {
            $this->signIn($this->account($role));
            $this->getJson('/api/timesheets/marks')->assertOk()->assertJsonPath('history', []);
            $this->putJson('/api/timesheets/marks', ['items' => $rows])->assertForbidden();
        }
    }

    public function test_renaming_changes_every_place(): void
    {
        NgayLich::create(['date' => '2027-01-01', 'is_holiday' => true]);
        $this->change('holiday', ['code' => 'lễ'])->assertOk();
        $this->change('P', ['code' => 'F', 'name' => 'Phép năm', 'color' => '#123456'])->assertOk();
        $this->getJson('/api/actual-schedules?date=2027-01-20')->assertJsonPath('marks.holiday', 'LỄ')->assertJsonPath('marks.am_holiday', 'S, LỄ/2');
        $this->getJson("/api/requests/options?employee_id={$this->person->id}")->assertJsonPath('leaves.P', 'Phép năm (F)');
        $this->leave('2027-01-12', 'P');
        $this->assertStringContainsString('Phép năm', DonTu::first()->summary());
        $this->assertSame(['leave', 'P', 240], array_values(array_intersect_key($this->day('2027-01-12')['sessions']['pm'], ['status' => 1, 'leave' => 1, 'minutes' => 1])));
    }

    public function test_bad_rows_are_refused(): void
    {
        foreach ([['code' => 'kl'], ['code' => 'S'], ['code' => 'P/2'], ['code' => ''], ['code' => 'QUADAI'], ['name' => ''], ['color' => 'red'], ['color' => 'url(x)']] as $values) {
            $this->change('P', $values)->assertUnprocessable();
        }
        $this->putJson('/api/timesheets/marks', ['items' => array_slice($this->rows(), 1)])->assertJsonValidationErrors('items'); // bỏ loại có sẵn
        $this->putJson('/api/timesheets/marks', ['items' => 'x'])->assertUnprocessable();
        $this->change('P', ['key' => 'x9'])->assertJsonValidationErrors('items');
        $this->assertSame('P', $this->rows()[4]['code']);
    }

    public function test_working_marks_can_be_renamed(): void
    {
        $this->change('am', ['code' => 'Sáng', 'color' => 'vang'])->assertOk();
        $this->change('rest', ['code' => 'Off'])->assertOk();
        $marks = $this->getJson('/api/actual-schedules?date=2027-01-20')->assertOk()->json('marks');
        $this->assertSame(['Cả ngày', 'Sáng', 'Off', 'Sáng, NL/2'], [$marks['full'], $marks['am'], $marks['off'], $marks['am_holiday']]);
        $this->assertSame(['vang', ''], [$this->rows()[1]['color'], $this->rows()[0]['color']]); // buổi làm được để không màu
        foreach ([['full', ['code' => 'Cả ngày/2']], ['full', ['code' => 'Làm việc cả ngày']], ['full', ['code' => 'p']], ['P', ['code' => 'A B']], ['P', ['color' => '']]] as [$key, $values]) {
            $this->change($key, $values)->assertUnprocessable();
        }
        $this->change('P', ['code' => 'S'])->assertOk(); // chữ S đã nhường chỗ

        // Bảng đã lưu trước khi có các dòng buổi làm thì vẫn hiện đủ, buổi làm đứng đầu.
        $saved = json_decode(\DB::table('settings')->where('name', 'mark_rules')->value('value'), true);
        $saved['items'] = array_diff_key($saved['items'], ['full' => 1, 'am' => 1, 'pm' => 1, 'rest' => 1]);
        \DB::table('settings')->where('name', 'mark_rules')->update(['value' => json_encode($saved)]);
        Once::flush();
        $this->assertSame(['full', 'am', 'pm', 'rest', 'P'], array_slice(array_column($this->rows(), 'key'), 0, 5));
    }

    public function test_paid_changes_apply_from_a_day(): void
    {
        $this->leave('2027-01-08', 'KL');
        $this->leave('2027-01-12', 'KL');
        $this->change('KL', ['paid' => true])->assertJsonValidationErrors('items'); // chưa chọn ngày
        $this->change('KL', ['paid' => true], '2027-01-10')->assertOk();
        $minutes = fn () => array_map(fn ($d) => $this->day($d)['sessions']['pm']['minutes'], ['2027-01-08', '2027-01-12']);
        $this->assertSame([0, 240], $minutes());
        $this->change('KL', ['color' => 'do'])->assertOk(); // không đổi hưởng lương thì không cần ngày
        $this->assertSame([0, 240], $minutes());
        $this->getJson('/api/timesheets/marks')->assertJsonCount(1, 'history')->assertJsonPath('history.0.from', '2027-01-10');
        ChotThang::forceCreate(['month' => '2027-01', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $this->change('KL', ['paid' => false], '2027-01-15')->assertJsonValidationErrors('date');
    }

    public function test_custom_leave_can_be_requested_and_kept(): void
    {
        $add = fn (string $code, bool $paid) => $this->putJson('/api/timesheets/marks', ['items' => [...$this->rows(), ['key' => null, 'code' => $code, 'name' => 'Đi học', 'note' => null, 'color' => 'hong', 'paid' => $paid]]]);
        $add('ĐH', true)->assertOk();
        $this->assertSame('x1', $this->rows()[11]['key']);
        $this->postJson('/api/requests', ['employee_id' => $this->person->id, 'kind' => 'leave', 'date' => '2027-01-25', 'session' => 'all', 'leave_type' => 'x1', 'reason' => 'Học'])->assertCreated();
        $this->leave('2027-01-12', 'x1');
        $this->assertSame(240, $this->day('2027-01-12')['sessions']['pm']['minutes']); // trước ngày thêm vẫn tính
        $this->putJson('/api/timesheets/marks', ['items' => array_slice($this->rows(), 0, 11)])->assertJsonValidationErrors('items'); // đã có đơn
        $this->getJson('/api/timesheets/monthly?month=2027-01')->assertOk();
        $this->assertSame(200, $this->get('/api/closings/2027-01/export')->getStatusCode());

        $add('CT', false)->assertOk();
        $this->putJson('/api/timesheets/marks', ['items' => array_slice($this->rows(), 0, 12)])->assertOk(); // chưa dùng thì bỏ được
        $add('CT', false)->assertOk();
        $this->assertSame('x3', $this->rows()[12]['key']); // khóa cũ không dùng lại
    }

    public function test_ward_duty_and_working_after_duty(): void
    {
        $this->postJson('/api/duties', ['employee_id' => $this->person->id, 'date' => '2027-01-12', 'role' => 'ward'])->assertCreated();
        $this->punches('2027-01-12', '07:00', '11:00', '13:00', '17:00');
        $this->punches('2027-01-13', '07:00', '11:00', '13:00', '17:00');
        $this->punches('2027-01-14', '07:00', '11:00', '13:00', '17:00');
        $duty = $this->day('2027-01-12');
        $this->assertSame(['ward', 'ok', 840, false], [$duty['duty']['role'], $duty['duty']['status'], $duty['duty']['minutes'], $duty['after_duty']]);
        $this->assertSame([true, 480], [$this->day('2027-01-13')['after_duty'], $this->day('2027-01-13')['work_minutes']]);
        $this->assertFalse($this->day('2027-01-14')['after_duty']);
        $this->getJson('/api/actual-schedules?date=2027-01-13')->assertJsonPath('people.0.days.2027-01-13.mark', 'am')->assertJsonPath('people.0.days.2027-01-12.duty', 'ward');
        $this->getJson('/api/calendar?month=2027-01')->assertJsonPath('totals.0.ward', 1);
        $this->assertSame(1, CaTruc::where('role', 'ward')->count());
    }

    public function test_holiday_rest_shows_on_the_timesheet(): void
    {
        $this->travelTo('2027-01-07 09:00:00');
        NgayLich::create(['date' => '2027-01-01', 'is_holiday' => true]);
        NgayLich::create(['date' => '2027-01-15', 'has_surgery' => true]);
        $this->putJson("/api/actual-schedules/{$this->person->id}/2027-01-12", ['mark' => 'holiday'])->assertOk();
        $this->postJson('/api/actual-weeks/2027-01-11/finalize')->assertOk();
        $this->travelTo('2027-01-20 09:00:00');
        $this->assertSame([2, 0, []], [$this->day('2027-01-12')['holiday_rest'], $this->day('2027-01-12')['work_minutes'], $this->day('2027-01-12')['sessions']]);
    }
}
