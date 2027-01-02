<?php

namespace App\Services;

use App\Models\ChotThang;
use App\Models\KhoaPhong;
use App\Models\NhanVien;
use App\Models\PhanHoi;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Thông báo đi trễ, về sớm: nhân viên phản hồi, trưởng khoa phòng hoặc người có quyền xử lý. Tháng đã chốt thì khóa. */
final readonly class PhanHoiService
{
    private const COUNTED = ['light', 'heavy'];

    public function __construct(private BangCongService $daily, private KhoaThangService $lock, private PhamViXem $scope) {}

    /** Không ai xử lý cho mình. Tài khoản chưa gắn nhân viên thì không biết có phải của mình không, nên cũng không được. */
    public function mayDecide(User $user, NhanVien $employee): bool
    {
        return $user->employee_id !== null && $user->employee_id !== $employee->id && ($user->mayDo('timesheets.waive') || $this->scope->leads($user, $employee));
    }

    /** Có phần xử lý phản hồi hay không. */
    public function isReviewer(User $user): bool
    {
        return $user->mayDo('timesheets.waive') || ($user->employee_id !== null && KhoaPhong::where('head_id', $user->employee_id)->exists());
    }

    /** @return list<array> các lần của chính mình trong tháng, kể từ ngày bắt đầu thông báo */
    public function mine(User $user, Carbon $first): array
    {
        $employee = $user->employee;
        [$from, $to] = [$first->copy()->max($this->start()), $first->copy()->endOfMonth()->startOfDay()->min(today())];
        if ($employee === null || $from > $to) {
            return [];
        }
        // Tháng đã chốt thì đọc bản đã lưu, như Bảng công.
        $closing = ChotThang::active($first->format('Y-m'));
        $days = $closing ? array_filter($closing->results()->where('employee_id', $employee->id)->first()->days ?? [], fn ($date) => $date >= $from->format('Y-m-d'), ARRAY_FILTER_USE_KEY) : null;
        $faults = $closing ? $this->pick($employee->id, $days) : $this->faults(collect([$employee]), $from, $to);

        return $this->join($faults, $this->rows([$employee->id], $from, $to));
    }

    /** @return list<array> phản hồi đang chờ mà tài khoản này xử lý được, cũ trước */
    public function todo(User $user): array
    {
        $closed = ChotThang::whereNull('reopened_at')->pluck('month')->all();
        $waiting = PhanHoi::waiting()->with(['employee.department', 'employee.workGroup'])->orderBy('date')->get()
            ->filter(fn ($f) => $this->mayDecide($user, $f->employee) && ! in_array(substr($f->date, 0, 7), $closed, true));
        if ($waiting->isEmpty()) {
            return [];
        }
        // Lần đã hết trễ, sớm vì chấm bù, đổi lịch hay đổi quy tắc thì không còn gì để xử lý.
        $faults = array_filter($this->faults($waiting->pluck('employee')->unique('id'), Carbon::parse($waiting->min('date')), Carbon::parse($waiting->max('date'))), fn ($f) => in_array($f['level'], self::COUNTED, true));
        $waiting = $waiting->keyBy->key();

        return $this->join(array_intersect_key($faults, $waiting->all()), $waiting);
    }

    /** @return list<array> các lần đã xử lý trong tháng mà tài khoản này xử lý được, mới trước */
    public function done(User $user, Carbon $first): array
    {
        return PhanHoi::whereNotNull('decision')->whereBetween('date', [$first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')])
            ->with(['employee.department', 'decider'])->orderByDesc('date')->orderByDesc('decided_at')->get()
            ->filter(fn ($f) => $this->mayDecide($user, $f->employee))
            ->map(fn ($f) => $f->only(['employee_id', 'date', 'session', 'kind', 'minutes']) + $this->feedback($f) + $this->person($f->employee))->values()->all();
    }

    /** @return array{mine: int, todo: int} số thông báo chưa xem và số phản hồi chờ mình xử lý, trong tháng này và tháng trước */
    public function count(User $user): array
    {
        $mine = 0;
        if ($employee = $user->employee) {
            $from = today()->startOfMonth()->subMonth()->max($this->start());
            $closed = ChotThang::whereNull('reopened_at')->where('month', '>=', $from->format('Y-m'))->pluck('month')->all();
            $items = $from > today() ? [] : $this->join($this->faults(collect([$employee]), $from, today()), $this->rows([$employee->id], $from, today()));
            $mine = count(array_filter($items, fn ($x) => $x['is_new'] && ! in_array(substr($x['date'], 0, 7), $closed, true)));
        }

        return ['mine' => $mine, 'todo' => count($this->todo($user))];
    }

    public function markSeen(User $user, Carbon $first): void
    {
        foreach ($this->mine($user, $first) as $x) {
            $x['is_new'] && PhanHoi::updateOrCreate($this->id($user->employee_id, $x['date'], $x['session'], $x['kind']), ['minutes' => $x['minutes'], 'seen_at' => now()]);
        }
    }

    /**
     * Cho trang Đi trễ, về sớm.
     *
     * @return array{rows: list<array>, decidable: list<int>}
     */
    public function between(User $user, string $from, string $to): array
    {
        $rows = PhanHoi::whereBetween('date', [$from, $to])->where(fn ($w) => $w->whereNotNull('reason')->orWhereNotNull('decision'))->with(['employee.department', 'decider'])->get()
            ->filter(fn ($f) => $this->scope->allows($user, $f->employee));

        return [
            'rows' => $rows->map(fn ($f) => $f->only(['employee_id', 'date', 'session', 'kind']) + $this->feedback($f))->values()->all(),
            'decidable' => $this->isReviewer($user) ? NhanVien::with('department')->get()->filter(fn ($e) => $this->mayDecide($user, $e))->pluck('id')->values()->all() : [],
        ];
    }

    public function reply(User $user, string $date, string $session, string $kind, string $reason): PhanHoi
    {
        $employee = $user->employee ?? $this->fail('Tài khoản này chưa gắn với nhân viên nào nên không phản hồi được.');
        $date >= $this->start()->format('Y-m-d') || $this->fail('Chỉ phản hồi được từ ngày '.$this->start()->format('d/m/Y').'.');

        return $this->change($user, $employee, $date, $session, $kind, 'Phản hồi', $reason, function (PhanHoi $f) use ($reason) {
            $f->decision === null || $this->fail('Lần này đã được xử lý nên không sửa phản hồi được nữa. Tải lại trang để xem.');
            $this->assertCounted($f);
            $f->fill(['reason' => $reason, 'sent_at' => now(), 'seen_at' => now()]);
        });
    }

    public function withdraw(User $user, string $date, string $session, string $kind): PhanHoi
    {
        $employee = $user->employee ?? $this->fail('Tài khoản này chưa gắn với nhân viên nào.');

        return $this->change($user, $employee, $date, $session, $kind, 'Rút phản hồi', null, function (PhanHoi $f) {
            $f->reason !== null && $f->decision === null || $this->fail('Phản hồi này đã rút hoặc đã được xử lý. Tải lại trang để xem.');
            $f->fill(['reason' => null, 'sent_at' => null]);
        });
    }

    /** @param  string  $decision  waived: không ghi nhận, không cần nhân viên phản hồi trước; kept: vẫn ghi nhận; undo: hủy lần xử lý trước */
    public function decide(User $user, NhanVien $employee, string $date, string $session, string $kind, string $decision, ?string $note): PhanHoi
    {
        abort_unless($this->mayDecide($user, $employee), 403, $user->employee_id === null ? 'Tài khoản này chưa gắn với nhân viên nào nên không xử lý được.'
            : ($user->employee_id === $employee->id ? 'Không tự xử lý lần đi trễ, về sớm của mình được.' : 'Bạn không được xử lý cho người này.'));
        $label = ['waived' => 'Không ghi nhận', 'kept' => 'Vẫn ghi nhận', 'undo' => 'Hủy kết quả xử lý'][$decision];

        return $this->change($user, $employee, $date, $session, $kind, $label, $note, function (PhanHoi $f) use ($user, $decision, $note) {
            if ($decision === 'undo') {
                $f->decision !== null || $this->fail('Lần này chưa xử lý hoặc đã hủy. Tải lại trang để xem.');
                $f->fill(['decision' => null, 'note' => null, 'decided_by' => null, 'decided_at' => null, 'seen_at' => null]);

                return;
            }
            $f->decision === null || $this->fail('Lần này đã có người xử lý. Tải lại trang để xem.');
            $decision === 'waived' || $f->reason !== null || $this->fail('Nhân viên chưa phản hồi lần này.');
            $this->assertCounted($f);
            $f->fill(['decision' => $decision, 'note' => $note, 'decided_by' => $user->id, 'decided_at' => now(), 'seen_at' => null]);
        });
    }

    /** Khóa dòng nhân viên để hai người bấm cùng lúc thì lần lượt. */
    private function change(User $by, NhanVien $employee, string $date, string $session, string $kind, string $action, ?string $text, Closure $apply): PhanHoi
    {
        $row = DB::transaction(function () use ($by, $employee, $date, $session, $kind, $action, $text, $apply) {
            NhanVien::whereKey($employee->id)->lockForUpdate()->first();
            $this->lock->assertOpen($date);
            $f = PhanHoi::firstOrNew($this->id($employee->id, $date, $session, $kind));
            $f->setRelation('employee', $employee);
            $apply($f);
            $f->minutes ??= 0;
            $f->history = [...($f->history ?? []), ['action' => $action, 'by' => $by->name, 'at' => now()->format('Y-m-d H:i'), 'text' => $text]];
            $f->save();

            return $f;
        });
        Log::channel('thao_tac')->info("{$action}: ".PhanHoi::KINDS[$kind], ['user' => $by->username, 'employee' => $employee->id, 'date' => $date, 'session' => $session]);

        return $row;
    }

    /** Lần này hiện còn bị tính lỗi; ghi lại số phút. */
    private function assertCounted(PhanHoi $f): void
    {
        $day = Carbon::parse($f->date);
        $fault = $this->faults(collect([$f->employee]), $day, $day)[$f->key()] ?? null;
        $fault && in_array($fault['level'], self::COUNTED, true) || $this->fail('Buổi này không có lần '.PhanHoi::KINDS[$f->kind].' nào bị tính lỗi. Tải lại trang để xem.');
        $f->minutes = $fault['minutes'];
    }

    /** @return array<string, array> mọi lần bị tính lỗi hoặc đã không ghi nhận, theo PhanHoi::key() */
    private function faults(Collection $employees, Carbon $from, Carbon $to): array
    {
        $known = $employees->filter(fn ($e) => $e->code !== null)->values();
        $list = [];
        foreach ($this->daily->days($known, $from, $to) as $id => $days) {
            $person = $this->person($known->firstWhere('id', $id));
            $list += array_map(fn ($x) => $x + $person, $this->pick($id, $days));
        }

        return $list;
    }

    private function pick(int $id, array $days): array
    {
        $list = [];
        foreach ($days as $date => $day) {
            foreach ($day['sessions'] as $session => $s) {
                foreach (array_keys(PhanHoi::KINDS) as $kind) {
                    if (in_array($s["{$kind}_level"] ?? null, [...self::COUNTED, 'waived'], true)) {
                        $list["{$id}-{$date}-{$session}-{$kind}"] = ['employee_id' => $id, 'date' => $date, 'session' => $session, 'kind' => $kind, 'minutes' => $s[$kind],
                            'due' => $s[$kind === 'late' ? 'from' : 'to'], 'at' => $s[$kind === 'late' ? 'in' : 'out'],
                            'level' => $s["{$kind}_level"], 'label' => $s["{$kind}_name"] ?? null, 'color' => $s["{$kind}_color"] ?? 'xam'];
                    }
                }
            }
        }

        return $list;
    }

    /** @param  Collection<string, PhanHoi>  $rows */
    private function join(array $faults, Collection $rows): array
    {
        $list = array_map(fn ($key, $x) => $x + $this->feedback($rows[$key] ?? null), array_keys($faults), $faults);
        usort($list, fn ($a, $b) => [$b['date'], $a['session'], $b['kind']] <=> [$a['date'], $b['session'], $a['kind']]);

        return $list;
    }

    private function rows(array $ids, Carbon $from, Carbon $to): Collection
    {
        return PhanHoi::whereIn('employee_id', $ids)->whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->with('decider')->get()->keyBy->key();
    }

    private function feedback(?PhanHoi $f): array
    {
        return [
            'is_new' => $f?->seen_at === null, 'reason' => $f?->reason, 'sent_at' => $f?->sent_at?->format('Y-m-d H:i'),
            'decision' => $f?->decision, 'note' => $f?->note, 'decided_by' => $f?->decider?->name, 'decided_at' => $f?->decided_at?->format('Y-m-d H:i'), 'history' => $f->history ?? [],
        ];
    }

    private function person(NhanVien $e): array
    {
        return ['code' => $e->code, 'name' => $e->name, 'department' => $e->department?->name];
    }

    private function id(int $employeeId, string $date, string $session, string $kind): array
    {
        return ['employee_id' => $employeeId, 'date' => $date, 'session' => $session, 'kind' => $kind];
    }

    private function start(): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', config('cham_cong.notice_from'));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['feedback' => $message]);
    }
}
