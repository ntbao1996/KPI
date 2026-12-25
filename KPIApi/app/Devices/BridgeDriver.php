<?php

namespace App\Devices;

use App\Models\Device;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/** Gọi SDK 32-bit của hãng qua ChamCong.DeviceBridge.exe, mỗi lần một tiến trình riêng. */
final readonly class BridgeDriver implements DeviceDriver
{
    private const MARKER = '@@RESULT ';

    public function __construct(private string $sdk, private string $label) {}

    public function label(): string
    {
        return $this->label;
    }

    public function test(Device $device): ?string
    {
        return $this->run($device, 'test', config('attendance.test_timeout'))['Serial'] ?? null;
    }

    public function read(Device $device): DeviceData
    {
        $r = $this->run($device, 'read', config('attendance.read_timeout'));

        return new DeviceData(
            $r['Serial'] ?? null,
            array_map(fn ($u) => ['code' => $u['Code'], 'name' => $u['Name'] ?? ''], $r['Users']),
            array_map(fn ($l) => [
                'code' => $l['Code'],
                'time' => str_replace('T', ' ', $l['Time']),
                'verify' => $l['Verify'],
                'in_out' => $l['InOut'],
                'work_code' => $l['WorkCode'],
            ], $r['Logs']),
            $r['InvalidLogs'],
        );
    }

    private function run(Device $device, string $action, int $timeout): array
    {
        $exe = config('attendance.bridge_path');
        if (! is_file($exe)) {
            throw new DeviceException('Không tìm thấy ChamCong.DeviceBridge.exe.');
        }

        // Trên Windows, max_execution_time tính cả thời gian chờ máy.
        set_time_limit($timeout + 60);

        // Web server có thể lược bớt biến môi trường, nhưng .NET không nạp được nếu thiếu SystemRoot.
        $env = ['SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows'];

        try {
            // Gửi qua stdin để mật khẩu máy không lộ trên dòng lệnh.
            $process = Process::timeout($timeout)->env($env)->input(json_encode([
                'Sdk' => $this->sdk,
                'Action' => $action,
                'Host' => $device->host,
                'Port' => $device->port,
                'MachineNumber' => $device->machine_number,
                'Password' => (int) $device->comm_password,
            ], JSON_THROW_ON_ERROR))->run([$exe]);
        } catch (ProcessTimedOutException) {
            throw new DeviceException("Máy không phản hồi sau {$timeout} giây.");
        }

        $output = $process->output();
        $at = strrpos($output, self::MARKER);
        $result = $at === false ? null : json_decode(substr($output, $at + strlen(self::MARKER)), true);
        if (! is_array($result)) {
            throw new DeviceException("Cầu nối SDK dừng bất thường (mã {$process->exitCode()}).");
        }
        if (! $result['Ok']) {
            throw new DeviceException($result['Error'] ?? 'Lỗi không rõ từ SDK.');
        }

        return $result;
    }
}
