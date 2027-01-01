<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Mỗi loại trực có vòng riêng; một người được ở nhiều nhóm. Nhóm đã lưu là của điều dưỡng. */
    public function up(): void
    {
        $this->rebuild(DB::table('duty_group_members')->orderBy('id')->get()->map(fn ($r) => ['role' => 'nurse', 'group_no' => $r->group_no, 'employee_id' => $r->employee_id])->all(), true);
    }

    /** Chỉ giữ nhóm điều dưỡng, mỗi người một nhóm. */
    public function down(): void
    {
        $this->rebuild(DB::table('duty_group_members')->where('role', 'nurse')->orderBy('id')->get()->unique('employee_id')->map(fn ($r) => ['group_no' => $r->group_no, 'employee_id' => $r->employee_id])->values()->all(), false);
    }

    private function rebuild(array $rows, bool $roles): void
    {
        Schema::drop('duty_group_members');
        Schema::create('duty_group_members', function (Blueprint $table) use ($roles) {
            $table->id();
            $table->unsignedTinyInteger('group_no');
            if ($roles) {
                $table->string('role', 12);
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->unique(['role', 'group_no', 'employee_id']);
            } else {
                $table->index('group_no');
                $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            }
        });
        DB::table('duty_group_members')->insert($rows);
    }
};
