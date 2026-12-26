<?php

namespace App\Services;

final readonly class KetQuaDongBo implements \Stringable
{
    public function __construct(public int $read, public int $added, public int $newEmployees, public int $invalid) {}

    public function __toString(): string
    {
        return "Đọc {$this->read} lượt, thêm mới {$this->added}, nhân viên mới {$this->newEmployees}"
            .($this->invalid > 0 ? ", bỏ qua {$this->invalid} dòng lỗi." : '.');
    }
}
