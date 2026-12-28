<?php

namespace Tests\Feature;

use App\Models\AnhXaNhanVien;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NguoiNgoai;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocNguoiNgoai;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        return NguoiNgoai::firstWhere('external_id', $externalId)->id;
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

    public function test_suggests_only_unique_names_and_links_after_confirmation(): void
    {
        $this->load([$this->row('a', 'TRẦN VĂN ĐỨC (Leo)'), $this->row('b', 'Lê Thị Hoa'), $this->row('b2', 'Lê Thị Hoa'), $this->row('c', 'Phạm Quế An', ['khoa' => 1]), $this->row('d', 'Người Lạ')])->assertOk()->assertJsonPath('group', 'suggested');
        $this->assertStringNotContainsString('BI-MAT', NguoiNgoai::all()->toJson());
        $data = $this->group('suggested');
        $this->assertSame(['suggested' => 1, 'missing' => 2, 'external' => 4, 'linked' => 0, 'ignored' => 0], $data['counts']);
        $this->assertSame(['TRẦN VĂN ĐỨC (Leo)', 'Trần Văn Đức'], [$data['rows'][0]['person']['name'], $data['rows'][0]['employee']['name']]);
        $this->assertSame(0, AnhXaNhanVien::count()); // chỉ gợi ý, chưa ghép

        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => 1, 'person_id' => $this->id('a')], ['employee_id' => 2, 'person_id' => $this->id('b')]]])->assertCreated();
        $this->assertSame([$this->hr->id, $this->hr->id], AnhXaNhanVien::pluck('linked_by')->all());

        // Một người chỉ ghép với một người; một cặp sai thì không lưu cặp nào.
        foreach ([[[2, 'd']], [[3, 'a']], [[3, 'd'], [1, 'b2']], [[3, 'd'], [3, 'b2']], [[99, 'd']]] as $pairs) {
            $this->postJson('/api/employee-links', ['pairs' => array_map(fn ($p) => ['employee_id' => $p[0], 'person_id' => $this->id($p[1])], $pairs)])->assertUnprocessable();
        }
        $this->assertSame(2, AnhXaNhanVien::count());
        $this->assertSame(['Phạm Quế An'], array_column(array_column($this->group('missing')['rows'], 'employee'), 'name'));
        $this->assertSame(['Người Lạ'], array_column(array_column($this->group('external', 'NVd')['rows'], 'person'), 'name'));
    }

    public function test_loading_again_keeps_links_and_never_overwrites_employees(): void
    {
        $this->travelTo('2026-12-28 08:00:00');
        $this->load([$this->row('a', 'Trần Văn Đức'), $this->row('d', 'Người Lạ')])->assertOk();
        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => 1, 'person_id' => $this->id('a')]]])->assertCreated();
        $this->postJson('/api/employee-links/ignore', ['ids' => [$this->id('d')], 'ignored' => true])->assertOk();
        $this->travelTo('2026-12-29 08:00:00');
        $this->load([$this->row('a', 'Trần Văn Đức Anh', ['khoa' => 1])])->assertOk()->assertJson(['message' => 'Đã nạp 1 người, 0 người mới.', 'group' => 'linked']);

        $row = $this->group('linked')['rows'][0];
        $this->assertSame(['name' => ['ours' => 'Trần Văn Đức', 'theirs' => 'Trần Văn Đức Anh'], 'position' => ['ours' => 'Bác sĩ', 'theirs' => 'IT']], $row['differences']);
        $this->assertSame([true, false], [$row['person']['is_locked'], $row['person']['gone']]);
        $this->assertTrue($this->group('ignored')['rows'][0]['person']['gone']); // không còn trong lần tải mới, vẫn giữ đánh dấu

        $this->postJson("/api/employee-links/{$row['link_id']}/apply", ['field' => 'name'])->assertOk();
        $this->postJson("/api/employee-links/{$row['link_id']}/apply", ['field' => 'name'])->assertStatus(422);
        $this->postJson("/api/employee-links/{$row['link_id']}/apply", ['field' => 'code'])->assertUnprocessable();
        $this->assertSame(['Trần Văn Đức Anh', 'Bác sĩ'], [NhanVien::find(1)->name, NhanVien::find(1)->position]);
    }

    public function test_adds_employees_one_or_many(): void
    {
        $this->load([$this->row('a', 'Trần Văn Đức'), $this->row('d', 'Người Mới (Leo)'), $this->row('e', 'Người Mới'), $this->row('f', 'Đã Khóa', ['khoa' => 1]), $this->row('g', 'Vũ Thị Lan')])->assertOk();
        $ids = array_map(fn ($x) => $this->id($x), ['a', 'd', 'e', 'f', 'g']);
        $message = $this->postJson('/api/employee-links/add', ['ids' => $ids])->assertCreated()->json('message');
        $this->assertStringStartsWith('Đã thêm 2 nhân viên. Chưa thêm 3 người', $message);
        $this->assertSame(['Người Mới', 'Vũ Thị Lan'], NhanVien::whereNull('hr_id')->orderBy('id')->pluck('name')->all());
        $this->postJson('/api/employee-links/add', ['ids' => [$ids[0]]])->assertJsonValidationErrors('ids'); // cùng tên người chưa ghép
        $this->postJson('/api/employee-links/add', ['ids' => [$ids[2]]])->assertCreated(); // trùng tên thật thì thêm riêng được

        // Người mới dùng được như người trong file nhân sự, không bị coi là dòng tự sinh.
        $new = NhanVien::firstWhere('name', 'Vũ Thị Lan');
        $new->assignCode('55');
        $this->assertFalse(NhanVien::unidentified()->whereKey($new->id)->exists());
        $this->assertContains('Vũ Thị Lan', array_column($this->getJson('/api/calendar')->json('people'), 'name'));
        $this->assertContains('Vũ Thị Lan', array_column($this->getJson('/api/timesheets/monthly?month=2026-12')->json('rows'), 'name'));
        $this->assertStringContainsString('đang thuộc về', $this->putJson('/api/employees/2', ['name' => 'Lê Thị Hoa', 'code' => '55'])->assertUnprocessable()->json('errors.code.0'));
    }

    public function test_unlink(): void
    {
        $this->load([$this->row('a', 'Trần Văn Đức'), $this->row('d', 'Người Mới'), $this->row('e', 'Có Mã')])->assertOk();
        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => 1, 'person_id' => $this->id('a')]]])->assertCreated();
        $this->postJson('/api/employee-links/add', ['ids' => [$this->id('d'), $this->id('e')]])->assertCreated();
        $link = fn (string $x) => AnhXaNhanVien::firstWhere('external_person_id', $this->id($x))->id;

        $this->postJson("/api/employee-links/{$link('a')}/delete")->assertOk();
        $this->assertNotNull(NhanVien::find(1));
        $this->postJson("/api/employee-links/{$link('d')}/delete")->assertOk();
        $this->assertNull(NhanVien::firstWhere('name', 'Người Mới'));
        $this->account('employee', NhanVien::firstWhere('name', 'Có Mã')->id);
        $this->postJson("/api/employee-links/{$link('e')}/delete")->assertJsonValidationErrors('link');
        $this->assertSame(1, AnhXaNhanVien::count());
        User::where('employee_id', '>', 0)->delete();
        NhanVien::firstWhere('name', 'Có Mã')->assignCode('77');
        $this->postJson("/api/employee-links/{$link('e')}/delete")->assertOk();
        $this->assertSame(['', true], [NhanVien::firstWhere('code', '77')->name, NhanVien::unidentified()->where('code', '77')->exists()]);
    }

    public function test_codes_loaded_from_device(): void
    {
        $device = MayChamCong::create(['name' => 'Cổng', 'driver' => 'demo', 'host' => 'h']);
        foreach (['9', '10', '11'] as $code) {
            NhanVien::insert(['code' => $code, 'name' => '']); // như khi tải máy FP_CLOCK
            LuotCham::insert(['device_id' => $device->id, 'code' => $code, 'punched_at' => "2026-12-01 07:0{$code[0]}:00"]);
        }
        $this->load([$this->row('d', 'Người Mới (Leo)')])->assertOk()->assertJsonPath('group', 'external');
        $this->load([$this->row('d', 'Người Mới (Leo)'), $this->row('h', 'Lê Thị Hoa', ['khoa' => 0])])->assertOk();
        $data = $this->group('missing');
        $this->assertSame([5, 5], [$data['counts']['missing'], count($data['rows'])]); // Lê Thị Hoa đã sang nhóm gợi ý
        $this->assertSame([null, null, '9', '10', '11'], array_column(array_column($data['rows'], 'employee'), 'code'));
        $this->assertSame([true, 1, '2026-12-01 07:09:00'], array_values(array_intersect_key($data['rows'][2]['employee'], array_flip(['from_device', 'punches', 'last_at']))));
        $this->assertCount(3, $data['no_code']);
        $this->assertContains('10', array_column($this->group('external')['free'], 'code'));

        // Ghép mã với người bên kia: lấy tên bên kia, lượt chấm có chủ.
        $id = fn (string $code) => NhanVien::firstWhere('code', $code)->id;
        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => $id('9'), 'person_id' => $this->id('d')]]])->assertCreated();
        $this->assertSame(['Người Mới', 'IT', true], [NhanVien::firstWhere('code', '9')->name, NhanVien::firstWhere('code', '9')->position, NhanVien::identified()->where('code', '9')->exists()]);
        // Đã có nhân viên cùng tên thì phải gắn mã cho người đó, không tạo người thứ hai.
        $this->postJson('/api/employee-links', ['pairs' => [['employee_id' => $id('10'), 'person_id' => $this->id('h')]]])->assertJsonValidationErrors('link');
        $this->assertSame('', NhanVien::firstWhere('code', '10')->name);

        $assign = fn (int $employee, string $code) => $this->postJson('/api/employee-links/assign-code', ['employee_id' => $employee, 'code' => $code]);
        $assign(2, '10')->assertOk();
        $this->assertSame([2, 1], [$id('10'), NhanVien::where('code', '10')->count()]);
        $assign(2, '11')->assertJsonValidationErrors('link'); // đã có mã
        $assign(3, '10')->assertJsonValidationErrors('link'); // mã đã có người
        $assign($id('11'), '11')->assertJsonValidationErrors('link');
    }
}
