<?php

namespace Tests\Feature;

use App\Models\KhoaPhong;
use App\Models\KhoaPhongNgoai;
use App\Models\NhanVien;
use App\Models\NhomLich;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DanhMucTest extends TestCase
{
    use RefreshDatabase;

    public static function lists(): array
    {
        return ['khoa phòng' => ['departments', KhoaPhong::class, 'department_id'], 'chức danh' => ['units', NhomLich::class, 'work_group_id']];
    }

    #[DataProvider('lists')]
    public function test_adds_edits_and_deletes(string $path, string $model, string $column): void
    {
        $this->signIn($this->account('hr'));
        $this->postJson("/api/{$path}", ['name' => '  Khoa   A ', 'punches_per_day' => '2'])->assertCreated()->assertJsonPath('message', 'Đã thêm Khoa A.');
        $this->postJson("/api/{$path}", ['name' => 'Khoa B', 'punches_per_day' => ''])->assertCreated();
        $this->postJson("/api/{$path}", ['name' => 'Khoa C'])->assertCreated();
        foreach ([['name' => ''], ['name' => 'Khoa A'], ['name' => 'D', 'punches_per_day' => '3'], ['name' => ['x']], ['name' => str_repeat('a', 121)]] as $bad) {
            $this->postJson("/api/{$path}", $bad)->assertUnprocessable();
        }
        $this->putJson("/api/{$path}/2", ['name' => 'Khoa A'])->assertJsonValidationErrors('name');
        $this->putJson("/api/{$path}/1", ['name' => 'Khoa A', 'punches_per_day' => ''])->assertOk(); // giữ tên cũ được
        $this->putJson("/api/{$path}/99", ['name' => 'X'])->assertNotFound();
        NhanVien::create(['name' => 'Người A', $column => 1]);
        $rows = $this->getJson("/api/{$path}")->assertOk()->json('rows');
        $this->assertSame([['Khoa A', null, 1], ['Khoa B', null, 0], ['Khoa C', null, 0]], array_map(fn ($r) => [$r['name'], $r['punches_per_day'], $r['employees_count']], $rows));

        $this->assertStringContainsString('Khoa A (1 nhân viên)', $this->postJson("/api/{$path}/delete", ['ids' => [1, 2]])->assertUnprocessable()->json('message'));
        $this->postJson("/api/{$path}/delete", ['ids' => [2, 99]])->assertUnprocessable();
        $this->postJson("/api/{$path}/delete", ['ids' => []])->assertUnprocessable();
        $this->assertSame(3, $model::count()); // chưa xóa dòng nào
        $this->postJson("/api/{$path}/delete", ['ids' => [2, 3]])->assertOk();
        $this->assertSame(['Khoa A'], $model::pluck('name')->all());
    }

    public function test_linked_department_is_kept(): void
    {
        $this->signIn($this->account('hr'));
        KhoaPhong::create(['name' => 'Khoa A']);
        KhoaPhongNgoai::create(['code' => 'P1', 'name' => 'KHOA A', 'is_visible' => true, 'department_id' => 1, 'seen_at' => now()]);
        $this->assertStringContainsString('đang ghép', $this->postJson('/api/departments/delete', ['ids' => [1]])->assertUnprocessable()->json('message'));
        $this->assertSame(1, KhoaPhong::count());
    }
}
