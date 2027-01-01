<?php

namespace App\LichTruc;

use App\NhanSu\DocBangExcel;
use Illuminate\Support\Str;
use RuntimeException;

/** Đọc lịch trực từ file Excel có ngày nằm ngang: file mẫu, file web xuất ra, hoặc lịch cũ cùng dạng. */
final class DocFileExcel
{
    /** @return array{month: int, year: int|null, cells: array<int, array<string, list<list<string>>>>} giống DocAnh */
    public function read(string $content): array
    {
        foreach (DocBangExcel::grids($content) as $grid) {
            if ($found = $this->sheet($grid)) {
                return $found;
            }
        }

        throw new RuntimeException('Không thấy lịch trực trong file Excel. Cần có hàng ngày dạng 01/01 và tên loại trực ở cột đầu; tải File mẫu để xem cách ghi.');
    }

    private function sheet(array $grid): ?array
    {
        $cells = $months = $years = [];
        $days = $role = null;
        ksort($grid);
        foreach ($grid as $at => $row) {
            $dates = array_filter(array_map($this->date(...), $row));
            if (count($dates) >= 3) {
                $days = array_map(fn ($d) => $d[0], $dates);
                array_push($months, ...array_column($dates, 1));
                array_push($years, ...array_filter(array_column($dates, 2)));
                $role = null;

                continue;
            }
            if (! $days) {
                continue;
            }
            $label = $this->label($row, $days);
            if ($label !== '') {
                // Tên loại trực có thể viết thành nhiều dòng.
                $role = DocAnh::role($label);
                for ($next = 1; $role === null && $next <= 2 && str_contains(Str::upper(Str::ascii($label)), 'TRUC'); $next++) {
                    $label .= ' '.$this->label($grid[$at + $next] ?? [], $days);
                    $role = DocAnh::role($label);
                }
            }
            if ($role === null) {
                continue;
            }
            foreach (array_intersect_key($row, $days) as $column => $text) {
                foreach (preg_split('/[\n\r;,+\/]+/', $text) as $name) {
                    trim($name) !== '' && $cells[$days[$column]][$role][] = [trim($name)];
                }
            }
        }
        if (! $months) {
            return null;
        }
        ksort($cells);

        return ['month' => $this->most($months), 'year' => $years ? $this->most($years) : null, 'cells' => $cells];
    }

    private function label(array $row, array $days): string
    {
        return Str::squish(implode(' ', array_filter($row, fn ($column) => $column < min(array_keys($days)), ARRAY_FILTER_USE_KEY)));
    }

    /** @return array{int, int, int|null}|null ngày, tháng, năm */
    private function date(string $text): ?array
    {
        if (preg_match('~^\s*(\d{1,2})[/\-.](\d{1,2})(?:[/\-.](\d{4}))?\s*$~', $text, $m) && checkdate((int) $m[2], (int) $m[1], (int) ($m[3] ?? 2028))) {
            return [(int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null];
        }
        // Ô kiểu ngày: số ngày tính từ 30/12/1899.
        if (preg_match('/^\d{5}(\.0+)?$/', $text) && $text > 36526 && $text < 73050) {
            return array_map('intval', explode('/', gmdate('j/n/Y', ((int) $text - 25569) * 86400)));
        }

        return null;
    }

    private function most(array $values): int
    {
        $count = array_count_values($values);
        arsort($count);

        return array_key_first($count);
    }
}
