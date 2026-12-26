<?php

namespace App\Services;

use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\TinhCong\TinhThang;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Tính công tháng dương lịch từ kết quả từng ngày. Không ghi gì vào database. */
final readonly class BangCongThangService
{
    public function __construct(private BangCongService $daily) {}

    /**
     * Chỉ tính đơn đã duyệt đủ cấp. requests_pending là số đơn trong tháng còn chờ duyệt.
     *
     * @param  Collection<int, NhanVien>  $employees  người có mã chấm công
     * @return array<int, array{month: array, days: array}> theo id nhân viên
     */
    public function months(Collection $employees, Carbon $first): array
    {
        $last = $first->copy()->endOfMonth()->startOfDay();
        [$from, $to] = [$first->format('Y-m-d'), $last->format('Y-m-d')];
        $holidays = NgayLich::whereBetween('date', [$from, $to])->where('is_holiday', true)->pluck('date')->all();
        $calculator = new TinhThang(config('cham_cong.rules'));
        $scheduledFrom = $this->scheduledFrom();

        $ids = $employees->pluck('id');
        $choices = DonTu::where('status', 'approved')->whereIn('employee_id', $ids)->whereBetween('date', [$from, $to])
            ->where(fn ($w) => $w->where('kind', 'holiday')->orWhere('source_type', 'holiday'))->get()->groupBy('employee_id');
        $pending = DonTu::whereIn('status', DonTu::WAITING)->whereIn('employee_id', $ids)->whereBetween('date', [$from, $to])
            ->selectRaw('employee_id, count(*) as total')->groupBy('employee_id')->pluck('total', 'employee_id');

        $result = [];
        foreach ($this->daily->days($employees, $first, $last) as $id => $days) {
            $e = $employees->firstWhere('id', $id);
            [$hired, $left] = [$e->hired_on?->format('Y-m-d'), $e->left_on?->format('Y-m-d')];
            $open = $this->openReasons($days, max($from, $hired ?? $from), min($to, $left ?? $to), $scheduledFrom);
            $month = $calculator->run($days, $calculator->standard($from, $to, $holidays, $hired, $left), $holidays,
                ($choices[$id] ?? collect())->mapWithKeys(fn ($r) => $r->kind === 'holiday' ? [$r->date => 'overtime'] : [$r->source_date => 'comp'])->all(), conclude: ! $open);
            $result[$id] = ['month' => $month + ['open' => $open, 'requests_pending' => (int) ($pending[$id] ?? 0)], 'days' => $days];
        }

        return $result;
    }

    /**
     * Vì sao chưa kết luận vượt, thiếu và điểm trừ.
     *
     * @return list<string> unfinished: tháng chưa hết; no_schedule: có ngày chưa có đợt lịch
     */
    private function openReasons(array $days, string $from, string $to, ?string $scheduledFrom): array
    {
        $pending = array_filter($days, fn ($d) => ($d['duty']['status'] ?? '') === 'pending' || in_array('pending', array_column($d['sessions'], 'status'), true));

        return [
            ...($to >= today()->format('Y-m-d') || $pending ? ['unfinished'] : []),
            ...($scheduledFrom === null || $scheduledFrom > $from ? ['no_schedule'] : []),
        ];
    }

    private function scheduledFrom(): ?string
    {
        return DotLich::orderBy('starts_on')->first()?->starts_on->format('Y-m-d');
    }
}
