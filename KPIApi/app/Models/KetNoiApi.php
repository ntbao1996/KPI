<?php

namespace App\Models;

use App\KetNoiApi\LoiKetNoiApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một API của hệ thống khác: loại token để lấy token, loại data để lấy thông tin bằng token đó. */
class KetNoiApi extends Model
{
    protected $table = 'api_endpoints';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'timeout' => 'integer', 'enabled' => 'boolean', 'last_run_at' => 'datetime:Y-m-d H:i:s'];
    }

    /** API lấy token mà API này dùng. */
    public function tokenApi(): BelongsTo
    {
        return $this->belongsTo(self::class, 'token_endpoint_id');
    }

    /** API đang dùng được để tải một loại dữ liệu: departments hoặc staff. */
    public function scopeUsable(Builder $query, string $provides): void
    {
        $query->where(['type' => 'data', 'provides' => $provides, 'enabled' => true])->whereHas('tokenApi', fn ($t) => $t->where('enabled', true));
    }

    /** Tên các API để chọn khi tải; không kèm địa chỉ, tài khoản. */
    public static function choices(string $provides): array
    {
        return self::usable($provides)->orderBy('name')->get(['id', 'name'])->toArray();
    }

    /** API dùng để tải; có nhiều API thì phải chỉ rõ. */
    public static function forFetch(string $provides, int $id): self
    {
        $found = self::usable($provides)->when($id, fn ($q) => $q->whereKey($id))->limit(2)->get();

        return match ($found->count()) {
            0 => throw new LoiKetNoiApi('Chưa có API nào đang bật cho dữ liệu này. Nhờ quản trị khai ở trang Kết nối API.'),
            1 => $found[0],
            default => throw new LoiKetNoiApi('Có nhiều API, hãy chọn một.'),
        };
    }

    /** Máy chủ nhận mật khẩu hoặc token. */
    public static function origin(?string $url): string
    {
        $p = parse_url((string) $url) ?: [];

        return strtolower(($p['scheme'] ?? '').'://'.($p['host'] ?? '').':'.($p['port'] ?? ''));
    }
}
