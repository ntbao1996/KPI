<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Để trống là theo mẫu của vai trò.
        Schema::table('users', fn (Blueprint $table) => $table->json('permissions')->nullable());
    }

    /** Mất các quyền đã tick riêng; tài khoản trở lại theo vai trò. */
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('permissions'));
    }
};
