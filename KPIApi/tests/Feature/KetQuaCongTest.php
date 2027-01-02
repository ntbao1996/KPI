<?php

namespace Tests\Feature;

use App\Models\CaTruc;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\NhanSu\DocBangExcel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hôm nay là 05/01/2027, tính công tháng 12/2026. Người 3 chưa có mã. */
class KetQuaCongTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 12:00:00');
        $period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach ([1, 2, 3] as $id) {
            NhanVien::create(['code' => $id === 3 ? null : "1{$id}", 'name' => "Người {$id}", 'hired_on' => '2026-12-01']);
            foreach (range(1, 5) as $weekday) {
                foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
                    LichLamViec::insert(['schedule_period_id' => $period->id, 'employee_id' => $id, 'weekday' => $weekday, 'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
                }
            }
        }
        foreach (['04', '11', '18', '25'] as $day) {
            NgayLich::create(['date' => "2026-12-{$day}", 'has_surgery' => true, 'is_holiday' => false]);
        }
        $hr = $this->account('hr', 2);
        $this->punches('2026-12-01', '07:30', '11:00', '13:00', '17:00'); // trễ 30 phút
        $this->punches('2026-12-02', '07:00', '11:00', '13:00', '17:00', '17:01');
        $this->punches('2026-12-03', '07:01', '11:00', '13:00', '17:00'); // ra trực, làm cả ngày
        $this->punches('2026-12-04', '07:00', '11:00'); // chiều nghỉ phép
        $this->punches('2026-12-07', '07:00', '13:00', '17:00'); // sáng thiếu lượt
        DonTu::create(['employee_id' => 1, 'kind' => 'leave', 'leave_type' => 'P', 'date' => '2026-12-04', 'session' => 'pm', 'reason' => 'Việc nhà', 'status' => 'approved', 'created_by' => $hr->id]);
        $this->signIn($this->account('admin'));
    }

    private function punches(string $date, string ...$clocks): void
    {
        $device = MayChamCong::first() ?? MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        LuotCham::insert(array_map(fn ($c) => ['device_id' => $device->id, 'code' => '11', 'punched_at' => "{$date} {$c}:00"], $clocks));
    }

    private function text(array $row, string $date): array
    {
        return array_map(fn ($line) => implode(' ', array_column($line, 'text')), $row['days'][$date]['lines']);
    }

    public function test_result_uses_schedules_duties_and_punches(): void
    {
        CaTruc::create(['employee_id' => 1, 'date' => '2026-12-09', 'role' => 'nurse']);
        $result = $this->getJson('/api/timesheets/result?month=2026-12')->assertOk()->assertJsonCount(31, 'days')->assertJsonCount(2, 'rows')
            ->assertJsonPath('no_code', ['Người 3'])->assertJsonPath('sources.duties', 1)->assertJsonPath('sources.punches', 18)->assertJsonPath('sources.periods.0.name', 'Đợt 1')->assertJsonPath('open', [])->json();
        $row = $result['rows'][0];
        $this->assertSame(['X', ''], $this->text($row, '2026-12-01'));
        $this->assertTrue($row['days']['2026-12-01']['fault']);
        $this->assertFalse($row['days']['2026-12-02']['fault']);
        $this->assertSame(['S P/2', ''], $this->text($row, '2026-12-04'));
        $this->assertSame(['?/2 Chiều', ''], $this->text($row, '2026-12-07'));
        $this->assertSame(['V', ''], $this->text($row, '2026-12-08'));
        $this->assertSame(['V', 'TV'], $this->text($row, '2026-12-09')); // có ca trực mà không chấm
        $this->assertArrayNotHasKey('2026-12-06', $row['days']); // Chủ nhật

        // Cột tổng khớp với bảng công tháng đang có.
        $month = $this->getJson('/api/timesheets/monthly?month=2026-12')->json('rows.0');
        $this->assertEquals([4, $month['total'] / 60, $month['shortage_left'] / 60, 0.5, 0, $month['light'] + $month['heavy']],
            [$row['totals']['worked'], $row['totals']['hours'], $row['totals']['shortage'], $row['totals']['P'], $row['totals']['duties'], $row['totals']['faults']]);
    }

    public function test_export_matches_the_screen(): void
    {
        $result = $this->getJson('/api/timesheets/result?month=2026-12')->json();
        $response = $this->get('/api/timesheets/result/export?month=2026-12')->assertOk()->assertDownload('Ket-qua-tinh-cong-2026-12-TAM-TINH.xlsx');
        $sheets = DocBangExcel::grids(file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertCount(5, $sheets);
        $grid = $sheets[0];
        $this->assertSame('KẾT QUẢ TÍNH CÔNG THÁNG 12/2026', $grid[0][0]);
        $this->assertStringContainsString('TẠM TÍNH', $grid[1][0]);
        $this->assertSame(['TT', 'Họ và tên', 'Chức danh', "T3\n01"], array_slice($grid[3], 0, 4));
        $this->assertSame(array_column($result['columns'], 'name'), array_slice($grid[3], 34));
        $this->assertSame(['Người 1', 'X*', 'S P/2'], [$grid[4][1], $grid[4][3], $grid[4][6]]);
        $this->assertEquals(array_values($result['rows'][0]['totals']), array_map(fn ($i) => (float) $grid[4][34 + $i], range(0, 9)));

        $one = $this->get('/api/timesheets/result/export?month=2026-12&ids=2')->assertOk();
        $this->assertCount(5, DocBangExcel::grids(file_get_contents($one->baseResponse->getFile()->getPathname()))[0]); // ba dòng đầu, tên cột, một người
        $this->getJson('/api/timesheets/result/export?month=2026-12&ids=a')->assertJsonValidationErrors('ids');
        $this->getJson('/api/timesheets/result')->assertJsonValidationErrors('month');
    }

    public function test_employee_sees_only_their_own_result(): void
    {
        $this->signIn($this->account('employee', 1));
        $this->getJson('/api/timesheets/result?month=2026-12')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.name', 'Người 1')->assertJsonPath('no_code', []);
        $this->getJson('/api/timesheets/result/export?month=2026-12')->assertForbidden();
    }
}
