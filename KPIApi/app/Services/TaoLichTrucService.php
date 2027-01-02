<?php

namespace App\Services;

use App\Models\CaTruc;
use App\Models\NhanVien;
use App\Models\NhomTruc;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tạo lịch trực cả tháng. Mỗi loại trực có các nhóm riêng, trực lần lượt, hết thì quay lại nhóm 1. */
final readonly class TaoLichTrucService
{
    public function __construct(private KhoaThangService $lock) {}

    /**
     * @return array{roles: array<string, array{groups: list<list<int>>, start: int|null, draft: list<list<int>>}>, previous: bool}
     *                                                                                                                              start: nhóm trực ngày 1 nếu nối theo vòng; draft: nhóm gợi ý khi chưa lưu nhóm nào; previous: tháng trước có lịch
     */
    public function plan(Carbon $first): array
    {
        $duties = CaTruc::whereBetween('date', [$first->copy()->subDays(28)->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')])->orderBy('id')->get();
        $previous = $first->copy()->subMonth()->format('Y-m');
        $roles = [];
        foreach (NhomTruc::groups() as $role => $groups) {
            $mine = $duties->where('role', $role);
            $roles[$role] = ['groups' => $groups, 'start' => $groups ? $this->start($mine, $groups, $first) : null, 'draft' => $groups ? [] : $this->draft($mine, $role)];
        }

        return ['roles' => $roles, 'previous' => $duties->contains(fn ($d) => str_starts_with($d->date, $previous))];
    }

    /**
     * Nhóm trực ngày 1. Chọn cách xếp vòng khớp nhiều ngày nhất với lịch đã có, nên vài lần đổi ca không làm lệch vòng,
     * và một người ở nhiều nhóm vẫn nhận ra đúng chỗ. Ưu tiên lịch tháng trước, rồi đến những ngày đã xếp trong tháng.
     */
    private function start(Collection $duties, array $groups, Carbon $first): int
    {
        $count = count($groups);
        $groups = array_map(fn ($ids) => collect($ids)->sort()->values()->all(), $groups);
        [$past, $now] = $duties->partition(fn ($d) => $d->date < $first->format('Y-m-d'));
        foreach ([$past, $now] as $known) {
            $scores = array_fill(0, $count, 0.0);
            foreach ($known->groupBy('date') as $date => $list) {
                $ids = $list->pluck('employee_id')->sort()->values()->all();
                $offset = (int) $first->diffInDays(Carbon::parse($date)); // âm với ngày của tháng trước
                foreach ($groups as $i => $group) {
                    // Khớp cả nhóm được 2 điểm, khớp một phần 1 điểm; ngày gần hơn nhỉnh hơn một chút để phân định khi bằng điểm.
                    $match = $ids === $group ? 2 : (array_intersect($ids, $group) ? 1 : 0);
                    $scores[((($i - $offset) % $count) + $count) % $count] += $match * (1 + 0.01 / (1 + abs($offset)));
                }
            }
            if (max($scores) > 0) {
                return array_search(max($scores), $scores, true);
            }
        }

        // Chưa có lịch nào: đủ 7 nhóm thì nhóm 1 trực thứ Hai, còn lại bắt đầu từ nhóm 1.
        return $count === 7 ? $first->dayOfWeekIso - 1 : 0;
    }

    /** Gợi ý nhóm từ lịch đã có. Điều dưỡng: 5 nhóm trống; loại khác: người trực nhiều nhất ở mỗi thứ. */
    private function draft(Collection $duties, string $role): array
    {
        if ($role === 'nurse') {
            return array_fill(0, 5, []);
        }
        $by = $duties->groupBy(fn ($d) => Carbon::parse($d->date)->dayOfWeekIso);

        return array_map(fn ($weekday) => ($by[$weekday] ?? collect())->countBy('employee_id')->sortDesc()->keys()->take(1)->all(), range(1, 7));
    }

    /** @param list<list<int|null>> $groups theo thứ tự trong vòng */
    public function saveGroups(string $role, array $groups): int
    {
        $groups = array_map(fn ($group) => array_values(array_filter($group)), array_values($groups));
        while ($groups && ! end($groups)) {
            array_pop($groups);
        }
        foreach ($groups as $i => $group) {
            $group || $this->fail('Nhóm '.($i + 1).' chưa có người. Chọn người hoặc bỏ nhóm này.');
            count($group) === count(array_unique($group)) || $this->fail('Nhóm '.($i + 1).' có một người ghi hai lần.');
        }
        $left = NhanVien::whereNotNull('left_on')->findMany(array_merge([], ...$groups));
        $left->isEmpty() || $this->fail('Nhóm trực không nhận người nghỉ việc. Bỏ ra khỏi nhóm: '.$left->implode('name', ', ').'.');
        if ($role === 'nurse' && $groups) {
            $ids = array_merge(...$groups);
            $people = NhanVien::with('workGroup:id,name')->findMany($ids);
            $twice = $people->whereIn('id', array_keys(array_filter(array_count_values($ids), fn ($n) => $n > 1)));
            $twice->isEmpty() || $this->fail('Mỗi người chỉ thuộc một nhóm trực điều dưỡng. Đang ở nhiều nhóm: '.$twice->implode('name', ', ').'.');
            $others = $people->reject(fn ($e) => NhomTruc::isNurse($e));
            $others->isEmpty() || $this->fail('Nhóm trực điều dưỡng chỉ nhận người có chức danh điều dưỡng hoặc y sĩ. Chưa đúng: '.$others->implode('name', ', ').'.');
        }
        DB::transaction(function () use ($role, $groups) {
            NhomTruc::where('role', $role)->delete();
            foreach ($groups as $i => $group) {
                NhomTruc::insert(array_map(fn ($id) => ['role' => $role, 'group_no' => $i + 1, 'employee_id' => $id], $group));
            }
        });

        return count($groups);
    }

    /**
     * Tạo tự động: mọi loại trực đã có nhóm, mỗi loại nối tiếp vòng của mình.
     *
     * @param  bool  $previous  chỉ tạo khi tháng trước có lịch để nối
     * @return array{added: int, skipped: list<string>, missing: list<string>}
     */
    public function auto(Carbon $first, bool $replace, bool $previous = false): array
    {
        $plan = $this->plan($first);
        $previous && ! $plan['previous'] && $this->fail('Tháng trước chưa có lịch trực để nối tiếp. Chọn nhóm trực ngày 1 rồi bấm Tạo lịch.');
        $missing = array_keys(array_filter($plan['roles'], fn ($r, $role) => ! $r['groups'] && $role !== 'ward', ARRAY_FILTER_USE_BOTH));

        return $this->create($first, array_map(fn ($r) => $r['start'], $plan['roles']), $replace) + ['missing' => array_map(fn ($role) => CaTruc::ROLES[$role], $missing)];
    }

    /**
     * @param  array<string, int|null>  $starts  loại trực => nhóm trực ngày 1, tính từ 0; null là không xếp loại này
     * @param  bool  $replace  xóa ca đã xếp từ hôm nay trở đi rồi tạo lại; nếu không thì giữ, chỉ điền chỗ trống
     * @return array{added: int, skipped: list<string>} skipped: ca không xếp được
     */
    public function create(Carbon $first, array $starts, bool $replace): array
    {
        $last = $first->copy()->endOfMonth()->startOfDay();
        $this->lock->assertOpen($first->format('Y-m-d'));
        $groups = NhomTruc::groups();
        $starts = array_filter($starts, fn ($start) => $start !== null);
        $starts || $this->fail('Chưa có nhóm trực nào. Bấm Nhóm trực để tạo nhóm trước.');
        foreach ($starts as $role => $start) {
            isset($groups[$role][$start]) || $this->fail(CaTruc::ROLES[$role].': nhóm trực ngày 1 không còn. Tải lại trang rồi chọn lại.');
        }

        return DB::transaction(function () use ($first, $last, $starts, $groups, $replace) {
            $range = [$first->format('Y-m-d'), $last->format('Y-m-d')];
            if ($replace) {
                // Loại không xếp lần này thì giữ nguyên ca đã có.
                CaTruc::whereBetween('date', $range)->where('date', '>=', today()->format('Y-m-d'))->whereIn('role', array_keys($starts))->delete();
            }
            $kept = CaTruc::whereBetween('date', $range)->lockForUpdate()->get();
            $filled = $kept->map(fn ($d) => "{$d->date} {$d->role}")->flip();
            $busy = $kept->map(fn ($d) => "{$d->date} {$d->employee_id}")->flip()->all();
            $people = NhanVien::get(['id', 'name', 'hired_on', 'left_on'])->keyBy('id');
            $rows = $skipped = [];
            for ($day = $first->copy(); $day <= $last; $day->addDay()) {
                $date = $day->format('Y-m-d');
                foreach (array_intersect_key($groups, $starts) as $role => $list) {
                    if ($filled->has("{$date} {$role}")) {
                        continue;
                    }
                    foreach ($list[($starts[$role] + $day->day - 1) % count($list)] as $id) {
                        $e = $people[$id];
                        $working = ($e->hired_on === null || $e->hired_on->format('Y-m-d') <= $date) && ($e->left_on === null || $e->left_on->format('Y-m-d') >= $date);
                        if (! $working || isset($busy["{$date} {$id}"])) {
                            $skipped[] = $day->format('d/m').' '.CaTruc::ROLES[$role]." {$e->name}";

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

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['groups' => $message]);
    }
}
