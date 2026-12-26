<?php

namespace App\NhanSu;

use RuntimeException;

/** Bảng đối chiếu mã chấm công (CSV). Cột "Bạn xác nhận / sửa mã" luôn được ưu tiên. */
final class BangDoiChieuMa
{
    private const COLUMNS = [
        'id' => 'Mã NV (SQL)', 'name' => 'Họ tên', 'code' => 'Mã trên MitaPro',
        'match' => 'Cách khớp', 'confirmed' => 'Bạn xác nhận / sửa mã',
    ];

    /** Các cách khớp đủ chắc để dùng ngay, không cần xác nhận. */
    private const SAFE = ['Trùng tên không dấu', 'Trùng tên, trên máy có thêm "BS."'];

    /** @var array<int, array{name: string, code: string, confirmed: bool}> */
    public array $rows = [];

    /** @var list<string> */
    public array $warnings = [];

    public function __construct(string $csv)
    {
        if (! mb_check_encoding($csv, 'UTF-8')) {
            throw new RuntimeException('Bảng đối chiếu không phải UTF-8. Trong Excel, hãy lưu lại dạng "CSV UTF-8".');
        }
        $csv = preg_replace('/^\x{FEFF}/u', '', $csv);
        $header = strtok($csv, "\n");
        $separator = substr_count($header, ';') > substr_count($header, ',') ? ';' : ','; // Excel tiếng Việt lưu bằng dấu ;

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $index = array_flip(array_map(trim(...), fgetcsv($stream, null, $separator, escape: '')));
        foreach (self::COLUMNS as $column) {
            isset($index[$column]) || throw new RuntimeException("Bảng đối chiếu thiếu cột \"{$column}\".");
        }
        while (($line = fgetcsv($stream, null, $separator, escape: '')) !== false) {
            if (trim(implode('', $line)) !== '') {
                $this->add(array_map(fn ($c) => trim($line[$index[$c]] ?? ''), self::COLUMNS));
            }
        }
        fclose($stream);
        $this->dropDuplicates();
    }

    private function add(array $row): void
    {
        $answer = mb_strtolower($row['confirmed']);
        $confirmed = false;
        if (preg_match('/^\d{1,20}$/', $answer)) {
            [$code, $confirmed] = [$answer, true];
        } elseif (in_array($answer, ['đúng', 'ok', 'x', 'có'], true) && $row['code'] !== '') {
            [$code, $confirmed] = [$row['code'], true];
        } elseif ($answer !== '') {
            $this->warnings[] = "{$row['name']}: không hiểu nội dung xác nhận \"{$row['confirmed']}\". Hãy ghi mã số hoặc \"đúng\".";
            $code = '';
        } elseif ($row['code'] !== '' && ! in_array($row['match'], self::SAFE, true)) {
            $this->warnings[] = "{$row['name']}: mã {$row['code']} cần bạn xác nhận, chưa gắn.";
            $code = '';
        } else {
            $code = $row['code'];
        }
        isset($this->rows[(int) $row['id']]) && throw new RuntimeException("Bảng đối chiếu có hai dòng cùng Mã NV {$row['id']}.");
        $this->rows[(int) $row['id']] = ['name' => $row['name'], 'code' => $code, 'confirmed' => $confirmed];
    }

    private function dropDuplicates(): void
    {
        $byCode = [];
        foreach ($this->rows as $id => $row) {
            $row['code'] === '' || $byCode[$row['code']][] = $id;
        }
        foreach (array_filter($byCode, fn ($ids) => count($ids) > 1) as $code => $ids) {
            $this->warnings[] = "Mã {$code} bị ghi cho ".implode(' và ', array_map(fn ($id) => $this->rows[$id]['name'], $ids)).', chưa gắn cho ai.';
            foreach ($ids as $id) {
                $this->rows[$id]['code'] = '';
            }
        }
    }
}
