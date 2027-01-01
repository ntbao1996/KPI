<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('name', 50)->primary();
            $table->text('value');
            $table->dateTime('updated_at');
        });
        // Chỉ có ở tài khoản tạo từ đề xuất mà người dùng chưa đổi mật khẩu chung.
        Schema::table('users', fn (Blueprint $table) => $table->dateTime('password_expires_at')->nullable());
    }

    /** Mất mật khẩu chung và hạn dùng; tài khoản đã tạo vẫn còn và không còn hạn. */
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('password_expires_at'));
        Schema::dropIfExists('settings');
    }
};
