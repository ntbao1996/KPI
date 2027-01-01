<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Tuần đã chốt lịch. */
class TuanThucTe extends Model
{
    protected $table = 'actual_weeks';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /** @return list<string> thứ Hai của các tuần trong khoảng này chưa chốt; không tính tuần trước ngày bắt đầu dùng lịch tuần */
    public static function open(Carbon $from, Carbon $to): array
    {
        $first = Carbon::parse(max($from->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'), config('cham_cong.weekly_from')));
        $done = self::whereBetween('starts_on', [$first->format('Y-m-d'), $to->format('Y-m-d')])->pluck('starts_on')->all();
        $open = [];
        for ($day = $first; $day <= $to; $day->addWeek()) {
            in_array($day->format('Y-m-d'), $done, true) || $open[] = $day->format('Y-m-d');
        }

        return $open;
    }
}
