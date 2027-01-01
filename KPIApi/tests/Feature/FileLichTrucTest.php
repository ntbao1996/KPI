<?php

namespace Tests\Feature;

use App\LichTruc\DoTen;
use App\LichTruc\TenGon;
use App\Models\CaTruc;
use App\Models\ChotThang;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\NhomTruc;
use App\NhanSu\DocBangExcel;
use App\Services\GhiExcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class FileLichTrucTest extends TestCase
{
    use RefreshDatabase;

    private const PEOPLE = [1 => 'Mai Văn Sơn', 'Lê Hoàng Long', 'Đỗ Thị Mỹ Yên', 'Bùi Quốc Yên', 'Hà Bảo Trân', 'Võ Minh Khôi', 'Tạ Văn Đức'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 09:00:00');
        foreach (self::PEOPLE as $name) {
            NhanVien::create(['name' => $name]);
        }
        foreach ([[1, 3], [2, 5], [2, 6]] as [$group, $id]) {
            NhomTruc::create(['role' => 'nurse', 'group_no' => $group, 'employee_id' => $id]);
        }
        $this->signIn($this->account('hr'));
    }

    private function preview(string $content, string $name = 'lich.xlsx', string $month = '2027-02')
    {
        return $this->post('/api/duties/import/preview', ['month' => $month, 'file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json']);
    }

    private function export(string $query = 'month=2027-02'): string
    {
        return file_get_contents($this->get("/api/duties/export?{$query}")->assertOk()->baseResponse->getFile()->getPathname());
    }

    /** File Excel tự ghi, mỗi phần tử là một dòng. */
    private function excel(array $rows): string
    {
        $path = app(GhiExcelService::class)->write([['name' => 'A', 'titles' => [], 'columns' => array_fill_keys(array_shift($rows), 10), 'rows' => $rows]]);

        return tap(file_get_contents($path), fn () => unlink($path));
    }

    private function duty(string $date, string $role, int $id): void
    {
        CaTruc::create(['date' => $date, 'role' => $role, 'employee_id' => $id]);
    }

    public function test_exported_file_can_be_imported_back(): void
    {
        $this->duty('2027-02-01', 'leader', 1);
        $this->duty('2027-02-01', 'nurse', 3);
        $this->duty('2027-02-01', 'nurse', 4);
        $this->duty('2027-02-28', 'guard', 7);
        NgayLich::create(['date' => '2027-02-01', 'is_holiday' => false, 'has_surgery' => true]);
        $content = $this->export();
        $grid = DocBangExcel::grids($content)[0];
        $this->assertSame('LỊCH TRỰC THÁNG 02/2027 (01/02/2027 - 28/02/2027)', $grid[0][0]);
        $this->assertSame(['BS SƠN', 'MỸ YÊN', 'QUỐC YÊN'], [$grid[4][1], $grid[6][1], $grid[7][1]]);
        $read = $this->preview($content)->assertOk()->assertJsonPath('filled', 3);
        $this->assertSame([1, 3, 4, 7], collect($read->json('days'))->flatMap(fn ($d) => collect($d['roles'])->flatten(1))->pluck('employee_id')->all());
        $this->assertTrue($read->json('days.0.roles.nurse.1.sure'));
    }

    public function test_template_is_empty_and_lists_names(): void
    {
        $this->duty('2027-02-01', 'leader', 1);
        $content = $this->export('month=2027-02&blank=1');
        [$sheet, $names] = DocBangExcel::grids($content);
        $this->assertStringNotContainsString('SƠN', json_encode($sheet, JSON_UNESCAPED_UNICODE));
        $this->assertContains('SƠN', array_column($names, 0));
        $this->preview($content)->assertJsonValidationErrors(['file' => 'chưa ghi người trực']);
    }

    public function test_reads_hospital_style_sheet(): void
    {
        $content = $this->excel([
            ['NGÀY', '01/02', '02/02', '03/02'],
            ['THỨ', 'THỨ 2', 'THỨ 3', 'THỨ 4'],
            ['BS. Trực', 'BS Sơn', 'BS. LONG', 'bs sơn'],
            ['Lãnh Đạo'],
            ['ĐDưỡng TRỰC', 'YÊN', 'B. TRÂN', 'Trân, Khôi'],
            [null, 'Hương', 'NGHỈ', null],
            ['Ghi chú', 'Long', null, null],
        ]);
        $days = $this->preview($content)->assertOk()->assertJsonPath('notes', ['02/02 Điều dưỡng: NGHỈ'])->json('days');
        $this->assertSame([[1], [2], [1]], array_map(fn ($d) => array_column($d['roles']['leader'], 'employee_id'), $days));
        // Hai người tên Yên: lấy người trong nhóm trực. Hương không có trên web nên để trống.
        $this->assertSame([[3, null], [5], [5, 6]], array_map(fn ($d) => array_column($d['roles']['nurse'], 'employee_id'), $days));
        $this->assertSame(['Hương', false], [$days[0]['roles']['nurse'][1]['text'], $days[0]['roles']['nurse'][1]['sure']]);
    }

    public function test_date_cells_and_wrong_month(): void
    {
        $date = fn ($d) => new \DateTimeImmutable("2027-02-0{$d}");
        $content = $this->excel([['Lịch'], ['NGÀY', $date(1), $date(2), $date(3)], ['Bảo vệ', 'Đức', null, 'Đức']]);
        $this->assertSame(['2027-02-01', '2027-02-03'], array_column($this->preview($content)->assertOk()->json('days'), 'date'));
        $this->preview($content, month: '2027-03')->assertJsonValidationErrors(['file' => 'Đây là lịch tháng 02/2027']);
        $this->preview($content, month: '2028-02')->assertJsonValidationErrors('file');
    }

    public function test_import_keeps_or_replaces(): void
    {
        $this->duty('2027-02-01', 'leader', 2);
        $duties = [['date' => '2027-02-01', 'role' => 'leader', 'employee_id' => 1], ['date' => '2027-02-02', 'role' => 'guard', 'employee_id' => 7]];
        $import = function (array $extra = []) use (&$duties) {
            return $this->postJson('/api/duties/import', $extra + ['month' => '2027-02', 'duties' => $duties]);
        };
        $message = $import()->assertOk()->json('message');
        $this->assertStringContainsString('Đã nạp 1 ca trực tháng 02/2027. Giữ nguyên những ô đã có người trực, bỏ qua 1 ca trong file.', $message);
        $this->assertStringContainsString('Đã đánh dấu 16 ngày có mổ', $message);
        $import(['replace' => true])->assertOk();
        $this->assertSame([[1], 2], [CaTruc::where('role', 'leader')->pluck('employee_id')->all(), CaTruc::count()]);

        $duties[] = ['date' => '2027-02-02', 'role' => 'nurse', 'employee_id' => 7];
        $import()->assertJsonValidationErrors(['file' => 'hai ca cùng đêm']);
        $duties = [['date' => '2027-03-01', 'role' => 'guard', 'employee_id' => 7]];
        $import()->assertJsonValidationErrors('duties.0.date');
        $duties = [['date' => '2027-02-01', 'role' => 'nurse', 'employee_id' => 1]];
        $this->assertStringContainsString('01/02 Điều dưỡng Mai Văn Sơn', $import()->assertOk()->json('message')); // đã trực lãnh đạo
        ChotThang::forceCreate(['month' => '2027-02', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $import()->assertJsonValidationErrors('date');
    }

    public function test_permissions_and_bad_files(): void
    {
        $this->preview('abc', 'a.txt')->assertJsonValidationErrors('file');
        $this->preview("PK\x03\x04hong")->assertJsonValidationErrors('file');
        $this->preview($this->excel([['Mã', 'Tên'], ['1', 'A']]))->assertJsonValidationErrors(['file' => 'Không thấy lịch trực']);
        $this->signIn($this->account('employee', null, ['permissions' => ['calendar.view', 'calendar.edit']]));
        $this->postJson('/api/duties/import', ['month' => '2027-02', 'replace' => true, 'duties' => [['date' => '2027-02-01', 'role' => 'guard', 'employee_id' => 7]]])->assertForbidden();
        $this->signIn($this->account('employee', null, ['permissions' => ['calendar.view']]));
        $this->export();
        $this->preview('abc')->assertForbidden();
        $this->postJson('/api/duties/import', [])->assertForbidden();
    }

    public function test_names(): void
    {
        $people = NhanVien::get(['id', 'name', 'nickname']);
        $this->assertSame(['SƠN', 'LONG', 'MỸ YÊN', 'QUỐC YÊN'], array_slice(array_values(TenGon::of($people)), 0, 4));
        $names = new DoTen($people, NhomTruc::groups());
        $id = fn (string $role, string ...$texts) => $names->match($role, $texts)['employee_id'];
        $this->assertSame([1, 1, 4, 4, 5], [$id('leader', 'BSSON'), $id('leader', 'B.s- SUN', 'BS SON'), $id('nurse', 'QUỐC YÊN'), $id('nurse', 'Bùi Quốc Yên'), $id('nurse', 'B. TRAN')]);
        $this->assertSame([null, null, null], [$id('guard', 'YÊN'), $id('nurse', 'HÙNG'), $id('nurse', '')]);
        $this->assertSame(['employee_id' => 6, 'sure' => false], $names->match('nurse', ['KHOL'])); // đọc sai một nét
        $this->assertSame([6, null, null], [$names->missing('nurse', [5]), $names->missing('nurse', []), $names->missing('nurse', [3])]);
    }

    /** Vẽ một bảng như ảnh chụp màn hình rồi đọc lại. */
    public function test_reads_image(): void
    {
        $font = 'C:/Windows/Fonts/times.ttf';
        if (PHP_OS_FAMILY !== 'Windows' || ! is_file($font) || ! function_exists('imagettftext')) {
            $this->markTestSkipped('Cần Windows có font và bộ đọc chữ.');
        }
        $image = imagecreatetruecolor(900, 220);
        imagefill($image, 0, 0, 0xFFFFFF);
        $rows = [['NGÀY', '01/02', '02/02', '03/02', '04/02', '05/02', '06/02', '07/02'], ['THỨ', 'THỨ 2', 'THỨ 3', 'THỨ 4', 'THỨ 5', 'THỨ 6', 'THỨ 7', 'CN'],
            ['BS. Trực Lãnh Đạo', 'BS SƠN', 'BS LONG', 'BS SƠN', 'BS LONG', 'BS SƠN', 'BS LONG', 'BS SƠN'], ['ĐDưỡng TRỰC', 'B. TRÂN', 'KHÔI', 'B. TRÂN', 'KHÔI', 'B. TRÂN', 'KHÔI', 'B. TRÂN']];
        imagefilledrectangle($image, 250, 70, 350, 130, 0xFF0000); // ô tô đỏ
        foreach ($rows as $r => $cells) {
            $top = [10, 40, 70, 130][$r];
            imageline($image, 10, $top, 890, $top, 0);
            foreach ($cells as $c => $text) {
                imagettftext($image, 12, 0, $c === 0 ? 14 : 62 + $c * 100, $top + 22, 0, $font, $text);
            }
        }
        imageline($image, 10, 190, 890, 190, 0);
        foreach ([10, 150, 250, 350, 450, 550, 650, 750, 890] as $x) {
            imageline($image, $x, 10, $x, 190, 0);
        }
        ob_start();
        imagepng($image);
        $response = $this->preview(ob_get_clean(), 'lich.png');
        if (str_contains((string) $response->json('errors.file.0'), 'chưa có bộ đọc chữ')) {
            $this->markTestSkipped('Máy không có bộ đọc chữ của Windows.');
        }
        $days = $response->assertOk()->json('days');
        $this->assertSame(['2027-02-01', '2027-02-07'], [$days[0]['date'], $days[6]['date']]);
        $this->assertSame([1, 2, 1, 2, 1, 2, 1], array_map(fn ($d) => $d['roles']['leader'][0]['employee_id'], $days));
        $this->assertSame([5, 6, 5, 6, 5, 6, 5], array_map(fn ($d) => $d['roles']['nurse'][0]['employee_id'], $days));
    }

    public function test_image_without_table(): void
    {
        $image = imagecreatetruecolor(600, 200);
        imagefill($image, 0, 0, 0xFFFFFF);
        ob_start();
        imagepng($image);
        $this->preview(ob_get_clean(), 'trang.png')->assertJsonValidationErrors(['file' => 'Không thấy khung bảng']);
    }
}
