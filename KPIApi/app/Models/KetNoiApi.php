<?php

namespace App\Models;

use App\KetNoiApi\LoiKetNoiApi;
use Illuminate\Database\Eloquent\Model;

/** Cấu hình kết nối tới hệ thống khác. Chỉ có một dòng. */
class KetNoiApi extends Model
{
    protected $table = 'api_connections';

    protected $fillable = ['login_url', 'login_format', 'username_field', 'password_field', 'username', 'password', 'token_path', 'token_header', 'token_prefix',
        'list_url', 'list_method', 'list_path', 'department_url', 'department_method', 'department_path', 'timeout', 'enabled'];

    protected $hidden = ['password'];

    protected $attributes = ['login_url' => '', 'login_format' => 'json', 'username_field' => 'username', 'password_field' => 'password', 'username' => '', 'token_path' => 'token',
        'token_header' => 'Authorization', 'token_prefix' => 'Bearer', 'list_url' => '', 'list_method' => 'GET', 'list_path' => null, 'department_url' => null, 'department_method' => 'GET', 'department_path' => null, 'timeout' => 30, 'enabled' => true];

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'timeout' => 'integer', 'enabled' => 'boolean', 'last_run_at' => 'datetime:Y-m-d H:i:s'];
    }

    public static function current(): self
    {
        return self::orderBy('id')->first() ?? new self;
    }

    /** Đã khai địa chỉ này và đang bật. */
    public static function usable(string $url): bool
    {
        return self::where('enabled', true)->whereNotNull($url)->exists();
    }

    public static function enabled(): self
    {
        $connection = self::current();
        $connection->exists && $connection->enabled || throw new LoiKetNoiApi('Kết nối API chưa được cấu hình hoặc đang tắt.');

        return $connection;
    }

    /** Các máy chủ nhận mật khẩu và token; thêm máy chủ mới thì phải nhập lại mật khẩu. */
    public function origins(): array
    {
        return array_map(function (string $url) {
            $p = parse_url($url) ?: [];

            return strtolower(($p['scheme'] ?? '').'://'.($p['host'] ?? '').':'.($p['port'] ?? ''));
        }, array_filter([$this->login_url, $this->list_url, $this->department_url]));
    }
}
