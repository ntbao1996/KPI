<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mỗi lần chốt là một dòng. Mở lại thì giữ dòng cũ, chốt lần sau thêm dòng mới.
        Schema::create('month_closings', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7); // Y-m
            $table->unsignedSmallInteger('version');
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at');
            $table->string('note')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reopened_at')->nullable();
            $table->string('reopen_reason')->nullable();
            $table->unique(['month', 'version']);
        });

        // Tên, mã, đơn vị ghi lại tại lúc chốt. Dùng longText vì cột json của MySQL đổi thứ tự khóa.
        Schema::create('month_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('month_closing_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('code', 50)->nullable();
            $table->string('name');
            $table->string('department')->nullable();
            $table->string('group_name')->nullable();
            $table->longText('result')->nullable(); // trống = chưa có mã chấm công
            $table->longText('days')->nullable();
            $table->unique(['month_closing_id', 'employee_id']);
        });

        Schema::table('requests', function (Blueprint $table) {
            $table->date('ends_on')->nullable()->after('date'); // nghỉ nhiều ngày; khi đó session để trống
        });
    }

    /** Mất mọi bản đã chốt, và đơn nhiều ngày chỉ còn ngày đầu; sao lưu trước khi lùi. */
    public function down(): void
    {
        Schema::table('requests', fn (Blueprint $table) => $table->dropColumn('ends_on'));
        Schema::dropIfExists('month_results');
        Schema::dropIfExists('month_closings');
    }
};
