<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertEmpty();
        Schema::drop('actual_schedules');
        Schema::create('actual_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('date')->index();
            $table->string('mark', 12); // full, am, off, holiday, am_holiday, custom
            $table->json('custom')->nullable(); // giờ riêng khi mark = custom
            $table->json('fixed')->nullable(); // lịch cố định lúc chốt tuần; null = tuần chưa chốt
            $table->unique(['employee_id', 'date']);
        });
        Schema::create('actual_weeks', function (Blueprint $table) {
            $table->id();
            $table->date('starts_on')->unique(); // thứ Hai
            $table->foreignId('finalized_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('finalized_at');
        });
        Schema::create('actual_schedule_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('date')->index();
            $table->string('before', 60);
            $table->string('after', 60);
            $table->string('reason');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('created_at');
        });
        Schema::table('duties', fn (Blueprint $table) => $table->string('role', 12)->default('nurse')); // leader, specialist, nurse, guard
    }

    /** Mất loại trực. Còn lịch tuần thì không cho lùi, để không mất dữ liệu. */
    public function down(): void
    {
        $this->assertEmpty();
        Schema::table('duties', fn (Blueprint $table) => $table->dropColumn('role'));
        Schema::drop('actual_schedule_changes');
        Schema::drop('actual_weeks');
        Schema::drop('actual_schedules');
        (require __DIR__.'/2027_01_07_000000_tao_bang_lich_thuc_te.php')->up();
    }

    private function assertEmpty(): void
    {
        if (DB::table('actual_schedules')->exists()) {
            throw new RuntimeException('Bảng actual_schedules đã có dữ liệu. Sao lưu và xóa dữ liệu trước khi đổi cấu trúc.');
        }
    }
};
