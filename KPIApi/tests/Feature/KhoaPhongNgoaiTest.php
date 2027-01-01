<?php

namespace Tests\Feature;

use App\Models\KhoaPhong;
use App\Models\KhoaPhongNgoai;
use App\Models\NhanVien;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KhoaPhongNgoaiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        KhoaPhong::create(['name' => 'Khoa Dược']);
        KhoaPhong::create(['name' => 'Khoa Mắt']);
        $this->signIn($this->account('hr'));
    }

    private function load(string $url, array $rows, array $extra = [])
    {
        return $this->post($url, ['file' => UploadedFile::fake()->createWithContent('a.json', json_encode($rows))] + $extra, ['Accept' => 'application/json']);
    }

    private function departments(array $names)
    {
        return $this->load('/api/external-departments/import', array_map(fn ($code, $name) => ['makhoaphong' => $code, 'tenkhoaphong' => $name, 'makhoa' => 'K', 'anhien_khoaphong' => '1', 'sogiuong' => '99'], array_keys($names), $names));
    }

    public function test_import_suggests_by_name_and_keeps_links(): void
    {
        $this->departments(['P1' => 'KHOA DƯỢC', 'P2' => 'Khoa Mắt trẻ em', 'P3' => 'Khoa Mắt', 'P4' => 'Khoa Mat', '' => 'Thiếu mã'])->assertOk()
            ->assertJsonPath('message', 'Đã nạp 4 khoa phòng, 4 khoa phòng mới. Bỏ qua 1 dòng thiếu mã hoặc tên.');
        $list = collect($this->getJson('/api/external-departments')->assertOk()->json('departments'))->keyBy('code');
        // P3, P4 trùng tên nhau nên không gợi ý.
        $this->assertSame([1, null, null, null], [$list['P1']['suggested_id'], $list['P2']['suggested_id'], $list['P3']['suggested_id'], $list['P4']['suggested_id']]);
        $this->assertSame(0, KhoaPhongNgoai::whereNotNull('department_id')->count()); // gợi ý không tự lưu

        $ids = KhoaPhongNgoai::pluck('id', 'code');
        $this->putJson('/api/external-departments', ['links' => [$ids['P1'] => 1, $ids['P2'] => 2, $ids['P3'] => '2', $ids['P4'] => null]])->assertOk()->assertJsonPath('message', 'Đã lưu, thay đổi 3 khoa phòng.');
        foreach ([[$ids['P1'] => 99], [999 => 1], [$ids['P1'] => 'x'], []] as $bad) {
            $this->putJson('/api/external-departments', ['links' => $bad])->assertUnprocessable();
        }

        $this->travel(1)->minutes();
        $this->departments(['P1' => 'Dược đổi tên', 'P9' => 'Mới'])->assertOk();
        $list = collect($this->getJson('/api/external-departments')->json('departments'))->keyBy('code');
        $this->assertSame([1, 'Dược đổi tên', false, true], [$list['P1']['department_id'], $list['P1']['name'], $list['P1']['gone'], $list['P2']['gone']]);
        $this->putJson('/api/external-departments', ['links' => [$ids['P1'] => null]])->assertOk();
        $this->assertNull(KhoaPhongNgoai::firstWhere('code', 'P1')->department_id);
        $this->assertSame(['Khoa Dược', 'Khoa Mắt'], KhoaPhong::orderBy('id')->pluck('name')->all());
    }

    public function test_linked_department_is_used_for_staff(): void
    {
        $this->departments(['P2' => 'Khoa Mắt trẻ em', 'P1' => 'Dược'])->assertOk();
        DB::table('external_departments')->where('code', 'P2')->update(['department_id' => 2]);
        NhanVien::create(['name' => 'A', 'staff_code' => 'NV1', 'department_id' => 2]);
        NhanVien::create(['name' => 'B', 'staff_code' => 'NV2', 'department_id' => 1]);
        $row = fn ($code, $name, $at, $called) => ['manv' => $code, 'hovaten' => $name, 'makhoaphong' => $at, 'tenkhoaphong' => $called];
        $rows = [$row('NV1', 'A', 'P2', 'Khoa Mắt trẻ em'), $row('NV2', 'B', 'P2', 'Khoa Mắt trẻ em'), $row('NV3', 'C', 'P2', 'Khoa Mắt trẻ em'), $row('NV4', 'D', 'P1', 'Khoa Dược'), $row('NV5', 'E', 'P1', 'Dược')];
        $preview = $this->load('/api/employees/import', $rows)->assertOk()->json('rows');
        $this->assertArrayNotHasKey('department', $preview[0]['differences']); // cùng khoa, chỉ khác cách viết
        $this->assertSame('Khoa Dược', $preview[1]['differences']['department']['ours']);

        $this->load('/api/employees/import', $rows, ['choices' => json_encode(['people' => ['NV3' => 'new', 'NV4' => 'new', 'NV5' => 'new']])])->assertOk();
        $this->assertSame(['NV1' => 2, 'NV2' => 1, 'NV3' => 2, 'NV4' => 1, 'NV5' => null], NhanVien::orderBy('staff_code')->pluck('department_id', 'staff_code')->all());
    }

    public function test_adds_departments_from_the_other_system(): void
    {
        $this->departments(['P1' => 'KHOA DƯỢC', 'P2' => 'Phòng khám 1', 'P3' => 'Phòng khám 2', 'P4' => 'PHÒNG KHÁM 1', 'P5' => str_repeat('a', 121)])->assertOk();
        $ids = DB::table('external_departments')->pluck('id', 'code');
        $this->postJson('/api/external-departments/add', ['ids' => []])->assertUnprocessable();
        $message = $this->postJson('/api/external-departments/add', ['ids' => $ids->values()->all()])->assertOk()->json('message');
        $this->assertStringContainsString('Đã thêm 2 khoa phòng', $message);
        $this->assertStringContainsString('Bỏ qua 3 khoa phòng', $message);
        $this->assertStringContainsString('đã có khoa phòng Khoa Dược', $message);
        $this->assertSame(4, KhoaPhong::count());
        $this->assertSame(KhoaPhong::firstWhere('name', 'Phòng khám 2')->id, KhoaPhongNgoai::firstWhere('code', 'P3')->department_id);
        $this->assertNull(KhoaPhongNgoai::firstWhere('code', 'P1')->department_id);
        $this->postJson('/api/external-departments/add', ['ids' => [$ids['P3']]])->assertOk(); // đã ghép thì không thêm lần nữa
        $this->assertSame(4, KhoaPhong::count());

        // Nhân viên mới nhận đúng khoa phòng vừa thêm.
        $this->load('/api/employees/import', [['manv' => 'NV1', 'hovaten' => 'Người A', 'makhoaphong' => 'P3', 'tenkhoaphong' => 'x']], ['choices' => json_encode(['people' => ['NV1' => 'new']])])->assertOk();
        $this->assertSame('Phòng khám 2', NhanVien::firstWhere('staff_code', 'NV1')->department->name);
    }

    public function test_reads_departments_from_a_staff_list(): void
    {
        $row = fn ($staff, $code, $name) => ['manv' => $staff, 'hovaten' => "Người {$staff}", 'makhoaphong' => $code, 'tenkhoaphong' => $name];
        $rows = [$row('1', 'P1', 'Khoa Nội'), $row('2', 'P2', 'Khoa Ngoại'), $row('3', 'P1', 'Khoa Nội')];
        $this->load('/api/external-departments/import', $rows)->assertOk()->assertJsonPath('message', 'Đã nạp 2 khoa phòng, 2 khoa phòng mới.');
        $this->assertStringContainsString('khác nhau', $this->load('/api/external-departments/import', [...$rows, $row('4', 'P1', 'Khoa Khác')])->assertUnprocessable()->json('message'));
        $this->assertSame(['Khoa Ngoại', 'Khoa Nội'], KhoaPhongNgoai::orderBy('code', 'desc')->pluck('name')->all());
        $this->assertStringNotContainsString('Người', json_encode(DB::table('external_departments')->get(), JSON_UNESCAPED_UNICODE));
    }
}
