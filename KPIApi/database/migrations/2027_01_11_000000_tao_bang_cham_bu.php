<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('punch_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('punch_id')->nullable()->constrained()->restrictOnDelete(); // lượt chấm được chỉnh giờ; trống là thêm lượt thiếu
            $table->dateTime('original_at')->nullable(); // giờ máy ghi, chỉ có khi chỉnh giờ
            $table->dateTime('punched_at')->index(); // giờ dùng để tính công
            $table->string('reason');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            // Hủy thì giữ dòng lại để biết ai đã sửa gì.
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('punch_corrections');
    }
};
