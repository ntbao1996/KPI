<?php

namespace Tests\Feature;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocNguoiNgoai;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AnhXaTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1 => 'Trần Văn Đức', 2 => 'Lê Thị Hoa', 3 => 'Phạm Quế An'] as $id => $name) {
            NhanVien::create(['hr_id' => $id, 'name' => $name, 'position' => $id === 1 ? 'Bác sĩ' : null]);
        }
        $this->hr = $this->account('hr');
        $this->signIn($this->hr);
    }

    /** Dòng giống API thật, có cả các trường nhạy cảm. */
    private function row(string $id, string $name, array $extra = []): array
    {
        return $extra + ['id' => 1, 'manguoidung' => $id, 'tennguoidung' => $name, 'tendangnhap' => "u{$id}", 'matkhau' => 'BI-MAT-1', 'user_PASS' => 'BI-MAT-2',
            'sodienthoai' => 'BI-MAT-3', 'khoa' => '0', 'chucvu' => 'IT', 'makhoa' => 'KH02', 'manv' => "NV{$id}", 'ngay_update' => '2024-04-06 12:09:03'];
    }

    private function load(array $rows)
    {
        return $this->post('/api/employee-links/import', ['file' => UploadedFile::fake()->createWithContent('ds.json', json_encode($rows))], ['Accept' => 'application/json']);
    }

    private function group(string $group, string $q = ''): array
    {
        return $this->getJson("/api/employee-links?group={$group}&q=".urlencode($q))->assertOk()->json();
    }

    private function id(string $externalId): int
    {
        return User::firstWhere('external_id', $externalId)->id;
    }

    public function test_reads_json_and_tables_without_sensitive_fields(): void
    {
        $rows = [$this->row('a', 'Trần Văn Đức (Leo)'), $this->row('b', 'Lê Hoa', ['khoa' => 1, 'manv' => null, 'ngay_update' => '0000-00-00 00:00:00'])];
        $expected = (new DocNguoiNgoai(json_encode($rows)))->people;
        $this->assertSame(['external_id' => 'b', 'name' => 'Lê Hoa', 'is_locked' => true, 'staff_code' => null, 'username' => 'ub', 'position' => 'IT', 'department_code' => 'KH02', 'source_updated_at' => null], $expected['b']);
        $this->assertStringNotContainsString('BI-MAT', json_encode($expected));
        $this->assertSame($expected, (new DocNguoiNgoai(json_encode(['status' => 200, 'data' => $rows])))->people);
        foreach (["\t", ',', ';'] as $mark) {
            $table = "\u{FEFF}".implode($mark, array_keys($rows[0]))."\r\n".implode("\r\n", array_map(fn ($r) => implode($mark, array_merge(array_flip(array_keys($rows[0])), $r)), $rows))."\r\n";
            $this->assertSame($expected, (new DocNguoiNgoai($table))->people, $mark);
        }
        $this->assertSame(1, (new DocNguoiNgoai(json_encode([$rows[0], $this->row('', 'Trống')])))->skipped);

        $bad = ['[' => 'JSON bị lỗi', '{"message":"x"}' => 'Không tìm thấy danh sách', "a\tb\n1\t2" => 'thiếu trường manguoidung', json_encode([$rows[0], $rows[0]]) => 'hai lần',
            json_encode([$this->row('c', 'C', ['khoa' => 'KH01'])]) => 'phải là 0 hoặc 1', "manguoidung\ttennguoidung\tkhoa\n1\tA\t0\tthừa" => 'nhiều ô hơn'];
        foreach ($bad as $content => $message) {
            try {
                new DocNguoiNgoai($content);
                $this->fail($message);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    /** File .xlsx tối thiểu: trang đầu không liên quan, trang hai là danh sách. Ô trống bị bỏ như Excel. */
    private function excel(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'thu');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip->addFromString('xl/workbook.xml', "<workbook xmlns:r=\"{$rel}\"><sheets><sheet name=\"A\" r:id=\"r1\"/><sheet name=\"B\" r:id=\"r2\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', "<Relationships><Relationship Id=\"r2\" Type=\"{$rel}/worksheet\" Target=\"/xl/worksheets/s2.xml\"/><Relationship Id=\"r1\" Type=\"{$rel}/worksheet\" Target=\"worksheets/s1.xml\"/></Relationships>");
        $zip->addFromString('xl/sharedStrings.xml', '<sst><si><t>manguoidung</t></si><si><r><t>Trần </t></r><r><t>Văn Đức</t></r><rPh><t>bỏ</t></rPh></si></sst>');
        $zip->addFromString('xl/worksheets/s1.xml', '<worksheet><sheetData><row><c t="inlineStr"><is><t>Ghi chú</t></is></c></row></sheetData></worksheet>');
        $xml = '';
        foreach ($rows as $i => $cells) {
            $xml .= '<row>';
            foreach ($cells as $column => [$type, $value]) {
                $xml .= "<c r=\"{$column}{$i}\"".($type ? " t=\"{$type}\"" : '').'>'.($type === 'inlineStr' ? "<is><t>{$value}</t></is>" : "<f>A1</f><v>{$value}</v>").'</c>';
            }
            $xml .= '</row>';
        }
        $zip->addFromString('xl/worksheets/s2.xml', "<worksheet><sheetData>{$xml}</sheetData></worksheet>");
        $zip->close();

        return tap(file_get_contents($path), fn () => unlink($path));
    }

    public function test_reads_excel(): void
    {
        $text = fn ($value) => ['inlineStr', $value];
        $people = (new DocNguoiNgoai($this->excel([
            2 => ['A' => ['s', 0], 'B' => $text('tennguoidung'), 'C' => $text('matkhau'), 'D' => $text('Khoa'), 'E' => $text('manv'), 'AA' => $text('ngay_update')],
            3 => ['A' => $text('a'), 'B' => ['s', 1], 'C' => $text('BI-MAT'), 'D' => ['', 0], 'E' => ['', '1.2345678901E10'], 'AA' => ['', 45388.5]],
            4 => ['A' => $text(' ')],
            5 => ['A' => $text('b'), 'B' => $text('Lê Hoa'), 'D' => $text('1')],
        ])))->people;
        $this->assertSame(['external_id' => 'a', 'name' => 'Trần Văn Đức', 'is_locked' => false, 'staff_code' => '12345678901', 'username' => null, 'position' => null, 'department_code' => null, 'source_updated_at' => '2024-04-06 12:00:00'], $people['a']);
        $this->assertSame([true, null, null], [$people['b']['is_locked'], $people['b']['staff_code'], $people['b']['source_updated_at']]);
        $this->assertCount(2, $people);

        foreach ([' ' => 'File trống', "\xD0\xCF\x11\xE0cu" => '.xlsx', "PK\x03\x04hong" => 'không mở được', $this->excel([1 => ['A' => $text('ten')], 2 => ['A' => $text('x')]]) => 'có cột manguoidung'] as $content => $message) {
            $file = UploadedFile::fake()->createWithContent('ds.xlsx', $content);
            $this->assertStringContainsString($message, $this->post('/api/employee-links/import', ['file' => $file], ['Accept' => 'application/json'])->assertUnprocessable()->json('message'));
        }
    }

    public function test_deletes_loaded_people_but_never_linked_ones(): void
    {
        $this->load(array_map(fn ($i) => $this->row($i, "Người {$i}"), ['a', 'b', 'c', 'd']))->assertOk();
        $this->postJson('/api/employee-links/add', ['ids' => [$this->id('a')]])->assertCreated();
        $this->postJson('/api/employee-links/ignore', ['ids' => [$this->id('d')], 'ignored' => true])->assertOk();

        $this->postJson('/api/employee-links/people/delete', [])->assertUnprocessable();
        $this->postJson('/api/employee-links/people/delete', ['ids' => [$this->id('a'), $this->id('b')]])->assertOk()->assertJsonPath('message', 'Đã xóa 1 người khỏi danh sách đã nạp.');
        $this->assertSame(['a', 'c', 'd'], User::whereNotNull('external_id')->orderBy('external_id')->pluck('external_id')->all());
        $this->postJson('/api/employee-links/people/delete', ['all' => true])->assertOk();
        $this->assertSame(['a', 'd'], User::whereNotNull('external_id')->orderBy('external_id')->pluck('external_id')->all());
        $this->assertSame(1, $this->linked());
    }

    public function test_suggests_only_unique_names_and_links_after_confirmation(): void
    {
        $this->load([$this->row('a', 'TRẦN VĂN ĐỨC (Leo)'), $this->row('b', 'Lê Thị Hoa'), $this->row('b2', 'Lê Thị Hoa'), $this->row('c', 'Phạm Quế An', ['khoa' => 1]), $this->row('d', 'Người Lạ')])->assertOk()->assertJsonPath('group', 'suggested');
        $this->assertStringNotContainsString('BI-MAT', json_encode(DB::table('users')->get()));
        $data = $this->group('suggested');
        $this->assertSame(['suggested' => 1, 'codes' => 0, 'no_code' => 3, 'external' => 4, 'linked' => 0, 'ignored' => 0], $data['counts']);
        $this->assertSame(['TRẦN VĂN ĐỨC (Leo)', 'Trần Văn Đức'], [$data['rows'][0]['person']['name'], $data['rows'][0]['employee']['name']]);
        $this->assertSame(0, $this->linked()); // chỉ gợi ý, chưa ghép

        $this->link([[1, 'a'], [2, 'b']])->assertCreated();
        $this->assertSame('a', NhanVien::find(1)->account->external_id);

        // Một người chỉ ghép với một người; một cặp sai thì không lưu cặp nào.
        foreach ([[[2, 'd']], [[3, 'a']], [[3, 'd'], [1, 'b2']], [[3, 'd'], [3, 'b2']], [[99, 'd']]] as $pairs) {
            $this->link($pairs)->assertUnprocessable();
        }
        $this->assertSame(2, $this->linked());
        $this->assertSame(['Người Lạ'], array_column(array_column($this->group('external', 'NVd')['rows'], 'person'), 'name'));
        $this->assertSame(['Phạm Quế An'], array_column($this->group('external')['free'], 'name'));
    }

    public function test_loading_again_keeps_links_and_never_overwrites_employees(): void
    {
        $this->travelTo('2026-12-28 08:00:00');
        $this->load([$this->row('a', 'Trần Văn Đức'), $this->row('d', 'Người Lạ')])->assertOk();
        $this->link([[1, 'a']])->assertCreated();
        $this->postJson('/api/employee-links/ignore', ['ids' => [$this->id('d')], 'ignored' => true])->assertOk();
        $this->travelTo('2026-12-29 08:00:00');
        $this->load([$this->row('a', 'Trần Văn Đức Anh', ['khoa' => 1])])->assertOk()->assertJson(['message' => 'Đã nạp 1 người, 0 người mới.', 'group' => 'linked']);

        $row = $this->group('linked')['rows'][0];
        $this->assertSame(['name' => ['ours' => 'Trần Văn Đức', 'theirs' => 'Trần Văn Đức Anh'], 'position' => ['ours' => 'Bác sĩ', 'theirs' => 'IT']], $row['differences']);
        $this->assertSame([true, false], [$row['person']['is_locked'], $row['person']['gone']]);
        $this->assertTrue($this->group('ignored')['rows'][0]['person']['gone']); // không còn trong lần nạp mới, vẫn giữ đánh dấu

        $this->postJson("/api/employee-links/{$row['id']}/apply", ['field' => 'name'])->assertOk();
        $this->postJson("/api/employee-links/{$row['id']}/apply", ['field' => 'name'])->assertStatus(422);
        $this->postJson("/api/employee-links/{$row['id']}/apply", ['field' => 'code'])->assertUnprocessable();
        $this->assertSame(['Trần Văn Đức Anh', 'Bác sĩ'], [NhanVien::find(1)->name, NhanVien::find(1)->position]);
    }

    public function test_same_staff_code_is_linked_automatically(): void
    {
        NhanVien::find(1)->update(['staff_code' => 'NVa']);
        NhanVien::find(2)->update(['staff_code' => 'NVtrung']);
        $this->load([$this->row('a', 'Tên Khác Hẳn'), $this->row('b', 'X', ['manv' => 'NVtrung']), $this->row('c', 'Y', ['manv' => 'NVtrung'])])
            ->assertOk()->assertJsonPath('message', 'Đã nạp 3 người, 3 người mới. Tự ghép 1 người trùng mã nhân viên.');
        $this->assertSame(['a', null], [NhanVien::find(1)->account->external_id, NhanVien::find(2)->account->external_id]);
        $this->assertSame('Trần Văn Đức', NhanVien::find(1)->name);
        $this->load([$this->row('a', 'Tên Khác Hẳn')])->assertJsonPath('message', 'Đã nạp 1 người, 0 người mới.');
    }

    public function test_adds_employees_one_or_many(): void
    {
        $this->load([$this->row('a', 'Trần Văn Đức'), $this->row('d', 'Người Mới (Leo)'), $this->row('e', 'Người Mới'), $this->row('f', 'Đã Khóa', ['khoa' => 1]), $this->row('g', 'Vũ Thị Lan')])->assertOk();
        $ids = array_map(fn ($x) => $this->id($x), ['a', 'd', 'e', 'f', 'g']);
        $message = $this->postJson('/api/employee-links/add', ['ids' => $ids])->assertCreated()->json('message');
        $this->assertStringStartsWith('Đã thêm 2 nhân viên. Đã đề xuất 2 tài khoản, chờ quản trị duyệt. Chưa thêm 3 người', $message);
        $this->assertSame([['Người Mới', 'NVd'], ['Vũ Thị Lan', 'NVg']], NhanVien::whereNull('hr_id')->orderBy('id')->get()->map(fn ($e) => [$e->name, $e->staff_code])->all());
        $this->postJson('/api/employee-links/add', ['ids' => [$ids[0]]])->assertJsonValidationErrors('ids'); // cùng tên người chưa ghép
        $this->postJson('/api/employee-links/add', ['ids' => [$ids[2]]])->assertCreated(); // trùng tên thật thì thêm riêng được

        $new = NhanVien::firstWhere('name', 'Vũ Thị Lan');
        $new->assignCode('55');
        $this->assertContains('Vũ Thị Lan', array_column($this->getJson('/api/calendar')->json('people'), 'name'));
        $this->assertContains('Vũ Thị Lan', array_column($this->getJson('/api/timesheets/monthly?month=2026-12')->json('rows'), 'name'));
        $this->assertStringContainsString('đang thuộc về', $this->putJson('/api/employees/2', ['name' => 'Lê Thị Hoa', 'code' => '55'])->assertUnprocessable()->json('errors.code.0'));
    }

    public function test_unlink_and_delete_employee(): void
    {
        $this->load([$this->row('a', 'Trần Văn Đức'), $this->row('d', 'Người Mới')])->assertOk();
        $this->code('77', 'TRAN VAN DUC');
        $this->link([[1, 'a']])->assertCreated();
        NhanVien::find(1)->assignCode('77');
        $account = NhanVien::find(1)->account;

        $this->postJson("/api/employee-links/{$account->id}/delete")->assertUnprocessable();
        $this->postJson("/api/employee-links/{$account->id}/delete", ['part' => 'external'])->assertOk();
        $this->assertSame(['77', null, 1], [$account->refresh()->code, $account->external_id, User::unlinkedExternal()->where('external_id', 'a')->count()]);
        $this->postJson("/api/employee-links/{$account->id}/delete", ['part' => 'external'])->assertUnprocessable();
        $this->postJson("/api/employee-links/{$account->id}/delete", ['part' => 'code'])->assertOk();
        $this->assertSame(['77', 'TRAN VAN DUC'], array_values(User::unknownCodes()->sole()->only(['code', 'device_name'])));

        // Thêm nhầm thì xóa được; người và mã trở lại danh sách.
        $this->postJson('/api/employee-links/add', ['ids' => [$this->id('d')]])->assertCreated();
        $new = NhanVien::firstWhere('name', 'Người Mới');
        $new->assignCode('77');
        $login = $this->account('employee', $new->id);
        $this->postJson("/api/employees/{$new->id}/delete")->assertJsonValidationErrors('link');
        $login->forceFill(['username' => null])->save();
        $this->postJson("/api/employees/{$new->id}/delete")->assertOk();
        $this->assertSame([null, 1, 2], [NhanVien::find($new->id), User::unknownCodes()->count(), User::unlinkedExternal()->count()]);
        NhanVien::find(1)->update(['evaluator_id' => 2]);
        $this->postJson('/api/employees/2/delete')->assertJsonValidationErrors('link');
    }

    public function test_codes_loaded_from_device(): void
    {
        $device = MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        foreach (['9' => 'BS.LE THI HOA', '10' => null, '11' => 'Vo Dinh Tri', '12' => 'PHAM QUE AN', '13' => 'PHAM QUE AN'] as $code => $name) {
            $this->code((string) $code, $name);
            LuotCham::insert(['device_id' => $device->id, 'code' => $code, 'punched_at' => '2026-12-01 07:00:00']);
        }
        $this->load([$this->row('h', 'Lê Thị Hoa'), $this->row('v', 'Võ Đình Trí')])->assertOk()->assertJsonPath('group', 'suggested');
        $data = $this->group('suggested');
        $this->assertSame([[2, '9'], [2, null]], array_map(fn ($r) => [$r['employee']['id'], $r['code']], collect($data['rows'])->sortByDesc('code')->values()->all())); // cùng người: một mã, một tài khoản
        $codes = $this->group('codes');
        $this->assertSame(['10', '11', '12', '13'], array_column($codes['rows'], 'code')); // hai mã cùng tên thì không gợi ý
        $this->assertSame([1, '2026-12-01 07:00:00'], [$codes['rows'][0]['punches'], $codes['rows'][0]['last_at']]);
        $this->assertCount(3, $codes['free']);
        $this->assertSame(['11'], array_column($this->group('codes', 'Đình')['rows'], 'code')); // tìm không phân biệt dấu

        // Xác nhận cả hai gợi ý cùng lúc.
        $pairs = array_map(fn ($r) => ['employee_id' => $r['employee']['id'], 'person_id' => $r['id']], $data['rows']);
        $this->postJson('/api/employee-links', ['pairs' => $pairs])->assertCreated();
        $hoa = NhanVien::find(2);
        $this->assertSame(['Lê Thị Hoa', '9', 'h'], [$hoa->name, $hoa->code, $hoa->account->external_id]);
        $this->assertSame([1, 1], [$this->group('linked')['counts']['linked'], User::where('employee_id', 2)->count()]);

        $row = fn (string $code) => User::firstWhere('code', $code)->id;
        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => 2, 'person_id' => $row('10')]]])->assertJsonValidationErrors('link'); // đã có mã
        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => 3, 'person_id' => $row('9')]]])->assertJsonValidationErrors('link'); // mã đã có người
        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => 1, 'person_id' => $row('11')]]])->assertCreated();
        $this->assertTrue(collect($this->group('linked')['rows'])->firstWhere('code', '11')['other_name']); // tên trên máy là người khác
        $this->postJson('/api/employee-links/add', ['ids' => [$row('10')]])->assertJsonValidationErrors('ids'); // máy chưa có tên
        $this->postJson('/api/employee-links/people/delete', ['ids' => [$row('10')]])->assertOk();
        $this->assertNotNull(User::firstWhere('code', '10')); // mã trên máy không bị xóa cùng người đã nạp
    }

    private function link(array $pairs)
    {
        return $this->postJson('/api/employee-links', ['pairs' => array_map(fn ($p) => ['employee_id' => $p[0], 'person_id' => $this->id($p[1])], $pairs)]);
    }

    private function linked(): int
    {
        return User::whereNotNull('employee_id')->whereNotNull('external_id')->count();
    }

    /** Như khi tải máy chấm công. */
    private function code(string $code, ?string $name): void
    {
        User::create(User::NO_LOGIN + ['code' => $code, 'name' => (string) $name, 'device_name' => $name]);
    }
}
