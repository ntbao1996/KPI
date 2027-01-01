<?php

namespace App\NhanSu;

use App\Models\KhoaPhong;
use App\Models\KhoaPhongNgoai;
use App\Models\NhanVien;
use App\Services\AnhXaService;
use App\Services\CapTaiKhoanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Đưa file nhân sự vào danh sách nhân viên. Đã có mã nhân viên thì nhận theo mã; lần đầu thì gợi ý theo tên và người dùng chọn.
 * Chỉ điền chỗ trống. Chỗ hai bên khác nhau chỉ đổi khi được chọn; khoa/phòng luôn giữ theo web.
 */
final class NhapFileNhanVien
{
    /** Thông tin được lấy theo file khi người dùng chọn. */
    public const CHANGEABLE = ['name', 'gender', 'birthday', 'phone', 'email', 'job_title'];

    /** @var array{array<string, int>, array<string, int>}|null mã đã ghép và tên trên web => id khoa/phòng */
    private ?array $departments = null;

    public function __construct(private readonly AnhXaService $links, private readonly CapTaiKhoanService $accounts) {}

    public function preview(DocNhanVien $source): array
    {
        $employees = NhanVien::with('department')->orderBy('name')->get();
        $known = $employees->whereNotNull('staff_code')->keyBy('staff_code');
        $free = $employees->whereNull('staff_code');
        $ours = $free->toBase()->groupBy(fn ($e) => NhanVien::plainName($e->name));
        $theirs = array_count_values(array_map(fn ($p) => NhanVien::plainName($p['name']), array_diff_key($source->people, $known->all())));
        $rows = $matched = [];
        foreach ($source->people as $code => $p) {
            $name = NhanVien::plainName($p['name']);
            $employee = $known[$code] ?? null;
            $status = 'known';
            if (! $employee) {
                $same = $ours[$name] ?? collect();
                $employee = $theirs[$name] === 1 && $same->count() === 1 ? $same->first() : null;
                $status = match (true) {
                    $employee !== null => 'name', $same->isNotEmpty() => 'many', default => 'unknown'
                };
            }
            $employee && $matched[$employee->id] = true;
            $rows[] = ['staff_code' => (string) $code, 'name' => $p['name'], 'job_title' => $p['job_title'], 'department' => $p['department'], 'status' => $status, 'employee_id' => $employee?->id]
                + ['fills' => $employee ? count($this->blanks($employee, $p)) : 0, 'differences' => (object) ($employee ? $this->differences($employee, $p) : [])];
        }

        return [
            'rows' => $rows, 'skipped' => $source->skipped, 'invalid' => $source->invalid,
            'free' => $free->values()->map->only(['id', 'name']),
            'missing' => $employees->reject(fn ($e) => isset($matched[$e->id]))->pluck('name')->values(),
        ];
    }

    /**
     * @param  array<string, string>  $choices  mã nhân viên => id nhân viên trên web, hoặc "new"
     * @param  array<string, list<string>>  $overwrite  mã nhân viên => thông tin lấy theo file
     */
    public function save(DocNhanVien $source, array $choices, array $overwrite): string
    {
        return DB::transaction(function () use ($source, $choices, $overwrite) {
            $employees = NhanVien::get();
            $known = $employees->whereNotNull('staff_code')->keyBy('staff_code');
            $free = $employees->whereNull('staff_code')->keyBy('id');
            $counts = ['added' => 0, 'matched' => 0, 'updated' => 0, 'same' => 0, 'left' => 0];
            $added = [];
            foreach ($source->people as $code => $p) {
                $choice = (string) ($choices[$code] ?? '');
                if (! $known->has($code) && $choice === '') {
                    $counts['left']++;

                    continue;
                }
                if ($known->has($code)) {
                    $employee = $known[$code];
                } elseif ($choice === 'new') {
                    $employee = new NhanVien(['name' => $p['name'], 'department_id' => $this->departmentId($p)]);
                } else {
                    // Lấy ra khỏi danh sách để không gắn hai mã cho một người.
                    $employee = $free->pull((int) $choice) ?? throw ValidationException::withMessages(['choices' => "{$p['name']}: nhân viên được chọn đã có mã khác, hoặc bị chọn hai lần."]);
                }
                $employee->fill($this->blanks($employee, $p) + array_intersect_key($p, array_flip(array_intersect($overwrite[$code] ?? [], array_keys($this->differences($employee, $p))))));
                $counts[match (true) {
                    ! $employee->exists => 'added', ! $known->has($code) => 'matched', $employee->isDirty() => 'updated', default => 'same'
                }]++;
                $employee->save();
                $employee->wasRecentlyCreated && $added[] = $employee->id;
            }
            $linked = $this->links->linkByStaffCode();

            return "Đã lưu: ghép {$counts['matched']} người, thêm mới {$counts['added']}, cập nhật {$counts['updated']}."
                .($counts['left'] ? " Chưa chọn {$counts['left']} người, chưa lưu." : '').($linked ? " Tự ghép {$linked} người với hệ thống khác theo mã nhân viên." : '').$this->accounts->note($added);
        });
    }

    /** Khoa/phòng trên web ứng với mã khoa phòng bên kia; chưa ghép thì tìm đúng tên. */
    private function departmentId(array $p): ?int
    {
        $this->departments ??= [KhoaPhongNgoai::whereNotNull('department_id')->pluck('department_id', 'code')->all(), KhoaPhong::pluck('id', 'name')->all()];

        return $this->departments[0][$p['department_code'] ?? ''] ?? $this->departments[1][$p['department'] ?? ''] ?? null;
    }

    /** @return array<string, string> thông tin trên web còn trống mà file có */
    private function blanks(NhanVien $employee, array $p): array
    {
        return array_filter(array_intersect_key($p, array_flip(['staff_code', ...self::CHANGEABLE])), fn ($value, $field) => $value !== null && $this->ours($employee, $field) === '', ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, array{ours: string, theirs: string}> */
    private function differences(NhanVien $employee, array $p): array
    {
        $list = [];
        foreach ([...self::CHANGEABLE, 'department'] as $field) {
            $ours = $field === 'department' ? (string) $employee->department?->name : $this->ours($employee, $field);
            // Khoa đã ghép thì so theo khoa trên web, không so cách viết tên.
            if ($field === 'department' && $employee->department_id !== null && $this->departmentId($p) === $employee->department_id) {
                continue;
            }
            if ($p[$field] !== null && $ours !== '' && mb_strtolower($ours) !== mb_strtolower($p[$field])) {
                $list[$field] = ['ours' => $ours, 'theirs' => $p[$field]];
            }
        }

        return $list;
    }

    private function ours(NhanVien $employee, string $field): string
    {
        return trim((string) ($field === 'birthday' ? $employee->birthday?->format('Y-m-d') : $employee->{$field}));
    }
}
