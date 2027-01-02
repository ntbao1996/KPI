<?php

namespace App\LichTruc;

use App\Models\CaTruc;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Services\GhiExcelService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** File Excel lịch trực theo mẫu của bệnh viện: ngày nằm ngang, hai khối 1–15 và 16–cuối tháng. Xuất ra rồi nạp lại được. */
final readonly class FileLichTruc
{
    // Thứ tự các kiểu trong GhiExcelService.
    private const BOLD = 5;

    private const PLAIN = 6;

    private const SURGERY = 7;

    private const HOLIDAY = 8;

    private const TITLE = 9;

    private const LABELS = ['leader' => 'BS. Trực Lãnh Đạo', 'specialist' => 'BS. Trực chuyên môn', 'nurse' => 'ĐDưỡng TRỰC', 'guard' => 'Bảo vệ TRỰC', 'ward' => 'TRỰC KHOA'];

    private const WEEKDAYS = [1 => 'THỨ 2', 'THỨ 3', 'THỨ 4', 'THỨ 5', 'THỨ 6', 'THỨ 7', 'CN'];

    public function __construct(private GhiExcelService $writer) {}

    /** @param  bool  $blank  file mẫu: để trống người trực, kèm trang tên nhân viên */
    public function write(Carbon $first, bool $blank): string
    {
        $last = $first->copy()->endOfMonth();
        $range = [$first->format('Y-m-d'), $last->format('Y-m-d')];
        $people = NhanVien::with(['department:id,name', 'workGroup:id,name'])->orderBy('name')->get();
        $short = TenGon::of($people);
        $duties = $blank ? collect() : CaTruc::whereBetween('date', $range)->orderBy('id')->get()->groupBy([fn ($d) => (int) substr($d->date, 8), 'role']);
        $sheets = [['name' => 'Lịch trực', 'xml' => $this->sheet($first, $duties, NgayLich::whereBetween('date', $range)->get()->keyBy(fn ($d) => (int) substr($d->date, 8)), $short, $blank)]];
        if ($blank) {
            $sheets[] = ['name' => 'Tên nhân viên', 'titles' => ['Ghi tên ở cột đầu vào trang Lịch trực, mỗi ô một người. Giữ nguyên hàng ngày và cột tên loại trực.'],
                'columns' => ['Ghi trong lịch' => 26, 'Họ và tên' => 30, 'Khoa/phòng' => 32, 'Chức danh' => 28],
                'rows' => $people->filter(fn ($p) => $p->left_on === null || $p->left_on >= $first)->map(fn ($p) => [$short[$p->id], $p->name, $p->department?->name, $p->job_title ?? $p->workGroup?->name])->values()->all()];
        }

        return $this->writer->write($sheets);
    }

    private function sheet(Carbon $first, Collection $duties, Collection $marks, array $short, bool $blank): string
    {
        $days = $first->daysInMonth;
        $month = $first->format('m/Y');
        $rows = '';
        $merges = ['A1:Q1'];
        $line = 1;
        $add = function (array $cells, ?int $height = null) use (&$rows, &$line) {
            $xml = '';
            foreach ($cells as $i => [$text, $style]) {
                $at = $this->writer->column($i).$line;
                $xml .= $text === null ? "<c r=\"{$at}\" s=\"{$style}\"/>" : "<c r=\"{$at}\" s=\"{$style}\" t=\"inlineStr\"><is><t>".$this->writer->escape($text).'</t></is></c>';
            }
            $rows .= "<row r=\"{$line}\"".($height ? " ht=\"{$height}\" customHeight=\"1\"" : '').">{$xml}</row>";
            $line++;
        };
        $add([["LỊCH TRỰC THÁNG {$month} ({$first->format('d/m/Y')} - {$first->copy()->endOfMonth()->format('d/m/Y')})", self::TITLE]], 32);
        foreach ([[1, 15], [16, $days]] as [$from, $to]) {
            $line++;
            $list = range($from, $to);
            $add([['NGÀY', self::BOLD], ...array_map(fn ($d) => [sprintf('%02d/%s', $d, $first->format('m')), self::BOLD], $list)], 20);
            $add([['THỨ', self::BOLD], ...array_map(fn ($d) => [self::WEEKDAYS[$first->copy()->day($d)->dayOfWeekIso], ($marks[$d]->is_holiday ?? false) ? self::HOLIDAY : (($marks[$d]->has_surgery ?? false) ? self::SURGERY : self::PLAIN)], $list)], 20);
            foreach (self::LABELS as $role => $label) {
                // Trực khoa không phải tháng nào cũng có.
                if ($role === 'ward' && ! $blank && $duties->every(fn ($roles) => ! isset($roles['ward']))) {
                    continue;
                }
                $names = array_map(fn ($d) => ($duties[$d][$role] ?? collect())->map(fn ($x) => TenGon::forRole($short[$x->employee_id], $role))->values()->all(), $list);
                $lines = max($role === 'nurse' ? 3 : 1, ...array_map('count', $names));
                $lines > 1 && $merges[] = "A{$line}:A".($line + $lines - 1);
                for ($i = 0; $i < $lines; $i++) {
                    $add([[$i === 0 ? $label : null, self::BOLD], ...array_map(fn ($n) => [$n[$i] ?? null, self::PLAIN], $names)], $role === 'nurse' && ! array_filter($names, fn ($n) => mb_strlen($n[$i] ?? '') > 12) ? 20 : 34);
                }
            }
        }
        $merges = implode('', array_map(fn ($m) => "<mergeCell ref=\"{$m}\"/>", $merges));

        return '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews>'
            ."<cols><col min=\"1\" max=\"1\" width=\"14\" customWidth=\"1\"/><col min=\"2\" max=\"17\" width=\"13\" customWidth=\"1\"/></cols><sheetData>{$rows}</sheetData>"
            .'<mergeCells count="'.substr_count($merges, '<mergeCell ')."\">{$merges}</mergeCells><printOptions horizontalCentered=\"1\"/>"
            .'<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="1"/>';
    }
}
