<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TOKEN = ['username_field', 'password_field', 'username', 'password', 'token_path', 'token_header', 'token_prefix'];

    public function up(): void
    {
        // Mỗi API là một dòng. type: token = lấy token, data = lấy thông tin bằng token đó.
        Schema::create('api_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('type', 5);
            $table->string('url', 500);
            $table->unsignedTinyInteger('timeout')->default(30); // giây
            $table->boolean('enabled')->default(true);
            // Loại token
            $table->string('login_format', 4)->nullable(); // json, form
            $table->string('username_field', 50)->nullable();
            $table->string('password_field', 50)->nullable();
            $table->string('username', 150)->nullable();
            $table->text('password')->nullable(); // được mã hóa bằng APP_KEY
            $table->string('token_path', 100)->nullable(); // vị trí token trong kết quả, ví dụ data.token
            $table->string('token_header', 50)->nullable();
            $table->string('token_prefix', 20)->nullable();
            // Loại data
            $table->foreignId('token_endpoint_id')->nullable()->constrained('api_endpoints')->restrictOnDelete();
            $table->string('provides', 15)->nullable(); // departments, staff
            $table->string('method', 4)->nullable();
            $table->string('list_path', 100)->nullable(); // trống: tự tìm

            $table->dateTime('last_run_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });
        foreach (DB::table('api_connections')->orderBy('id')->get() as $i => $old) {
            $suffix = $i ? ' '.($i + 1) : '';
            $common = ['timeout' => $old->timeout, 'enabled' => $old->enabled, 'created_at' => $old->created_at, 'updated_at' => $old->updated_at];
            $token = DB::table('api_endpoints')->insertGetId($common + ['name' => "Lấy token{$suffix}", 'type' => 'token', 'url' => $old->login_url, 'login_format' => $old->login_format] + array_intersect_key((array) $old, array_flip(self::TOKEN)));
            $data = $common + ['type' => 'data', 'token_endpoint_id' => $token];
            DB::table('api_endpoints')->insert($data + ['name' => "Nhân viên{$suffix}", 'url' => $old->list_url, 'provides' => 'staff', 'method' => $old->list_method, 'list_path' => $old->list_path]);
            if ($old->department_url !== null) {
                DB::table('api_endpoints')->insert($data + ['name' => "Khoa phòng{$suffix}", 'url' => $old->department_url, 'provides' => 'departments', 'method' => $old->department_method, 'list_path' => $old->department_path]);
            }
        }
        Schema::drop('api_connections');

        // Máy đã có lượt chấm thì chỉ ẩn khi xóa, để giữ lượt chấm.
        Schema::table('devices', fn (Blueprint $table) => $table->softDeletes());
    }

    /** Máy đã xóa mà còn lượt chấm sẽ hiện lại, đang tắt tự tải. API lấy token chưa có API nhân viên đi kèm thì mất. */
    public function down(): void
    {
        Schema::table('devices', fn (Blueprint $table) => $table->dropSoftDeletes());

        Schema::create('api_connections', function (Blueprint $table) {
            $table->id();
            $table->string('login_url', 500);
            $table->string('login_format', 4)->default('json');
            $table->string('username_field', 50);
            $table->string('password_field', 50);
            $table->string('username', 150);
            $table->text('password');
            $table->string('token_path', 100);
            $table->string('token_header', 50);
            $table->string('token_prefix', 20)->nullable();
            $table->string('list_url', 500);
            $table->string('list_method', 4)->default('GET');
            $table->string('list_path', 100)->nullable();
            $table->unsignedTinyInteger('timeout')->default(30);
            $table->boolean('enabled')->default(true);
            $table->dateTime('last_run_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->string('department_url', 500)->nullable();
            $table->string('department_method', 4)->default('GET');
            $table->string('department_path', 100)->nullable();
        });
        $data = DB::table('api_endpoints')->where('type', 'data')->orderBy('id')->get();
        foreach (DB::table('api_endpoints')->where('type', 'token')->orderBy('id')->get() as $token) {
            $find = fn (string $provides) => $data->first(fn ($d) => $d->token_endpoint_id === $token->id && $d->provides === $provides);
            if ($staff = $find('staff')) {
                $departments = $find('departments');
                DB::table('api_connections')->insert(array_intersect_key((array) $token, array_flip([...self::TOKEN, 'login_format', 'timeout', 'enabled', 'created_at', 'updated_at'])) + [
                    'login_url' => $token->url, 'list_url' => $staff->url, 'list_method' => $staff->method, 'list_path' => $staff->list_path,
                    'department_url' => $departments?->url, 'department_method' => $departments->method ?? 'GET', 'department_path' => $departments?->list_path,
                ]);
            }
        }
        DB::table('api_endpoints')->update(['token_endpoint_id' => null]); // SQLite không cho xóa bảng còn dòng tham chiếu lẫn nhau
        Schema::drop('api_endpoints');
    }
};
