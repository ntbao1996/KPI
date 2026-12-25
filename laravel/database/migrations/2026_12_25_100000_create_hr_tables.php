<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['departments', 'work_groups'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->unsignedTinyInteger('punches_per_day')->nullable(); // 2 hoặc 4, trống = theo cấp trên
                $table->timestamps();
            });
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->string('code', 50)->nullable()->change(); // có người chưa được cấp mã trên máy
            $table->unsignedInteger('hr_id')->nullable()->unique(); // nhan_vien.id trong file nhân sự
            $table->string('nickname', 50)->nullable();
            $table->string('position', 100)->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('work_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('evaluator_id')->nullable()->constrained('employees')->restrictOnDelete(); // người chấm ABC
            $table->unsignedTinyInteger('punches_per_day')->nullable();
            $table->date('hired_on')->nullable();
            $table->date('left_on')->nullable(); // ngày làm việc cuối cùng
            $table->string('note')->nullable();
        });

        // Chuyển phòng ban gõ tay trước đây thành danh mục.
        foreach (DB::table('employees')->whereNotNull('department')->where('department', '<>', '')->distinct()->pluck('department') as $name) {
            DB::table('departments')->insertOrIgnore(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('employees')->where('department', $name)
                ->update(['department_id' => DB::table('departments')->where('name', $name)->value('id')]);
        }
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('department'));

        // Mỗi lần ban hành giờ mới là một đợt; đợt cũ hết hiệu lực khi đợt sau bắt đầu.
        Schema::create('schedule_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->date('starts_on')->unique();
            $table->timestamps();
        });

        // Không có dòng = nghỉ buổi đó.
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('weekday'); // 1 = thứ Hai ... 7 = Chủ nhật
            $table->string('session', 2); // am, pm
            $table->string('kind', 10)->default('normal'); // no_surgery: thứ Sáu không mổ
            $table->unsignedSmallInteger('starts_min'); // phút tính từ 00:00
            $table->unsignedSmallInteger('ends_min');
            $table->unique(['schedule_period_id', 'employee_id', 'weekday', 'session', 'kind'], 'schedules_slot_unique');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Không lùi được bước này mà không mất dữ liệu. Hãy khôi phục từ bản sao lưu.');
    }
};
