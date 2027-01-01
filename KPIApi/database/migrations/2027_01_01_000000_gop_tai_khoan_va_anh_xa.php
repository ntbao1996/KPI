<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** users: đăng nhập và ánh xạ (mã chấm công, hệ thống khác). employees: chỉ còn thông tin nhân viên. */
return new class extends Migration
{
    private const REFERENCES = ['schedules', 'duties', 'exemptions', 'requests', 'month_results', 'users', 'employee_links'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change(); // trống: chưa được cấp đăng nhập
            $table->string('code', 50)->nullable()->unique(); // mã trên máy chấm công, dùng chung cho mọi máy
            $table->string('device_name', 150)->nullable();
            $table->string('external_id', 64)->nullable()->unique(); // manguoidung
            $table->string('external_staff_code', 50)->nullable()->index(); // manv
            $table->string('external_username', 100)->nullable();
            $table->string('external_name')->nullable();
            $table->string('external_position')->nullable();
            $table->string('external_department', 100)->nullable(); // makhoa
            $table->boolean('external_locked')->default(false); // khoa = 1
            $table->dateTime('external_seen_at')->nullable(); // lần nạp gần nhất có người này
            $table->boolean('ignored')->default(false); // không chấm công
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->string('staff_code', 50)->nullable()->unique(); // manv
            $table->string('gender', 6)->nullable(); // male, female
            $table->date('birthday')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('job_title', 150)->nullable(); // chức danh nghề nghiệp
        });

        DB::transaction(function () {
            $this->moveCodes();
            $this->moveExternal();
        });

        Schema::dropIfExists('employee_links');
        Schema::dropIfExists('external_people');
        Schema::table('employees', fn (Blueprint $table) => $table->dropUnique(['code']));
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('code'));
    }

    private function moveCodes(): void
    {
        $used = DB::table('employees')->whereNotNull('evaluator_id')->pluck('evaluator_id');
        foreach (self::REFERENCES as $table) {
            $used = $used->concat(DB::table($table)->whereNotNull('employee_id')->distinct()->pluck('employee_id'));
        }
        $used = $used->flip();
        $accounts = DB::table('users')->whereNotNull('employee_id')->pluck('id', 'employee_id');
        foreach (DB::table('employees')->orderBy('id')->get() as $e) {
            if ($e->hr_id === null && $e->department_id === null && $e->work_group_id === null && ! $used->has($e->id)) {
                // Dòng tự sinh khi tải máy, chưa biết là ai.
                DB::table('employees')->where('id', $e->id)->delete();
                $e->code === null || $this->insert(['code' => $e->code, 'device_name' => $e->name === '' ? null : $e->name, 'name' => $e->name]);
            } elseif ($accounts->has($e->id)) {
                DB::table('users')->where('id', $accounts[$e->id])->update(['code' => $e->code]);
            } else {
                $this->insert(['code' => $e->code, 'employee_id' => $e->id, 'name' => $e->name]);
            }
        }
    }

    private function moveExternal(): void
    {
        $links = DB::table('employee_links')->pluck('employee_id', 'external_person_id');
        foreach (DB::table('external_people')->orderBy('id')->get() as $p) {
            $values = ['external_id' => $p->external_id, 'external_staff_code' => $p->staff_code, 'external_username' => $p->username, 'external_name' => $p->name,
                'external_position' => $p->position, 'external_department' => $p->department_code, 'external_locked' => $p->is_locked, 'external_seen_at' => $p->seen_at, 'ignored' => $p->ignored];
            if ($links->has($p->id)) {
                DB::table('users')->where('employee_id', $links[$p->id])->update($values);
            } else {
                $this->insert($values + ['name' => $p->name]);
            }
        }
    }

    private function insert(array $values): void
    {
        DB::table('users')->insert($values + ['role' => 'employee', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        throw new RuntimeException('Không lùi được bước này mà không mất dữ liệu. Hãy khôi phục từ bản sao lưu.');
    }
};
