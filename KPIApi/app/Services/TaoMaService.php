<?php

namespace App\Services;

use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Models\User;
use App\ThietBi\DanhSachKetNoi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Tạo mã chấm công mới: gửi mã và tên lên máy, máy nhận rồi mới gắn mã cho nhân viên. Vân tay lấy tại máy. */
final readonly class TaoMaService
{
    /** Mã từ số này trở lên để dành cho thử máy, không tính khi đề xuất mã tiếp theo. */
    private const TEST_CODES = 9000;

    public function __construct(private DanhSachKetNoi $drivers, private DongBoService $sync) {}

    /** @return Collection<int, MayChamCong> máy đang bật và tạo mã được */
    public function devices(): Collection
    {
        return MayChamCong::where('enabled', true)->whereIn('driver', $this->drivers->codeMakers())->orderBy('name')->get(['id', 'name']);
    }

    /** @return Collection<int, NhanVien> người đang làm mà chưa có mã */
    public function people(): Collection
    {
        return NhanVien::with('department:id,name')->working()->whereDoesntHave('account', fn ($a) => $a->whereNotNull('code'))->orderBy('name')->get();
    }

    /** Tiếp theo số lớn nhất. Không dùng lại số trống ở giữa vì có thể còn lượt chấm của người cũ. */
    public function nextCode(): int
    {
        return User::whereNotNull('code')->pluck('code')->filter(fn ($c) => ctype_digit((string) $c) && (int) $c < self::TEST_CODES)->map(fn ($c) => (int) $c)->max() + 1;
    }

    /** Danh sách đọc trực tiếp từ máy, kèm nhân viên đang gắn với mã. Không ghi gì. */
    public function onDevice(MayChamCong $device): array
    {
        $accounts = User::with('employee:id,name,left_on')->whereNotNull('code')->get()->keyBy('code');
        $rows = $this->sync->exclusive($device, fn () => $this->drivers->codeMaker($device->driver)->codes($device, $accounts->keys()->map(strval(...))->all()));
        usort($rows, fn ($a, $b) => (int) $a['code'] <=> (int) $b['code']);

        return array_map(function ($row) use ($accounts) {
            $employee = $accounts->get($row['code'])?->employee;

            return $row + ['employee' => $employee?->name, 'left' => (bool) $employee?->hasLeft()];
        }, $rows);
    }

    /**
     * @param  array<int, string>  $codes  id nhân viên => mã mới
     * @return list<array{name: string, code: string, status: string, device_name: string}>
     */
    public function create(User $user, MayChamCong $device, array $codes): array
    {
        return $this->sync->exclusive($device, function () use ($user, $device, $codes) {
            $driver = $this->drivers->codeMaker($device->driver);
            $people = $this->check($codes);
            $rows = $driver->addPeople($device, $people->map(fn ($e) => ['code' => $codes[$e->id], 'name' => self::deviceName($e)])->values()->all());
            $sent = collect($rows)->keyBy('code');
            $results = [];
            foreach ($people as $e) {
                $row = $sent[$codes[$e->id]] ?? ['status' => 'failed', 'name' => ''];
                if ($row['status'] === 'added') {
                    $e->assignCode($codes[$e->id]);
                    $e->account->update(['device_name' => $row['name']]);
                }
                $results[] = ['name' => $e->name, 'code' => $codes[$e->id], 'status' => $row['status'], 'device_name' => $row['name']];
            }
            Log::channel('thao_tac')->info('Tạo mã trên máy chấm công', ['user' => $user->username, 'device' => $device->id,
                'codes' => collect($results)->pluck('status', 'code')->all()]);

            return $results;
        });
    }

    /** Tên trên máy: chữ hoa không dấu, như các tên đang có. */
    public static function deviceName(NhanVien $employee): string
    {
        return NhanVien::plainName($employee->name) ?: "NV {$employee->id}";
    }

    /** @return Collection<int, NhanVien> */
    private function check(array $codes): Collection
    {
        $people = $this->people()->whereIn('id', array_keys($codes));
        $used = User::whereIn('code', array_values($codes))->pluck('code')->merge(LuotCham::whereIn('code', array_values($codes))->distinct()->pluck('code'))->unique();
        $error = match (true) {
            $people->count() !== count($codes) => 'Có người đã có mã, đã nghỉ việc hoặc không còn trong danh sách. Tải lại trang rồi thử lại.',
            $used->isNotEmpty() => 'Mã '.$used->implode(', ').' đã có người dùng hoặc từng có lượt chấm. Chọn mã khác, hoặc ghép ở tab Ghép mã.',
            default => null,
        };

        return $error === null ? $people->values() : throw ValidationException::withMessages(['people' => $error]);
    }
}
