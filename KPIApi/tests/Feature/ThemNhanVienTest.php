<?php

namespace Tests\Feature;

use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemNhanVienTest extends TestCase
{
    use RefreshDatabase;

    public function test_adds_then_edits_an_employee(): void
    {
        $this->signIn($this->account('hr'));
        $this->getJson('/api/employees/create')->assertOk()->assertJsonPath('employee.name', null)->assertJsonPath('people', [])->assertJsonStructure(['departments', 'groups']);
        $id = $this->postJson('/api/employees', ['name' => 'Người A', 'staff_code' => 'NV1', 'code' => '11', 'birthday' => '1990-02-03', 'hired_on' => '2026-12-01'])->assertCreated()->json('id');
        $this->getJson("/api/employees/{$id}")->assertJsonPath('employee.code', '11')->assertJsonPath('employee.birthday', '1990-02-03')->assertJsonPath('people', []);
        $this->putJson("/api/employees/{$id}", ['name' => 'Người A2', 'staff_code' => 'NV1', 'code' => '11', 'birthday' => ''])->assertOk();
        $this->assertSame(['Người A2', '11', null], [NhanVien::find($id)->name, NhanVien::find($id)->code, NhanVien::find($id)->birthday]);
    }

    public function test_takes_an_unknown_device_code(): void
    {
        $this->signIn($this->account('hr'));
        User::create(User::NO_LOGIN + ['name' => 'NGUOI B', 'code' => '12', 'device_name' => 'NGUOI B']);
        $id = $this->postJson('/api/employees', ['name' => 'Người B', 'code' => '12'])->assertCreated()->json('id');
        $this->assertSame([1, $id], [User::where('code', '12')->count(), User::where('code', '12')->value('employee_id')]);
    }

    public function test_refuses_bad_or_used_values_without_saving(): void
    {
        $this->signIn($this->account('hr'));
        NhanVien::create(['name' => 'Người A', 'staff_code' => 'NV1', 'code' => '11']);
        $this->postJson('/api/employees', ['name' => ''])->assertJsonValidationErrors('name');
        $this->postJson('/api/employees', ['name' => 'Người C', 'staff_code' => 'NV1'])->assertJsonValidationErrors('staff_code');
        $this->postJson('/api/employees', ['name' => 'Người C', 'code' => '11'])->assertJsonValidationErrors('code');
        $this->postJson('/api/employees', ['name' => 'Người C', 'phone' => '123', 'left_on' => '2026-01-01', 'hired_on' => '2026-02-01'])->assertJsonValidationErrors(['phone', 'left_on']);
        $this->assertSame(1, NhanVien::count());
    }

    public function test_only_hr_can_add(): void
    {
        $this->signIn($this->account('employee', NhanVien::create(['name' => 'Người A'])->id));
        $this->getJson('/api/employees/create')->assertForbidden();
        $this->postJson('/api/employees', ['name' => 'Người C'])->assertForbidden();
    }
}
