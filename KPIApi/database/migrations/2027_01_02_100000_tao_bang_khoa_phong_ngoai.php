<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Danh mục khoa phòng của hệ thống khác. Nhiều khoa bên kia ghép được với một khoa trên web.
        Schema::create('external_departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // makhoaphong
            $table->string('short_code', 100)->nullable(); // makhoa
            $table->string('name'); // tenkhoaphong
            $table->boolean('is_visible')->default(true); // anhien_khoaphong
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('seen_at'); // lần nạp gần nhất có khoa này
        });
        // list_url, list_method, list_path là của danh mục nhân viên.
        Schema::table('api_connections', function (Blueprint $table) {
            $table->string('department_url', 500)->nullable();
            $table->string('department_method', 4)->default('GET');
            $table->string('department_path', 100)->nullable();
        });
    }

    /** Chỉ mất danh mục bên kia, các cặp đã ghép và địa chỉ khoa phòng; khoa/phòng trên web giữ nguyên. */
    public function down(): void
    {
        Schema::table('api_connections', fn (Blueprint $table) => $table->dropColumn(['department_url', 'department_method', 'department_path']));
        Schema::dropIfExists('external_departments');
    }
};
