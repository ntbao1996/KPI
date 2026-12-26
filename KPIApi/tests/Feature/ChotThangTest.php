<?php

namespace Tests\Feature;

use App\Models\CaTruc;
use App\Models\ChotThang;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\KetQuaThang;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** Người 1 chấm ABC cho người 2. Người 3 làm Nhân sự. Người 4 chưa có mã. Hôm nay là 05/01/2027, chốt tháng 12/2026. */
class ChotThangTest extends TestCase
{
    use RefreshDatabase;

    private User $evaluator;

    private User $staff;

    private User $hr;

    private User $admin;

    private DotLich $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 12:00:00');
        $this->period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        foreach ([1 => null, 2 => 1, 3 => null, 4 => null] as $id => $evaluator) {
            NhanVien::create(['hr_id' => $id, 'code' => $id === 4 ? null : "1{$id}", 'name' => "Người {$id}", 'evaluator_id' => $evaluator, 'hired_on' => '2026-12-01']);
            foreach (range(1, 6) as $weekday) {
                foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
                    LichLamViec::insert(['schedule_period_id' => $this->period->id, 'employee_id' => $id, 'weekday' => $weekday,
                        'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
                }
            }
        }
        foreach (['04', '11', '18', '25'] as $day) {
            NgayLich::create(['date' => "2026-12-{$day}", 'has_surgery' => true, 'is_holiday' => false]);
        }
        [$this->evaluator, $this->staff] = [$this->account('employee', 1), $this->account('employee', 2)];
        [$this->hr, $this->admin] = [$this->account('hr', 3), $this->account('admin')];
        // Ngày 01 đủ lượt, trễ 10 phút; ngày 02 đủ lượt.
        $this->punches('2026-12-01', '07:10', '11:00', '13:00', '17:00');
        $this->punches('2026-12-02', '07:00', '11:00', '13:00', '17:00');
    }

    private function punches(string $date, string ...$clocks): void
    {
        $device = MayChamCong::first() ?? MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        LuotCham::insert(array_map(fn ($c) => ['device_id' => $device->id, 'code' => '12', 'punched_at' => "{$date} {$c}:00"], $clocks));
    }

    private function close(string $month = '2026-12')
    {
        return $this->signIn($this->hr)->postJson("/api/closings/{$month}", ['note' => 'Đủ']);
    }

    private function send(array $data)
    {
        return $this->signIn($this->staff)->postJson('/api/requests', $data + ['kind' => 'leave', 'leave_type' => 'P', 'reason' => 'Việc nhà']);
    }

    private function decide(User $user, int $id, string $decision, ?string $note = null)
    {
        return $this->signIn($user)->postJson("/api/requests/{$id}/decide", ['decision' => $decision, 'note' => $note]);
    }

    private function monthly(string $month = '2026-12'): array
    {
        return $this->signIn($this->hr)->getJson("/api/timesheets/monthly?month={$month}")->assertOk()->json();
    }

    private function row(string $month = '2026-12'): array
    {
        return collect($this->monthly($month)['rows'])->firstWhere('employee_id', 2);
    }

    private function daily(string $from, string $to): array
    {
        return $this->signIn($this->staff)->getJson("/api/timesheets?from={$from}&to={$to}")->assertOk()->json();
    }

    public function test_blocking_reasons_must_be_cleared(): void
    {
        $check = fn (string $month) => $this->signIn($this->hr)->getJson("/api/closings/{$month}/check")->assertOk()->json();
        $this->assertStringContainsString('Tháng chưa hết', $check('2027-01')['blocking'][0]);
        $this->close('2027-01')->assertJsonValidationErrors('month');

        NgayLich::where('date', '2026-12-11')->delete();
        $this->send(['date' => '2026-12-07', 'session' => 'am'])->assertCreated();
        $this->assertSame(['Còn 1 đơn chờ duyệt.', 'Thứ Sáu chưa đánh dấu mổ hay không mổ: 11/12.'], $check('2026-12')['blocking']);
        $this->close()->assertJsonValidationErrors('month');
        $this->assertSame(0, ChotThang::count() + KetQuaThang::count());

        $this->decide($this->staff, 1, 'withdraw')->assertOk();
        NgayLich::create(['date' => '2026-12-11', 'has_surgery' => false, 'is_holiday' => false]);
        $result = $check('2026-12');
        $this->assertSame([], $result['blocking']);
        $this->assertContains(['name' => 'Người 4', 'text' => 'Chưa có mã chấm công nên chưa tính được'], $result['warnings']);
        $this->close()->assertCreated();
        $this->close()->assertJsonValidationErrors('month');
        $this->assertSame([1, 4], [ChotThang::count(), KetQuaThang::count()]);

        NhanVien::query()->update(['hired_on' => '2026-11-01']); // đợt lịch đầu tiên bắt đầu từ 16/11
        $this->assertStringContainsString('chưa có đợt lịch', implode(' ', $check('2026-11')['blocking']));
        $this->signIn($this->hr)->getJson('/api/closings/2026-13/check')->assertNotFound();
    }

    public function test_closed_result_does_not_change(): void
    {
        $this->send(['date' => '2027-01-04', 'session' => 'am'])->assertCreated(); // đơn tháng 1 không cản tháng 12
        [$month, $days] = [$this->monthly(), $this->daily('2026-12-01', '2026-12-31')['rows']];
        $detail = fn () => $this->signIn($this->staff)->getJson('/api/timesheets/monthly/2?month=2026-12')->assertOk()->json();
        $before = $detail();
        $this->close()->assertCreated();

        $this->assertSame(1, $this->monthly()['closing']['version']);
        $check = function () use ($month, $days, $before, $detail) {
            $this->assertEquals($month['rows'], $this->monthly()['rows']);
            $this->assertEquals($month['no_code'], $this->monthly()['no_code']);
            $this->assertEquals($days, $this->daily('2026-12-01', '2026-12-31')['rows']);
            $this->assertEquals(['closing' => null] + $detail(), ['closing' => null] + $before);
        };
        $check();

        // Sửa thẳng trong database mọi thứ ảnh hưởng tới công.
        LichLamViec::where('employee_id', 2)->update(['starts_min' => 360]);
        $this->punches('2026-12-03', '07:00', '11:00', '13:00', '17:00');
        DonTu::insert(['employee_id' => 2, 'created_by' => $this->staff->id, 'kind' => 'leave', 'leave_type' => 'P', 'date' => '2026-12-08', 'session' => 'am',
            'reason' => 'x', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        CaTruc::create(['employee_id' => 2, 'date' => '2026-12-09']);
        NgayLich::create(['date' => '2026-12-10', 'is_holiday' => true]);
        NhanVien::find(2)->update(['code' => '99', 'name' => 'Tên khác']);
        $check();

        // Khoảng ngày bắc qua hai tháng: tháng 12 lấy bản đã chốt, tháng 1 tính lại.
        $data = $this->daily('2026-12-30', '2027-01-02');
        $this->assertSame(['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02'], array_column($data['rows'], 'date'));
        $this->assertSame(['07:00', '06:00'], [$data['rows'][0]['sessions']['am']['from'], $data['rows'][3]['sessions']['am']['from']]);
        $this->assertSame(['2026-12'], $data['closed_months']);
    }

    public function test_closed_month_rejects_changes(): void
    {
        $this->send(['date' => '2026-12-07', 'session' => 'am'])->assertCreated();
        $this->decide($this->evaluator, 1, 'approve')->assertOk();
        $this->decide($this->hr, 1, 'approve')->assertOk();
        $duty = CaTruc::create(['employee_id' => 1, 'date' => '2026-12-20']);
        $this->close()->assertCreated();

        $this->send(['date' => '2026-12-08', 'session' => 'am'])->assertJsonValidationErrors('date');
        $this->send(['date' => '2026-12-31', 'ends_on' => '2027-01-02'])->assertJsonValidationErrors('date');
        $this->decide($this->hr, 1, 'cancel', 'Nhầm')->assertJsonValidationErrors('date');
        $this->signIn($this->hr);
        $this->putJson('/api/calendar/2026-12-08', ['is_holiday' => true, 'has_surgery' => null])->assertJsonValidationErrors('date');
        $this->postJson('/api/duties', ['date' => '2026-12-08', 'employee_id' => 1])->assertJsonValidationErrors('date');
        $this->postJson("/api/duties/{$duty->id}/delete")->assertJsonValidationErrors('date');
        $this->assertSame([1, 1, 4], [DonTu::count(), CaTruc::count(), NgayLich::count()]);
        $this->postJson('/api/duties', ['date' => '2027-01-08', 'employee_id' => 1])->assertCreated();
    }

    public function test_reopen_needs_admin_and_reason_and_keeps_old_copy(): void
    {
        $this->close()->assertCreated();
        $url = '/api/closings/2026-12/reopen';
        $this->signIn($this->hr)->postJson($url, ['reason' => 'Sai'])->assertForbidden();
        $this->signIn($this->admin)->postJson($url)->assertJsonValidationErrors('reason');
        $this->postJson($url, ['reason' => 'Thiếu lượt'])->assertOk();
        $this->postJson($url, ['reason' => 'Lần nữa'])->assertStatus(422);
        $this->assertNull($this->monthly()['closing']);

        $old = KetQuaThang::where('employee_id', 2)->first()->result['total'];
        $this->punches('2026-12-03', '07:00', '11:00', '13:00', '17:00');
        $this->close()->assertCreated();
        $this->assertSame($old + 480, $this->row()['total']);
        $this->assertSame([$old, $old + 480], KetQuaThang::where('employee_id', 2)->orderBy('id')->get()->map(fn ($r) => $r->result['total'])->all());
        $history = $this->getJson('/api/closings/2026-12/check')->assertOk()->json('history');
        $this->assertCount(2, $history);
        $this->assertStringContainsString('lý do: Thiếu lượt', $history[0]);
    }

    public function test_scope_applies_to_saved_copy(): void
    {
        $this->close()->assertCreated();
        $names = fn (User $user) => array_column($this->signIn($user)->getJson('/api/timesheets/monthly?month=2026-12')->assertOk()->json('rows'), 'name');
        $this->assertSame(['Người 2'], $names($this->staff));
        $this->assertSame(['Người 1', 'Người 2'], $names($this->evaluator));
        $this->assertSame(['Người 1', 'Người 2', 'Người 3'], $names($this->hr));
        $this->signIn($this->staff)->getJson('/api/timesheets/monthly/1?month=2026-12')->assertForbidden();
        $this->assertSame(['Người 2'], array_values(array_unique(array_column($this->daily('2026-12-01', '2026-12-31')['rows'], 'name'))));
        $this->signIn($this->staff)->getJson('/api/closings/2026-12/export')->assertForbidden();
    }

    public function test_excel_matches_timesheet(): void
    {
        NhanVien::find(2)->update(['name' => '=1+1 & <b>']); // chữ không được thành công thức hay làm hỏng XML
        $this->send(['date' => '2026-12-07', 'ends_on' => '2026-12-08'])->assertCreated();
        $this->decide($this->evaluator, 1, 'approve')->assertOk();
        $this->decide($this->hr, 1, 'approve')->assertOk();

        [$name, $draft] = $this->excel();
        $this->assertStringContainsString('Bang-cong-2026-12-TAM-TINH.xlsx', $name);
        $this->assertStringContainsString('TẠM TÍNH', $draft[1][2]['A']);
        $this->close()->assertCreated();
        [$name, $sheets] = $this->excel();
        $this->assertStringContainsString('Bang-cong-2026-12.xlsx', $name);
        $this->assertStringContainsString('Đã chốt lần 1', $sheets[1][2]['A']);

        $columns = array_flip($sheets[1][4]);
        $rows = array_slice($sheets[1], 3);
        $web = $this->monthly()['rows'];
        $this->assertCount(count($web), $rows);
        foreach ($web as $i => $r) {
            $cell = fn (string $title) => $rows[$i][$columns[$title]] ?? null;
            $this->assertSame([$r['code'], $r['name']], [$cell('Mã'), $cell('Họ và tên')]);
            foreach (['Mức chuẩn (giờ)' => 'standard', 'Tổng giờ' => 'total', 'Vượt mức (giờ)' => 'excess', 'Thiếu (giờ)' => 'shortage_left',
                'Làm thêm ngoài lịch (giờ)' => 'outside_left', 'Làm thêm ngày lễ (giờ)' => 'holiday_overtime'] as $title => $key) {
                $this->assertEquals(round($r[$key] / 60, 2), $cell($title), $title);
            }
            $this->assertEquals(($r['leaves']['P'] ?? 0) / 2, $cell('Ngày phép'));
            $this->assertEquals([$r['light'], $r['heavy'], $r['points']], [$cell('Lỗi nhẹ (lần)'), $cell('Lỗi trên 5 phút (lần)'), $cell('Điểm trừ gợi ý')]);
        }
        $this->assertEquals(2, $rows[1][$columns['Ngày phép']]);

        // Cộng giờ từng ngày bằng tổng của tháng, ngày đúng kiểu ngày của Excel.
        $columns = array_flip($sheets[2][4]);
        $days = array_values(array_filter(array_slice($sheets[2], 3), fn ($r) => $r['A'] === '12'));
        $this->assertCount(27, $days); // bốn Chủ nhật không có lịch
        $this->assertEquals(46357, $days[0][$columns['Ngày']]); // 01/12/2026
        $this->assertEquals([10, 'T3'], [$days[0][$columns['Trễ (phút)']], $days[0][$columns['Thứ']]]);
        $this->assertEquals($web[1]['total'] / 60, array_sum(array_column($days, $columns['Giờ công'])));
        $this->assertContains('Người 4', array_column($sheets[3], 'A'));
    }

    /** @return array{0: string, 1: array<int, array<int, array<string, string|float>>>} tên file; sheet => dòng => cột => giá trị */
    private function excel(): array
    {
        $response = $this->signIn($this->hr)->get('/api/closings/2026-12/export')->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $sheets = [];
        foreach ([1, 2, 3] as $n) {
            $xml = simplexml_load_string($zip->getFromName("xl/worksheets/sheet{$n}.xml"));
            $this->assertNotFalse($xml);
            foreach ($xml->sheetData->row as $row) {
                foreach ($row->c as $c) {
                    $this->assertFalse(isset($c->f));
                    $sheets[$n][(int) $row['r']][rtrim((string) $c['r'], '0..9')] = (string) $c['t'] === 'inlineStr' ? (string) $c->is->t : (float) $c->v;
                }
            }
        }
        $zip->close();

        return [$response->headers->get('Content-Disposition'), $sheets];
    }

    public function test_leave_over_many_days(): void
    {
        NgayLich::create(['date' => '2026-12-30', 'is_holiday' => true]);
        $this->send(['date' => '2026-12-28', 'ends_on' => '2027-01-04', 'leave_type' => 'off'])->assertJsonValidationErrors('ends_on');
        $this->send(['date' => '2026-12-28', 'ends_on' => '2026-12-27'])->assertJsonValidationErrors('ends_on');
        $this->send(['date' => '2026-12-28', 'ends_on' => '2027-12-27'])->assertJsonValidationErrors('ends_on');
        $this->send(['kind' => 'holiday', 'date' => '2026-12-28', 'ends_on' => '2026-12-29'])->assertJsonValidationErrors('ends_on');
        $before = $this->row()['total'];
        $this->send(['date' => '2026-12-28', 'ends_on' => '2027-01-04'])->assertCreated();
        $this->assertSame(['2027-01-04', null, true], [DonTu::first()->ends_on, DonTu::first()->session, DonTu::first()->is_late]);

        // Trùng ở giữa, trùng một buổi, và đơn dài khác đều bị chặn.
        $this->send(['date' => '2026-12-31', 'session' => 'pm'])->assertJsonValidationErrors('session');
        $this->send(['date' => '2027-01-04', 'ends_on' => '2027-01-06'])->assertJsonValidationErrors('date');
        // Đơn chờ duyệt cản cả hai tháng.
        $this->assertSame([1, 1], [$this->row()['requests_pending'], $this->row('2027-01')['requests_pending']]);
        $this->close()->assertJsonValidationErrors('month');

        $this->decide($this->evaluator, 1, 'approve')->assertOk();
        $this->decide($this->hr, 1, 'approve')->assertOk();
        // Tháng 12: 28, 29, 31 (30 là ngày lễ). Tháng 1: 01, 02, 04 (03 là Chủ nhật, không có lịch).
        $this->assertSame([6, $before + 6 * 240], [$this->row()['leaves']['P'], $this->row()['total']]);
        $this->assertSame(6, $this->row('2027-01')['leaves']['P']);
        $this->signIn($this->staff)->getJson('/api/requests?month=2027-01')->assertOk()->assertJsonCount(1, 'rows');
    }
}
