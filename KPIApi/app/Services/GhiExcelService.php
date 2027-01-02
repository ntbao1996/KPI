<?php

namespace App\Services;

use DateTimeImmutable;
use RuntimeException;
use ZipArchive;

/** Ghi file .xlsx đơn giản: mỗi sheet có các dòng tiêu đề, một dòng tên cột và dữ liệu. */
final class GhiExcelService
{
    // Thứ tự các kiểu trong styles.xml.
    private const HEADER = 1;

    private const TITLE = 2;

    private const DATE = 3;

    private const TEXT = 4;

    /**
     * Ô là số thì ghi dạng số, DateTimeImmutable thì ghi dạng ngày, còn lại là chữ. Chữ không bao giờ thành công thức.
     *
     * @param  list<array{name: string, titles: list<string>, columns: array<string, int>, rows: list<list<mixed>>}|array{name: string, xml: string}>  $sheets  columns: tên cột => độ rộng; xml: trang tự dựng
     * @return string đường dẫn file tạm
     */
    public function write(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được file Excel tạm.');
        }
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $types = $list = $links = '';
        foreach ($sheets as $i => $sheet) {
            $n = $i + 1;
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", "{$xml}<worksheet xmlns=\"{$main}\">".($sheet['xml'] ?? $this->sheet($sheet)).'</worksheet>');
            $types .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $list .= '<sheet name="'.$this->escape($sheet['name'])."\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $links .= "<Relationship Id=\"rId{$n}\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
        }
        $zip->addFromString('[Content_Types].xml', "{$xml}<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            ."<Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>{$types}</Types>");
        $zip->addFromString('_rels/.rels', "{$xml}<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/workbook.xml', "{$xml}<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets>{$list}</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', "{$xml}<Relationships xmlns=\"{$package}/relationships\">{$links}<Relationship Id=\"rIdStyles\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>");
        $zip->addFromString('xl/styles.xml', $xml.$this->styles($main));
        if (! $zip->close()) {
            throw new RuntimeException('Không ghi được file Excel.');
        }

        return $path;
    }

    private function sheet(array $sheet): string
    {
        $row = 0;
        $rows = '';
        foreach ($sheet['titles'] as $title) {
            $rows .= $this->row(++$row, [$title], self::TITLE);
        }
        $header = $row === 0 ? 1 : $row + 2; // chừa một dòng trống dưới tiêu đề
        $rows .= $this->row($header, array_keys($sheet['columns']), self::HEADER);
        foreach ($sheet['rows'] as $i => $cells) {
            $rows .= $this->row($header + 1 + $i, $cells);
        }
        $widths = '';
        foreach (array_values($sheet['columns']) as $i => $width) {
            $n = $i + 1;
            $widths .= "<col min=\"{$n}\" max=\"{$n}\" width=\"{$width}\" customWidth=\"1\"/>";
        }
        $below = $header + 1;
        $end = $this->column(count($sheet['columns']) - 1).($header + max(1, count($sheet['rows'])));

        return "<sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"{$header}\" topLeftCell=\"A{$below}\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>"
            ."<cols>{$widths}</cols><sheetData>{$rows}</sheetData><autoFilter ref=\"A{$header}:{$end}\"/>";
    }

    private function row(int $number, array $cells, ?int $style = null): string
    {
        $xml = '';
        foreach (array_values($cells) as $i => $value) {
            $at = $this->column($i).$number;
            $xml .= match (true) {
                $value === null || $value === '' => '',
                $value instanceof DateTimeImmutable => "<c r=\"{$at}\" s=\"".self::DATE.'"><v>'.$this->serial($value).'</v></c>',
                is_int($value) || is_float($value) => "<c r=\"{$at}\" s=\"".($style ?? 0)."\"><v>{$value}</v></c>",
                default => "<c r=\"{$at}\" s=\"".($style ?? self::TEXT).'" t="inlineStr"><is><t xml:space="preserve">'.$this->escape((string) $value).'</t></is></c>',
            };
        }

        return "<row r=\"{$number}\">{$xml}</row>";
    }

    /** Số thứ tự ngày của Excel. */
    private function serial(DateTimeImmutable $date): int
    {
        return (int) (new DateTimeImmutable('1899-12-30'))->diff(new DateTimeImmutable($date->format('Y-m-d')))->days;
    }

    public function column(int $index): string
    {
        return ($index >= 26 ? chr(64 + intdiv($index, 26)) : '').chr(65 + $index % 26);
    }

    /** Bỏ các ký tự điều khiển mà XML không nhận. */
    public function escape(string $text): string
    {
        return htmlspecialchars(preg_replace('/[^\P{Cc}\t\n]/u', '', $text) ?? '', ENT_XML1 | ENT_QUOTES);
    }

    private function styles(string $namespace): string
    {
        $line = '<left style="thin"><color rgb="FFC9D3DB"/></left><right style="thin"><color rgb="FFC9D3DB"/></right><top style="thin"><color rgb="FFC9D3DB"/></top><bottom style="thin"><color rgb="FFC9D3DB"/></bottom><diagonal/>';

        $black = str_replace('FFC9D3DB', 'FF000000', $line);
        $center = '<alignment horizontal="center" vertical="center" wrapText="1"/></xf>';

        return "<styleSheet xmlns=\"{$namespace}\"><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"dd/mm/yyyy\"/></numFmts>"
            .'<fonts count="5"><font><sz val="11"/><name val="Times New Roman"/></font><font><b/><sz val="11"/><name val="Times New Roman"/></font><font><b/><sz val="14"/><name val="Times New Roman"/></font>'
            .'<font><b/><sz val="18"/><color rgb="FFFF0000"/><name val="Times New Roman"/></font><font><b/><sz val="11"/><color rgb="FFFF0000"/><name val="Times New Roman"/></font></fonts>'
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE8F1F7"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFFF00"/></patternFill></fill></fills>'
            ."<borders count=\"3\"><border><left/><right/><top/><bottom/><diagonal/></border><border>{$line}</border><border>{$black}</border></borders>"
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="11">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            // Các kiểu của lịch trực, dùng trong FileLichTruc: đậm, thường, ngày mổ, ngày lễ, tên bảng.
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1">'.$center
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="2" xfId="0" applyBorder="1" applyAlignment="1">'.$center
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="2" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1">'.$center
            .'<xf numFmtId="0" fontId="4" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1">'.$center
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1">'.$center
            // Tên người trong lịch làm việc: như ô thường nhưng căn trái.
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="2" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'</cellXfs></styleSheet>';
    }
}
