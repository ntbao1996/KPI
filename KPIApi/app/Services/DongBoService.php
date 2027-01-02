<?php

namespace App\Services;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\User;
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
            $newCodes = 0;
            foreach (array_chunk($names, 500, true) as $chunk) {
                $newCodes += User::insertOrIgnore(array_map(
                    fn ($code, $name) => User::NO_LOGIN + ['code' => (string) $code, 'name' => $name, 'device_name' => $name === '' ? null : $name, 'created_at' => $now, 'updated_at' => $now],
                    array_keys($chunk), $chunk,
                ));
                // Tên trên máy luôn theo máy; tên nhân viên nằm ở bảng employees nên không bị đổi.
                foreach (User::whereIn('code', array_map(strval(...), array_keys($chunk)))->get(['id', 'code', 'device_name']) as $account) {
                    $name = $chunk[$account->code] ?? '';
                    $name === '' || $account->update(['device_name' => $name]);
                }
            }

            $added = 0;
            $logs = $data->logs;
            usort($logs, fn ($a, $b) => $a['time'] <=> $b['time']);
            foreach (array_chunk($logs, 500) as $chunk) {
                // Máy luôn trả về toàn bộ lượt chấm, nên bỏ những lượt đã lưu rồi mới ghi.
                $known = LuotCham::where('device_id', $device->id)->whereBetween('punched_at', [$chunk[0]['time'], end($chunk)['time']])
                    ->toBase()->get(['code', 'punched_at'])->mapWithKeys(fn ($p) => ["{$p->code} {$p->punched_at}" => true]);
                $chunk = array_values(array_filter($chunk, fn ($l) => ! $known->has("{$l['code']} {$l['time']}")));
                if (! $chunk) {
                    continue;
                }
                $added += LuotCham::insertOrIgnore(array_map(fn ($l) => [
                    'device_id' => $device->id,
                    'code' => $l['code'],
                    'punched_at' => $l['time'],
                    'verify_mode' => $l['verify'],
                    'in_out_mode' => $l['in_out'],
                    'work_code' => $l['work_code'],
                ], $chunk));
            }

            return new KetQuaDongBo(count($data->logs), $added, $newCodes, $data->invalid);
        });
    }

    /** Xóa máy. Máy đã có lượt chấm thì chỉ ẩn và ngừng tải, để bảng công không đổi. Trả về true nếu xóa hẳn. */
    public function delete(MayChamCong $device): bool
    {
        return $this->exclusive($device, function () use ($device) {
            if (! LuotCham::where('device_id', $device->id)->exists()) {
                return (bool) $device->forceDelete();
            }
            $device->forceFill(['enabled' => false, 'last_error' => null])->save();
            $device->delete();

            return false;
        });
    }

    /** Mỗi máy chỉ một lượt kết nối tại một thời điểm. */
    public function exclusive(MayChamCong $device, Closure $work): mixed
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
