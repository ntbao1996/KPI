<?php

namespace App\Devices;

/**
 * Đọc file attlog.dat chép từ máy bằng USB. Mỗi dòng cách nhau bằng tab:
 * mã, giờ, số máy, trạng thái vào/ra, kiểu xác thực, mã công việc.
 * Các cột sau cột giờ có thể khác nhau theo đời máy.
 */
final class AttLogFile
{
    public static function parse(string $path): DeviceData
    {
        $logs = [];
        $invalid = 0;
        foreach (new \SplFileObject($path) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $c = array_map(trim(...), explode("\t", $line));
            $time = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $c[1] ?? '');
            // So lại chuỗi để loại ngày không có thật như 2024-02-31.
            if ($c[0] === '' || ! preg_match('/^[\x21-\x7E]{1,50}$/', $c[0]) || ! $time || $time->format('Y-m-d H:i:s') !== $c[1]) {
                $invalid++;

                continue;
            }
            $logs[] = [
                'code' => $c[0],
                'time' => $c[1],
                'verify' => (int) ($c[4] ?? 0),
                'in_out' => (int) ($c[3] ?? 0),
                'work_code' => (int) ($c[5] ?? 0),
            ];
        }

        return new DeviceData(logs: $logs, invalid: $invalid);
    }
}
