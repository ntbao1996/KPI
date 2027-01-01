<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nhóm trực điều dưỡng; group_no là thứ tự trong vòng. Mỗi người chỉ thuộc một nhóm.
        Schema::create('duty_group_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('group_no')->index();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
        });
    }

    /** Mất các nhóm đã lưu; ca trực đã tạo không đổi. */
    public function down(): void
    {
        Schema::dropIfExists('duty_group_members');
    }
};
