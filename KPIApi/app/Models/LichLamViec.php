<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Giờ làm một buổi trong tuần. Giờ lưu bằng số phút tính từ 00:00. */
class LichLamViec extends Model
{
    protected $table = 'schedules';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'starts_min' => 'integer', 'ends_min' => 'integer'];
    }

    /** Các dòng của bảng lịch tuần: [thứ, loại, nhãn]. */
    public static function rows(): array
    {
        return [
            [1, 'normal', 'Thứ Hai'], [2, 'normal', 'Thứ Ba'], [3, 'normal', 'Thứ Tư'], [4, 'normal', 'Thứ Năm'],
            [5, 'normal', 'Thứ Sáu'], [5, 'no_surgery', 'Thứ Sáu không mổ'],
            [6, 'normal', 'Thứ Bảy'], [7, 'normal', 'Chủ nhật'],
        ];
    }

    public function slot(): string
    {
        return "{$this->weekday}-{$this->kind}-{$this->session}";
    }

    public function label(): string
    {
        return self::clock($this->starts_min).'–'.self::clock($this->ends_min);
    }

    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function minutes(string $clock): int
    {
        [$h, $m] = explode(':', $clock);

        return (int) $h * 60 + (int) $m;
    }
}
