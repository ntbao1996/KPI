<?php

namespace App\TinhCong;

/** Phần giờ làm thêm được công nhận: đúng số phút khai có mặt, không trùng lịch và không trùng ca trực. */
final class GhepLamThem
{
    /**
     * Bỏ khỏi giờ khai các khoảng đã thuộc lịch hoặc ca trực. Khai trùng nhau chỉ tính một lần.
     *
     * @param  list<array{int, int}>  $declared
     * @param  list<array{int, int}>  $busy
     * @return list<array{int, int}>
     */
    public static function free(array $declared, array $busy): array
    {
        $free = self::merge($declared);
        foreach ($busy as [$from, $to]) {
            $next = [];
            foreach ($free as [$start, $end]) {
                array_push($next, [$start, min($end, $from)], [max($start, $to), $end]);
            }
            $free = self::merge($next);
        }

        return $free;
    }

    /**
     * @param  list<array{int, int}>  $free
     * @param  list<array{int, int}>  $presence  các khoảng từ lượt vào đến lượt ra
     */
    public static function minutes(array $free, array $presence): int
    {
        $total = 0;
        foreach (self::merge($presence) as [$in, $out]) {
            foreach ($free as [$start, $end]) {
                $total += max(0, min($out, $end) - max($in, $start));
            }
        }

        return $total;
    }

    /** Xếp theo giờ, gộp khoảng chồng hoặc liền nhau, bỏ khoảng rỗng. */
    private static function merge(array $ranges): array
    {
        $ranges = array_filter($ranges, fn ($r) => $r[0] < $r[1]);
        sort($ranges);
        $merged = [];
        foreach ($ranges as [$start, $end]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }
}
