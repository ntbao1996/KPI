<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Các mức đi trễ cài trên web: tên, từ phút, đến phút, màu, cách tính điểm. Chỉ cho đi trễ; về sớm theo config('cham_cong.rules'). */
final readonly class MocTreService
{
    /** Màu nhãn có sẵn, tương ứng class mau-... trong giao_dien.css. Ngoài ra nhận màu tự chọn dạng #rrggbb. */
    public const COLORS = ['vang' => 'Vàng', 'cam' => 'Cam', 'do' => 'Đỏ', 'hong' => 'Hồng', 'tim' => 'Tím', 'xanh_duong' => 'Xanh dương', 'xanh_la' => 'Xanh lá', 'xam' => 'Xám'];

    /** Một lần trễ ở mức này được đếm vào đâu khi tính điểm trừ của tháng. */
    public const COUNTS = ['light' => 'Lỗi nhẹ', 'heavy' => 'Lỗi nặng', 'none' => 'Không tính'];

    private const SETTING = 'late_rules';

    public function __construct(private KhoaThangService $lock) {}

    /** @return list<array{from: string, levels: list<array>, by: string, at: string}> các lần đã lưu, cũ trước mới sau */
    public function history(): array
    {
        return json_decode(DB::table('settings')->where('name', self::SETTING)->value('value') ?? '[]', true);
    }

    /**
     * Các mức của một ngày: lần lưu sau cùng có ngày áp dụng không muộn hơn ngày đó, chưa có thì theo config.
     *
     * @param  list<array>  $history
     * @return list<array{name: string, from: int, to: int|null, color: string, count: string}> liền nhau, mức cuối có to là null
     */
    public static function on(string $date, array $history): array
    {
        foreach (array_reverse($history) as $rule) {
            if ($rule['from'] <= $date) {
                return $rule['levels'];
            }
        }
        ['ignored_minutes' => $ignored, 'light_minutes' => $light] = config('cham_cong.rules');

        return [
            ['name' => 'Trễ nhẹ', 'from' => $ignored + 1, 'to' => $light, 'color' => 'vang', 'count' => 'light'],
            ['name' => 'Trễ nặng', 'from' => $light + 1, 'to' => null, 'color' => 'do', 'count' => 'heavy'],
        ];
    }

    /** @param  list<array>  $levels  đã kiểm tra ở MocTreController */
    public function save(User $by, string $from, array $levels): void
    {
        $this->lock->assertOpen($from);
        DB::transaction(function () use ($by, $from, $levels) {
            DB::table('settings')->where('name', self::SETTING)->lockForUpdate()->first();
            $history = [...$this->history(), ['from' => $from, 'levels' => $levels, 'by' => $by->name, 'at' => now()->format('Y-m-d H:i')]];
            DB::table('settings')->updateOrInsert(['name' => self::SETTING], ['value' => json_encode($history, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        });
        Log::channel('thao_tac')->info('Đổi mức đi trễ', ['user' => $by->username, 'from' => $from, 'levels' => $levels]);
    }
}
