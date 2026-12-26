<?php

namespace App\Services;

use App\Models\CaTruc;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\LuotCham;
use App\Models\NgayLich;
use App\Models\NgoaiLe;
use App\Models\NhanVien;
use App\TinhCong\TinhNgay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Lấy dữ liệu từ database rồi tính công từng ngày. Không ghi gì vào database. */
final readonly class BangCongService
{
    /** @return Collection<int, NhanVien> người còn làm việc trong khoảng này, gồm cả người chưa có mã */
    public function people(Carbon $from, Carbon $to, string $q = ''): Collection
    {
        return NhanVien::with(['department', 'workGroup'])
            ->where(fn ($w) => $w->whereNotNull('hr_id')->orWhereHas('schedules'))
            ->where(fn ($w) => $w->whereNull('hired_on')->orWhereDate('hired_on', '<=', $to))
            ->where(fn ($w) => $w->whereNull('left_on')->orWhereDate('left_on', '>=', $from))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('code', $q)->orWhereLike('name', "%{$q}%")))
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
     * @return array<int, array<string, array>> id nhân viên => ngày => kết quả; bỏ ngày không có gì
     */
    public function days(Collection $employees, Carbon $from, Carbon $to): array
    {
        // Dư một ngày ở hai đầu để đủ ca trực qua đêm.
        [$start, $end] = [$from->copy()->subDay(), $to->copy()->addDay()];
        $dates = [];
        for ($day = $start->copy(); $day <= $end; $day->addDay()) {
            $dates[$day->format('Y-m-d')] = $day->dayOfWeekIso;
        }
        [$first, $last] = [$start->format('Y-m-d'), $end->format('Y-m-d')];

        $ids = $employees->pluck('id');
        $calendar = NgayLich::whereBetween('date', [$first, $last])->get()->keyBy('date');
        $duties = CaTruc::whereIn('employee_id', $ids)->whereBetween('date', [$first, $last])->get()->groupBy('employee_id')->map->pluck('date');
        $exemptions = NgoaiLe::whereIn('employee_id', $ids)->get()->groupBy('employee_id');
        $periods = DotLich::orderByDesc('starts_on')->get();
        $schedules = LichLamViec::whereIn('employee_id', $ids)->get()->groupBy(['employee_id', 'schedule_period_id']);
        $punches = LuotCham::whereIn('code', $employees->pluck('code'))
            ->where('punched_at', '>=', $start)->where('punched_at', '<', $end->copy()->addDay())
            ->toBase()->get(['code', 'punched_at'])->groupBy('code');

        $calculator = new TinhNgay(config('cham_cong.rules'));
        $now = now()->toDateTimeString();
        $result = [];
        foreach ($employees as $e) {
            $days = [];
            foreach ($dates as $date => $weekday) {
                $working = ($e->hired_on === null || $e->hired_on->format('Y-m-d') <= $date) && ($e->left_on === null || $e->left_on->format('Y-m-d') >= $date);
                $period = $periods->first(fn ($p) => $p->starts_on->format('Y-m-d') <= $date);
                $slots = $working && $period ? ($schedules[$e->id][$period->id] ?? collect())->where('weekday', $weekday) : collect();
                $days[$date] = [
                    'normal' => $this->slots($slots, 'normal'),
                    'no_surgery' => $this->slots($slots, 'no_surgery'),
                    'holiday' => $calendar[$date]->is_holiday ?? false,
                    'surgery' => $calendar[$date]->has_surgery ?? null,
                    'duty' => $working && ($duties[$e->id] ?? collect())->contains($date),
                    'exempt' => ($exemptions[$e->id] ?? collect())->filter->covers($date)->flatMap->sessions()->unique()->values()->all(),
                ];
            }
            $rows = $calculator->run($days, ($punches[$e->code] ?? collect())->pluck('punched_at')->all(), $e->dailyPunches(), $now);
            unset($rows[$first], $rows[$last]);
            $result[$e->id] = array_filter($rows, fn ($r) => $r['sessions'] || $r['duty'] || $r['punches']);
        }

        return $result;
    }

    /** @return array<string, array{int, int}> */
    private function slots(Collection $schedules, string $kind): array
    {
        return $schedules->where('kind', $kind)->mapWithKeys(fn ($s) => [$s->session => [$s->starts_min, $s->ends_min]])->all();
    }
}
