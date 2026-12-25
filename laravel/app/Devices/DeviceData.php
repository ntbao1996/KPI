<?php

namespace App\Devices;

final readonly class DeviceData
{
    /**
     * @param  list<array{code: string, name: string}>  $users
     * @param  list<array{code: string, time: string, verify: int, in_out: int, work_code: int}>  $logs  time dạng Y-m-d H:i:s
     */
    public function __construct(
        public ?string $serial = null,
        public array $users = [],
        public array $logs = [],
        public int $invalid = 0,
    ) {}
}
