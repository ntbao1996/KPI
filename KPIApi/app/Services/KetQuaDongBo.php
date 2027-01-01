<?php

namespace App\Services;

final readonly class KetQuaDongBo implements \Stringable
{
    public function __construct(public int $read, public int $added, public int $newCodes, public int $invalid) {}

    public function __toString(): string
    {
        return "Đọc {$this->read} lượt, thêm mới {$this->added}, mã mới {$this->newCodes}"
            .($this->invalid > 0 ? ", bỏ qua {$this->invalid} dòng lỗi." : '.');
    }
}
