<?php

namespace App\Services;

use App\Models\CaTruc;
use App\Models\ChamBu;
use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\NgayLich;
use App\Models\NgoaiLe;
use App\Models\NhanVien;
use App\Models\PhanHoi;
use App\TinhCong\TinhNgay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Lấy dữ liệu từ database rồi tính công từng ngày. Không ghi gì vào database. */
final readonly class BangCongService
{
    public function __construct(private MocTreService $faultRules) {}

    /** @return Collection<int, NhanVien> người còn làm việc trong khoảng này, gồm cả người chưa có mã */
    public function people(Carbon $from, Carbon $to, string $q = ''): Collection
    {
        return NhanVien::with(['department', 'workGroup'])
            ->where(fn ($w) => $w->whereNull('hired_on')->orWhereDate('hired_on', '<=', $to))
            ->where(fn ($w) => $w->whereNull('left_on')->orWhereDate('left_on', '>=', $from))
            ->when($q !== '', fn ($b) => $b->matching($q))
            ->orderByRaw('hr_id is null')->orderBy('hr_id')->orderBy('id')->get();
    }

    /** @return list<string> thứ Sáu chưa đánh dấu mổ hay không mổ */
    public function unmarkedFridays(Carbon $from, Carbon $to): array
    {
        $marked = NgayLich::whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->whereNotNull('has_surgery')->pluck('date')->all();
        $fridays = [];
        for ($day = $from->copy(); $day <= $to; $day->addDay()) {
            if ($day->isFriday() && ! in_array($day->format('Y-m-d'), $marked, true)) {
                $fridays[] = $day->format('Y-m-d');
            }
        }

        return $fridays;
    }

    /**
     * @param  Collection<int, NhanVien>  $employees  người có mã chấm công
     * @param  DonTu|null  $pretend  đơn đang chờ, tính thử như đã duyệt
     * @return array<int, array<string, array>> id nhân viên => ngày => kết quả; bỏ ngày không có gì
     */
    public function days(Collection $employees, Carbon $from, Carbon $to, ?DonTu $pretend = null): array
    {
        $ids = $employees->pluck('id');
        $range = [$from->format('Y-m-d'), $to->format('Y-m-d')];
        $requests = $this->approved($ids, $from, $to, $pretend);
        $inRange = fn (string $date) => $date >= $range[0] && $date <= $range[1];
        // Buổi nghỉ bù chỉ được cộng khi đã làm ca được bù, nên phải tính cả ngày của ca đó.
        $sources = $requests->flatten()->where('kind', 'comp')->filter(fn ($r) => $inRange($r->date))->pluck('source_date');
        // Dư một ngày ở hai đầu để đủ ca trực qua đêm.
        $start = Carbon::parse(min([$range[0], ...$sources]))->subDay();
        $end = Carbon::parse(max([$range[1], ...$sources]))->addDay();
        $dates = [];
        for ($day = $start->copy(); $day <= $end; $day->addDay()) {
            $dates[$day->format('Y-m-d')] = $day->dayOfWeekIso;
        }
        [$first, $last] = [$start->format('Y-m-d'), $end->format('Y-m-d')];

        $calendar = NgayLich::whereBetween('date', [$first, $last])->get()->keyBy('date');
        $duties = CaTruc::where('role', '!=', 'leader')->whereIn('employee_id', $ids)->whereBetween('date', [$first, $last])->get()->groupBy('employee_id')->map->pluck('role', 'date');
        $exemptions = NgoaiLe::whereIn('employee_id', $ids)->get()->groupBy('employee_id');
        $periods = DotLich::orderByDesc('starts_on')->get();
        $schedules = LichLamViec::whereIn('employee_id', $ids)->get()->groupBy(['employee_id', 'schedule_period_id']);
        $weekly = LichThucTeService::finalized($ids, $first, $last);
        $punches = LuotCham::whereIn('code', $employees->pluck('code'))
            ->leftJoin('punch_corrections as fix', fn ($j) => $j->on('fix.punch_id', '=', 'punches.id')->whereNull('fix.cancelled_at'))
            ->where('punches.punched_at', '>=', $start)->where('punches.punched_at', '<', $end->copy()->addDay())
            ->toBase()->get(['code', 'punches.punched_at as original_at', 'fix.punched_at as fixed_at'])->groupBy('code');
        $added = ChamBu::active()->whereNull('punch_id')->whereIn('employee_id', $ids)->where('punched_at', '>=', $start)->where('punched_at', '<', $end->copy()->addDay())
            ->toBase()->get(['employee_id', 'punched_at'])->groupBy('employee_id')->map->pluck('punched_at');

        $waived = PhanHoi::where('decision', 'waived')->whereIn('employee_id', $ids)->whereBetween('date', $range)->toBase()->get(['employee_id', 'date', 'session', 'kind'])->groupBy('employee_id');

        $faultRules = ['late' => $this->faultRules->history('late'), 'early' => $this->faultRules->history('early')];
        $credited = array_map(fn ($date) => [...KyHieuService::paidOn($date), 'comp_sunday'], array_combine(array_keys($dates), array_keys($dates)));
        $calculator = new TinhNgay(config('cham_cong.rules'));
        $now = now()->toDateTimeString();
        $result = [];
        foreach ($employees as $e) {
            $days = [];
            $mine = ($requests[$e->id] ?? collect())->groupBy('kind');
            $on = fn (string $kind, string $date) => ($mine[$kind] ?? collect())->where('date', $date);
            [$long, $rests] = ($mine['leave'] ?? collect())->concat($mine['comp'] ?? [])->partition(fn ($r) => $r->ends_on !== null);
            $rests = $rests->groupBy('date');
            foreach ($dates as $date => $weekday) {
                $working = ($e->hired_on === null || $e->hired_on->format('Y-m-d') <= $date) && ($e->left_on === null || $e->left_on->format('Y-m-d') >= $date);
                $period = $periods->first(fn ($p) => $p->starts_on->format('Y-m-d') <= $date);
                $slots = $working && $period ? ($schedules[$e->id][$period->id] ?? collect())->where('weekday', $weekday) : collect();
                $slots = ['normal' => $this->slots($slots, 'normal'), 'no_surgery' => $this->slots($slots, 'no_surgery')];
                if ($working && $row = $weekly[$e->id][$date] ?? null) {
                    $slots = LichThucTeService::apply($row->mark, $row->fixed, $row->custom);
                }
                $days[$date] = [
                    ...$slots,
                    'holiday' => $calendar[$date]->is_holiday ?? false,
                    'surgery' => $calendar[$date]->has_surgery ?? null,
                    'duty' => $working && isset($duties[$e->id][$date]),
                    'exempt' => ($exemptions[$e->id] ?? collect())->filter->covers($date)->flatMap->sessions()
                        ->concat($on('exempt', $date)->where('fault', 'late')->pluck('session'))->unique()->values()->all(),
                    'late_rules' => MocTreService::on('late', $date, $faultRules['late']),
                    'early_rules' => MocTreService::on('early', $date, $faultRules['early']),
                    'exempt_early' => $on('exempt', $date)->where('fault', 'early')->pluck('session')->all(),
                    'leaves' => $this->leaves($rests[$date] ?? collect(), $calendar[$date]->is_holiday ?? false ? null : $long->first(fn ($r) => $r->date <= $date && $r->ends_on >= $date)),
                    'credited' => $credited[$date],
                    'overtimes' => $on('overtime', $date)->map(fn ($r) => [$r->starts_min, $r->ends_min])->values()->all(),
                ];
            }
            $corrections = ($mine['punch'] ?? collect())->whereBetween('date', [$first, $last])->sortBy('starts_min');
            // Lượt thêm gồm đơn bổ sung giờ đã duyệt và chấm bù; lượt được chỉnh thì tính theo giờ mới.
            $extra = $corrections->map(fn ($r) => "{$r->date} ".LichLamViec::clock($r->starts_min).':00')->concat($added[$e->id] ?? [])->sort();
            $machine = $punches[$e->code] ?? collect();
            $edits = $machine->whereNotNull('fixed_at');
            $times = $machine->map(fn ($p) => $p->fixed_at ?? $p->original_at)->concat($extra)->sort()->values()->all();
            $rows = $calculator->run($days, $times, $e->dailyPunches(), $now);
            foreach ($rows as $date => $row) {
                $rows[$date]['corrections'] = $extra->filter(fn ($at) => str_starts_with($at, $date))->map(fn ($at) => substr($at, 11, 5))->values()->all();
                $rows[$date]['edits'] = $edits->filter(fn ($p) => str_starts_with($p->fixed_at, $date))->map(fn ($p) => substr($p->original_at, 11, 5).' → '.substr($p->fixed_at, 11, 5))->values()->all();
                // Chỉ để ghi ký hiệu: loại ca trực, ra trực có làm chiều, số buổi nghỉ bù lễ xếp trong lịch tuần.
                $row['duty'] && $rows[$date]['duty']['role'] = $duties[$e->id][$date];
                $rows[$date]['after_duty'] = count($row['sessions']) === 2 && $row['sessions']['pm']['status'] === 'ok' && ($days[Carbon::parse($date)->subDay()->format('Y-m-d')]['duty'] ?? false);
                $week = $weekly[$e->id][$date] ?? null;
                $rows[$date]['holiday_rest'] = $week ? LichThucTeService::holidaySessions($week->mark, $week->fixed) : 0;
            }
            // Lần được không ghi nhận vẫn giữ số phút và tên mức, chỉ không tính lỗi.
            foreach ($waived[$e->id] ?? [] as $w) {
                if (in_array($rows[$w->date]['sessions'][$w->session]["{$w->kind}_level"] ?? null, ['light', 'heavy'], true)) {
                    $rows[$w->date]['sessions'][$w->session]["{$w->kind}_level"] = 'waived';
                }
            }
            $rows = $this->dropUnearned($rows, $mine['comp'] ?? collect());
            $result[$e->id] = array_filter($rows, fn ($r, $date) => $inRange($date) && ($r['sessions'] || $r['duty'] || $r['punches'] || $r['overtime'] || $r['holiday_rest']), ARRAY_FILTER_USE_BOTH);
        }

        return $result;
    }

    /** Số buổi nghỉ bù một ngày công sinh ra. Ca chưa diễn ra thì tạm tính là có. */
    public static function earned(array $row, string $type): int
    {
        $worked = fn (?array $part) => in_array($part['status'] ?? '', ['ok', 'pending'], true);

        return match ($type) {
            'duty' => $worked($row['duty']) ? 1 : 0,
            'sunday' => $worked($row['sessions']['pm'] ?? null) ? 1 : 0,
            'holiday' => count(array_filter($row['sessions'], $worked)),
        };
    }

    /** @return Collection<int, Collection<int, DonTu>> đơn đã duyệt, theo id nhân viên */
    private function approved(Collection $ids, Carbon $from, Carbon $to, ?DonTu $pretend): Collection
    {
        // Lấy đủ tháng để biết một ca được bù bao nhiêu buổi; dư hai ngày cho ca trực cuối tháng trước.
        $range = [$from->copy()->startOfMonth()->subDays(2)->format('Y-m-d'), $to->copy()->endOfMonth()->addDays(2)->format('Y-m-d')];

        return DonTu::where('status', 'approved')->whereIn('employee_id', $ids)->overlaps(...$range)->orderBy('id')->get()
            ->concat($pretend ? [$pretend] : [])->groupBy('employee_id');
    }

    /** @return array<string, string> buổi => loại nghỉ; nghỉ dài ngày thì cả hai buổi, không tính ngày lễ */
    private function leaves(Collection $sessions, ?DonTu $long): array
    {
        return $sessions->mapWithKeys(fn ($r) => [$r->session => $r->leaveCode()])->all() + ($long ? array_fill_keys(['am', 'pm'], $long->leaveCode()) : []);
    }

    /** Buổi nghỉ bù mà ca được bù không làm, hoặc đã bù đủ số buổi, thì không cộng giờ. */
    private function dropUnearned(array $rows, Collection $compensations): array
    {
        foreach ($compensations->groupBy(fn ($r) => "{$r->source_type} {$r->source_date}") as $entries) {
            $source = $rows[$entries[0]->source_date] ?? null;
            foreach ($entries->values()->slice($source ? self::earned($source, $entries[0]->source_type) : 0) as $entry) {
                if ($source && ($rows[$entry->date]['sessions'][$entry->session]['status'] ?? '') === 'leave') {
                    $session = &$rows[$entry->date]['sessions'][$entry->session];
                    $rows[$entry->date]['work_minutes'] -= $session['minutes'];
                    $session = ['minutes' => 0, 'leave' => 'comp_unearned'] + $session;
                    unset($session);
                    $rows[$entry->date]['notes'][] = 'comp_unearned';
                }
            }
        }

        return $rows;
    }

    /** @return array<string, array{int, int}> */
    private function slots(Collection $schedules, string $kind): array
    {
        return $schedules->where('kind', $kind)->mapWithKeys(fn ($s) => [$s->session => [$s->starts_min, $s->ends_min]])->all();
    }
}
