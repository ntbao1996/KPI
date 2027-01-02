<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('head_id')->nullable()->constrained('employees')->nullOnDelete(); // trưởng khoa phòng
        });
        // Mỗi lần đi trễ hoặc về sớm có nhiều nhất một dòng. Chưa có dòng là nhân viên chưa xem.
        Schema::create('fault_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('date')->index();
            $table->string('session', 2); // am, pm
            $table->string('kind', 5); // late, early
            $table->unsignedSmallInteger('minutes'); // số phút lúc ghi, để xem lại
            $table->string('reason')->nullable(); // lý do nhân viên phản hồi
            $table->timestamp('sent_at')->nullable();
            $table->string('decision', 6)->nullable(); // waived: không ghi nhận; kept: vẫn ghi nhận
            $table->string('note')->nullable(); // lý do của người xử lý
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('seen_at')->nullable(); // trống là còn báo cho nhân viên
            $table->json('history')->nullable(); // mọi lần gửi, rút, xử lý, hủy
            $table->timestamps();
            $table->unique(['employee_id', 'date', 'session', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fault_feedbacks');
        Schema::table('departments', fn (Blueprint $table) => $table->dropConstrainedForeignId('head_id'));
    }
};
