<?php

namespace App\Services;

use App\Models\AnhXaNhanVien;
use App\Models\LuotCham;
use App\Models\NguoiNgoai;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocNguoiNgoai;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ghép nhân viên với người trong hệ thống khác. Chỉ gợi ý; mọi cặp đều do người dùng xác nhận. */
final class AnhXaService
{
    /** Lưu danh sách vừa tải. Không đụng tới nhân viên và các cặp đã ghép. */
    public function import(DocNguoiNgoai $source): string
    {
        $before = NguoiNgoai::count();
        $now = now()->startOfSecond();
        DB::transaction(function () use ($source, $now) {
            foreach (array_chunk(array_values($source->people), 200) as $part) {
                NguoiNgoai::upsert(array_map(fn ($p) => $p + ['seen_at' => $now], $part), ['external_id'],
                    ['staff_code', 'username', 'name', 'position', 'department_code', 'is_locked', 'source_updated_at', 'seen_at']);
            }
        });
        $new = NguoiNgoai::count() - $before;

        return 'Đã nạp '.count($source->people)." người, {$new} người mới.".($source->skipped ? " Bỏ qua {$source->skipped} dòng thiếu mã hoặc tên." : '');
    }

    /**
     * Nhân viên chưa ghép, gồm cả mã tải từ máy chấm công chưa biết của ai (from_device). Người đã biết xếp trước.
     *
     * @return Collection<int, NhanVien>
     */
    public function freeEmployees(): Collection
    {
        $unknown = NhanVien::unidentified()->pluck('id')->flip();

        return NhanVien::where(fn ($w) => $w->identified()->orWhereNotNull('code'))->whereDoesntHave('link')->with('department')->get()
            ->each(function ($e) use ($unknown) {
                $e->from_device = $unknown->has($e->id);
            })
            ->sortBy(fn ($e) => $e->from_device ? sprintf('1%010d%s', (int) $e->code, $e->code) : '0'.NhanVien::plainName($e->name))->values();
    }

    /** @return Collection<string, object{total: int, last_at: string}> số lượt chấm theo mã */
    public function punchStats(Collection $codes): Collection
    {
        return LuotCham::whereIn('code', $codes)->groupBy('code')->selectRaw('code, count(*) as total, max(punched_at) as last_at')->toBase()->get()->keyBy('code');
    }

    /** Gắn mã chưa biết của ai cho một nhân viên chưa có mã. */
    public function assignCode(int $employeeId, string $code): NhanVien
    {
        $employee = NhanVien::identified()->whereNull('code')->find($employeeId);
        if (! $employee || ! NhanVien::unidentified()->where('code', $code)->exists()) {
            $this->fail('Nhân viên đã có mã, hoặc mã này đã có người. Tải lại trang rồi thử lại.');
        }
        $employee->assignCode($code);

        return $employee;
    }

    /**
     * Cặp cùng họ tên không dấu, khi mỗi bên chỉ có đúng một người mang tên đó. Bỏ qua tài khoản khóa và người không chấm công.
     *
     * @return array<int, int> id người bên kia => id nhân viên
     */
    public function suggestions(): array
    {
        $only = fn (Collection $list) => $list->filter(fn ($ids, $name) => $name !== '' && count($ids) === 1)->map(fn ($ids) => $ids[0]);
        // Tính cả người đã ghép để không gợi ý nhầm người trùng tên.
        $ours = NhanVien::identified()->get(['id', 'name'])->groupBy(fn ($e) => NhanVien::plainName($e->name))->map->modelKeys();
        $theirs = NguoiNgoai::where('is_locked', false)->where('ignored', false)->get(['id', 'name'])->groupBy(fn ($p) => NhanVien::plainName($p->cleanName()))->map->modelKeys();
        [$ours, $theirs] = [$only($ours), $only($theirs)];
        $linked = AnhXaNhanVien::get(['employee_id', 'external_person_id']);
        $pairs = [];
        foreach ($theirs->intersectByKeys($ours) as $name => $id) {
            if (! $linked->contains('external_person_id', $id) && ! $linked->contains('employee_id', $ours[$name])) {
                $pairs[$id] = $ours[$name];
            }
        }

        return $pairs;
    }

    /** @param  list<array{employee_id: int, person_id: int}>  $pairs */
    public function link(User $user, array $pairs): int
    {
        return DB::transaction(function () use ($user, $pairs) {
            foreach ($pairs as $pair) {
                $employee = NhanVien::where(fn ($w) => $w->identified()->orWhereNotNull('code'))->with('link')->find($pair['employee_id']);
                $person = NguoiNgoai::with('link')->find($pair['person_id']);
                if (! $employee || ! $person) {
                    $this->fail('Người này không còn trong danh sách. Tải lại trang rồi thử lại.');
                }
                if ($employee->link || $person->link) {
                    $this->fail(($employee->link ? $employee->name : $person->name).' đã được ghép với người khác.');
                }
                if (NhanVien::unidentified()->whereKey($employee->id)->exists()) {
                    $this->nameFrom($employee, $person);
                }
                $this->save($user, $employee, $person);
            }

            return count($pairs);
        });
    }

    /**
     * Thêm nhân viên mới từ hệ thống kia và ghép luôn.
     *
     * @param  list<int>  $ids
     * @return array{added: int, skipped: list<string>}
     */
    public function add(User $user, array $ids): array
    {
        return DB::transaction(function () use ($user, $ids) {
            [$added, $skipped] = [0, []];
            $names = NhanVien::identified()->withExists('link')->get(['id', 'name'])->groupBy(fn ($e) => NhanVien::plainName($e->name))
                ->map(fn ($same) => $same->contains(fn ($e) => ! $e->link_exists));
            foreach (NguoiNgoai::with('link')->whereKey($ids)->orderBy('id')->get() as $person) {
                $name = mb_substr($person->cleanName(), 0, 150);
                $key = NhanVien::plainName($name);
                $reason = match (true) {
                    $person->link !== null => 'đã ghép',
                    $person->is_locked => 'tài khoản đã khóa',
                    $names[$key] ?? false => 'đã có nhân viên cùng tên chưa ghép, hãy ghép thay vì thêm',
                    $names->has($key) && count($ids) > 1 => 'trùng tên một nhân viên khác, nếu đúng là hai người thì thêm riêng',
                    default => null,
                };
                if ($reason) {
                    $skipped[] = "{$person->name}: {$reason}";

                    continue;
                }
                $employee = NhanVien::create(['name' => $name, 'position' => $person->position === null ? null : mb_substr($person->position, 0, 100)]);
                $this->save($user, $employee, $person);
                $names[$key] = false;
                $added++;
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }

    /** Tên trên máy trống hoặc không dấu thì lấy theo người được ghép. Tên khác hẳn thì giữ để người dùng xem chỗ khác nhau. */
    private function nameFrom(NhanVien $employee, NguoiNgoai $person): void
    {
        $name = mb_substr($person->cleanName(), 0, 150);
        $same = NhanVien::identified()->whereDoesntHave('link')->get(['id', 'name'])->first(fn ($e) => NhanVien::plainName($e->name) === NhanVien::plainName($name));
        if ($same) {
            $this->fail("Mã {$employee->code}: đã có nhân viên {$same->name} trong danh sách. Gắn mã này cho người đó thay vì ghép, để không thành hai người.");
        }
        $keep = trim((string) $employee->name) !== '' && NhanVien::plainName($employee->name) !== NhanVien::plainName($name);
        $employee->update(['name' => $keep ? $employee->name : $name, 'position' => $employee->position ?? ($person->position === null ? null : mb_substr($person->position, 0, 100))]);
    }

    /** Bỏ ghép. Người không có trong file nhân sự thì trở lại thành mã chưa biết của ai, hoặc bị xóa nếu cũng không có mã. */
    public function unlink(AnhXaNhanVien $link): string
    {
        return DB::transaction(function () use ($link) {
            $employee = $link->employee;
            $link->delete();
            if ($employee->hr_id !== null) {
                return "Đã bỏ ghép {$employee->name}.";
            }
            $used = $employee->department_id !== null || $employee->work_group_id !== null
                || collect(['schedules', 'users', 'duties', 'exemptions', 'requests', 'month_results'])->contains(fn ($table) => DB::table($table)->where('employee_id', $employee->id)->exists())
                || NhanVien::where('evaluator_id', $employee->id)->exists();
            if ($used) {
                $this->fail("{$employee->name} được thêm từ hệ thống kia và đã có đơn vị, lịch hoặc dữ liệu khác nên không bỏ ghép được.");
            }
            if ($employee->code !== null) {
                $employee->update(['name' => '', 'position' => null]);

                return "Đã bỏ ghép. Mã {$employee->code} trở lại thành mã chưa biết của ai.";
            }
            $employee->delete();

            return "Đã bỏ ghép và xóa {$employee->name} khỏi danh sách nhân viên.";
        });
    }

    /**
     * Xóa người đã nạp. Người đã ghép thì giữ lại, phải bỏ ghép trước.
     *
     * @param  list<int>|null  $ids  null: tất cả người chưa ghép, trừ người đã đánh dấu không chấm công
     */
    public function deletePeople(?array $ids): int
    {
        return NguoiNgoai::whereDoesntHave('link')->when($ids === null, fn ($q) => $q->where('ignored', false), fn ($q) => $q->whereKey($ids))->delete();
    }

    /** @return array<string, array{ours: ?string, theirs: string}> chỗ hai bên khác nhau; bên kia trống thì không tính */
    public function differences(AnhXaNhanVien $link): array
    {
        $theirs = ['name' => mb_substr($link->person->cleanName(), 0, 150), 'position' => mb_substr((string) $link->person->position, 0, 100)];
        $list = [];
        foreach ($theirs as $field => $value) {
            $ours = $link->employee->{$field};
            if ($value !== '' && mb_strtolower(trim((string) $ours)) !== mb_strtolower($value)) {
                $list[$field] = ['ours' => $ours, 'theirs' => $value];
            }
        }

        return $list;
    }

    private function save(User $user, NhanVien $employee, NguoiNgoai $person): void
    {
        AnhXaNhanVien::create(['employee_id' => $employee->id, 'external_person_id' => $person->id, 'linked_by' => $user->id, 'linked_at' => now()]);
        $person->ignored && $person->update(['ignored' => false]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['link' => $message]);
    }
}
