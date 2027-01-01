<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ngày làm khác lịch cố định. Ngày đã sửa luôn có đủ hai dòng am, pm; giờ trống là không làm buổi đó.
        Schema::create('actual_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('session', 2); // am, pm
            $table->unsignedSmallInteger('starts_min')->nullable(); // phút tính từ 00:00
            $table->unsignedSmallInteger('ends_min')->nullable();
            $table->unique(['employee_id', 'date', 'session']);
            $table->index('date');
        });
    }

    /** Mất các ngày đã sửa; mọi ngày trở về lịch cố định. */
    public function down(): void
    {
        Schema::dropIfExists('actual_schedules');
    }
};
