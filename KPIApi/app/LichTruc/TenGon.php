<?php

namespace App\LichTruc;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Tên ngắn ghi trong lịch trực: chỉ tên, trùng thì thêm chữ lót, vẫn trùng thì cả họ tên. */
final class TenGon
{
    /**
     * @param  Collection  $people  có id, name
     * @return array<int, string>
     */
    public static function of(Collection $people): array
    {
        $words = $people->mapWithKeys(fn ($p) => [$p->id => explode(' ', Str::upper(Str::squish($p->name)))]);
        // So theo chữ không dấu, để tên đọc từ ảnh không lẫn An với Ân.
        $tail = fn (int $n) => $words->map(fn ($w) => implode(' ', array_slice($w, -$n)));
        $count = fn (int $n) => $tail($n)->countBy(fn ($t) => Str::ascii($t));
        [$one, $two] = [$count(1), $count(2)];

        return $words->map(fn ($w) => match (true) {
            $one[Str::ascii(end($w))] === 1 => end($w),
            $two[Str::ascii(implode(' ', array_slice($w, -2)))] === 1 => implode(' ', array_slice($w, -2)),
            default => implode(' ', $w),
        })->all();
    }

    public static function forRole(string $short, string $role): string
    {
        return in_array($role, ['leader', 'specialist'], true) ? "BS {$short}" : $short;
    }
}
