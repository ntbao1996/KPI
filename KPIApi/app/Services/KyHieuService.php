<?php

namespace App\Services;

use App\Models\DonTu;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Once;
use Illuminate\Validation\ValidationException;

/**
 * Quy tắc ghi: ký hiệu dùng chung cho lịch tuần, bảng công, đơn nghỉ và Excel. Mỗi dòng có khóa cố định để lưu dữ liệu,
 * còn ký hiệu, tên, màu đổi được. Nghỉ một buổi thì ghi thêm /2.
 */
final readonly class KyHieuService
{
    /** work: buổi làm trong lịch tuần, được để không màu; leave: loại nghỉ có đơn, đổi được hưởng lương; fixed: nghĩa do web quy định. */
    public const DEFAULTS = [
        'full' => ['group' => 'work', 'code' => 'Cả ngày', 'name' => 'Làm cả ngày', 'note' => 'Theo lịch cố định', 'color' => ''],
        'am' => ['group' => 'work', 'code' => 'S', 'name' => 'Chỉ làm sáng', 'note' => 'Không cộng giờ buổi chiều. Hôm ra trực web tự ghi', 'color' => ''],
        'pm' => ['group' => 'work', 'code' => 'Chiều', 'name' => 'Chỉ làm chiều', 'note' => 'Khi buổi sáng nghỉ hoặc không có lịch', 'color' => ''],
        'rest' => ['group' => 'work', 'code' => 'Nghỉ', 'name' => 'Nghỉ, không làm', 'note' => 'Không cộng giờ, không tính bù lễ', 'color' => ''],
        'P' => ['group' => 'leave', 'code' => 'P', 'name' => 'Nghỉ phép', 'note' => 'Hưởng lương 100%', 'color' => 'xanh_duong', 'paid' => true],
        'KL' => ['group' => 'leave', 'code' => 'KL', 'name' => 'Nghỉ không lương', 'note' => 'Không hưởng lương', 'color' => 'xam', 'paid' => false],
        'holiday' => ['group' => 'fixed', 'code' => 'NL', 'name' => 'Nghỉ lễ', 'note' => 'Hưởng lương 100%. Không cộng giờ vì mức chuẩn đã trừ ngày lễ', 'color' => 'do'],
        'CD' => ['group' => 'leave', 'code' => 'CD', 'name' => 'Nghỉ chế độ', 'note' => 'Thai sản, bản thân ốm, con ốm, cưới, ma chay (có lương theo quy định 3–5 ngày)', 'color' => 'tim', 'paid' => true],
        'duty' => ['group' => 'fixed', 'code' => 'T', 'name' => 'Trực', 'note' => 'Ca trực 17:00–07:00 hôm sau', 'color' => 'cam'],
        'ward' => ['group' => 'fixed', 'code' => 'TK', 'name' => 'Trực khoa, phòng', 'note' => 'Giờ và nghỉ bù tính như ca trực', 'color' => 'vang'],
        'after' => ['group' => 'fixed', 'code' => 'RT', 'name' => 'Ra trực có làm thêm', 'note' => 'Ngày ra trực mà làm cả buổi chiều, tính đủ giờ như ngày thường', 'color' => 'xanh_la'],
    ];

    public function __construct(private KhoaThangService $lock) {}

    /** @return array{items: array<string, array>, paid: list<array>, next: int} */
    private static function stored(): array
    {
        return once(fn () => json_decode(DB::table('settings')->where('name', 'mark_rules')->value('value') ?? 'null', true) ?? ['items' => [], 'paid' => [], 'next' => 1]);
    }

    /** @return list<string> khóa của các dòng buổi làm */
    public static function workKeys(): array
    {
        return array_keys(array_filter(self::DEFAULTS, fn ($i) => $i['group'] === 'work'));
    }

    /** @return array<string, array{group: string, code: string, name: string, note: string|null, color: string, custom: bool}> theo thứ tự hiện trên web */
    public static function items(): array
    {
        $saved = self::stored()['items'];
        $items = [];
        // Buổi làm luôn đứng đầu, kể cả khi bảng đã lưu trước lúc có các dòng này.
        foreach (array_replace(array_flip(self::workKeys()), $saved + self::DEFAULTS) as $key => $item) {
            $default = self::DEFAULTS[$key] ?? ['group' => 'leave'];
            $items[$key] = Arr::only($item, ['code', 'name', 'note', 'color']) + ['group' => $default['group'], 'custom' => ! isset(self::DEFAULTS[$key])];
        }

        return $items;
    }

    /** P, hoặc P/2 khi chỉ một buổi. */
    public static function code(string $key, bool $half = false): string
    {
        return self::items()[$key]['code'].($half ? '/2' : '');
    }

    /** @return array<string, string> các loại nghỉ làm đơn được => tên */
    public static function leaves(): array
    {
        return ['off' => 'Nghỉ tuần'] + array_map(fn ($i) => $i['name'], array_filter(self::items(), fn ($i) => $i['group'] === 'leave'));
    }

    /** @return list<string> loại nghỉ được cộng giờ trong ngày này, theo lần đổi sau cùng đã áp dụng */
    public static function paidOn(string $date): array
    {
        $history = self::stored()['paid'];

        return array_values(array_filter(array_diff(array_keys(self::leaves()), ['off']), function ($key) use ($history, $date) {
            $mine = array_values(array_filter($history, fn ($h) => isset($h['paid'][$key])));
            foreach (array_reverse($mine) as $change) {
                if ($change['from'] <= $date) {
                    return $change['paid'][$key];
                }
            }

            return self::DEFAULTS[$key]['paid'] ?? $mine[0]['paid'][$key];
        }));
    }

    /** @return array<string, bool> lựa chọn lưu sau cùng của từng loại nghỉ, kể cả khi chưa tới ngày áp dụng */
    public static function latestPaid(): array
    {
        $latest = array_map(fn ($i) => $i['paid'], array_filter(self::DEFAULTS, fn ($i) => $i['group'] === 'leave'));
        foreach (self::stored()['paid'] as $change) {
            $latest = [...$latest, ...$change['paid']];
        }

        return array_intersect_key($latest, self::leaves());
    }

    /** @return list<array{from: string, paid: array<string, bool>, by: string, at: string}> mới nhất trước */
    public static function history(): array
    {
        return array_reverse(self::stored()['paid']);
    }

    /** @return list<string> loại nghỉ thêm đã có trong đơn nên không xóa được */
    public static function used(): array
    {
        $custom = array_keys(array_filter(self::items(), fn ($i) => $i['custom']));

        return $custom ? DonTu::whereIn('leave_type', $custom)->distinct()->pluck('leave_type')->all() : [];
    }

    /**
     * @param  list<array>  $rows  đã kiểm tra ở KyHieuController; dòng mới thì key trống
     * @param  string|null  $from  ngày áp dụng khi đổi hưởng lương của loại đang có
     */
    public function save(User $by, array $rows, ?string $from): void
    {
        DB::transaction(function () use ($by, $rows, $from) {
            DB::table('settings')->insertOrIgnore(['name' => 'mark_rules', 'value' => json_encode(['items' => [], 'paid' => [], 'next' => 1]), 'updated_at' => now()]);
            DB::table('settings')->where('name', 'mark_rules')->lockForUpdate()->first();
            Once::flush();
            $data = self::stored();
            [$old, $latest] = [self::items(), self::latestPaid()];
            $items = $added = $changed = [];
            foreach ($rows as $row) {
                $key = $row['key'] ?? null;
                if ($key === null) {
                    $key = 'x'.$data['next']++;
                    $added[$key] = (bool) ($row['paid'] ?? false);
                } elseif (! isset($old[$key])) {
                    $this->fail('Bảng ký hiệu vừa được người khác sửa. Đóng rồi mở lại.');
                } elseif ($old[$key]['group'] === 'leave' && $latest[$key] !== (bool) ($row['paid'] ?? false)) {
                    $changed[$key] = ! $latest[$key];
                }
                $items[$key] = Arr::only($row, ['code', 'name']) + ['color' => $row['color'] ?? '', 'note' => $row['note'] ?? null];
            }
            foreach (array_diff_key($old, $items) as $key => $item) {
                $item['custom'] || $this->fail("Không bỏ được {$item['code']}, web đang dùng để tính công.");
                in_array($key, self::used(), true) && $this->fail("Không bỏ được {$item['code']}, đã có đơn dùng loại nghỉ này.");
            }
            $entry = ['by' => $by->name, 'at' => now()->format('Y-m-d H:i')];
            if ($changed) {
                $from ?? $this->fail('Đổi hưởng lương thì phải chọn ngày áp dụng.');
                $this->lock->assertOpen($from);
                $data['paid'][] = ['from' => $from, 'paid' => $changed] + $entry;
            }
            if ($added) {
                $data['paid'][] = ['from' => today()->format('Y-m-d'), 'paid' => $added] + $entry;
            }
            DB::table('settings')->where('name', 'mark_rules')->update(['value' => json_encode(['items' => $items] + $data, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            Log::channel('thao_tac')->info('Đổi quy tắc ghi', ['user' => $by->username, 'items' => $items, 'paid' => $changed + $added, 'from' => $from]);
        });
        Once::flush();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }
}
