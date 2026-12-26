<?php

namespace App\Console\Commands;

use App\Models\MayChamCong;
use App\Services\DongBoService;
use App\ThietBi\LoiThietBi;
use Illuminate\Console\Command;

class LenhDongBoMay extends Command
{
    protected $signature = 'attendance:sync {device? : ID máy, bỏ trống để tải mọi máy đang bật}';

    protected $description = 'Tải dữ liệu từ máy chấm công';

    public function handle(DongBoService $sync): int
    {
        $id = $this->argument('device');
        $devices = $id === null ? MayChamCong::where('enabled', true)->get() : MayChamCong::whereKey($id)->get();
        if ($id !== null && $devices->isEmpty()) {
            $this->error("Không có máy số {$id}.");

            return self::FAILURE;
        }

        $ok = true;
        foreach ($devices as $device) {
            try {
                $this->info("{$device->name}: {$sync->sync($device)}");
            } catch (LoiThietBi $e) {
                $this->error("{$device->name}: {$e->getMessage()}");
                $ok = false;
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
