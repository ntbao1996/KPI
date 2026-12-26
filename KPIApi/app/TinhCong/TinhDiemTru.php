<?php

namespace App\TinhCong;

/** Gợi ý điểm trừ cho mục II.1.2 của phiếu ABC. Cấp trên là người chấm. */
final readonly class TinhDiemTru
{
    /** @param  array{light: array<int, int>, heavy: array<int, int>, max: int}  $table  từ số lần => điểm trừ, xếp tăng dần */
    public function __construct(private array $table) {}

    public function points(int $light, int $heavy): int
    {
        return -min($this->table['max'], $this->lookup($this->table['light'], $light) + $this->lookup($this->table['heavy'], $heavy));
    }

    private function lookup(array $steps, int $count): int
    {
        $points = 0;
        foreach ($steps as $from => $value) {
            $points = $count >= $from ? $value : $points;
        }

        return $points;
    }
}
