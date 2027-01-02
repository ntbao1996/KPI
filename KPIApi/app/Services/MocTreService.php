<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Các mức đi trễ và về sớm cài trên web: tên, từ phút, đến phút, màu, cách tính điểm. Hai loại cài riêng. */
final readonly class MocTreService
{
    /** Màu nhãn có sẵn, tương ứng class mau-... trong giao_dien.css. Ngoài ra nhận màu tự chọn dạng #rrggbb. */
    public const COLORS = ['vang' => 'Vàng', 'cam' => 'Cam', 'do' => 'Đỏ', 'hong' => 'Hồng', 'tim' => 'Tím', 'xanh_duong' => 'Xanh dương', 'xanh_la' => 'Xanh lá', 'xam' => 'Xám'];

    /** Một lần trễ ở mức này được đếm vào đâu khi tính điểm trừ của tháng. */
    public const COUNTS = ['light' => 'Lỗi nhẹ', 'heavy' => 'Lỗi nặng', 'none' => 'Không tính'];

    /** Loại và tên mặc định của hai mức; mỗi loại lưu ở settings tên {loại}_rules. */
    public const KINDS = ['late' => 'Trễ', 'early' => 'Về sớm'];

    public function __construct(private KhoaThangService $lock) {}

    /** @return list<array{from: string, levels: list<array>, by: string, at: string}> các lần đã lưu, cũ trước mới sau */
    public function history(string $kind): array
    {
        return json_decode(DB::table('settings')->where('name', "{$kind}_rules")->value('value') ?? '[]', true);
    }

    /**
     * Các mức của một ngày: lần lưu sau cùng có ngày áp dụng không muộn hơn ngày đó, chưa có thì theo config.
     *
     * @param  list<array>  $history
     * @return list<array{name: string, from: int, to: int|null, color: string, count: string}> liền nhau, mức cuối có to là null
     */
    public static function on(string $kind, string $date, array $history): array
    {
        foreach (array_reverse($history) as $rule) {
            if ($rule['from'] <= $date) {
                return $rule['levels'];
            }
        }
        ['ignored_minutes' => $ignored, 'light_minutes' => $light] = config('cham_cong.rules');

        return [
            ['name' => self::KINDS[$kind].' nhẹ', 'from' => $ignored + 1, 'to' => $light, 'color' => 'vang', 'count' => 'light'],
            ['name' => self::KINDS[$kind].' nặng', 'from' => $light + 1, 'to' => null, 'color' => 'do', 'count' => 'heavy'],
        ];
    }

    /** @param  list<array>  $levels  đã kiểm tra ở MocTreController */
    public function save(User $by, string $kind, string $from, array $levels): void
    {
        $this->lock->assertOpen($from);
        DB::transaction(function () use ($by, $kind, $from, $levels) {
            DB::table('settings')->where('name', "{$kind}_rules")->lockForUpdate()->first();
            $history = [...$this->history($kind), ['from' => $from, 'levels' => $levels, 'by' => $by->name, 'at' => now()->format('Y-m-d H:i')]];
            DB::table('settings')->updateOrInsert(['name' => "{$kind}_rules"], ['value' => json_encode($history, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        });
        Log::channel('thao_tac')->info($kind === 'late' ? 'Đổi mức đi trễ' : 'Đổi mức về sớm', ['user' => $by->username, 'from' => $from, 'levels' => $levels]);
    }
}
