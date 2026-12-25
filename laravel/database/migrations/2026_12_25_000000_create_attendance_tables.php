<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('driver', 30);
            $table->string('host');
            $table->unsignedSmallInteger('port')->default(4370);
            $table->unsignedTinyInteger('machine_number')->default(1);
            $table->text('comm_password')->nullable(); // được mã hóa bằng APP_KEY
            $table->boolean('enabled')->default(true);
            $table->string('serial_number', 100)->nullable();
            $table->dateTime('last_sync_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            // Mã chấm công trên máy. Cùng mã ở nhiều máy được coi là cùng một người.
            $table->string('code', 50)->unique();
            $table->string('name', 150)->default('');
            $table->string('department', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->restrictOnDelete();
            $table->string('code', 50);
            $table->dateTime('punched_at')->index(); // giờ địa phương trên máy chấm công
            $table->integer('verify_mode')->default(0);
            $table->integer('in_out_mode')->default(0);
            $table->integer('work_code')->default(0);
            // Tải lại bao nhiêu lần cũng không sinh dòng trùng.
            $table->unique(['device_id', 'code', 'punched_at']);
            $table->index('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('punches');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('devices');
    }
};
