<?php

namespace App\Services;

use App\Models\ChotThang;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Chặn sửa dữ liệu của tháng đã chốt. */
final class KhoaThangService
{
    /** @param  string  $from  Y-m-d */
    public function assertOpen(string $from, ?string $to = null): void
    {
        $closed = ChotThang::whereNull('reopened_at')->whereBetween('month', [substr($from, 0, 7), substr($to ?? $from, 0, 7)])->orderBy('month')->value('month');
        if ($closed !== null) {
            throw ValidationException::withMessages(['date' => 'Tháng '.Carbon::createFromFormat('!Y-m', $closed)->format('m/Y').' đã chốt nên không sửa được. Cần sửa thì nhờ quản trị mở lại tháng.']);
        }
    }
}
