<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('username', 50)->nullable()->unique(); // trống thì không đăng nhập được
            $table->string('role', 10)->default('employee'); // employee, hr, admin
            $table->foreignId('employee_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(true);
        });
    }

    /** Bỏ tên đăng nhập và quyền của mọi tài khoản; sao lưu bảng users trước khi lùi. */
    public function down(): void
    {
        // Cột email trở lại bắt buộc nên phải có giá trị.
        DB::table('users')->whereNull('email')->update(['email' => DB::raw('username')]);
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['employee_id']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['employee_id']);
            $table->dropUnique(['username']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'role', 'employee_id', 'is_active', 'must_change_password']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
