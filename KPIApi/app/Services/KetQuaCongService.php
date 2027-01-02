<?php

namespace App\Services;

use App\Models\CaTruc;
use App\Models\ChotThang;
use App\Models\DotLich;
use App\Models\LuotCham;
use App\Models\NgayLich;
use App\Models\TuanThucTe;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Bảng kết quả tính công: mỗi người một dòng, mỗi ngày một ô ký hiệu. Số liệu lấy từ ChotThangService, ở đây không tính lại. */
final readonly class KetQuaCongService
{
    /** Cột tổng => [tên, giải thích]. */
    public const TOTALS = [
        'worked' => ['Ngày làm', 'Số buổi làm đủ lượt chấm, hai buổi là một ngày'], 'hours' => ['Tổng giờ', 'Gồm cả giờ nghỉ được hưởng, không gồm giờ trực'],
        'excess' => ['Vượt', 'Giờ vượt mức chuẩn'], 'shortage' => ['Thiếu', 'Giờ thiếu còn lại so với mức chuẩn'],
        'P' => ['P', 'Ngày nghỉ phép'], 'KL' => ['KL', 'Ngày nghỉ không lương'], 'CD' => ['CD', 'Ngày nghỉ chế độ'], 'other' => ['Khác', 'Ngày nghỉ loại khác: nghỉ tuần, nghỉ bù và loại tự thêm'],
        'duties' => ['Trực', 'Số ca trực đủ lượt chấm'], 'faults' => ['Trễ, sớm', 'Số lần đi trễ, về sớm bị tính lỗi'],
    ];

    /** Ký hiệu riêng của bảng kết quả. */
    public const SIGNS = ['X' => 'làm cả ngày', '?' => 'thiếu lượt chấm', 'V' => 'vắng, chưa có đơn được duyệt', '…' => 'chưa hết giờ', '*' => 'có đi trễ, về sớm bị tính lỗi'];

    private const BAD = ['missing' => '?', 'absent' => 'V'];

    public function __construct(private XuatLichLamViecService $grid, private XuatBangCongService $detail, private GhiExcelService $excel) {}

    /**
     * @param  Collection  $people  kết quả của ChotThangService::people(), chỉ người tính được
     * @return list<array>
     */
    public function rows(Collection $people): array
    {
        return $people->map(function ($p) {
            $faults = array_flip(array_column(array_filter($p['result']['faults'], fn ($f) => in_array($f['level'], ['light', 'heavy'], true)), 'date'));

            return ['employee_id' => $p['employee_id'], 'code' => $p['code'], 'name' => $p['name'], 'department' => $p['department'], 'group' => $p['group'],
                'days' => (object) array_map(fn ($date) => $this->cell($p['days'][$date], isset($faults[$date])), array_combine(array_keys($p['days']), array_keys($p['days']))),
                'totals' => $this->totals($p)];
        })->values()->all();
    }

    /**
     * Ký hiệu của một ngày: dòng trên là các buổi, dòng dưới là ca trực.
     *
     * @return array{lines: list<list<array{text: string, key: string|null, bad: bool}>>, fault: bool}
     */
    private function cell(array $day, bool $fault): array
    {
        $sign = fn (string $text, ?string $key = null, bool $bad = false) => ['text' => $text, 'key' => $key, 'bad' => $bad];
        $mark = fn (string $key, bool $half = false) => $sign(KyHieuService::code($key, $half), $key);
        $known = fn (string $key) => isset(KyHieuService::items()[$key]);
        $status = array_map(fn ($s) => $s['status'] === 'leave' ? "leave:{$s['leave']}" : $s['status'], $day['sessions']);
        ksort($status); // sáng trước, chiều sau

        $top = [];
        $whole = count($status) === 2 && count(array_unique($status)) === 1;
        foreach ($whole ? array_slice($status, 0, 1) : $status as $session => $s) {
            $half = $whole ? '' : '/2';
            $top[] = match (true) {
                $s === 'ok' => $whole ? (($day['after_duty'] ?? false) ? $mark('after') : $sign('X', 'full')) : $mark($session),
                isset(self::BAD[$s]) => $sign(self::BAD[$s].$half, null, true),
                $s === 'pending' => $sign('…'),
                $s === 'holiday' => $mark('holiday', ! $whole),
                $known(substr($s, 6)) => $mark(substr($s, 6), ! $whole),
                default => $sign(KyHieuService::code('rest').$half, 'rest'), // nghỉ tuần, nghỉ bù không có ký hiệu riêng
            };
        }
        // Nghỉ bù lễ xếp trong lịch tuần thì ngày đó không còn buổi phải làm.
        if (($rest = $day['holiday_rest'] ?? 0) && ! in_array('holiday', $status, true)) {
            $top[] = $mark('holiday', $rest === 1);
        }
        $duty = $day['duty'];
        $below = $duty ? [['text' => KyHieuService::code($key = ($duty['role'] ?? '') === 'ward' ? 'ward' : 'duty').match ($duty['status']) {
            'missing', 'absent' => self::BAD[$duty['status']], 'pending' => '…', default => '',
        }, 'key' => $key, 'bad' => isset(self::BAD[$duty['status']])]] : [];

        return ['lines' => [$top, $below], 'fault' => $fault];
    }

    /** @return array<string, int|float|null> theo thứ tự của TOTALS; null là chưa kết luận */
    private function totals(array $p): array
    {
        $r = $p['result'];
        $hours = fn (?int $minutes) => $minutes === null ? null : round($minutes / 60, 2);
        $leaves = $r['leaves'];
        $worked = array_sum(array_map(fn ($d) => count(array_filter($d['sessions'], fn ($s) => $s['status'] === 'ok')), $p['days']));

        return ['worked' => $worked / 2, 'hours' => $hours($r['total']), 'excess' => $hours($r['excess']), 'shortage' => $hours($r['shortage_left']),
            'P' => ($leaves['P'] ?? 0) / 2, 'KL' => ($leaves['KL'] ?? 0) / 2, 'CD' => ($leaves['CD'] ?? 0) / 2,
            'other' => array_sum(array_diff_key($leaves, ['P' => 1, 'KL' => 1, 'CD' => 1])) / 2,
            'duties' => array_sum($r['duties']), 'faults' => $r['light'] + $r['heavy']];
    }

    /** @return array<string, array{string, string}> tên cột theo ký hiệu đang dùng trong Quy tắc ghi */
    public function columns(): array
    {
        return array_replace(self::TOTALS, array_map(fn ($key) => [KyHieuService::code($key), 'Số ngày: '.KyHieuService::items()[$key]['name']], ['P' => 'P', 'KL' => 'KL', 'CD' => 'CD']));
    }

    /** @return list<array{date: string, weekday: int, is_holiday: bool}> */
    public function days(Carbon $first): array
    {
        $last = $first->copy()->endOfMonth()->startOfDay();
        $holidays = NgayLich::whereBetween('date', [$first->format('Y-m-d'), $last->format('Y-m-d')])->where('is_holiday', true)->pluck('date')->all();
        $days = [];
        for ($day = $first->copy(); $day <= $last; $day->addDay()) {
            $days[] = ['date' => $day->format('Y-m-d'), 'weekday' => $day->dayOfWeekIso, 'is_holiday' => in_array($day->format('Y-m-d'), $holidays, true)];
        }

        return $days;
    }

    /**
     * Dữ liệu đã dùng để tính, chỉ của những người trong bảng.
     *
     * @return array{periods: list<array{name: string, from: string}>, weeks: int, open_weeks: list<string>, duties: int, punches: int}
     */
    public function sources(Carbon $first, Collection $people): array
    {
        $last = $first->copy()->endOfMonth()->startOfDay();
        $range = [$first->format('Y-m-d'), $last->format('Y-m-d')];
        $periods = DotLich::where('starts_on', '<=', $last)->orderByDesc('starts_on')->get();
        // Các đợt bắt đầu trong tháng, và đợt đang áp dụng vào đầu tháng.
        $used = $periods->filter(fn ($p) => $p->starts_on > $first)->concat($periods->filter(fn ($p) => $p->starts_on <= $first)->take(1))->reverse();

        return [
            'periods' => $used->map(fn ($p) => ['name' => $p->name, 'from' => $p->starts_on->format('Y-m-d')])->values()->all(),
            'weeks' => TuanThucTe::whereBetween('starts_on', [$first->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'), $range[1]])->count(),
            'open_weeks' => TuanThucTe::open($first, $last),
            'duties' => CaTruc::where('role', '!=', 'leader')->whereIn('employee_id', $people->pluck('employee_id'))->whereBetween('date', $range)->count(),
            'punches' => LuotCham::whereIn('code', $people->pluck('code'))->where('punched_at', '>=', $first)->where('punched_at', '<', $last->copy()->addDay())->count(),
        ];
    }

    /** @return string đường dẫn file tạm: trang Kết quả, rồi các trang chi tiết như file của bảng công tháng */
    public function export(Carbon $first, ?ChotThang $closing, Collection $people): string
    {
        $days = $this->days($first);
        $rows = array_map(fn ($r) => [
            'name' => $r['name'], 'group' => $r['group'] ?? '',
            'cells' => array_map(fn ($d) => $this->text($r['days']->{$d['date']} ?? null), $days),
            'tail' => array_map(fn ($v) => $v ?? '…', array_values($r['totals'])),
        ], $this->rows($people->whereNotNull('result')));
        $titles = ['KẾT QUẢ TÍNH CÔNG THÁNG '.$first->format('m/Y'), XuatBangCongService::state($closing), $this->legend()];

        return $this->excel->write([
            ['name' => 'Kết quả', 'xml' => $this->grid->sheet($titles, $days, $rows, true, array_column($this->columns(), 0))],
            ...$this->detail->sheets($first, $closing, $people),
        ]);
    }

    private function text(?array $cell): string
    {
        return $cell === null ? '' : implode("\n", array_filter(array_map(fn ($line) => implode(' ', array_column($line, 'text')), $cell['lines']))).($cell['fault'] ? '*' : '');
    }

    public function legend(): string
    {
        $marks = array_filter(KyHieuService::items(), fn ($i, $key) => ! in_array($key, ['full', 'rest'], true) && $i['code'] !== $i['name'], ARRAY_FILTER_USE_BOTH);

        return implode('; ', [...array_map(fn ($text, $sign) => "{$sign}: {$text}", self::SIGNS, array_keys(self::SIGNS)), ...array_map(fn ($i) => "{$i['code']}: ".mb_strtolower($i['name']), array_values($marks)), 'thêm /2 là một buổi']).'.';
    }
}
