<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cấu hình kết nối tới hệ thống khác. Chỉ có một dòng. */
class KetNoiApi extends Model
{
    protected $table = 'api_connections';

    protected $fillable = ['login_url', 'login_format', 'username_field', 'password_field', 'username', 'password', 'token_path', 'token_header', 'token_prefix',
        'list_url', 'list_method', 'list_path', 'timeout', 'enabled'];

    protected $hidden = ['password'];

    protected $attributes = ['login_url' => '', 'login_format' => 'json', 'username_field' => 'username', 'password_field' => 'password', 'username' => '', 'token_path' => 'token',
        'token_header' => 'Authorization', 'token_prefix' => 'Bearer', 'list_url' => '', 'list_method' => 'GET', 'list_path' => null, 'timeout' => 30, 'enabled' => true];

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'timeout' => 'integer', 'enabled' => 'boolean', 'last_run_at' => 'datetime:Y-m-d H:i:s'];
    }

    public static function current(): self
    {
        return self::orderBy('id')->first() ?? new self;
    }

    /** Nơi nhận mật khẩu và token; đổi nơi nhận thì phải nhập lại mật khẩu. */
    public function origins(): array
    {
        return array_map(function (string $url) {
            $p = parse_url($url) ?: [];

            return strtolower(($p['scheme'] ?? '').'://'.($p['host'] ?? '').':'.($p['port'] ?? ''));
        }, [$this->login_url, $this->list_url]);
    }
}
