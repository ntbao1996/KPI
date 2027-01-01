<?php

namespace App\ThietBi;

use App\Models\MayChamCong;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/** Gọi SDK 32-bit của hãng qua ChamCong.DeviceBridge.exe, mỗi lần một tiến trình riêng. */
final readonly class KetNoiSdk implements KetNoiMay, TaoMaTrenMay
{
    private const MARKER = '@@RESULT ';

    public function __construct(private string $sdk, private string $label) {}

    public function label(): string
    {
        return $this->label;
    }

    public function test(MayChamCong $device): ?string
    {
        return $this->run($device, 'test', config('cham_cong.test_timeout'))['Serial'] ?? null;
    }

    public function read(MayChamCong $device): DuLieuMay
    {
        $r = $this->run($device, 'read', config('cham_cong.read_timeout'));

        return new DuLieuMay(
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

    public function canCreate(): bool
    {
        return $this->sdk === 'fpclock';
    }

    public function codes(MayChamCong $device, array $known): array
    {
        $r = $this->run($device, 'codes', config('cham_cong.read_timeout'), array_map(fn ($code) => ['Code' => $code], $known));

        return array_map(fn ($u) => ['code' => $u['Code'], 'name' => $u['Name'] ?? '', 'fingers' => $u['Fingers'], 'admin' => $u['Admin'], 'status' => $u['Status']], $r['Users']);
    }

    public function addPeople(MayChamCong $device, array $people): array
    {
        $r = $this->run($device, 'add', config('cham_cong.read_timeout'), array_map(fn ($p) => ['Code' => $p['code'], 'Name' => $p['name']], $people));

        return array_map(fn ($u) => ['code' => $u['Code'], 'name' => $u['Name'] ?? '', 'status' => $u['Status']], $r['Users']);
    }

    private function run(MayChamCong $device, string $action, int $timeout, array $people = []): array
    {
        $exe = config('cham_cong.bridge_path');
        if (! is_file($exe)) {
            throw new LoiThietBi('Không tìm thấy ChamCong.DeviceBridge.exe.');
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
                'Add' => $people,
            ], JSON_THROW_ON_ERROR))->run([$exe]);
        } catch (ProcessTimedOutException) {
            throw new LoiThietBi("Máy không phản hồi sau {$timeout} giây.");
        }

        $output = $process->output();
        $at = strrpos($output, self::MARKER);
        $result = $at === false ? null : json_decode(substr($output, $at + strlen(self::MARKER)), true);
        if (! is_array($result)) {
            throw new LoiThietBi("Cầu nối SDK dừng bất thường (mã {$process->exitCode()}).");
        }
        if (! $result['Ok']) {
            throw new LoiThietBi($result['Error'] ?? 'Lỗi không rõ từ SDK.');
        }

        return $result;
    }
}
