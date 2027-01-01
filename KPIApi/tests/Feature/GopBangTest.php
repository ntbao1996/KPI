<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Chuyển dữ liệu cũ sang hai bảng users và employees. */
class GopBangTest extends TestCase
{
    public function test_moves_codes_and_links_without_losing_anyone(): void
    {
        config(['database.connections.cu' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('cu');
        $files = glob(database_path('migrations/*.php'));
        $files = array_values(array_filter($files, fn ($f) => ! str_contains($f, '2027_01_01_000000')));
        foreach ($files as $file) {
            (require $file)->up();
        }

        DB::table('employees')->insert([
            ['id' => 1, 'hr_id' => 1, 'code' => '11', 'name' => 'Có Tài Khoản', 'evaluator_id' => null],
            ['id' => 2, 'hr_id' => 2, 'code' => null, 'name' => 'Chưa Có Mã', 'evaluator_id' => null],
            ['id' => 3, 'hr_id' => null, 'code' => '33', 'name' => 'TU MAY', 'evaluator_id' => null],
            ['id' => 4, 'hr_id' => null, 'code' => '44', 'name' => '', 'evaluator_id' => null],
            ['id' => 5, 'hr_id' => null, 'code' => '55', 'name' => 'Thêm Từ File', 'evaluator_id' => null],
            ['id' => 6, 'hr_id' => null, 'code' => '66', 'name' => 'Người Chấm', 'evaluator_id' => null],
        ]);
        DB::table('employees')->where('id', 1)->update(['evaluator_id' => 6]);
        DB::table('users')->insert(['id' => 1, 'username' => 'a', 'name' => 'A', 'password' => 'bam', 'role' => 'admin', 'employee_id' => 1]);
        $person = ['name' => 'X', 'seen_at' => '2026-12-28 08:00:00'];
        DB::table('external_people')->insert([['id' => 1, 'external_id' => 'p1', 'staff_code' => 'NV5', 'ignored' => false] + $person, ['id' => 2, 'external_id' => 'p2', 'staff_code' => null, 'ignored' => true] + $person]);
        DB::table('employee_links')->insert(['employee_id' => 5, 'external_person_id' => 1, 'linked_by' => 1, 'linked_at' => now()]);

        $migration = require database_path('migrations/2027_01_01_000000_gop_tai_khoan_va_anh_xa.php');
        $migration->up();

        $this->assertSame([1, 2, 5, 6], DB::table('employees')->orderBy('id')->pluck('id')->all());
        $this->assertSame([1 => '11', 2 => null, 5 => '55', 6 => '66'], DB::table('users')->whereNotNull('employee_id')->orderBy('employee_id')->pluck('code', 'employee_id')->all());
        $this->assertSame(['33' => 'TU MAY', '44' => null], DB::table('users')->whereNull('employee_id')->whereNotNull('code')->orderBy('code')->pluck('device_name', 'code')->all());
        $this->assertSame(['p1', 'NV5'], array_values((array) DB::table('users')->where('employee_id', 5)->first(['external_id', 'external_staff_code'])));
        $this->assertEquals([null, 1], array_values((array) DB::table('users')->where('external_id', 'p2')->first(['employee_id', 'ignored'])));
        $this->assertEquals(['bam', 'admin', 1], array_values((array) DB::table('users')->where('username', 'a')->first(['password', 'role', 'is_active'])));
        $this->assertSame(0, DB::table('users')->whereNull('username')->where(fn ($w) => $w->where('is_active', true)->orWhereNotNull('password'))->count());
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('employee_links') || DB::getSchemaBuilder()->hasTable('external_people') || DB::getSchemaBuilder()->hasColumn('employees', 'code'));

        $this->expectException(RuntimeException::class);
        $migration->down();
    }
}
