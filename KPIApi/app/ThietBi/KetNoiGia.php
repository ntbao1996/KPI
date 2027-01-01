<?php

namespace App\ThietBi;

use App\Models\MayChamCong;
use Illuminate\Support\Facades\Cache;

/** Máy giả để phát triển khi không có máy thật. Không có ở môi trường production. */
final class KetNoiGia implements KetNoiMay, TaoMaTrenMay
{
    public function label(): string
    {
        return 'Máy giả (demo)';
    }

    public function test(MayChamCong $device): ?string
    {
        return 'DEMO';
    }

    public function read(MayChamCong $device): DuLieuMay
    {
        $users = $logs = [];
        foreach (range(1, 5) as $i) {
            $users[] = ['code' => (string) $i, 'name' => "Nhân viên {$i}"];
            foreach (range(1, 7) as $ago) {
                $day = today()->subDays($ago);
                $n = $i * 3 + $day->day;
                $base = ['code' => (string) $i, 'verify' => 1, 'work_code' => 0];
                $logs[] = [...$base, 'time' => $day->copy()->setTime(7, 45)->addMinutes($n % 25)->toDateTimeString(), 'in_out' => 0];
                $logs[] = [...$base, 'time' => $day->copy()->setTime(17, $n % 40)->toDateTimeString(), 'in_out' => 1];
            }
        }

        return new DuLieuMay('DEMO', $users, $logs);
    }

    public function canCreate(): bool
    {
        return true;
    }

    /** Năm người có sẵn; người thêm từ web nhớ trong cache, luôn ở trạng thái chờ vân tay. */
    public function codes(MayChamCong $device, array $known): array
    {
        $added = Cache::get("demo_codes:{$device->id}", []);
        $rows = array_map(fn ($i) => ['code' => (string) $i, 'name' => "NHAN VIEN {$i}", 'fingers' => 2, 'admin' => false, 'status' => 'ready'], range(1, 5));
        foreach (array_diff($known, array_column($rows, 'code')) as $code) {
            $rows[] = ['code' => (string) $code, 'name' => $added[$code] ?? '', 'fingers' => 0, 'admin' => false, 'status' => isset($added[$code]) ? 'waiting' : 'missing'];
        }

        return $rows;
    }

    public function addPeople(MayChamCong $device, array $people): array
    {
        $added = Cache::get("demo_codes:{$device->id}", []);
        $rows = [];
        foreach ($people as ['code' => $code, 'name' => $name]) {
            $taken = (int) $code <= 5 ? "NHAN VIEN {$code}" : ($added[$code] ?? $name);
            $rows[] = ['code' => $code, 'name' => $taken, 'status' => $taken === $name ? 'added' : 'exists'];
            $added[$code] = $taken;
        }
        Cache::put("demo_codes:{$device->id}", $added);

        return $rows;
    }
}
