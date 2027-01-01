<?php

namespace Tests\Feature;

use App\Models\KhoaPhong;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocNhanVien;
use App\NhanSu\FileMau;
use App\Services\GhiExcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class NhapNhanVienTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $a = KhoaPhong::create(['name' => 'Khoa A']);
        foreach ([1 => 'Trần Văn Đức', 2 => 'Lê Thị Hoa', 3 => 'Lê Thị Hoa', 4 => 'Phạm Quế An', 5 => 'Không Có Trong File'] as $id => $name) {
            NhanVien::create(['hr_id' => $id, 'name' => $name, 'department_id' => $a->id, 'code' => "1{$id}"]);
        }
        $this->signIn($this->account('hr'));
    }

    private function row(string $code, string $name, array $extra = []): array
    {
        return $extra + ['manv' => $code, 'hovaten' => $name, 'gioitinh' => '1', 'ngaysinh' => '36526', 'didong' => '912345678', 'email' => '', 'chucdanhnghenghiep' => 'Bác sĩ', 'tenkhoaphong' => 'Khoa B',
            'cccd' => 'BI-MAT', 'sotaikhoan' => 'BI-MAT', 'diachi' => 'BI-MAT'];
    }

    private function send(array $rows, ?array $choices = null)
    {
        return $this->post('/api/employees/import', ['file' => UploadedFile::fake()->createWithContent('nv.json', json_encode($rows))] + ($choices === null ? [] : ['choices' => json_encode($choices)]), ['Accept' => 'application/json']);
    }

    public function test_reads_only_needed_columns(): void
    {
        $read = new DocNhanVien(json_encode([$this->row('NV1', 'A'), $this->row('NV2', 'B', ['gioitinh' => '2', 'ngaysinh' => '31/12/1990', 'didong' => '123', 'email' => 'sai']), $this->row('', 'C')]));
        $this->assertSame(['staff_code' => 'NV1', 'name' => 'A', 'gender' => 'male', 'birthday' => '2000-01-01', 'phone' => '0912345678', 'email' => null, 'job_title' => 'Bác sĩ', 'department_code' => null, 'department' => 'Khoa B'], $read->people['NV1']);
        $this->assertSame(['female', '1990-12-31', null, null], array_values(array_intersect_key($read->people['NV2'], array_flip(['gender', 'birthday', 'phone', 'email']))));
        $this->assertSame([1, 2], [$read->skipped, $read->invalid]);
        foreach ([json_encode([$this->row('NV1', 'A'), $this->row('NV1', 'B')]) => 'hai lần', '[{"manv":"1"}]' => 'thiếu trường hovaten', '' => 'File trống'] as $content => $message) {
            try {
                new DocNhanVien($content);
                $this->fail($message);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_preview_then_save_only_what_was_chosen(): void
    {
        NhanVien::find(1)->update(['job_title' => 'Điều dưỡng']);
        $rows = [$this->row('NV1', 'TRẦN VĂN ĐỨC'), $this->row('NV2', 'Lê Thị Hoa'), $this->row('NV3', 'Người Mới', ['tenkhoaphong' => 'Khoa A']), $this->row('NV4', 'Phạm Quế An'), $this->row('NV5', 'Bỏ Qua')];
        $preview = $this->send($rows)->assertOk()->json();
        $this->assertStringNotContainsString('BI-MAT', json_encode($preview));
        $this->assertSame(['name', 'many', 'unknown', 'name', 'unknown'], array_column($preview['rows'], 'status'));
        $this->assertSame([1, null, null, 4, null], array_column($preview['rows'], 'employee_id'));
        $this->assertSame(['ours' => 'Điều dưỡng', 'theirs' => 'Bác sĩ'], $preview['rows'][0]['differences']['job_title']);
        $this->assertSame(['ours' => 'Khoa A', 'theirs' => 'Khoa B'], $preview['rows'][0]['differences']['department']);
        $this->assertEqualsCanonicalizing(['Lê Thị Hoa', 'Lê Thị Hoa', 'Không Có Trong File'], $preview['missing']);
        $this->assertSame(0, NhanVien::whereNotNull('staff_code')->count()); // xem trước không lưu gì

        User::create(User::NO_LOGIN + ['name' => 'X', 'external_id' => 'x', 'external_name' => 'X', 'external_staff_code' => 'NV4']);
        $people = ['NV1' => '1', 'NV2' => '3', 'NV3' => 'new', 'NV4' => '4'];
        foreach ([['NV1' => '1', 'NV2' => '1'], ['NV1' => '99'], ['NV1' => 'x']] as $bad) {
            $this->send($rows, ['people' => $bad])->assertUnprocessable();
        }
        $this->send($rows, ['people' => $people, 'overwrite' => ['NV1' => ['department']]])->assertUnprocessable(); // khoa/phòng giữ theo web
        $this->assertSame(0, NhanVien::whereNotNull('staff_code')->count());
        $this->send($rows, ['people' => $people])->assertOk()
            ->assertJsonPath('message', 'Đã lưu: ghép 3 người, thêm mới 1, cập nhật 0. Chưa chọn 1 người, chưa lưu. Tự ghép 1 người với hệ thống khác theo mã nhân viên. Đã đề xuất tài khoản nmoi, chờ quản trị duyệt.');

        $duc = NhanVien::find(1);
        $this->assertSame(['NV1', 'Trần Văn Đức', 'Điều dưỡng', '0912345678', '2000-01-01', 'Khoa A', '11'], [$duc->staff_code, $duc->name, $duc->job_title, $duc->phone, $duc->birthday->format('Y-m-d'), $duc->department->name, $duc->code]);
        $this->assertSame([null, 'NV2', 'x'], [NhanVien::find(2)->staff_code, NhanVien::find(3)->staff_code, NhanVien::find(4)->account->external_id]);
        $new = NhanVien::firstWhere('staff_code', 'NV3');
        $this->assertSame(['Khoa A', false], [$new->department->name, $new->account->is_active]);

        // Lần sau nhận theo mã nhân viên, kể cả khi đổi tên.
        $again = [$this->row('NV1', 'Trần Văn Đức Anh')];
        $this->assertSame(['known', 1], array_values(array_intersect_key($this->send($again)->json('rows.0'), array_flip(['status', 'employee_id']))));
        $this->send($again, ['overwrite' => ['NV1' => ['name']]])->assertOk();
        $this->assertSame(['Trần Văn Đức Anh', 'Điều dưỡng'], [$duc->refresh()->name, $duc->job_title]);
        $this->assertSame(6, NhanVien::count());
        $this->assertStringNotContainsString('BI-MAT', json_encode([DB::table('users')->get(), DB::table('employees')->get()]));
    }

    /** File mẫu tải về phải nạp lại được: điền ví dụ của trang hướng dẫn vào trang danh sách. */
    public function test_templates_can_be_filled_and_loaded(): void
    {
        foreach (['/api/employees' => [FileMau::STAFF, 'nhân viên nào'], '/api/employee-links' => [FileMau::ACCOUNTS, 'người nào']] as $url => [$columns, $empty]) {
            $path = $this->get("{$url}/template")->assertOk()->assertDownload()->baseResponse->getFile()->getPathname();
            $blank = file_get_contents($path);
            $send = fn (string $content) => $this->post("{$url}/import", ['file' => UploadedFile::fake()->createWithContent('mau.xlsx', $content)], ['Accept' => 'application/json']);
            $this->assertStringContainsString($empty, $send($blank)->assertUnprocessable()->json('errors.file.0')); // chưa điền gì

            $example = array_map(fn ($about) => $about[2], $columns);
            $filled = app(GhiExcelService::class)->write([['name' => 'Danh sách', 'titles' => [], 'columns' => array_fill_keys(array_keys($columns), 10), 'rows' => [array_values($example)]]]);
            $send(file_get_contents($filled))->assertOk();
            if ($columns === FileMau::STAFF) {
                $read = new DocNhanVien(file_get_contents($filled));
                $this->assertSame([0, 0, false], [$read->invalid, $read->skipped, in_array(null, $read->people['NV0001'], true)]);
            }
            array_map(unlink(...), [$path, $filled]);
        }
        $this->assertSame('NV0001', User::firstWhere('external_id', 'nd-0001')->external_staff_code);
    }

    public function test_staff_cannot_import(): void
    {
        $this->signIn($this->account('employee', 1));
        $this->send([$this->row('NV1', 'A')])->assertForbidden();
        $this->get('/api/employees/template')->assertForbidden();
    }

    public function test_edit_new_fields(): void
    {
        NhanVien::find(2)->update(['staff_code' => 'NV2']);
        $save = fn (array $x) => $this->putJson('/api/employees/1', $x + ['name' => 'Trần Văn Đức', 'code' => '11']);
        foreach ([['staff_code' => 'NV2'], ['gender' => 'x'], ['birthday' => '2999-01-01'], ['phone' => '912'], ['email' => 'sai']] as $bad) {
            $save($bad)->assertUnprocessable();
        }
        $save(['staff_code' => 'NV1', 'gender' => 'male', 'birthday' => '1990-05-01', 'phone' => '0912345678', 'email' => 'a@b.vn', 'job_title' => 'Bác sĩ'])->assertOk();
        $this->getJson('/api/employees/1')->assertJsonPath('employee.birthday', '1990-05-01')->assertJsonPath('employee.staff_code', 'NV1')->assertJsonPath('employee.code', '11')->assertJsonMissingPath('employee.account');
        $this->getJson('/api/employees?q=NV1')->assertJsonCount(1, 'employees');
    }
}
