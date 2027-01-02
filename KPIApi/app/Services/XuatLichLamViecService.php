<?php

namespace App\Services;

use App\Models\NhanVien;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Chữ trong từng ô của lịch tuần, lịch tháng (dùng cho lịch tháng trên web, bản in, Excel) và file Excel. */
final readonly class XuatLichLamViecService
{
    private const WEEKDAYS = [1 => 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

    // Các kiểu ô trong GhiExcelService::styles().
    private const HEADER = 5;

    private const CELL = 6;

    private const HOLIDAY = 8;

    private const TITLE = 9;

    private const NAME = 10;

    public function __construct(private GhiExcelService $excel) {}

    /**
     * Ký hiệu của một ngày: dòng trên là làm và nghỉ, dòng dưới là trực. Giống cell() trong js/v2lp-kpi-ntb/lich_lam_viec.js.
     *
     * @param  array  $day  một ngày của LichThucTeService::days()
     * @param  bool  $short  lịch tháng ô hẹp: làm cả ngày ghi X, bỏ các chữ giải thích
     * @return array{0: list<array{text: string, key: string|null}>, 1: list<array{text: string, key: string|null}>}
     */
    public static function parts(array $day, bool $short = false): array
    {
        $word = fn (string $text) => ['text' => $text, 'key' => null];
        $mark = fn (string $key, bool $half = false) => ['text' => $short && $key === 'full' ? 'X' : KyHieuService::code($key, $half), 'key' => $key];
        $sessions = count($day['fixed']['normal']);
        $off = array_intersect_key($day['leave'], $day['fixed']['normal'] + $day['slots']);
        $works = array_keys(array_diff_key($day['slots'], $off));
        $known = fn (string $key) => isset(KyHieuService::items()[$key]);

        $top = match (true) {
            $day['mark'] === 'custom' => [$word(app(LichThucTeService::class)->describe('custom', $day['slots']))],
            count($works) === 2 => [$mark($day['after_duty'] && $sessions === 2 ? 'after' : 'full')],
            default => array_map($mark, $works),
        };
        match ($day['mark']) {
            'holiday' => $top[] = $mark('holiday', $sessions < 2),
            'am_holiday' => $top[] = $mark('holiday', true),
            'off' => $top[] = $mark('rest'),
            default => null,
        };
        $whole = count($off) === 2 && count(array_unique($off)) === 1;
        foreach ($whole ? array_slice($off, 0, 1) : $off as $key) {
            $known($key) && $top[] = $mark($key, ! $whole);
        }
        $plain = array_values(array_filter(array_unique($off), fn ($key) => ! $known($key)));
        $top = $top ?: [$plain ? $mark('rest') : $word('-')];

        $below = match ($day['duty']) {
            null => [],
            'leader' => [$word($short ? 'LĐ' : 'trực lãnh đạo')],
            default => [$mark($day['duty'] === 'ward' ? 'ward' : 'duty')],
        };
        if (! $short) {
            $day['after_duty'] && $below[] = $word('ra trực');
            $names = ['off' => 'nghỉ tuần', 'comp_duty' => 'nghỉ bù trực', 'comp_sunday' => 'nghỉ bù Chủ nhật', 'comp_holiday' => 'nghỉ bù lễ', 'comp_unearned' => 'nghỉ bù không được tính'];
            array_push($below, ...array_map(fn ($key) => $word($names[$key] ?? 'nghỉ'), $plain));
        }

        return [$top, $below];
    }

    /** Tổng giờ làm theo lịch, chưa trừ buổi nghỉ. */
    public static function hours(array $days): float
    {
        return round(array_sum(array_map(fn ($d) => array_sum(array_map(fn ($s) => $s[1] - $s[0], $d['slots'])), $days)) / 60, 2);
    }

    /**
     * @param  Collection<int, NhanVien>  $people
     * @param  array<int, array<string, array>>  $schedule  kết quả LichThucTeService::days()
     * @param  list<array{date: string, weekday: int, is_holiday: bool}>  $days
     * @param  list<string>  $titles  tên bảng, rồi các dòng ghi chú bên dưới
     * @return string đường dẫn file tạm
     */
    public function write(string $name, array $titles, Collection $people, array $schedule, array $days, bool $short): string
    {
        $rows = $people->values()->map(fn ($e) => [
            'name' => $e->name, 'group' => $e->workGroup?->name ?? '',
            'cells' => array_map(function ($d) use ($schedule, $e, $short) {
                $day = $schedule[$e->id][$d['date']] ?? null;

                return $day ? implode("\n", array_filter(array_map(fn ($parts) => implode(' ', array_column($parts, 'text')), self::parts($day, $short)))) : '';
            }, $days),
            'tail' => [self::hours($schedule[$e->id])],
        ])->all();

        return $this->excel->write([['name' => $name, 'xml' => $this->sheet($titles, $days, $rows, $short, ['Giờ'])]]);
    }

    /**
     * Trang Excel mỗi người một dòng, mỗi ngày một cột, in vừa khổ A4 ngang.
     *
     * @param  list<string>  $titles  tên bảng, rồi các dòng ghi chú bên dưới
     * @param  list<array{date: string, weekday: int, is_holiday: bool}>  $days
     * @param  list<array{name: string, group: string, cells: list<string>, tail: list<string|int|float>}>  $people
     * @param  bool  $short  cả tháng: cột ngày hẹp, tên cột chỉ ghi ngày
     * @param  list<string>  $tail  tên các cột tổng ở cuối
     */
    public function sheet(array $titles, array $days, array $people, bool $short, array $tail): string
    {
        $rows = '';
        $line = 0;
        $n = count($days);
        $last = $this->excel->column($n + count($tail) + 2);
        $merges = '';
        foreach ($titles as $i => $title) {
            $rows .= $this->row(++$line, [[$title, $i === 0 ? self::TITLE : self::CELL]], $i === 0 || mb_strlen($title) > 150 ? 30 : null);
            $merges .= "<mergeCell ref=\"A{$line}:{$last}{$line}\"/>";
        }
        $head = [['TT', self::HEADER], ['Họ và tên', self::HEADER], ['Chức danh', self::HEADER]];
        foreach ($days as $d) {
            $head[] = [self::WEEKDAYS[$d['weekday']]."\n".Carbon::parse($d['date'])->format($short ? 'd' : 'd/m'), $d['is_holiday'] || $d['weekday'] === 7 ? self::HOLIDAY : self::HEADER];
        }
        $rows .= $this->row(++$line, [...$head, ...array_map(fn ($name) => [$name, self::HEADER], $tail)], 32);
        $header = $line;
        foreach ($people as $i => $p) {
            $rows .= $this->row(++$line, [[$i + 1, self::CELL], [$p['name'], self::NAME], [$p['group'], self::NAME], ...array_map(fn ($v) => [$v, self::CELL], [...$p['cells'], ...$p['tail']])]);
        }
        $cols = '<col min="1" max="1" width="5" customWidth="1"/><col min="2" max="2" width="25" customWidth="1"/><col min="3" max="3" width="14" customWidth="1"/>'
            .'<col min="4" max="'.($n + 3).'" width="'.($short ? 6.5 : 15).'" customWidth="1"/><col min="'.($n + 4).'" max="'.($n + 3 + count($tail)).'" width="8" customWidth="1"/>';
        $below = $header + 1;

        return '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            ."<sheetViews><sheetView workbookViewId=\"0\"><pane xSplit=\"3\" ySplit=\"{$header}\" topLeftCell=\"D{$below}\" activePane=\"bottomRight\" state=\"frozen\"/></sheetView></sheetViews>"
            ."<cols>{$cols}</cols><sheetData>{$rows}</sheetData><mergeCells count=\"".count($titles)."\">{$merges}</mergeCells>"
            .'<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>';
    }

    /** @param list<array{string|int|float, int}> $cells giá trị và kiểu ô */
    private function row(int $number, array $cells, ?int $height = null): string
    {
        $xml = '';
        foreach ($cells as $i => [$value, $style]) {
            $at = $this->excel->column($i).$number;
            $xml .= is_string($value)
                ? "<c r=\"{$at}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".$this->excel->escape($value).'</t></is></c>'
                : "<c r=\"{$at}\" s=\"{$style}\"><v>{$value}</v></c>";
        }

        return "<row r=\"{$number}\"".($height ? " ht=\"{$height}\" customHeight=\"1\"" : '').">{$xml}</row>";
    }
}
