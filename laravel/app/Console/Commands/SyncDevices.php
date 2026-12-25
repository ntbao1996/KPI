<?php

namespace App\Console\Commands;

use App\Devices\DeviceException;
use App\Models\Device;
use App\Services\SyncService;
use Illuminate\Console\Command;

class SyncDevices extends Command
{
    protected $signature = 'attendance:sync {device? : ID máy, bỏ trống để tải mọi máy đang bật}';

    protected $description = 'Tải dữ liệu từ máy chấm công';

    public function handle(SyncService $sync): int
    {
        $id = $this->argument('device');
        $devices = $id === null ? Device::where('enabled', true)->get() : Device::whereKey($id)->get();
        if ($id !== null && $devices->isEmpty()) {
            $this->error("Không có máy số {$id}.");

            return self::FAILURE;
        }

        $ok = true;
        foreach ($devices as $device) {
            try {
                $this->info("{$device->name}: {$sync->sync($device)}");
            } catch (DeviceException $e) {
                $this->error("{$device->name}: {$e->getMessage()}");
                $ok = false;
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
