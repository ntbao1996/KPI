<?php

namespace Tests\Feature;

use App\Models\DotLich;
use App\Models\KhoaPhong;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\NhomLich;
use App\Models\User;
use App\NhanSu\BangDoiChieuMa;
use App\NhanSu\DocFileSql;
use App\NhanSu\NhapNhanSu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class NhanSuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn($this->account('admin'));
    }

    private const SQL = <<<'SQL'
        INSERT INTO khoa_phong (id, ten) VALUES
        (1, 'Khoa A');
        INSERT INTO nhom_lich (id, ten) VALUES
        (1, 'BS'),
        (2, 'Hộ lý');
        INSERT INTO nhan_vien (id, ho_ten, ten_goi, chuc_vu, khoa_phong_id, nhom_lich_id, mien_cham_abc, ghi_chu) VALUES
        (1, 'Trần Văn Đức', 'ĐỨC', NULL, 1, 1, 0, 'có ''nháy'', (ngoặc); và phẩy'),
        (2, 'Lê Thị Hoa', NULL, 'Hộ lý', NULL, 2, 0, NULL),
        (3, 'Phạm Quế An', NULL, NULL, 1, NULL, 0, NULL);
        UPDATE nhan_vien SET nguoi_danh_gia_id = 3 WHERE id IN (1, 2);
        INSERT INTO dot_lich (id, ten, ap_dung_tu) VALUES
        (1, 'Đợt 1', '2026-11-16');
        INSERT INTO lich_lam_viec (dot_lich_id, nhan_vien_id, thu, buoi, gio_bat_dau, gio_ket_thuc) VALUES
        (1, 1, 2, 'SANG', '06:30:00', '11:00:00'),
        (1, 1, 2, 'CHIEU', '13:00:00', '17:00:00'),
        (1, 2, 8, 'CHIEU', '14:00:00', '16:00:00');
        SQL;

    private const HEAD = "\u{FEFF}Mã NV (SQL),Họ tên,Khoa/phòng,Nhóm lịch,Mã trên MitaPro,Tên trên MitaPro,Cách khớp,Bạn xác nhận / sửa mã\r\n";

    private function csv(string $confirmHue = '', string $confirmDuc = ''): string
    {
        return self::HEAD
            ."\"1\",\"Trần Văn Đức\",\"\",\"BS\",\"11\",\"BS.TRAN VAN DUC\",\"Trùng tên, trên máy có thêm \"\"BS.\"\"\",\"{$confirmDuc}\"\r\n"
            ."\"2\",\"Lê Thị Hoa\",\"\",\"\",\"\",\"\",\"Chưa có mã\",\"\"\r\n"
            ."\"3\",\"Phạm Quế An\",\"\",\"\",\"33\",\"PHAM HUE AN\",\"Tên khác một chữ, cần xác nhận\",\"{$confirmHue}\"\r\n";
    }

    private function import(?string $csv = null, bool $dryRun = false, ?string $sql = null): NhapNhanSu
    {
        $import = new NhapNhanSu(new DocFileSql($sql ?? self::SQL), new BangDoiChieuMa($csv ?? $this->csv()));
        $import->run($dryRun);

        return $import;
    }

    private function person(int $hrId): NhanVien
    {
        return NhanVien::firstWhere('hr_id', $hrId);
    }

    private function punch(string $code): void
    {
        $device = MayChamCong::first() ?? MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        LuotCham::insert(['device_id' => $device->id, 'code' => $code, 'punched_at' => '2026-12-01 07:00:00']);
    }

    private function deviceCode(string $code, string $name): void
    {
        User::create(User::NO_LOGIN + ['code' => $code, 'name' => $name, 'device_name' => $name]);
    }

    public function test_import_creates_people_schedules_and_safe_codes_only(): void
    {
        $import = $this->import();
        $this->assertSame(['Nhân viên mới' => 3, 'Mã vừa gắn' => 1, 'Buổi trong lịch vừa thêm' => 3], $import->counts);
        $this->assertSame(['Phạm Quế An: mã 33 cần bạn xác nhận, chưa gắn.'], $import->warnings);

        $duc = $this->person(1);
        $this->assertSame(['11', "có 'nháy', (ngoặc); và phẩy", 'Phạm Quế An', 'Khoa A'], [$duc->code, $duc->note, $duc->evaluator->name, $duc->department->name]);
        $this->assertSame([4, 2, 4], [$duc->dailyPunches(), $this->person(2)->dailyPunches(), $this->person(3)->dailyPunches()]);
        $this->assertNull($this->person(3)->code);
        $this->assertDatabaseHas('schedules', ['employee_id' => $duc->id, 'weekday' => 1, 'session' => 'am', 'starts_min' => 390, 'ends_min' => 660]);
        $this->assertDatabaseHas('schedules', ['employee_id' => $this->person(2)->id, 'weekday' => 7, 'session' => 'pm']);
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->assertSame(3, $this->import(dryRun: true)->counts['Nhân viên mới']);
        $this->assertSame([0, 0, 0, 0], [NhanVien::count(), LichLamViec::count(), KhoaPhong::count(), DotLich::count()]);
    }

    public function test_import_again_adds_nothing_and_keeps_web_edits(): void
    {
        $this->import();
        $this->assertSame(['Nhân viên mới' => 0, 'Mã vừa gắn' => 0, 'Buổi trong lịch vừa thêm' => 0], $this->import()->counts);

        $duc = $this->person(1);
        $duc->update(['name' => 'Trần Văn Đức B', 'code' => '99']);
        $duc->schedules()->delete();
        NhomLich::firstWhere('name', 'Hộ lý')->update(['punches_per_day' => 4]);
        $import = $this->import($this->csv(confirmHue: 'đúng'));

        $duc->refresh();
        $this->assertSame(['Trần Văn Đức B', '99', 0], [$duc->name, $duc->code, $duc->schedules()->count()]);
        $this->assertSame('33', $this->person(3)->code);
        $this->assertSame(4, $this->person(2)->dailyPunches());
        $this->assertCount(3, $import->warnings);
    }

    public function test_code_already_seen_on_device_is_joined_when_names_match(): void
    {
        $this->deviceCode('11', 'TRAN VAN DUC');
        $this->punch('11');
        $this->import();
        $this->assertSame([3, '11'], [NhanVien::count(), $this->person(1)->code]);
        $this->getJson('/api/punches?from=2026-12-01&to=2026-12-01')->assertJsonPath('punches.0.name', 'Trần Văn Đức')->assertJsonPath('punches.0.department', 'Khoa A');
    }

    public function test_code_with_another_name_on_device_needs_confirmation(): void
    {
        $this->deviceCode('11', 'NGUYEN THI X');
        $import = $this->import();
        $this->assertNull($this->person(1)->code);
        $this->assertStringContainsString('mang tên NGUYEN THI X', implode("\n", $import->warnings));

        $this->import($this->csv(confirmDuc: '11'));
        $this->assertSame('11', $this->person(1)->code);
        $this->assertSame(3, NhanVien::count());
    }

    public function test_code_sheet_rejects_doubtful_input(): void
    {
        $sheet = new BangDoiChieuMa($this->csv(confirmHue: '11'));
        $this->assertSame(['', ''], [$sheet->rows[1]['code'], $sheet->rows[3]['code']]);
        $this->assertStringContainsString('Mã 11 bị ghi cho', $sheet->warnings[0]);

        $this->assertSame('', (new BangDoiChieuMa($this->csv(confirmHue: 'chắc vậy')))->rows[3]['code']);
        $semicolons = "Mã NV (SQL);Họ tên;Mã trên MitaPro;Cách khớp;Bạn xác nhận / sửa mã\n1;A;5;Trùng tên không dấu;\n";
        $this->assertSame('5', (new BangDoiChieuMa($semicolons))->rows[1]['code']);
        $this->expectException(RuntimeException::class);
        new BangDoiChieuMa(mb_convert_encoding(self::HEAD, 'UTF-16LE'));
    }

    public function test_broken_sql_stops_without_saving(): void
    {
        try {
            $this->import(sql: str_replace("'SANG', '06:30:00'", "'SANG', NOW()", self::SQL));
            $this->fail('Phải báo lỗi.');
        } catch (RuntimeException) {
            $this->assertSame(0, NhanVien::count());
        }
    }

    public function test_command_reports_missing_file(): void
    {
        $this->artisan('hr:import', ['sql' => 'khong-co.sql'])->expectsOutputToContain('Không thấy file')->assertFailed();
    }

    public function test_assigning_code_on_web(): void
    {
        $this->import();
        $this->deviceCode('50', 'HOA');
        $this->punch('50');
        $this->punch('60'); // chưa có dòng nhân viên nào
        $this->getJson('/api/employees?show=no_code')->assertOk()->assertJsonCount(2, 'unknown_codes')->assertJsonCount(2, 'employees');

        $hoa = $this->person(2);
        $this->putJson("/api/employees/{$hoa->id}", ['name' => $hoa->name, 'code' => '50'])->assertOk();
        $this->assertSame([3, '50'], [NhanVien::count(), $hoa->refresh()->code]);
        $this->getJson('/api/employees')->assertJsonCount(1, 'unknown_codes');

        $this->getJson("/api/employees/{$hoa->id}")->assertOk()->assertJsonPath('employee.code', '50')->assertJsonCount(2, 'people');

        // Ngày trả về phải đúng như đã lưu, không lệch vì đổi sang UTC.
        $this->putJson("/api/employees/{$hoa->id}", ['name' => $hoa->name, 'code' => '50', 'hired_on' => '2026-01-01', 'left_on' => '2026-12-31'])->assertOk();
        $this->getJson("/api/employees/{$hoa->id}")->assertJsonPath('employee.hired_on', '2026-01-01')->assertJsonPath('employee.left_on', '2026-12-31');

        // Mã của người khác thì không lấy được, và không lưu một nửa.
        $this->putJson("/api/employees/{$hoa->id}", ['name' => 'Tên mới', 'code' => '11'])->assertJsonValidationErrors('code');
        $this->assertSame(['Lê Thị Hoa', '50'], [$hoa->refresh()->name, $hoa->code]);

        // Bỏ mã thì lượt chấm cũ vẫn hiện.
        $this->putJson("/api/employees/{$hoa->id}", ['name' => $hoa->name, 'code' => ''])->assertOk();
        $this->getJson('/api/punches?from=2026-12-01&to=2026-12-01')->assertJsonPath('total', 2);
    }

    public function test_edit_schedule_and_validation(): void
    {
        $this->import();
        $url = '/api/schedules/'.DotLich::first()->id.'/'.$this->person(1)->id;
        $slot = fn ($from, $to) => ['from' => $from, 'to' => $to];
        $this->getJson($url)->assertOk()->assertJsonPath('slots.1-normal-am.from', '06:30');

        $this->putJson($url, ['s' => ['5-normal-am' => $slot('07:00', '11:00'), '5-no_surgery-am' => $slot('06:45', '11:00'), '1-normal-pm' => $slot('', '')]])->assertOk();
        $this->assertSame(['5-no_surgery-am', '5-normal-am'], $this->person(1)->schedules->map->slot()->sort()->values()->all());

        foreach ([['1-normal-am' => $slot('07:00', '')], ['1-normal-am' => $slot('11:00', '07:00')],
            ['1-normal-am' => $slot('07:00', '13:30'), '1-normal-pm' => $slot('13:00', '17:00')], ['1-normal-am' => $slot('25:00', '26:00')]] as $bad) {
            $this->putJson($url, ['s' => $bad])->assertUnprocessable();
        }
        $this->assertSame(2, $this->person(1)->schedules()->count());
        $this->assertSame(1, $this->person(2)->schedules()->count());
    }

    public function test_new_period_is_copied_and_old_one_kept(): void
    {
        $this->import();
        $old = DotLich::first();
        $form = ['name' => 'Đợt 2', 'starts_on' => '2027-01-01', 'copy_from' => $old->id];
        $this->postJson('/api/schedules', $form)->assertCreated();
        $this->postJson('/api/schedules', $form)->assertJsonValidationErrors('starts_on');
        $new = DotLich::firstWhere('name', 'Đợt 2');
        $this->assertSame([3, 3], [$old->schedules()->count(), $new->schedules()->count()]);
        $this->putJson("/api/schedules/{$new->id}/{$this->person(1)->id}", ['s' => ['1-normal-am' => ['from' => '', 'to' => '']]]);
        $this->assertSame([3, 1], [$old->schedules()->count(), $new->schedules()->count()]);
        $this->getJson('/api/schedules')->assertOk()->assertJsonPath('period_id', $new->id)->assertJsonPath('employees.0.hours', 0)
            ->assertJsonPath('periods.*.starts_on', ['2027-01-01', '2026-11-16']);
    }

    public function test_units_page_changes_daily_punches(): void
    {
        $this->import();
        $group = NhomLich::firstWhere('name', 'BS');
        $this->getJson('/api/units')->assertOk();
        $this->putJson("/api/units/{$group->id}", ['name' => 'BS', 'punches_per_day' => '2'])->assertOk();
        $this->assertSame(2, $this->person(1)->dailyPunches());
        $this->putJson("/api/units/{$group->id}", ['name' => 'BS', 'punches_per_day' => '3'])->assertUnprocessable();
        $this->putJson("/api/units/{$group->id}", ['name' => 'BS', 'punches_per_day' => ''])->assertOk();
        $this->assertSame(4, $this->person(1)->dailyPunches());
    }

    public function test_migration_keeps_departments_typed_before(): void
    {
        // Dựng lại bảng cũ rồi chạy riêng bước nâng cấp.
        foreach (['schedules', 'schedule_periods', 'punches', 'employees', 'devices', 'departments', 'work_groups'] as $table) {
            DB::getSchemaBuilder()->drop($table);
        }
        (require database_path('migrations/2026_12_25_000000_tao_bang_cham_cong.php'))->up();
        DB::table('employees')->insert([['code' => '1', 'name' => 'A', 'department' => 'KT'], ['code' => '2', 'name' => 'B', 'department' => null]]);
        (require database_path('migrations/2026_12_25_100000_tao_bang_nhan_su.php'))->up();
        $this->assertSame(['KT', null], DB::table('employees')->leftJoin('departments', 'departments.id', '=', 'department_id')->orderBy('code')->pluck('departments.name')->all());
    }
}
