<?php

namespace App\NhanSu;

use RuntimeException;

/** Đọc các câu INSERT trong quan_ly_nhan_su.sql mà không cần chạy file đó trên MySQL. */
final readonly class DocFileSql
{
    private const VALUE = "'(?:[^'\\\\]++|''|\\\\.)*+'|NULL|-?\\d+(?:\\.\\d+)?";

    public function __construct(private string $sql) {}

    /** @return list<array<string, ?string>> */
    public function rows(string $table): array
    {
        $rows = [];
        $offset = 0;
        while (preg_match("/^INSERT INTO `?{$table}`? \\(([^)]+)\\) VALUES\\s*/m", $this->sql, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $columns = array_map(fn ($c) => trim($c, " `\r\n"), explode(',', $m[1][0]));
            $offset = $m[0][1] + strlen($m[0][0]);
            do {
                if (! preg_match('/\G\(\s*((?:'.self::VALUE.')(?:\s*,\s*(?:'.self::VALUE.'))*)\s*\)\s*([,;])\s*/s', $this->sql, $r, 0, $offset)) {
                    throw new RuntimeException("Không đọc được dòng dữ liệu của bảng {$table}: ".mb_strcut($this->sql, $offset, 80));
                }
                preg_match_all('/'.self::VALUE.'/s', $r[1], $values);
                if (count($values[0]) !== count($columns)) {
                    throw new RuntimeException("Số cột không khớp ở bảng {$table}: ".mb_strcut($r[1], 0, 80));
                }
                $rows[] = array_combine($columns, array_map($this->value(...), $values[0]));
                $offset += strlen($r[0]);
            } while ($r[2] === ',');
        }

        return $rows ?: throw new RuntimeException("File SQL không có dữ liệu bảng {$table}.");
    }

    /** @return array<int, int> id nhân viên => id người chấm ABC */
    public function evaluators(): array
    {
        $pattern = '/^UPDATE nhan_vien SET nguoi_danh_gia_id = (\d+) WHERE id IN \(([\d, ]+)\);/m';
        $count = preg_match_all($pattern, $this->sql, $matches, PREG_SET_ORDER);
        if ($count !== preg_match_all('/^UPDATE nhan_vien\b/m', $this->sql)) {
            throw new RuntimeException('Có câu UPDATE nhan_vien không đọc được trong file SQL.');
        }
        $map = [];
        foreach ($matches as [, $evaluator, $ids]) {
            foreach (explode(',', $ids) as $id) {
                $map[(int) $id] = (int) $evaluator;
            }
        }

        return $map;
    }

    private function value(string $raw): ?string
    {
        return match (true) {
            $raw === 'NULL' => null,
            $raw[0] === "'" => preg_replace('/\\\\(.)/s', '$1', str_replace("''", "'", substr($raw, 1, -1))),
            default => $raw,
        };
    }
}
