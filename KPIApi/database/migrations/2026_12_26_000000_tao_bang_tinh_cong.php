<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_days', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->boolean('is_holiday')->default(false);
            $table->boolean('has_surgery')->nullable(); // trống = chưa đánh dấu
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // Ca trực 17:00 đến 07:00 hôm sau, ghi theo ngày vào trực.
        Schema::create('duties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('date')->index();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
        });

        // Miễn tính đi trễ lâu dài theo người.
        Schema::create('exemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('session', 3); // am, pm, all
            $table->date('starts_on');
            $table->date('ends_on')->nullable(); // trống = chưa có hạn
            $table->string('reason');
            $table->timestamps();
        });
    }

    /** Xóa cả dữ liệu trong ba bảng; sao lưu trước khi lùi. */
    public function down(): void
    {
        Schema::dropIfExists('exemptions');
        Schema::dropIfExists('duties');
        Schema::dropIfExists('calendar_days');
    }
};
