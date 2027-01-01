<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kết nối tới hệ thống khác để tải danh sách tài khoản. Hiện chỉ dùng một dòng.
        Schema::create('api_connections', function (Blueprint $table) {
            $table->id();
            $table->string('login_url', 500);
            $table->string('login_format', 4)->default('json'); // json, form
            $table->string('username_field', 50);
            $table->string('password_field', 50);
            $table->string('username', 150);
            $table->text('password'); // được mã hóa bằng APP_KEY
            $table->string('token_path', 100); // vị trí token trong kết quả đăng nhập, ví dụ data.token
            $table->string('token_header', 50);
            $table->string('token_prefix', 20)->nullable();
            $table->string('list_url', 500);
            $table->string('list_method', 4)->default('GET');
            $table->string('list_path', 100)->nullable(); // trống: tự tìm
            $table->unsignedTinyInteger('timeout')->default(30); // giây, cho mỗi lần gọi
            $table->boolean('enabled')->default(true);
            $table->dateTime('last_run_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });
    }

    /** Chỉ mất cấu hình kết nối; nhân viên và tài khoản giữ nguyên. */
    public function down(): void
    {
        Schema::dropIfExists('api_connections');
    }
};
