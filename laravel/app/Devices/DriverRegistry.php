<?php

namespace App\Devices;

final readonly class DriverRegistry
{
    /** @param  array<string, DeviceDriver>  $drivers */
    public function __construct(private array $drivers) {}

    public function get(string $key): DeviceDriver
    {
        return $this->drivers[$key] ?? throw new DeviceException("Không có driver '{$key}'.");
    }

    /** @return array<string, string> khóa => tên hiển thị */
    public function labels(): array
    {
        return array_map(fn (DeviceDriver $d) => $d->label(), $this->drivers);
    }
}
