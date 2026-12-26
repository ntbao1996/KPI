<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mọi loại đơn. Mỗi loại chỉ dùng một phần các cột cho phép trống.
        Schema::create('requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('kind', 10); // leave, comp, overtime, holiday, punch, exempt
            $table->date('date');
            $table->string('session', 2)->nullable(); // am, pm
            $table->string('leave_type', 3)->nullable(); // off, P, CD, KL
            $table->unsignedSmallInteger('starts_min')->nullable(); // đơn bổ sung giờ: giờ thật của lượt thiếu
            $table->unsignedSmallInteger('ends_min')->nullable();
            $table->string('source_type', 10)->nullable(); // nghỉ bù cho: duty, sunday, holiday
            $table->date('source_date')->nullable();
            $table->string('fault', 5)->nullable(); // miễn một buổi: late, early
            $table->string('reason');
            $table->boolean('is_late')->default(false); // gửi sau khi buổi nghỉ đã bắt đầu
            $table->string('status', 10)->index(); // level1, level2, approved, rejected, withdrawn, cancelled
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'date']);
            $table->index('date');
        });

        // Chỉ thêm, không sửa.
        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('level')->nullable(); // 1, 2; trống khi rút hoặc hủy
            $table->string('decision', 10); // approve, reject, withdraw, cancel
            $table->string('note')->nullable();
            $table->timestamp('created_at');
        });
    }

    /** Xóa mọi đơn và lịch sử duyệt; sao lưu trước khi lùi. */
    public function down(): void
    {
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('requests');
    }
};
