<?php

namespace App\Services;

use App\Models\AnhXaNhanVien;
use App\Models\NguoiNgoai;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocNguoiNgoai;
use Illuminate\Database\QueryException;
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

    /** @return Collection<int, NhanVien> nhân viên chưa ghép */
    public function freeEmployees(): Collection
    {
        return NhanVien::identified()->whereDoesntHave('link')->with('department')->orderBy('name')->get();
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
                $employee = NhanVien::identified()->with('link')->find($pair['employee_id']);
                $person = NguoiNgoai::with('link')->find($pair['person_id']);
                if (! $employee || ! $person) {
                    $this->fail('Người này không còn trong danh sách. Tải lại trang rồi thử lại.');
                }
                if ($employee->link || $person->link) {
                    $this->fail(($employee->link ? $employee->name : $person->name).' đã được ghép với người khác.');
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

    /** Bỏ ghép. Người được thêm từ hệ thống kia mà chưa dùng tới thì xóa luôn, vì không còn gì cho biết là ai. */
    public function unlink(AnhXaNhanVien $link): string
    {
        return DB::transaction(function () use ($link) {
            $employee = $link->employee;
            $link->delete();
            if ($employee->hr_id !== null) {
                return "Đã bỏ ghép {$employee->name}.";
            }
            $used = $employee->code !== null || $employee->department_id !== null || $employee->work_group_id !== null
                || $employee->schedules()->exists() || User::where('employee_id', $employee->id)->exists(); // tài khoản web sẽ mất liên kết
            try {
                $used || $employee->delete();
            } catch (QueryException) {
                $used = true;
            }
            if ($used) {
                $this->fail("{$employee->name} được thêm từ hệ thống kia và đã có mã, lịch hoặc dữ liệu khác nên không bỏ ghép được.");
            }

            return "Đã bỏ ghép và xóa {$employee->name} khỏi danh sách nhân viên.";
        });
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
