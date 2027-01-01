<?php

namespace App\Services;

use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LichThucTe;
use App\Models\NgayLich;
use App\Models\NhanVien;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Lịch thực tế: lấy từ lịch cố định, riêng ngày đã sửa thì theo giờ đã sửa. Bảng công tính theo lịch này. */
final readonly class LichThucTeService
{
    private const SESSIONS = ['am' => 'sáng', 'pm' => 'chiều'];

    public function __construct(private KhoaThangService $lock) {}

    /**
     * Các ngày đã sửa.
     *
     * @return array<int, array<string, array<string, array{int, int}>>> id nhân viên => ngày => buổi => giờ; ngày nghỉ là mảng rỗng
     */
    public static function changed(Collection $ids, string $from, string $to): array
    {
        $days = [];
        foreach (LichThucTe::whereIn('employee_id', $ids)->whereBetween('date', [$from, $to])->orderBy('session')->get() as $s) {
            $days[$s->employee_id][$s->date] ??= [];
            if ($s->starts_min !== null) {
                $days[$s->employee_id][$s->date][$s->session] = [$s->starts_min, $s->ends_min];
            }
        }

        return $days;
    }

    /**
     * @param  Collection<int, NhanVien>  $employees
     * @return array<int, array<string, array{slots: array<string, array{int, int}>, changed: bool, working: bool}>>
     */
    public function between(Collection $employees, Carbon $from, Carbon $to): array
    {
        $ids = $employees->pluck('id');
        [$first, $last] = [$from->format('Y-m-d'), $to->format('Y-m-d')];
        $changed = self::changed($ids, $first, $last);
        $periods = DotLich::orderByDesc('starts_on')->get();
        $fixed = LichLamViec::whereIn('employee_id', $ids)->orderBy('session')->get()->groupBy(['employee_id', 'schedule_period_id']);
        $surgery = NgayLich::whereBetween('date', [$first, $last])->pluck('has_surgery', 'date');

        $result = [];
        foreach ($employees as $e) {
            for ($day = $from->copy(); $day <= $to; $day->addDay()) {
                $date = $day->format('Y-m-d');
                $working = ($e->hired_on === null || $e->hired_on->format('Y-m-d') <= $date) && ($e->left_on === null || $e->left_on->format('Y-m-d') >= $date);
                $own = $changed[$e->id][$date] ?? null;
                $slots = $own ?? [];
                if ($own === null && $period = $periods->first(fn ($p) => $p->starts_on->format('Y-m-d') <= $date)) {
                    $week = ($fixed[$e->id][$period->id] ?? collect())->where('weekday', $day->dayOfWeekIso);
                    $quiet = $day->isFriday() && $surgery->get($date) === false ? $week->where('kind', 'no_surgery') : collect();
                    $slots = ($quiet->isEmpty() ? $week->where('kind', 'normal') : $quiet)->mapWithKeys(fn ($s) => [$s->session => [$s->starts_min, $s->ends_min]])->all();
                }
                $result[$e->id][$date] = ['slots' => $working ? $slots : [], 'changed' => $working && $own !== null, 'working' => $working];
            }
        }

        return $result;
    }

    /** @param array<string, array{from?: ?string, to?: ?string}> $input giờ từng buổi; cả hai ô trống là không làm */
    public function save(NhanVien $employee, Carbon $day, array $input): void
    {
        $date = $day->format('Y-m-d');
        $this->lock->assertOpen($date);
        $current = $this->between(collect([$employee]), $day, $day)[$employee->id][$date];
        $current['working'] || $this->fail("{$employee->name} không làm việc tại đơn vị vào ngày này.");
        $slots = $this->slots($input);
        foreach (array_diff_key($current['slots'], $slots) as $session => $time) {
            // Xóa buổi đã có đơn nghỉ thì người đó mất giờ công của buổi nghỉ.
            $this->onLeave($employee, $date, $session) && $this->fail('Buổi '.self::SESSIONS[$session].' đã có đơn nghỉ nên phải giữ trong lịch.');
        }
        DB::transaction(function () use ($employee, $date, $slots) {
            $this->clear($employee, $date);
            LichThucTe::insert(array_map(fn ($session) => ['employee_id' => $employee->id, 'date' => $date, 'session' => $session,
                'starts_min' => $slots[$session][0] ?? null, 'ends_min' => $slots[$session][1] ?? null], array_keys(self::SESSIONS)));
        });
    }

    /** Trả một ngày về lịch cố định. */
    public function reset(NhanVien $employee, Carbon $day): void
    {
        $this->lock->assertOpen($day->format('Y-m-d'));
        $this->clear($employee, $day->format('Y-m-d'));
    }

    private function clear(NhanVien $employee, string $date): void
    {
        LichThucTe::where('employee_id', $employee->id)->where('date', $date)->delete();
    }

    private function onLeave(NhanVien $employee, string $date, string $session): bool
    {
        return DonTu::active()->where('employee_id', $employee->id)->whereIn('kind', ['leave', 'comp'])->overlaps($date, $date)
            ->where(fn ($w) => $w->where('session', $session)->orWhereNotNull('ends_on'))->exists();
    }

    /** @return array<string, array{int, int}> */
    private function slots(array $input): array
    {
        $slots = [];
        foreach (self::SESSIONS as $session => $name) {
            [$from, $to] = [$input[$session]['from'] ?? null, $input[$session]['to'] ?? null];
            if ($from === null && $to === null) {
                continue;
            }
            if ($from === null || $to === null) {
                $this->fail("Buổi {$name} phải có cả giờ vào và giờ ra.");
            }
            $slot = [LichLamViec::minutes($from), LichLamViec::minutes($to)];
            $slot[1] > $slot[0] || $this->fail("Buổi {$name}: giờ ra phải sau giờ vào.");
            $slot[0] >= ($slots['am'][1] ?? 0) || $this->fail('Buổi chiều chồng lên buổi sáng.');
            $slots[$session] = $slot;
        }

        return $slots;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['s' => $message]);
    }
}
