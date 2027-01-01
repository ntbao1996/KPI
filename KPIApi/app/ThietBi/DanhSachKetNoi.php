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

    /** Loại máy tạo mã từ web được. */
    public function codeMaker(string $key): TaoMaTrenMay
    {
        $driver = $this->get($key);

        return $driver instanceof TaoMaTrenMay && $driver->canCreate() ? $driver : throw new LoiThietBi('Loại máy này chưa tạo mã từ web được.');
    }

    /** @return list<string> khóa các loại máy tạo mã được */
    public function codeMakers(): array
    {
        return array_keys(array_filter($this->drivers, fn ($d) => $d instanceof TaoMaTrenMay && $d->canCreate()));
    }

    /** @return array<string, string> khóa => tên hiển thị */
    public function labels(): array
    {
        return array_map(fn (KetNoiMay $d) => $d->label(), $this->drivers);
    }
}
