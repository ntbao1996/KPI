<?php

namespace App\TinhCong;

use DateTimeInterface;

/** Loại ca trực theo ngày vào trực. Trùng nhiều loại thì ưu tiên: ngày lễ, Chủ nhật, ngày mổ, thường. */
final class XepLoaiTruc
{
    public static function classify(DateTimeInterface $date, bool $isHoliday, bool $hasSurgery): string
    {
        return match (true) {
            $isHoliday => 'holiday',
            $date->format('N') === '7' => 'sunday',
            $hasSurgery => 'surgery',
            default => 'normal',
        };
    }
}
