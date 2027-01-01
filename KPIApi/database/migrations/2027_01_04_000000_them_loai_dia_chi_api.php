<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_endpoints', fn (Blueprint $table) => $table->string('network', 8)->default('internal')); // internal, online
    }

    /** Chỉ mất loại địa chỉ. */
    public function down(): void
    {
        Schema::table('api_endpoints', fn (Blueprint $table) => $table->dropColumn('network'));
    }
};
