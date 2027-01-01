<?php

namespace App\NhanSu;

use App\Models\DotLich;
use App\Models\KhoaPhong;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\NhomLich;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Nhập nhân viên, lịch và mã chấm công. Chạy lại nhiều lần được: chỉ điền chỗ còn trống,
 * chỗ đã khác với file thì giữ nguyên và báo lại.
 */
final class NhapNhanSu
{
    /** Nhóm chỉ chấm 2 lượt mỗi ngày theo quy tắc đã chốt; còn lại mặc định 4. */
    private const TWO_PUNCH_GROUPS = ['Hộ lý', 'Da liễu', 'Khoa MTH (Kính)'];

    /** @var array<string, int> */
    public array $counts = ['Nhân viên mới' => 0, 'Mã vừa gắn' => 0, 'Buổi trong lịch vừa thêm' => 0];

    /** @var list<string> */
    public array $warnings = [];

    public function __construct(private readonly DocFileSql $sql, private readonly BangDoiChieuMa $codes) {}

    public function run(bool $dryRun = false): void
    {
        DB::beginTransaction();
        try {
            $this->warnings = $this->codes->warnings;
            [$employees, $created] = $this->employees();
            $this->evaluators($employees);
            $this->assignCodes($employees);
            $this->schedules($employees, $created);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** @return array{array<int, NhanVien>, array<int, true>} nhân viên theo id nhân sự, và id nào mới tạo */
    private function employees(): array
    {
        $departments = $groups = $employees = $created = [];
        foreach ($this->sql->rows('khoa_phong') as $r) {
            $departments[$r['id']] = KhoaPhong::firstOrCreate(['name' => $r['ten']])->id;
        }
        foreach ($this->sql->rows('nhom_lich') as $r) {
            $two = in_array($r['ten'], self::TWO_PUNCH_GROUPS, true);
            $groups[$r['id']] = NhomLich::firstOrCreate(['name' => $r['ten']], ['punches_per_day' => $two ? 2 : null])->id;
        }
        foreach ($this->sql->rows('nhan_vien') as $r) {
            $id = (int) $r['id'];
            $e = NhanVien::firstOrNew(['hr_id' => $id]);
            if (! $e->exists) {
                $created[$id] = true;
                $this->counts['Nhân viên mới']++;
            }
            $this->fillBlanks($e, [
                'name' => $r['ho_ten'],
                'nickname' => $r['ten_goi'],
                'position' => $r['chuc_vu'],
                'department_id' => $r['khoa_phong_id'] === null ? null : $departments[$r['khoa_phong_id']],
                'work_group_id' => $r['nhom_lich_id'] === null ? null : $groups[$r['nhom_lich_id']],
                'note' => $r['ghi_chu'],
            ]);
            $employees[$id] = $e;
        }

        return [$employees, $created];
    }

    /** @param array<int, NhanVien> $employees */
    private function evaluators(array $employees): void
    {
        foreach ($this->sql->evaluators() as $id => $evaluator) {
            isset($employees[$id], $employees[$evaluator]) || throw new RuntimeException("Người chấm ABC trỏ tới nhân viên không có: {$id} -> {$evaluator}.");
            $this->fillBlanks($employees[$id], ['evaluator_id' => $employees[$evaluator]->id]);
        }
    }

    private function fillBlanks(NhanVien $e, array $values): void
    {
        $labels = ['name' => 'họ tên', 'nickname' => 'tên gọi', 'position' => 'chức vụ', 'department_id' => 'khoa/phòng',
            'work_group_id' => 'nhóm', 'evaluator_id' => 'người chấm ABC', 'note' => 'ghi chú'];
        foreach ($values as $field => $value) {
            $current = $e->getAttribute($field);
            if ($current === null || $current === '') {
                $e->setAttribute($field, $value);
            } elseif ($value !== null && (string) $current !== (string) $value) {
                $this->warnings[] = "{$e->name}: {$labels[$field]} trên web khác file, giữ bản trên web.";
            }
        }
        $e->save();
    }

    /** @param array<int, NhanVien> $employees */
    private function assignCodes(array $employees): void
    {
        foreach ($this->codes->rows as $id => $row) {
            $e = $employees[$id] ?? throw new RuntimeException("Bảng đối chiếu có Mã NV {$id} không nằm trong file SQL.");
            if ($row['code'] === '' || $e->code === $row['code']) {
                continue;
            }
            if (NhanVien::plainName($row['name']) !== NhanVien::plainName($e->name)) {
                $this->warnings[] = "Mã NV {$id}: bảng đối chiếu ghi {$row['name']} nhưng nhân viên là {$e->name}, chưa gắn mã.";

                continue;
            }
            if ($e->code !== null) {
                $this->warnings[] = "{$e->name}: trên web đang là mã {$e->code}, bảng đối chiếu ghi {$row['code']}, giữ bản trên web.";

                continue;
            }
            try {
                $onDevice = $e->codeHolder($row['code'])?->device_name ?? '';
                // Tên trên máy khác hẳn là dấu hiệu mã MitaPro không phải mã trên máy.
                if (! $row['confirmed'] && $onDevice !== '' && NhanVien::plainName($onDevice) !== NhanVien::plainName($e->name)) {
                    $this->warnings[] = "{$e->name}: mã {$row['code']} trên máy mang tên {$onDevice}, chưa gắn. Nếu đúng, ghi mã vào cột xác nhận.";

                    continue;
                }
                $e->assignCode($row['code']);
                $this->counts['Mã vừa gắn']++;
            } catch (\DomainException $ex) {
                $this->warnings[] = "{$e->name}: {$ex->getMessage()}";
            }
        }
    }

    /**
     * @param  array<int, NhanVien>  $employees
     * @param  array<int, true>  $created
     */
    private function schedules(array $employees, array $created): void
    {
        $periods = $newPeriods = [];
        foreach ($this->sql->rows('dot_lich') as $r) {
            $period = DotLich::whereDate('starts_on', $r['ap_dung_tu'])->first();
            if (! $period) {
                $period = DotLich::create(['name' => $r['ten'], 'starts_on' => $r['ap_dung_tu']]);
                $newPeriods[$period->id] = true;
            }
            $periods[$r['id']] = $period->id;
        }

        $wanted = [];
        foreach ($this->sql->rows('lich_lam_viec') as $r) {
            $s = new LichLamViec([
                'schedule_period_id' => $periods[$r['dot_lich_id']],
                'employee_id' => $employees[(int) $r['nhan_vien_id']]->id,
                'weekday' => $r['thu'] - 1,
                'session' => ['SANG' => 'am', 'CHIEU' => 'pm'][$r['buoi']],
                'kind' => 'normal',
                'starts_min' => LichLamViec::minutes($r['gio_bat_dau']),
                'ends_min' => LichLamViec::minutes($r['gio_ket_thuc']),
            ]);
            $wanted[$s->schedule_period_id][(int) $r['nhan_vien_id']][$s->slot()] = $s;
        }
        foreach ($wanted as $periodId => $people) {
            foreach ($people as $id => $slots) {
                if (isset($created[$id]) || isset($newPeriods[$periodId])) {
                    LichLamViec::insert(array_map(fn ($s) => $s->getAttributes(), array_values($slots)));
                    $this->counts['Buổi trong lịch vừa thêm'] += count($slots);
                } elseif ($this->differs($periodId, $employees[$id]->id, $slots)) {
                    $this->warnings[] = "{$employees[$id]->name}: lịch trên web khác file, giữ bản trên web.";
                }
            }
        }
    }

    /** @param array<string, LichLamViec> $slots */
    private function differs(int $periodId, int $employeeId, array $slots): bool
    {
        $labels = fn ($items) => collect($items)->mapWithKeys(fn ($s) => [$s->slot() => $s->label()])->sortKeys()->all();
        $saved = LichLamViec::where(['schedule_period_id' => $periodId, 'employee_id' => $employeeId, 'kind' => 'normal'])->get();

        return $labels($saved) !== $labels($slots);
    }
}
