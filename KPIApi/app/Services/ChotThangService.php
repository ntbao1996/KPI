<?php

namespace App\Services;

use App\Models\ChotThang;
use App\Models\DonTu;
use App\Models\PhanHoi;
use App\Models\TuanThucTe;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Kết quả công tháng: tháng đã chốt thì đọc bản đã lưu, chưa chốt thì tính lại. */
final readonly class ChotThangService
{
    public function __construct(private BangCongService $daily, private BangCongThangService $monthly, private PhamViXem $scope) {}

    /**
     * @param  User|null  $viewer  chỉ lấy người mà tài khoản này được xem; null là tất cả
     * @return Collection<int, array{employee_id: int, code: ?string, name: string, department: ?string, group: ?string, result: ?array, days: array}>
     */
    public function people(Carbon $first, ?ChotThang $closing, ?User $viewer = null, string $q = ''): Collection
    {
        if ($closing) {
            return $closing->results()->with('employee.department')->get()
                ->filter(fn ($r) => $viewer === null || $this->scope->allows($viewer, $r->employee))
                ->filter(fn ($r) => $q === '' || $r->code === $q || Str::contains(Str::lower($r->name), Str::lower($q)))
                ->map(fn ($r) => ['employee_id' => $r->employee_id, 'code' => $r->code, 'name' => $r->name, 'department' => $r->department, 'group' => $r->group_name, 'result' => $r->result, 'days' => $r->days ?? []])
                ->values();
        }
        $people = $this->daily->people($first, $first->copy()->endOfMonth()->startOfDay(), $q);
        $people = $viewer ? $this->scope->filter($viewer, $people)->values() : $people;
        $months = $this->monthly->months($people->whereNotNull('code')->values(), $first);

        return $people->toBase()->map(fn ($e) => ['employee_id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'department' => $e->department?->name, 'group' => $e->workGroup?->name,
            'result' => $months[$e->id]['month'] ?? null, 'days' => $months[$e->id]['days'] ?? []]);
    }

    /**
     * @param  Collection  $people  kết quả của people()
     * @return array{blocking: list<string>, warnings: list<array{name: string, text: string}>}
     */
    public function check(Carbon $first, Collection $people): array
    {
        $last = $first->copy()->endOfMonth()->startOfDay();
        $open = $people->pluck('result.open')->flatten()->filter()->countBy();
        $waiting = DonTu::whereIn('status', DonTu::WAITING)->overlaps($first->format('Y-m-d'), $last->format('Y-m-d'))->count();
        $fridays = $this->daily->unmarkedFridays($first, $last);
        $weeks = TuanThucTe::open($first, $last);
        $blocking = [
            ...($last >= today() || $open->has('unfinished') ? ['Tháng chưa hết, hoặc còn ca trực cuối tháng chưa kết thúc.'] : []),
            ...($open->has('no_schedule') ? ["{$open['no_schedule']} người có ngày chưa có đợt lịch áp dụng."] : []),
            ...($waiting ? ["Còn {$waiting} đơn chờ duyệt."] : []),
            ...($fridays ? ['Thứ Sáu chưa đánh dấu mổ hay không mổ: '.implode(', ', array_map(fn ($d) => Carbon::parse($d)->format('d/m'), $fridays)).'.'] : []),
            ...($weeks ? ['Chưa chốt lịch các tuần bắt đầu ngày '.implode(', ', array_map(fn ($d) => Carbon::parse($d)->format('d/m'), $weeks)).'.'] : []),
            ...($people->whereNotNull('result')->isEmpty() ? ['Không có nhân viên nào tính được công.'] : []),
        ];

        $feedbacks = PhanHoi::waiting()->whereBetween('date', [$first->format('Y-m-d'), $last->format('Y-m-d')])->count();
        $warnings = [...($feedbacks ? [['name' => 'Phản hồi trễ, sớm', 'text' => "Còn {$feedbacks} phản hồi chưa xử lý, chốt rồi thì không xử lý được nữa"]] : []), ...$this->warnings($people)];

        return ['blocking' => $blocking, 'warnings' => $warnings];
    }

    /** @return list<array{name: string, text: string}> */
    public function warnings(Collection $people): array
    {
        $texts = ['missing' => 'buổi thiếu lượt', 'absent' => 'buổi vắng', 'review' => 'ngày có lượt chưa rõ', 'duty_issues' => 'ca trực thiếu lượt hoặc vắng',
            'unknown' => 'lần trễ, sớm chưa kết luận', 'holiday_unchosen' => 'ngày lễ chưa chọn nghỉ bù hay làm thêm'];
        $list = [];
        foreach ($people as $p) {
            if ($p['result'] === null) {
                $list[] = ['name' => $p['name'], 'text' => 'Chưa có mã chấm công nên chưa tính được'];

                continue;
            }
            $found = array_filter([...array_map(fn ($key) => $p['result'][$key] ? "{$p['result'][$key]} {$texts[$key]}" : null, array_keys($texts)),
                isset($p['result']['leaves']['comp_unearned']) ? "{$p['result']['leaves']['comp_unearned']} buổi nghỉ bù không được tính" : null]);
            if ($found) {
                $list[] = ['name' => $p['name'], 'text' => implode(', ', $found)];
            }
        }

        return $list;
    }

    public function close(User $user, Carbon $first, ?string $note): ChotThang
    {
        $month = $first->format('Y-m');

        return DB::transaction(function () use ($user, $first, $month, $note) {
            // unique(month, version) chặn hai người chốt cùng lúc.
            if (ChotThang::active($month)) {
                throw ValidationException::withMessages(['month' => 'Tháng này đã chốt rồi.']);
            }
            $people = $this->people($first, null);
            if ($blocking = $this->check($first, $people)['blocking']) {
                throw ValidationException::withMessages(['month' => $blocking]);
            }
            $closing = ChotThang::create(['month' => $month, 'version' => (int) ChotThang::where('month', $month)->max('version') + 1,
                'closed_by' => $user->id, 'closed_at' => now(), 'note' => $note]);
            foreach ($people as $p) {
                $closing->results()->create(['employee_id' => $p['employee_id'], 'code' => $p['code'], 'name' => $p['name'], 'department' => $p['department'], 'group_name' => $p['group'],
                    'result' => $p['result'], 'days' => $p['result'] === null ? null : $p['days']]);
            }

            return $closing;
        });
    }

    public function reopen(User $user, string $month, string $reason): ChotThang
    {
        return DB::transaction(function () use ($user, $month, $reason) {
            $closing = ChotThang::where('month', $month)->whereNull('reopened_at')->lockForUpdate()->first();
            abort_if($closing === null, 422, 'Tháng này chưa chốt.');
            $closing->update(['reopened_by' => $user->id, 'reopened_at' => now(), 'reopen_reason' => $reason]);

            return $closing;
        });
    }
}
