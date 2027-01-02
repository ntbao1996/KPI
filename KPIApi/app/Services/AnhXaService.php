<?php

namespace App\Services;

use App\Models\LuotCham;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocNguoiNgoai;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tìm chủ cho mã trên máy chấm công và cho người từ hệ thống khác. Mỗi loại là một dòng users chưa có nhân viên;
 * ghép xong thì nhập vào dòng của nhân viên. Chỉ tự ghép khi trùng mã nhân viên, còn lại đều do người dùng xác nhận.
 */
final class AnhXaService
{
    public function __construct(private readonly CapTaiKhoanService $accounts) {}

    /** Lưu danh sách vừa nạp. Không đụng tới thông tin nhân viên. */
    public function import(DocNguoiNgoai $source): string
    {
        $count = fn () => User::whereNotNull('external_id')->count();
        $before = $count();
        $now = now()->startOfSecond();
        $linked = DB::transaction(function () use ($source, $now) {
            foreach (array_chunk(array_values($source->people), 200) as $part) {
                User::upsert(array_map(fn ($p) => User::NO_LOGIN + [
                    'name' => $p['name'], 'external_id' => $p['external_id'], 'external_staff_code' => $p['staff_code'], 'external_username' => $p['username'], 'external_name' => $p['name'],
                    'external_position' => $p['position'], 'external_department' => $p['department_code'], 'external_locked' => $p['is_locked'], 'external_seen_at' => $now,
                ], $part), ['external_id'], array_values(array_diff(User::EXTERNAL, ['external_id', 'ignored'])));
            }

            return $this->linkByStaffCode();
        });
        $new = $count() - $before;

        return 'Đã nạp '.count($source->people)." người, {$new} người mới.".($linked ? " Tự ghép {$linked} người trùng mã nhân viên." : '')
            .($source->skipped ? " Bỏ qua {$source->skipped} dòng thiếu mã hoặc tên." : '');
    }

    /** Ghép người trùng mã nhân viên (manv). Mã xuất hiện ở hai người thì bỏ qua. */
    public function linkByStaffCode(): int
    {
        $people = User::unlinkedExternal()->where('ignored', false)->whereNotNull('external_staff_code')->get()->groupBy('external_staff_code')->filter(fn ($same) => $same->count() === 1);
        $employees = NhanVien::whereNotNull('staff_code')->whereRelation('account', 'external_id', null)->get()->keyBy('staff_code')->intersectByKeys($people);
        foreach ($employees as $code => $employee) {
            $employee->account->absorb($people[$code]->first(), User::EXTERNAL);
        }

        return $employees->count();
    }

    /** @return Collection<string, object{total: int, last_at: string}> số lượt chấm theo mã */
    public function punchStats(Collection $codes): Collection
    {
        return LuotCham::whereIn('code', $codes)->groupBy('code')->selectRaw('code, count(*) as total, max(punched_at) as last_at')->toBase()->get()->keyBy('code');
    }

    /**
     * Dòng chưa biết của ai có cùng họ tên không dấu với một nhân viên còn thiếu đúng phần đó, khi mỗi bên chỉ có một người mang tên ấy.
     *
     * @return array<int, int> id dòng => id nhân viên
     */
    public function suggestions(): array
    {
        $employees = $this->onlyOnes(NhanVien::get(['id', 'name']), fn ($e) => $e->name);
        // Tính cả dòng đã ghép để không gợi ý nhầm người trùng tên.
        $devices = User::whereNotNull('code')->whereNotNull('device_name')->get(['id', 'employee_id', 'device_name']);
        $external = User::whereNotNull('external_id')->where('external_locked', false)->where('ignored', false)->get(['id', 'employee_id', 'external_name']);

        return $this->pairs($employees, $this->onlyOnes($devices, fn ($a) => $a->device_name), 'code')
            + $this->pairs($employees, $this->onlyOnes($external, fn ($a) => $a->externalName()), 'external_id');
    }

    /** @return Collection<string, NhanVien|User> theo tên không dấu, bỏ tên có từ hai người trở lên */
    private function onlyOnes(Collection $list, callable $name): Collection
    {
        return $list->toBase()->groupBy(fn ($x) => NhanVien::plainName((string) $name($x)))->filter(fn ($same, $key) => $key !== '' && $same->count() === 1)->map->first();
    }

    private function pairs(Collection $employees, Collection $rows, string $field): array
    {
        $pairs = [];
        foreach ($rows->intersectByKeys($employees) as $name => $row) {
            if ($row->employee_id === null && $employees[$name]->account?->{$field} === null) {
                $pairs[$row->id] = $employees[$name]->id;
            }
        }

        return $pairs;
    }

    /** @param  list<array{employee_id: int, person_id: int}>  $pairs */
    public function link(array $pairs): int
    {
        return DB::transaction(function () use ($pairs) {
            foreach ($pairs as $pair) {
                $employee = NhanVien::find($pair['employee_id']);
                $row = $this->loose()->find($pair['person_id']);
                if (! $employee || ! $row) {
                    $this->fail('Người này không còn trong danh sách. Tải lại trang rồi thử lại.');
                }
                $fields = $this->fieldsOf($row);
                if ($employee->account->{$fields[0]} !== null) {
                    $this->fail($fields === User::DEVICE ? "{$employee->name} đã có mã {$employee->code}." : "{$employee->name} đã được ghép với người khác.");
                }
                $employee->account->absorb($row, $fields);
            }

            return count($pairs);
        });
    }

    /**
     * Thêm nhân viên mới từ các dòng chưa biết của ai và ghép luôn.
     *
     * @param  list<int>  $ids
     * @return array{added: int, skipped: list<string>, note: string}
     */
    public function add(array $ids): array
    {
        return DB::transaction(function () use ($ids) {
            [$added, $skipped] = [[], []];
            $employees = NhanVien::get()->toBase()->groupBy(fn ($e) => NhanVien::plainName($e->name));
            foreach ($this->loose()->whereKey($ids)->orderBy('id')->get() as $row) {
                $fields = $this->fieldsOf($row);
                $device = $fields === User::DEVICE;
                $name = $device ? (string) $row->device_name : $row->externalName();
                $key = NhanVien::plainName($name);
                $same = $employees[$key] ?? collect();
                $reason = match (true) {
                    $key === '' => 'máy chưa có tên, hãy gắn cho nhân viên đang có',
                    (bool) $row->external_locked => 'tài khoản đã khóa',
                    $same->contains(fn ($e) => $e->account?->{$fields[0]} === null) => 'đã có nhân viên cùng tên chưa ghép, hãy ghép thay vì thêm',
                    $same->isNotEmpty() && count($ids) > 1 => 'trùng tên một nhân viên khác, nếu đúng là hai người thì thêm riêng',
                    $row->external_staff_code !== null && NhanVien::where('staff_code', $row->external_staff_code)->exists() => "mã nhân viên {$row->external_staff_code} đã có",
                    default => null,
                };
                if ($reason) {
                    $skipped[] = ($device ? "Mã {$row->code}" : $row->external_name).": {$reason}";

                    continue;
                }
                $employee = NhanVien::create(['name' => $name, 'staff_code' => $row->external_staff_code, 'position' => $this->text($row->external_position)]);
                $employee->account->absorb($row, $fields);
                $employees[$key] = $same->push($employee);
                $added[] = $employee->id;
            }

            return ['added' => count($added), 'skipped' => $skipped, 'note' => $this->accounts->note($added)];
        });
    }

    /** Gỡ mã chấm công hoặc người ở hệ thống khác khỏi nhân viên; phần gỡ ra trở lại nhóm chưa biết của ai. */
    public function unlink(User $account, string $part): string
    {
        $fields = $part === 'code' ? User::DEVICE : User::EXTERNAL;
        if ($account->employee === null || $account->{$fields[0]} === null) {
            $this->fail('Người này chưa được ghép. Tải lại trang rồi thử lại.');
        }
        $code = $account->code;
        DB::transaction(fn () => $account->detach($fields));

        return $part === 'code' ? "Đã gỡ mã {$code} khỏi {$account->employee->name}." : "Đã bỏ ghép {$account->employee->name}.";
    }

    /**
     * Xóa người đã nạp từ file mà chưa ghép.
     *
     * @param  list<int>|null  $ids  null: tất cả, trừ người đã đánh dấu không chấm công
     */
    public function deletePeople(?array $ids): int
    {
        return User::unlinkedExternal()->whereNull('username')->whereNull('code')->when($ids === null, fn ($q) => $q->where('ignored', false), fn ($q) => $q->whereKey($ids))->delete();
    }

    /**
     * Xóa nhân viên, hoặc xóa hết hoặc không xóa ai. Mã và người đã ghép trở lại nhóm chưa biết của ai, lượt chấm giữ nguyên.
     *
     * @param  list<int>  $ids
     * @param  bool  $schedules  xóa cả lịch làm việc; nếu không thì người có lịch bị từ chối
     */
    public function deleteEmployees(array $ids, bool $schedules): int
    {
        return DB::transaction(function () use ($ids, $schedules) {
            $employees = NhanVien::whereKey($ids)->lockForUpdate()->get();
            $employees->count() === count($ids) || $this->fail('Có nhân viên không còn trong danh sách. Tải lại trang rồi thử lại.');
            $reasons = $this->reasonsToKeep($employees, $schedules);
            if ($reasons) {
                $shown = implode('; ', array_slice($reasons, 0, 10)).(count($reasons) > 10 ? '; và '.(count($reasons) - 10).' người khác' : '');
                $this->fail("Chưa xóa ai, vì có người không xóa được: {$shown}. Bỏ chọn những người này; nếu đã nghỉ, điền ngày làm cuối cùng ở trang Sửa.");
            }
            DB::table('schedules')->whereIn('employee_id', $ids)->delete();
            DB::table('actual_schedules')->whereIn('employee_id', $ids)->delete();
            NhanVien::whereKey($ids)->update(['evaluator_id' => null]); // người được xóa có thể chấm cho nhau
            foreach ($employees as $employee) {
                if ($account = $employee->account) {
                    $account->detach(User::DEVICE);
                    $account->detach(User::EXTERNAL);
                    $account->delete();
                }
                $employee->delete();
            }

            return $employees->count();
        });
    }

    /** @return list<string> tên kèm lý do, chỉ những người phải giữ lại */
    private function reasonsToKeep(Collection $employees, bool $schedules): array
    {
        $ids = $employees->modelKeys();
        $tables = ['requests' => 'có đơn từ', 'month_results' => 'có công đã chốt', 'duties' => 'có lịch trực', 'punch_corrections' => 'có chấm bù', 'fault_feedbacks' => 'có thông báo trễ, sớm', 'exemptions' => 'có ngoại lệ', 'actual_schedule_changes' => 'có sửa lịch tuần đã chốt'] + ($schedules ? [] : ['schedules' => 'có lịch làm việc', 'actual_schedules' => 'có lịch tuần']);
        $used = array_map(fn ($table) => DB::table($table)->whereIn('employee_id', $ids)->distinct()->pluck('employee_id')->flip(), array_combine(array_keys($tables), array_keys($tables)));
        $evaluating = NhanVien::whereIn('evaluator_id', $ids)->whereKeyNot($ids)->pluck('evaluator_id')->countBy();

        return $employees->map(function (NhanVien $e) use ($tables, $used, $evaluating) {
            $why = array_values(array_filter($tables, fn ($table) => $used[$table]->has($e->id), ARRAY_FILTER_USE_KEY));
            // Tài khoản đã duyệt mà chưa ai dùng thì xóa cùng nhân viên.
            $e->account?->username === null || $e->account->isUnclaimed() || $why[] = 'có tài khoản đăng nhập';
            $evaluating->has($e->id) && $why[] = "đang chấm ABC cho {$evaluating[$e->id]} người khác";

            return $why ? "{$e->name} (".implode(', ', $why).')' : null;
        })->filter()->values()->all();
    }

    /** @return array<string, array{ours: ?string, theirs: string}> chỗ hai bên khác nhau; bên kia trống thì không tính */
    public function differences(User $account): array
    {
        if ($account->external_id === null) {
            return [];
        }
        $list = [];
        foreach (['name' => $account->externalName(), 'position' => (string) $this->text($account->external_position)] as $field => $value) {
            $ours = $account->employee->{$field};
            if ($value !== '' && mb_strtolower(trim((string) $ours)) !== mb_strtolower($value)) {
                $list[$field] = ['ours' => $ours, 'theirs' => $value];
            }
        }

        return $list;
    }

    private function loose()
    {
        return User::whereNull('employee_id')->whereNull('username')->where(fn ($w) => $w->whereNotNull('code')->orWhereNotNull('external_id'));
    }

    private function fieldsOf(User $row): array
    {
        return $row->code !== null ? User::DEVICE : User::EXTERNAL;
    }

    private function text(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 100);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['link' => $message]);
    }
}
