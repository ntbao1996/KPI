<?php

namespace App\Services;

use App\Models\CaTruc;
use App\Models\NhanVien;
use App\Models\NhomTruc;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tạo lịch trực cả tháng: bác sĩ, bảo vệ lặp theo thứ trong tuần; điều dưỡng lặp theo vòng từ ngày 1. */
final readonly class TaoLichTrucService
{
    /** Các loại trực xếp theo thứ. */
    public const WEEKLY = ['leader', 'specialist', 'guard'];

    private const WEEKDAYS = [1 => 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy', 'Chủ nhật'];

    public function __construct(private KhoaThangService $lock) {}

    /**
     * Mẫu điền sẵn: bác sĩ, bảo vệ lấy từ bốn tuần trước tháng này, chưa có thì lấy những ngày đã xếp trong tháng.
     *
     * @return array{weekly: array<string, array<int, int|null>>, groups: list<list<int>>, start: int|null, previous: bool} start: nhóm trực ngày 1 để nối tiếp; previous: tháng trước có lịch
     */
    public function suggest(Carbon $first): array
    {
        $working = NhanVien::whereNull('left_on')->orWhereDate('left_on', '>=', $first)->pluck('id')->flip();
        $duties = CaTruc::whereBetween('date', [$first->copy()->subDays(28)->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')])->orderBy('id')->get();
        [$past, $now] = $duties->partition(fn ($d) => $d->date < $first->format('Y-m-d'));

        $weekly = [];
        foreach (self::WEEKLY as $role) {
            $by = fn (Collection $list) => $list->where('role', $role)->filter(fn ($d) => $working->has($d->employee_id))->groupBy(fn ($d) => Carbon::parse($d->date)->dayOfWeekIso);
            [$old, $new] = [$by($past), $by($now)];
            foreach (array_keys(self::WEEKDAYS) as $weekday) {
                // Người trực nhiều nhất trong thứ đó, để một lần đổi ca không làm lệch mẫu.
                $list = $old[$weekday] ?? $new[$weekday] ?? collect();
                $weekly[$role][$weekday] = $list->countBy('employee_id')->sortDesc()->keys()->first();
            }
        }
        $groups = NhomTruc::groups();

        return ['weekly' => $weekly, 'groups' => $groups, 'start' => $this->nextGroup($past, $groups, $first), 'previous' => $past->isNotEmpty()];
    }

    /** Nhóm trực ngày 1 nếu nối tiếp tháng trước. Ngày cuối có đổi người thì dò lùi đến ngày trực đúng cả nhóm. */
    private function nextGroup(Collection $past, array $groups, Carbon $first): ?int
    {
        $count = count($groups);
        $sorted = fn (array $ids) => collect($ids)->sort()->values()->all();
        $roster = $past->where('role', 'nurse')->groupBy('date')->map(fn ($list) => $sorted($list->pluck('employee_id')->all()));
        $partial = null;
        for ($back = 1; $back <= max($count, 7) && $count; $back++) {
            $ids = $roster[$first->copy()->subDays($back)->format('Y-m-d')] ?? [];
            foreach ($groups as $i => $group) {
                if ($ids && $ids === $sorted($group)) {
                    return ($i + $back) % $count;
                }
                if ($partial === null && array_intersect($group, $ids)) {
                    $partial = ($i + $back) % $count;
                }
            }
        }

        return $partial;
    }

    /** @param list<list<int|null>> $groups theo thứ tự trong vòng */
    public function saveGroups(array $groups): int
    {
        $groups = array_values(array_filter(array_map(fn ($group) => array_values(array_filter($group)), $groups)));
        $all = array_merge(...$groups ?: [[]]);
        count($all) === count(array_unique($all)) || $this->fail('Mỗi người chỉ thuộc một nhóm. Có người đang được chọn hai lần.');
        DB::transaction(function () use ($groups) {
            NhomTruc::query()->delete();
            foreach ($groups as $i => $group) {
                NhomTruc::insert(array_map(fn ($id) => ['group_no' => $i + 1, 'employee_id' => $id], $group));
            }
        });

        return count($groups);
    }

    /**
     * Tạo lịch nối tiếp: bác sĩ, bảo vệ như tháng trước, điều dưỡng tiếp nhóm kế sau nhóm trực cuối tháng trước.
     *
     * @return array{added: int, skipped: int}
     */
    public function continue(Carbon $first, bool $replace): array
    {
        $plan = $this->suggest($first);
        $plan['previous'] || $this->fail('Tháng trước chưa có lịch trực để nối tiếp. Chọn người rồi bấm Tạo lịch.');
        if ($plan['groups'] && $plan['start'] === null) {
            $this->fail('Cuối tháng trước không có nhóm điều dưỡng nào trực nên không biết nối từ nhóm nào. Chọn nhóm trực ngày 1 rồi bấm Tạo lịch.');
        }
        $plan['groups'] || $this->fail('Chưa có nhóm trực điều dưỡng. Bấm Nhóm trực để tạo nhóm trước.');

        return $this->create($first, $plan['weekly'], $plan['start'], $replace);
    }

    /**
     * @param  array<string, array<int, int|null>>  $weekly  loại trực => thứ => người
     * @param  int|null  $start  nhóm điều dưỡng trực ngày 1, tính từ 0; null là không xếp điều dưỡng
     * @param  bool  $replace  xóa ca đã xếp từ hôm nay trở đi rồi tạo lại; nếu không thì giữ, chỉ điền chỗ trống
     * @return array{added: int, skipped: int}
     */
    public function create(Carbon $first, array $weekly, ?int $start, bool $replace): array
    {
        $last = $first->copy()->endOfMonth()->startOfDay();
        $this->lock->assertOpen($first->format('Y-m-d'));
        $weekly = array_map(fn ($days) => array_filter($days), array_intersect_key($weekly, array_flip(self::WEEKLY)));
        $groups = $start === null ? [] : NhomTruc::groups();
        $start === null || isset($groups[$start]) || $this->fail('Nhóm trực ngày 1 không còn. Tải lại trang rồi chọn lại.');
        $this->check($weekly, $groups);

        return DB::transaction(function () use ($first, $last, $weekly, $groups, $start, $replace) {
            $range = [$first->format('Y-m-d'), $last->format('Y-m-d')];
            if ($replace) {
                CaTruc::whereBetween('date', $range)->where('date', '>=', today()->format('Y-m-d'))->delete();
            }
            $kept = CaTruc::whereBetween('date', $range)->lockForUpdate()->get();
            $filled = $kept->map(fn ($d) => "{$d->date} {$d->role}")->flip();
            $busy = $kept->map(fn ($d) => "{$d->date} {$d->employee_id}")->flip()->all();
            $people = NhanVien::get(['id', 'hired_on', 'left_on'])->keyBy('id');
            $rows = [];
            $skipped = 0;
            for ($day = $first->copy(); $day <= $last; $day->addDay()) {
                $date = $day->format('Y-m-d');
                $wanted = array_map(fn ($days) => array_filter([$days[$day->dayOfWeekIso] ?? null]), $weekly);
                $wanted['nurse'] = $groups ? $groups[($start + $day->day - 1) % count($groups)] : [];
                foreach ($wanted as $role => $ids) {
                    if ($filled->has("{$date} {$role}")) {
                        continue;
                    }
                    foreach ($ids as $id) {
                        $e = $people[$id];
                        $working = ($e->hired_on === null || $e->hired_on->format('Y-m-d') <= $date) && ($e->left_on === null || $e->left_on->format('Y-m-d') >= $date);
                        if (! $working || isset($busy["{$date} {$id}"])) {
                            $skipped++;

                            continue;
                        }
                        $busy["{$date} {$id}"] = true;
                        $rows[] = ['employee_id' => $id, 'date' => $date, 'role' => $role, 'created_at' => now(), 'updated_at' => now()];
                    }
                }
            }
            CaTruc::insert($rows);

            return ['added' => count($rows), 'skipped' => $skipped];
        });
    }

    /** Một người không nhận hai loại trực cùng đêm. */
    private function check(array $weekly, array $groups): void
    {
        foreach (self::WEEKDAYS as $weekday => $label) {
            $ids = array_filter(array_map(fn ($days) => $days[$weekday] ?? null, $weekly));
            count($ids) === count(array_unique($ids)) || $this->fail("{$label}: một người đang được xếp hai loại trực.");
        }
        array_filter([...$weekly, ...$groups]) || $this->fail('Chưa chọn người trực nào.');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['weekly' => $message]);
    }
}
