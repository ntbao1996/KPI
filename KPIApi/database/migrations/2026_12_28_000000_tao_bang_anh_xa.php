<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Danh sách người dùng của hệ thống khác. Chỉ giữ các trường cần để nhận ra người.
        Schema::create('external_people', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 64)->unique(); // manguoidung
            $table->string('staff_code', 50)->nullable()->index(); // manv
            $table->string('username', 100)->nullable();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('department_code', 100)->nullable(); // makhoa
            $table->boolean('is_locked')->default(false); // khoa = 1
            $table->dateTime('source_updated_at')->nullable();
            $table->boolean('ignored')->default(false); // không chấm công
            $table->dateTime('seen_at'); // lần tải gần nhất có người này
        });

        // Mỗi nhân viên ghép với đúng một người, và ngược lại.
        Schema::create('employee_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('external_person_id')->unique()->constrained('external_people')->restrictOnDelete();
            $table->foreignId('linked_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('linked_at');
        });
    }

    /** Chỉ mất danh sách đã tải và các cặp đã ghép; bảng employees giữ nguyên. */
    public function down(): void
    {
        Schema::dropIfExists('employee_links');
        Schema::dropIfExists('external_people');
    }
};
