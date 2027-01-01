<?php

namespace App\NhanSu;

use RuntimeException;
use XMLReader;
use ZipArchive;

/** Đọc một trang tính .xlsx thành các dòng theo tên cột. Dòng có chữ đầu tiên là dòng tên cột. */
final class DocBangExcel
{
    private const MAX_BYTES = 300 * 1024 * 1024;

    private ZipArchive $zip;

    /** @var list<string> */
    private array $strings = [];

    private function __construct(string $path)
    {
        $this->zip = new ZipArchive;
        $this->zip->open($path, ZipArchive::RDONLY) === true || throw new RuntimeException('File Excel bị lỗi, không mở được.');
    }

    /**
     * Lấy trang tính đầu tiên có cột $column.
     *
     * @return list<array<string, string>> chỉ gồm các cột trong $fields
     */
    public static function read(string $content, string $column, array $fields): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            file_put_contents($path, $content);
            $file = new self($path);
            try {
                return $file->rows($column, $fields);
            } finally {
                $file->zip->close();
            }
        } finally {
            @unlink($path);
        }
    }

    /** @return list<array<int, array<int, string>>> mỗi trang tính: số dòng => số cột, tính từ 0 => chữ trong ô */
    public static function grids(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            file_put_contents($path, $content);
            $file = new self($path);
            try {
                $file->strings = $file->sharedStrings();

                return array_map($file->grid(...), $file->sheets());
            } finally {
                $file->zip->close();
            }
        } finally {
            @unlink($path);
        }
    }

    private function grid(string $path): array
    {
        [$rows, $at, $next] = [[], -1, 0];
        $xml = $this->open($path) ?? throw new RuntimeException('File Excel thiếu trang tính.');
        while ($xml->read()) {
            if ($xml->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($xml->localName === 'row') {
                $at = ((int) $xml->getAttribute('r') ?: $at + 2) - 1;
                $next = 0;
            } elseif ($xml->localName === 'c') {
                $column = $this->columnIndex((string) $xml->getAttribute('r')) ?? $next;
                $next = $column + 1;
                $value = trim($this->cell($xml));
                $value !== '' && $rows[$at][$column] = $value;
            }
        }

        return $rows;
    }

    private function rows(string $column, array $fields): array
    {
        $this->strings = $this->sharedStrings();
        foreach ($this->sheets() as $sheet) {
            [$header, $rows] = $this->sheet($sheet, $fields);
            if (in_array($column, $header, true)) {
                return $rows;
            }
        }

        throw new RuntimeException("File Excel không có trang tính nào có cột {$column}. Dòng đầu phải là tên cột.");
    }

    /** @return list<string> đường dẫn các trang tính, theo thứ tự trong file */
    private function sheets(): array
    {
        $targets = [];
        $xml = $this->open('xl/_rels/workbook.xml.rels') ?? throw new RuntimeException('Đây không phải file Excel .xlsx.');
        while ($xml->read()) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'Relationship' && str_ends_with((string) $xml->getAttribute('Type'), '/worksheet')) {
                $target = $xml->getAttribute('Target');
                $targets[$xml->getAttribute('Id')] = $target[0] === '/' ? substr($target, 1) : "xl/{$target}";
            }
        }
        $sheets = [];
        $xml = $this->open('xl/workbook.xml') ?? throw new RuntimeException('Đây không phải file Excel .xlsx.');
        while ($xml->read()) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'sheet') {
                $id = $xml->getAttribute('r:id') ?? $xml->getAttributeNs('id', 'http://purl.oclc.org/ooxml/officeDocument/relationships');
                isset($targets[$id]) && $sheets[] = $targets[$id];
            }
        }

        return $sheets;
    }

    /** @return list<string> */
    private function sharedStrings(): array
    {
        $list = [];
        $xml = $this->open('xl/sharedStrings.xml');
        while ($xml?->read()) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'si') {
                $list[] = $this->text($xml);
            }
        }

        return $list;
    }

    /** @return array{list<string>, list<array<string, string>>} */
    private function sheet(string $path, array $fields): array
    {
        $header = $rows = $cells = [];
        $next = 0;
        $xml = $this->open($path) ?? throw new RuntimeException('File Excel thiếu trang tính.');
        while ($xml->read()) {
            if ($xml->localName === 'row') {
                if ($xml->nodeType === XMLReader::ELEMENT) {
                    [$cells, $next] = [[], 0];
                } elseif (! $header) {
                    $header = array_filter(array_map(fn ($name) => mb_strtolower(trim($name)), $cells), fn ($name) => $name !== '');
                } elseif (array_filter($cells, fn ($value) => trim($value) !== '')) {
                    $row = [];
                    foreach ($header as $at => $name) {
                        in_array($name, $fields, true) && $row[$name] = $cells[$at] ?? '';
                    }
                    $rows[] = $row;
                }
            } elseif ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'c') {
                $at = $this->columnIndex((string) $xml->getAttribute('r')) ?? $next;
                $next = $at + 1;
                $cells[$at] = $this->cell($xml);
            }
        }

        return [array_values($header), $rows];
    }

    private function cell(XMLReader $xml): string
    {
        $type = $xml->getAttribute('t');
        $value = $this->text($xml);

        return match (true) {
            $type === 's' => $this->strings[(int) $value] ?? '',
            $type === 'e' => '',
            // Số dài Excel ghi dạng 1.23E+10.
            $type === null && stripos($value, 'e') !== false && is_numeric($value) && floor((float) $value) === (float) $value => sprintf('%.0F', (float) $value),
            default => $value,
        };
    }

    /** Chữ bên trong thẻ đang đứng, bỏ công thức và phiên âm. */
    private function text(XMLReader $xml): string
    {
        if ($xml->isEmptyElement) {
            return '';
        }
        [$depth, $text, $skip] = [$xml->depth, '', null];
        while ($xml->read() && $xml->depth > $depth) {
            if ($skip !== null && $xml->depth > $skip) {
                continue;
            }
            $skip = null;
            if ($xml->nodeType === XMLReader::ELEMENT && in_array($xml->localName, ['f', 'rPh'], true)) {
                $skip = $xml->depth;
            } elseif (in_array($xml->nodeType, [XMLReader::TEXT, XMLReader::CDATA, XMLReader::WHITESPACE, XMLReader::SIGNIFICANT_WHITESPACE], true)) {
                $text .= $xml->value;
            }
        }

        return $text;
    }

    private function columnIndex(string $ref): ?int
    {
        $index = 0;
        foreach (str_split(rtrim($ref, '0123456789')) as $letter) {
            $index = $index * 26 + ord($letter ?: '@') - 64;
        }

        return $index > 0 ? $index - 1 : null;
    }

    private function open(string $name): ?XMLReader
    {
        $size = $this->zip->statName($name)['size'] ?? null;
        if ($size === null) {
            return null;
        }
        $size <= self::MAX_BYTES || throw new RuntimeException('File Excel quá lớn.');
        $reader = XMLReader::XML((string) $this->zip->getFromName($name), null, LIBXML_NONET | LIBXML_COMPACT);

        return $reader ?: throw new RuntimeException('File Excel bị lỗi.');
    }
}
