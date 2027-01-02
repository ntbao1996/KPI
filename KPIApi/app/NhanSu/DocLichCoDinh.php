<?php

namespace App\NhanSu;

use App\Models\LichLamViec;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Đọc lịch cố định từ file Excel bất kỳ, chỉ cần đúng tên cột: mã chấm công, mã nhân viên hoặc họ tên, và các buổi như "T2 sáng".
 * Thứ tự cột, dòng tiêu đề, cột thừa đều tùy ý; tên cột hai tầng ("Thứ 2" trên, "Sáng" dưới) cũng đọc được.
 */
final class DocLichCoDinh
{
    private const PEOPLE = [
        'code' => ['ma cham cong', 'ma cc', 'macc', 'mscc', 'machamcong'],
        'staff_code' => ['ma nhan vien', 'ma nv', 'manv', 'msnv', 'manhanvien'],
        'name' => ['ho ten', 'ho va ten', 'hovaten', 'hoten', 'ten nhan vien', 'ho ten nhan vien', 'ho va ten nhan vien', 'nhan vien', 'ten'],
    ];

    private const DAYS = ['hai' => 2, 'ba' => 3, 'tu' => 4, 'nam' => 5, 'sau' => 6, 'bay' => 7];

    /** Số dòng đầu được dò để tìm dòng tên cột. */
    private const HEADER_ROWS = 30;

    /**
     * @return array{columns: list<string>, rows: list<array{line: int, code: string, staff_code: string, name: string, slots: array<string, array{int, int}|null>, errors: list<string>}>}
     *                                                                                                                                                                                      columns, khóa của slots: mã buổi như 1-normal-am; null là ô trống, không làm
     */
    public static function read(string $content): array
    {
        $best = null;
        foreach (DocBangExcel::grids($content) as $grid) {
            ksort($grid);
            foreach (array_slice(array_keys($grid), 0, self::HEADER_ROWS) as $at) {
                foreach ([1, 2] as $depth) {
                    $fields = self::header($grid, $at, $depth);
                    $slots = count(array_filter($fields, is_array(...)));
                    if ($slots && count($fields) > $slots && $slots > ($best['slots'] ?? 0)) {
                        $best = ['slots' => $slots, 'fields' => $fields, 'rows' => array_filter($grid, fn ($line) => $line >= $at + $depth, ARRAY_FILTER_USE_KEY)];
                    }
                }
            }
            if ($best) {
                break;
            }
        }
        $best ?? throw new RuntimeException('Không tìm thấy dòng tên cột. File phải có cột Mã chấm công hoặc Họ và tên, và ít nhất một cột buổi như "T2 sáng".');

        $columns = [];
        foreach (array_filter($best['fields'], is_array(...)) as $f) {
            array_push($columns, ...array_map(fn ($session) => "{$f['day']}-{$session}", $f['session'] === null ? ['am', 'pm'] : [$f['session']]));
        }
        $rows = [];
        foreach ($best['rows'] as $line => $cells) {
            $row = self::row($best['fields'], $cells);
            $row['code'].$row['staff_code'].$row['name'] !== '' && $rows[] = ['line' => $line + 1] + $row;
        }

        return ['columns' => array_values(array_intersect(self::keys(), $columns)), 'rows' => $rows];
    }

    /** @return array<int, string|array{day: string, session: string|null, part: string|null}> số cột => code, staff_code, name hoặc một buổi */
    private static function header(array $grid, int $at, int $depth): array
    {
        $top = $grid[$at];
        $below = $depth === 2 ? ($grid[$at + 1] ?? []) : [];
        $fields = $taken = [];
        $last = $top + $below ? max(array_keys($top + $below)) : -1;
        $carry = '';
        for ($i = 0; $i <= $last; $i++) {
            // Ô gộp chỉ có chữ ở cột đầu, các cột sau lấy theo.
            $carry = $top[$i] ?? (isset($below[$i]) ? $carry : '');
            $text = self::plain(isset($below[$i]) ? "{$carry} {$below[$i]}" : ($top[$i] ?? ''));
            $field = self::person($text) ?? ($depth === 2 && isset($below[$i]) ? self::person(self::plain($below[$i])) : null) ?? self::slot($text);
            $key = is_array($field) ? implode('-', array_map(strval(...), $field)) : $field;
            if ($field !== null && ! isset($taken[$key])) {
                $fields[$i] = $field;
                $taken[$key] = true;
            }
        }

        return $fields;
    }

    private static function plain(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }

    private static function person(string $text): ?string
    {
        foreach (self::PEOPLE as $field => $names) {
            if (in_array($text, $names, true)) {
                return $field;
            }
        }

        return null;
    }

    /** "T2 sáng", "Thứ Hai chiều vào", "CN", "T6 không mổ sáng". */
    private static function slot(string $text): ?array
    {
        $quiet = str_contains($text, 'khong mo');
        $text = str_replace(['khong mo', 'khongmo'], ' ', $text);
        if (! preg_match('/\b(?:(?:thu|t) ?([2-7])|thu ?(hai|ba|tu|nam|sau|bay)|(chu ?nhat|cn))\b/', $text, $m)) {
            return null;
        }
        $number = ($m[3] ?? '') !== '' ? 8 : (($m[2] ?? '') !== '' ? self::DAYS[$m[2]] : (int) $m[1]);
        $rest = ' '.trim(preg_replace('/\s+/', ' ', str_replace($m[0], ' ', $text))).' ';
        $session = preg_match('/ (sang|s|am) /', $rest) ? 'am' : (preg_match('/ (chieu|c|pm) /', $rest) ? 'pm' : null);
        $part = preg_match('/ (vao|tu|bat dau) /', $rest) ? 'from' : (preg_match('/ (ra|den|ket thuc) /', $rest) ? 'to' : null);
        if (($quiet && $number !== 6) || ($part !== null && $session === null)) {
            return null;
        }

        return ['day' => ($number - 1).($quiet ? '-no_surgery' : '-normal'), 'session' => $session, 'part' => $part];
    }

    private static function row(array $fields, array $cells): array
    {
        $row = ['code' => '', 'staff_code' => '', 'name' => '', 'slots' => [], 'errors' => []];
        $parts = [];
        foreach ($fields as $i => $field) {
            $value = trim($cells[$i] ?? '');
            if (is_string($field)) {
                $row[$field] = Str::squish($value);

                continue;
            }
            try {
                if ($field['part'] !== null) {
                    $parts["{$field['day']}-{$field['session']}"][$field['part']] = self::isBlank($value) ? null : self::time($value);
                } elseif ($field['session'] !== null) {
                    $ranges = self::ranges($value);
                    count($ranges) > 1 && throw new InvalidArgumentException("\"{$value}\" có nhiều khoảng giờ");
                    $row['slots']["{$field['day']}-{$field['session']}"] = $ranges[0] ?? null;
                } else {
                    // Một cột cho cả ngày: khoảng bắt đầu trước 12:00 là sáng.
                    $day = ['am' => null, 'pm' => null];
                    foreach (self::ranges($value) as $range) {
                        $session = $range[0] < 720 ? 'am' : 'pm';
                        $day[$session] === null || throw new InvalidArgumentException("\"{$value}\" có hai khoảng cùng buổi");
                        $day[$session] = $range;
                    }
                    foreach ($day as $session => $range) {
                        $row['slots']["{$field['day']}-{$session}"] = $range;
                    }
                }
            } catch (InvalidArgumentException $e) {
                $row['errors'][] = self::label($field['day'], $field['session']).': '.$e->getMessage();
            }
        }
        foreach ($parts as $key => $p) {
            [$from, $to] = [$p['from'] ?? null, $p['to'] ?? null];
            if (($from === null) !== ($to === null)) {
                $row['errors'][] = self::name($key).': phải có cả giờ vào và giờ ra';
            } elseif ($from !== null && $to <= $from) {
                $row['errors'][] = self::name($key).': giờ ra phải sau giờ vào';
            } else {
                $row['slots'][$key] = $from === null ? null : [$from, $to];
            }
        }

        return $row;
    }

    private static function isBlank(string $value): bool
    {
        return in_array(self::plain($value), ['', 'nghi', 'off', 'khong', 'khong lam'], true);
    }

    /** @return list<array{int, int}> */
    private static function ranges(string $value): array
    {
        if (self::isBlank($value)) {
            return [];
        }
        $time = '\d{1,2}(?:\s*[:hg.]\s*\d{2}|\s*[hg])?';
        $gap = '\s*(?:-|–|—|~|đến|den|tới)\s*';
        if (! preg_match("/^{$time}{$gap}{$time}(?:\s*[,;\/\n&+]?\s*{$time}{$gap}{$time})?$/iu", $value)) {
            throw new InvalidArgumentException("\"{$value}\" không phải giờ dạng 07:00-11:00");
        }
        preg_match_all("/({$time}){$gap}({$time})/iu", $value, $found, PREG_SET_ORDER);

        return array_map(function ($m) use ($value) {
            [$from, $to] = [self::time($m[1]), self::time($m[2])];

            return $to > $from ? [$from, $to] : throw new InvalidArgumentException("\"{$value}\" có giờ ra không sau giờ vào");
        }, $found);
    }

    /** 7, 7h, 7h30, 07:30, 07:30:00, hoặc ô kiểu giờ của Excel (phần của một ngày). */
    private static function time(string $value): int
    {
        if (is_numeric($value) && str_contains($value, '.') && (float) $value < 1) {
            return (int) round((float) $value * 1440);
        }
        if (! preg_match('/^(\d{1,2})(?:\s*[:hg.]\s*(\d{2})?(?::\d{2})?)?$/iu', trim($value), $m) || (int) $m[1] > 23 || (int) ($m[2] ?? 0) > 59) {
            throw new InvalidArgumentException("\"{$value}\" không phải giờ");
        }

        return (int) $m[1] * 60 + (int) ($m[2] ?? 0);
    }

    /** Tên buổi, ví dụ "T6 không mổ sáng". */
    public static function name(string $key): string
    {
        [$weekday, $kind, $session] = explode('-', $key);

        return self::label("{$weekday}-{$kind}", $session);
    }

    private static function label(string $day, ?string $session): string
    {
        [$weekday, $kind] = explode('-', $day);

        return ($weekday === '7' ? 'CN' : 'T'.($weekday + 1)).($kind === 'no_surgery' ? ' không mổ' : '').['' => '', 'am' => ' sáng', 'pm' => ' chiều'][$session ?? ''];
    }

    /** @return list<string> mọi mã buổi theo thứ tự trong bảng */
    public static function keys(): array
    {
        return array_merge(...array_map(fn ($r) => ["{$r[0]}-{$r[1]}-am", "{$r[0]}-{$r[1]}-pm"], LichLamViec::rows()));
    }
}
