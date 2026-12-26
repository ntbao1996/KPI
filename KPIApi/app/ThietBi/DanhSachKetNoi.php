<?php

namespace App\ThietBi;

final readonly class DanhSachKetNoi
{
    /** @param  array<string, KetNoiMay>  $drivers */
    public function __construct(private array $drivers) {}

    public function get(string $key): KetNoiMay
    {
        return $this->drivers[$key] ?? throw new LoiThietBi("Không có driver '{$key}'.");
    }

    /** @return array<string, string> khóa => tên hiển thị */
    public function labels(): array
    {
        return array_map(fn (KetNoiMay $d) => $d->label(), $this->drivers);
    }
}
