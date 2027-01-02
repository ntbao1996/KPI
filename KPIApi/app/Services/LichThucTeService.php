<?php

namespace App\Services;

use App\Models\CaTruc;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LichThucTe;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\TuanThucTe;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lịch tuần: mỗi người mỗi ngày một ký hiệu, giờ lấy từ lịch cố định. Chốt tuần rồi bảng công mới tính theo;
 * tuần chưa chốt thì tạm tính theo lịch cố định.
 */
final readonly class LichThucTeService
{
    public const MARKS = ['full', 'am', 'off', 'holiday', 'am_holiday', 'custom'];

    private const SESSIONS = ['am' => 'sáng', 'pm' => 'chiều'];

    public function __construct(private KhoaThangService $lock, private NghiTrenLichService $rest) {}

    /** @return array<int, array<string, LichThucTe>> id nhân viên => ngày => dòng, chỉ các tuần đã chốt */
    public static function finalized(Collection $ids, string $from, string $to): array
    {
        $rows = [];
        foreach (LichThucTe::whereIn('employee_id', $ids)->whereBetween('date', [$from, $to])->whereNotNull('fixed')->get() as $r) {
            $rows[$r->employee_id][$r->date] = $r;
        }

        return $rows;
    }

    /**
     * Các buổi phải làm trong ngày theo ký hiệu.
     *
     * @param  array{normal: array, no_surgery: array}  $fixed
     * @return array{normal: array, no_surgery: array}
     */
    public static function apply(string $mark, array $fixed, ?array $custom): array
    {
        return match ($mark) {
            'full' => $fixed,
            'custom' => ['normal' => $custom ?? [], 'no_surgery' => $custom ?? []],
            'am', 'am_holiday' => array_map(fn ($slots) => array_intersect_key($slots, ['am' => 1]), $fixed),
            default => ['normal' => [], 'no_surgery' => []],
        };
    }

    /** @return array<string, string> chữ hiện trên web, lấy từ Quy tắc ghi */
    public static function marks(): array
    {
        return array_combine(self::MARKS, [KyHieuService::code('full'), KyHieuService::code('am'), KyHieuService::code('rest'), KyHieuService::code('holiday'), KyHieuService::code('am').', '.KyHieuService::code('holiday', true), 'Giờ khác']);
    }

    /** Số buổi nghỉ bù lễ mà ký hiệu này dùng. */
    public static function holidaySessions(string $mark, array $fixed): int
    {
        return match ($mark) {
            'holiday' => count($fixed['normal']),
            'am_holiday' => 1,
            default => 0,
        };
    }

    /**
     * Buổi bù lễ đã dùng trong lịch tuần, theo người. Chỉ tính tuần đã chốt.
     *
     * @return array<int, int>
     */
    public static function holidayUsed(Collection $ids, string $from, string $to): array
    {
        return array_filter(array_map(fn ($days) => array_sum(array_map(fn ($r) => self::holidaySessions($r->mark, $r->fixed), $days)), self::finalized($ids, $from, $to)));
    }

    /**
     * Lịch cố định từng ngày, chỉ những ngày người đó còn làm việc.
     *
     * @param  Collection<int, NhanVien>  $employees
     * @return array<int, array<string, array{normal: array, no_surgery: array}>>
     */
    private function fixed(Collection $employees, Carbon $from, Carbon $to): array
    {
        $periods = DotLich::orderByDesc('starts_on')->get();
        $schedules = LichLamViec::whereIn('employee_id', $employees->pluck('id'))->orderBy('session')->get()->groupBy(['employee_id', 'schedule_period_id']);
        $result = [];
        foreach ($employees as $e) {
            $result[$e->id] = [];
            for ($day = $from->copy(); $day <= $to; $day->addDay()) {
                $date = $day->format('Y-m-d');
                if (($e->hired_on !== null && $e->hired_on->format('Y-m-d') > $date) || ($e->left_on !== null && $e->left_on->format('Y-m-d') < $date)) {
                    continue;
                }
                $period = $periods->first(fn ($p) => $p->starts_on->format('Y-m-d') <= $date);
                $slots = $period ? ($schedules[$e->id][$period->id] ?? collect())->where('weekday', $day->dayOfWeekIso) : collect();
                $of = fn (string $kind) => $slots->where('kind', $kind)->mapWithKeys(fn ($s) => [$s->session => [$s->starts_min, $s->ends_min]])->all();
                $result[$e->id][$date] = ['normal' => $of('normal'), 'no_surgery' => $of('no_surgery')];
            }
        }

        return $result;
    }

    /**
     * Lịch một khoảng ngày để xem và sửa. Ngày chưa có ký hiệu: hôm ra trực là S, còn lại theo lịch cố định.
     *
     * @param  Collection<int, NhanVien>  $employees
     * @return array<int, array<string, array>>
     */
    public function days(Collection $employees, Carbon $from, Carbon $to): array
    {
        $ids = $employees->pluck('id');
        [$first, $last] = [$from->format('Y-m-d'), $to->format('Y-m-d')];
        $rows = LichThucTe::whereIn('employee_id', $ids)->whereBetween('date', [$first, $last])->get()->groupBy('employee_id')->map->keyBy('date');
        $duties = CaTruc::whereIn('employee_id', $ids)->whereBetween('date', [$from->copy()->subDay()->format('Y-m-d'), $last])->get()->groupBy('employee_id')->map->keyBy('date');
        $leaves = DonTu::active()->whereIn('employee_id', $ids)->whereIn('kind', ['leave', 'comp'])->overlaps($first, $last)->get()->groupBy('employee_id');
        $surgery = NgayLich::whereBetween('date', [$first, $last])->pluck('has_surgery', 'date');

        $result = $this->fixed($employees, $from, $to);
        foreach ($result as $id => $days) {
            foreach ($days as $date => $fixed) {
                $row = $rows[$id][$date] ?? null;
                $fixed = $row?->fixed ?? $fixed;
                $leave = [];
                $leaveLock = null;
                foreach ($leaves[$id] ?? [] as $r) {
                    if ($r->ends_on === null ? $r->date === $date : $r->date <= $date && $r->ends_on >= $date) {
                        $leave += $r->ends_on === null ? [$r->session => $r->leaveCode()] : array_fill_keys(['am', 'pm'], $r->leaveCode());
                        $leaveLock ??= $this->rest->lockedBy($r);
                    }
                }
                ksort($leave); // sáng trước, chiều sau
                $before = $duties[$id][Carbon::parse($date)->subDay()->format('Y-m-d')] ?? null;
                $afterDuty = $before !== null && $before->role !== 'leader';
                $default = $afterDuty && ! isset($leave['pm']) && count($fixed['normal']) === 2 ? 'am' : 'full';
                $mark = $row->mark ?? $default;
                $slots = self::apply($mark, $fixed, $row?->custom);
                $quiet = Carbon::parse($date)->isFriday() && $surgery->get($date) === false && $slots['no_surgery'];
                $result[$id][$date] = [
                    'mark' => $mark, 'default' => $default, 'fixed' => $fixed, 'custom' => $row?->custom, 'slots' => $slots[$quiet ? 'no_surgery' : 'normal'],
                    'finalized' => $row?->fixed !== null, 'duty' => $duties[$id][$date]->role ?? null, 'after_duty' => $afterDuty, 'leave' => $leave, 'leave_lock' => $leaveLock,
                ];
            }
        }

        return $result;
    }

    /** Tuần đã chốt, hoặc đã bắt đầu, thì sửa phải có quyền riêng và lý do. */
    public function isLocked(Carbon $day): bool
    {
        $monday = $day->copy()->startOfWeek(Carbon::MONDAY);

        return $monday <= today() || TuanThucTe::where('starts_on', $monday->format('Y-m-d'))->exists();
    }

    /**
     * @param  array|null  $input  giờ từng buổi khi ký hiệu là custom
     * @param  string|null  $reason  có lý do: sửa tuần đã khóa, người gọi đã kiểm tra quyền
     * @param  array<string, string>|null  $leave  buổi => loại nghỉ muốn có trong ngày, null là không đụng tới đơn nghỉ
     */
    public function save(User $user, NhanVien $employee, Carbon $day, string $mark, ?array $input, ?string $reason, ?array $leave = null): void
    {
        $date = $day->format('Y-m-d');
        $this->lock->assertOpen($date);
        DB::transaction(function () use ($user, $employee, $day, $date, $mark, $input, $reason, $leave) {
            NhanVien::whereKey($employee->id)->lockForUpdate()->first();
            if ($reason === null && $this->isLocked($day)) {
                $this->fail('Tuần này đã chốt hoặc đã bắt đầu. Sửa phải có quyền Sửa tuần đã chốt và ghi lý do.');
            }
            $now = $this->days(collect([$employee]), $day, $day)[$employee->id][$date] ?? null;
            $now === null && $this->fail("{$employee->name} không làm việc tại đơn vị vào ngày này.");
            $before = $this->describeDay($now['mark'], $now['custom'], $now);
            if ($leave !== null) {
                $this->rest->apply($user, $employee, $day, $leave, $now['fixed']['normal'], $reason);
                $now = $this->days(collect([$employee]), $day, $day)[$employee->id][$date];
                // Xếp nghỉ thì buổi còn lại theo lịch cố định, hôm ra trực vẫn chỉ làm sáng.
                $now['leave'] && $mark = $now['default'];
            }
            $custom = $mark === 'custom' ? $this->times($input ?? []) : null;
            $this->check($employee, $date, $mark, $now);
            $finalized = TuanThucTe::where('starts_on', $day->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'))->exists();
            LichThucTe::updateOrCreate(['employee_id' => $employee->id, 'date' => $date], ['mark' => $mark, 'custom' => $custom, 'fixed' => $finalized ? $now['fixed'] : null]);
            if ($reason !== null) {
                DB::table('actual_schedule_changes')->insert(['employee_id' => $employee->id, 'date' => $date, 'before' => $before,
                    'after' => $this->describeDay($mark, $custom, $now), 'reason' => $reason, 'user_id' => $user->id, 'created_at' => now()]);
            }
        });
    }

    /** @param Collection<int, NhanVien> $employees người còn làm việc trong tuần */
    public function finalize(User $user, Carbon $monday, Collection $employees): void
    {
        $sunday = $monday->copy()->addDays(6);
        $this->lock->assertOpen($monday->format('Y-m-d'), $sunday->format('Y-m-d'));
        if ($monday <= today() && ! $user->mayDo('schedules.override')) {
            $this->fail('Tuần này đã bắt đầu. Chốt muộn phải có quyền Sửa tuần đã chốt.');
        }
        $friday = $monday->copy()->addDays(4)->format('Y-m-d');
        if (NgayLich::where('date', $friday)->value('has_surgery') === null) {
            $this->fail('Thứ Sáu '.Carbon::parse($friday)->format('d/m').' chưa đánh dấu có mổ hay không mổ. Đánh dấu ở trang Lịch trực rồi chốt lại.');
        }
        DB::transaction(function () use ($user, $monday, $sunday, $employees) {
            if (TuanThucTe::where('starts_on', $monday->format('Y-m-d'))->lockForUpdate()->exists()) {
                $this->fail('Tuần này đã chốt rồi.');
            }
            $names = $employees->keyBy('id');
            $errors = $rows = [];
            foreach ($this->days($employees, $monday, $sunday) as $id => $days) {
                foreach ($days as $date => $d) {
                    try {
                        $this->check($names[$id], $date, $d['mark'], $d);
                    } catch (ValidationException $e) {
                        $errors[] = "{$names[$id]->name}, ".Carbon::parse($date)->format('d/m').': '.$e->errors()['mark'][0];
                    }
                    $rows[] = ['employee_id' => $id, 'date' => $date, 'mark' => $d['mark'], 'custom' => $d['custom'] === null ? null : json_encode($d['custom']), 'fixed' => json_encode($d['fixed'])];
                }
            }
            if ($errors) {
                throw ValidationException::withMessages(['mark' => [...array_slice($errors, 0, 10), ...(count($errors) > 10 ? ['Và '.(count($errors) - 10).' chỗ khác.'] : [])]]);
            }
            TuanThucTe::create(['starts_on' => $monday->format('Y-m-d'), 'finalized_by' => $user->id, 'finalized_at' => now()]);
            foreach (array_chunk($rows, 200) as $chunk) {
                LichThucTe::upsert($chunk, ['employee_id', 'date'], ['mark', 'custom', 'fixed']);
            }
        });
    }

    /** Ký hiệu có hợp với lịch cố định, đơn nghỉ và số buổi bù lễ không. */
    private function check(NhanVien $employee, string $date, string $mark, array $day): void
    {
        $fixed = $day['fixed']['normal'];
        if ($mark === 'custom') {
            $fixed && $this->fail('Ngày này đã có lịch cố định, không nhập giờ khác.');

            return;
        }
        if ($mark === 'full') {
            return;
        }
        $fixed || $this->fail('Ngày này không có lịch cố định nên không cần ghi nghỉ.');
        if (in_array($mark, ['am', 'am_holiday'], true) && count($fixed) < 2) {
            $this->fail('Ngày này không đủ hai buổi để ghi '.self::marks()[$mark].'.');
        }
        foreach (array_diff_key($fixed, self::apply($mark, $day['fixed'], null)['normal']) as $session => $time) {
            isset($day['leave'][$session]) && $this->fail('Buổi '.self::SESSIONS[$session].' đã có đơn nghỉ nên để Cả ngày, web tự tính theo đơn.');
        }
        if ($wanted = self::holidaySessions($mark, $day['fixed'])) {
            $this->checkHoliday($employee, $date, $wanted);
        }
    }

    /** Mỗi ngày lễ được nghỉ bù nhiều nhất hai buổi, trong đúng tháng của ngày lễ. */
    private function checkHoliday(NhanVien $employee, string $date, int $wanted): void
    {
        $month = Carbon::parse($date)->startOfMonth();
        [$from, $to] = [$month->format('Y-m-d'), $month->copy()->endOfMonth()->format('Y-m-d')];
        $holidays = NgayLich::whereBetween('date', [$from, $to])->where('is_holiday', true)->count();
        $holidays || $this->fail('Tháng '.$month->format('m/Y').' không có ngày lễ. Nghỉ bù lễ chỉ dùng trong tháng của ngày lễ.');
        $used = DonTu::active()->where('employee_id', $employee->id)->where('kind', 'comp')->where('source_type', 'holiday')->whereBetween('source_date', [$from, $to])->count();
        $marked = LichThucTe::where('employee_id', $employee->id)->whereBetween('date', [$from, $to])->where('date', '!=', $date)->whereIn('mark', ['holiday', 'am_holiday'])->get();
        $fixed = $marked->contains(fn ($r) => $r->fixed === null) ? $this->fixed(collect([$employee]), $month, $month->copy()->endOfMonth()->startOfDay())[$employee->id] : [];
        $used += $marked->sum(fn ($r) => self::holidaySessions($r->mark, $r->fixed ?? $fixed[$r->date] ?? ['normal' => []]));
        if ($used + $wanted > 2 * $holidays) {
            $this->fail("Tháng này có {$holidays} ngày lễ, được bù ".(2 * $holidays)." buổi; đã dùng {$used} buổi.");
        }
    }

    /** @param int $sessions số buổi của ngày trong lịch cố định; ngày một buổi thì nghỉ bù lễ là nửa ngày */
    public function describe(string $mark, ?array $custom, int $sessions = 2): string
    {
        if ($mark === 'holiday' && $sessions === 1) {
            return KyHieuService::code('holiday', true);
        }

        return $mark === 'custom' ? implode(', ', array_map(fn ($s) => LichLamViec::clock($s[0]).'–'.LichLamViec::clock($s[1]), $custom ?? [])) : self::marks()[$mark];
    }

    /** Như describe, kèm ký hiệu nghỉ của các buổi có đơn. */
    private function describeDay(string $mark, ?array $custom, array $day): string
    {
        $sessions = $day['fixed']['normal'];
        $leave = array_intersect_key($day['leave'], $sessions);
        if (! $leave) {
            return $this->describe($mark, $custom, count($sessions));
        }
        $code = fn (string $key, bool $half) => isset(KyHieuService::items()[$key]) ? KyHieuService::code($key, $half) : 'nghỉ theo đơn';
        if (count($leave) === 2 && count(array_unique($leave)) === 1) {
            return $code(reset($leave), false);
        }
        $works = array_map(fn ($s) => KyHieuService::code($s), array_keys(array_diff_key(self::apply($mark, $day['fixed'], null)['normal'], $leave)));

        return implode(', ', [...$works, ...array_map(fn ($key) => $code($key, true), array_values($leave))]);
    }

    /** @return array<string, array{int, int}> */
    private function times(array $input): array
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
        $slots || $this->fail('Nhập giờ ít nhất một buổi.');

        return $slots;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['mark' => $message]);
    }
}
