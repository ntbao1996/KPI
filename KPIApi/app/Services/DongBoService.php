<?php

namespace App\Services;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\ThietBi\DanhSachKetNoi;
use App\ThietBi\DuLieuMay;
use App\ThietBi\LoiThietBi;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final readonly class DongBoService
{
    public function __construct(private DanhSachKetNoi $drivers) {}

    public function test(MayChamCong $device): ?string
    {
        return $this->exclusive($device, fn () => $this->drivers->get($device->driver)->test($device));
    }

    public function sync(MayChamCong $device): KetQuaDongBo
    {
        return $this->exclusive($device, function () use ($device) {
            try {
                $data = $this->drivers->get($device->driver)->read($device);
            } catch (LoiThietBi $e) {
                Log::warning("Đồng bộ {$device->name} lỗi: {$e->getMessage()}");
                $device->forceFill(['last_error' => Str::limit($e->getMessage(), 490)])->save();
                throw $e;
            }
            $result = $this->store($device, $data);
            $device->forceFill([
                'serial_number' => $data->serial ?: $device->serial_number,
                'last_sync_at' => now(),
                'last_error' => null,
            ])->save();

            return $result;
        });
    }

    /** Lưu dữ liệu đã đọc. Chỉ mục unique bảo đảm không trùng kể cả khi nhiều máy tải cùng lúc. */
    public function store(MayChamCong $device, DuLieuMay $data): KetQuaDongBo
    {
        return DB::transaction(function () use ($device, $data) {
            $names = [];
            foreach ($data->logs as $l) {
                $names[$l['code']] = '';
            }
            foreach ($data->users as $u) {
                if ($u['code'] !== '') {
                    $names[$u['code']] = Str::substr($u['name'], 0, 150);
                }
            }

            $now = now();
            $newEmployees = 0;
            foreach (array_chunk($names, 500, true) as $chunk) {
                $newEmployees += NhanVien::insertOrIgnore(array_map(
                    fn ($code, $name) => ['code' => (string) $code, 'name' => $name, 'created_at' => $now, 'updated_at' => $now],
                    array_keys($chunk), $chunk,
                ));
                // Chỉ điền tên khi còn trống, không ghi đè tên đã sửa trên web.
                $codes = array_map(strval(...), array_keys(array_filter($chunk, fn ($n) => $n !== '')));
                foreach (NhanVien::whereIn('code', $codes)->where('name', '')->get() as $e) {
                    $e->update(['name' => $chunk[$e->code] ?? '']);
                }
            }

            $added = 0;
            foreach (array_chunk($data->logs, 500) as $chunk) {
                $added += LuotCham::insertOrIgnore(array_map(fn ($l) => [
                    'device_id' => $device->id,
                    'code' => $l['code'],
                    'punched_at' => $l['time'],
                    'verify_mode' => $l['verify'],
                    'in_out_mode' => $l['in_out'],
                    'work_code' => $l['work_code'],
                ], $chunk));
            }

            return new KetQuaDongBo(count($data->logs), $added, $newEmployees, $data->invalid);
        });
    }

    /** Mỗi máy chỉ một lượt kết nối tại một thời điểm. */
    private function exclusive(MayChamCong $device, Closure $work): mixed
    {
        $lock = Cache::lock("device:{$device->id}", config('cham_cong.read_timeout') + 120);
        if (! $lock->get()) {
            throw new LoiThietBi('Máy này đang được kết nối, thử lại sau.');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
