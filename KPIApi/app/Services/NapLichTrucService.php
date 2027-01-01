<?php

namespace App\Services;

use App\LichTruc\DocAnh;
use App\LichTruc\DocFileExcel;
use App\LichTruc\DoTen;
use App\Models\CaTruc;
use App\Models\NhanVien;
use App\Models\NhomTruc;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Nạp lịch trực tháng từ file Excel hoặc ảnh: đọc và dò tên để người dùng xem lại, rồi mới lưu. */
final readonly class NapLichTrucService
{
    public function __construct(private KhoaThangService $lock, private LichMoService $surgery) {}

    /**
     * @return array{days: list<array{date: string, roles: array<string, list<array{text: string, employee_id: int|null, sure: bool}>>}>, notes: list<string>, filled: int}
     *                                                                                                                                                                      notes: chữ bị bỏ qua; filled: số ô đã có người trực trên web
     */
    public function preview(Carbon $first, string $content): array
    {
        try {
            $read = match (true) {
                str_starts_with($content, "PK\x03\x04") => (new DocFileExcel)->read($content),
                @getimagesizefromstring($content) !== false => (new DocAnh)->read($content),
                default => throw new RuntimeException('Chỉ nhận file Excel .xlsx hoặc ảnh PNG, JPG. File .xls thì mở bằng Excel rồi lưu lại thành .xlsx.'),
            };
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage());
        }
        if ($read['month'] !== $first->month || ($read['year'] ?? $first->year) !== $first->year) {
            $this->fail(sprintf('Đây là lịch tháng %02d%s, còn trang đang mở tháng %s. Chọn đúng tháng rồi nạp lại.', $read['month'], isset($read['year']) ? "/{$read['year']}" : '', $first->format('m/Y')));
        }

        $names = new DoTen(NhanVien::whereNull('left_on')->orWhereDate('left_on', '>=', $first->format('Y-m-d'))->get(['id', 'name', 'nickname']), NhomTruc::groups());
        $days = $notes = [];
        foreach ($read['cells'] as $day => $roles) {
            if ($day > $first->daysInMonth) {
                continue;
            }
            $date = $first->copy()->day($day)->format('Y-m-d');
            $found = [];
            foreach ($roles as $role => $people) {
                $list = [];
                foreach ($people as $texts) {
                    if ($texts && array_filter($texts, DoTen::isNote(...)) === $texts) {
                        $notes[] = substr($date, 8).'/'.substr($date, 5, 2).' '.CaTruc::ROLES[$role].": {$texts[0]}";

                        continue;
                    }
                    $list[] = ['text' => array_reduce($texts, fn ($longest, $t) => mb_strlen($t) > mb_strlen($longest) ? $t : $longest, '')] + $names->match($role, $texts);
                }
                $known = array_filter(array_column($list, 'employee_id'));
                $blank = array_keys(array_filter($list, fn ($p) => $p['employee_id'] === null));
                if (count($blank) === 1 && $list[$blank[0]]['text'] === '') {
                    $list[$blank[0]]['employee_id'] = $names->missing($role, $known);
                }
                $list && $found[$role] = $list;
            }
            $found && $days[] = ['date' => $date, 'roles' => $found];
        }
        $days || $this->fail('File đúng mẫu nhưng chưa ghi người trực nào.');
        $filled = CaTruc::whereBetween('date', $this->range($first))->get(['date', 'role'])->toBase()->map(fn ($d) => "{$d->date} {$d->role}")->unique();
        $cells = collect($days)->flatMap(fn ($d) => array_map(fn ($role) => "{$d['date']} {$role}", array_keys($d['roles'])));

        return ['days' => $days, 'notes' => $notes, 'filled' => $filled->intersect($cells)->count()];
    }

    /**
     * @param  list<array{date: string, role: string, employee_id: int}>  $duties
     * @param  bool  $replace  thay người đã có ở những ô có trong file; nếu không thì giữ, chỉ điền ô trống
     * @return array{added: int, kept: int, skipped: list<string>, marked: array{surgery: int, none: int}}
     */
    public function save(Carbon $first, array $duties, bool $replace): array
    {
        $this->lock->assertOpen($first->format('Y-m-d'));
        $people = NhanVien::get(['id', 'name', 'hired_on', 'left_on'])->keyBy('id');
        $twice = collect($duties)->groupBy(fn ($d) => "{$d['date']} {$d['employee_id']}")->filter(fn ($list) => $list->count() > 1);
        if ($twice->isNotEmpty()) {
            $this->fail('Một người có hai ca cùng đêm: '.$twice->take(5)->map(fn ($l) => $this->day($l[0]['date']).' '.$people[$l[0]['employee_id']]->name)->implode('; ').($twice->count() > 5 ? '…' : '').'. Sửa lại rồi lưu.');
        }

        return DB::transaction(function () use ($first, $duties, $replace, $people) {
            $cell = fn ($d) => "{$d['date']} {$d['role']}";
            $wanted = collect($duties)->map($cell)->flip();
            $old = CaTruc::whereBetween('date', $this->range($first))->lockForUpdate()->get();
            if ($replace) {
                CaTruc::whereKey($old->filter(fn ($d) => $wanted->has($cell($d)))->modelKeys())->delete();
                $old = $old->reject(fn ($d) => $wanted->has($cell($d)));
            }
            $filled = $old->map($cell)->flip();
            $busy = $old->map(fn ($d) => "{$d->date} {$d->employee_id}")->flip();
            $rows = $skipped = [];
            $kept = 0;
            foreach ($duties as $d) {
                if ($filled->has($cell($d))) {
                    $kept++;

                    continue;
                }
                $e = $people[$d['employee_id']];
                $working = ($e->hired_on === null || $e->hired_on->format('Y-m-d') <= $d['date']) && ($e->left_on === null || $e->left_on->format('Y-m-d') >= $d['date']);
                if (! $working || $busy->has("{$d['date']} {$e->id}")) {
                    $skipped[] = $this->day($d['date']).' '.CaTruc::ROLES[$d['role']]." {$e->name}";

                    continue;
                }
                $rows[] = ['employee_id' => $e->id, 'date' => $d['date'], 'role' => $d['role'], 'created_at' => now(), 'updated_at' => now()];
            }
            CaTruc::insert($rows);

            return ['added' => count($rows), 'kept' => $kept, 'skipped' => $skipped, 'marked' => $this->surgery->mark($first)];
        });
    }

    private function range(Carbon $first): array
    {
        return [$first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')];
    }

    private function day(string $date): string
    {
        return substr($date, 8).'/'.substr($date, 5, 2);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
