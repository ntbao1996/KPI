<?php

namespace App\Devices;

use App\Models\Device;

/** Máy giả để phát triển khi không có máy thật. Không có ở môi trường production. */
final class DemoDriver implements DeviceDriver
{
    public function label(): string
    {
        return 'Máy giả (demo)';
    }

    public function test(Device $device): ?string
    {
        return 'DEMO';
    }

    public function read(Device $device): DeviceData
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

        return new DeviceData('DEMO', $users, $logs);
    }
}
