<?php

namespace App\Services;

use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocLichCoDinh;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Nhập lịch cố định của một đợt từ Excel: đọc và dò người để xem lại, rồi mới lưu. */
final readonly class NhapLichCoDinhService
{
    public function __construct(private GhiExcelService $writer) {}

    /** File mẫu có sẵn người đang làm và lịch hiện tại của đợt, sửa rồi nhập lại được. */
    public function template(DotLich $period): string
    {
        $keys = DocLichCoDinh::keys();
        $people = $this->people()->load(['schedules' => fn ($s) => $s->where('schedule_period_id', $period->id)]);
        $rows = $people->map(function (NhanVien $e) use ($keys) {
            $slots = $e->schedules->mapWithKeys(fn ($s) => [$s->slot() => LichLamViec::clock($s->starts_min).'-'.LichLamViec::clock($s->ends_min)]);

            return [$e->code, $e->name, ...array_map(fn ($key) => $slots[$key] ?? null, $keys)];
        })->values()->all();

        return $this->writer->write([
            ['name' => 'Lịch cố định', 'titles' => [], 'columns' => ['Mã chấm công' => 14, 'Họ và tên' => 28] + array_fill_keys(array_map(DocLichCoDinh::name(...), $keys), 14), 'rows' => $rows],
            ['name' => 'Hướng dẫn', 'titles' => ['CÁCH GHI FILE LỊCH CỐ ĐỊNH'], 'columns' => ['Mục' => 24, 'Cách ghi' => 90], 'rows' => [
                ['Người', 'Cần cột Mã chấm công, hoặc Mã nhân viên, hoặc Họ và tên. Có mã thì web ưu tiên mã.'],
                ['Buổi', 'Tên cột như T2 sáng, T2 chiều, Thứ Hai sáng, CN sáng, T6 không mổ sáng. Tách T2 sáng vào và T2 sáng ra cũng được.'],
                ['Giờ', '07:00-11:00, 7h-11h hoặc 7h30-11h30.'],
                ['Ô để trống', 'Không làm buổi đó.'],
                ['Cột không có trong file', 'Giữ nguyên giờ đang có trên web. Người không có trong file cũng giữ nguyên.'],
                ['Thứ tự, cột thừa', 'Tùy ý. Dòng tên cột không cần ở đầu file, trong 30 dòng đầu là được.'],
            ]],
        ]);
    }

    /** @return array{columns: list<string>, rows: list<array>} giờ dạng "07:00–11:00", trống là không làm */
    public function preview(string $content): array
    {
        str_starts_with($content, "PK\x03\x04") || $this->fail('Chỉ nhận file Excel .xlsx. File .xls thì mở bằng Excel rồi lưu lại thành .xlsx.');
        try {
            $read = DocLichCoDinh::read($content);
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage());
        }
        $read['rows'] || $this->fail('File có đúng tên cột nhưng chưa có dòng nhân viên nào.');
        count($read['rows']) > 1000 && $this->fail('File quá 1.000 dòng nhân viên. Chia nhỏ rồi nhập lại.');
        $people = $this->people();
        $fold = fn (string $name) => Str::lower(Str::ascii(Str::squish($name)));
        $byCode = $people->filter(fn ($e) => $e->code !== null)->keyBy(fn ($e) => (string) $e->code);
        $byStaff = $people->filter(fn ($e) => $e->staff_code !== null)->keyBy(fn ($e) => Str::lower($e->staff_code));
        $byName = $people->groupBy(fn ($e) => $fold($e->name));
        $clock = fn (?array $s) => $s === null ? '' : LichLamViec::clock($s[0]).'–'.LichLamViec::clock($s[1]);

        return ['columns' => $read['columns'], 'rows' => array_map(function ($r) use ($byCode, $byStaff, $byName, $fold, $clock) {
            $code = ltrim(preg_replace('/\.0+$/', '', $r['code']), '0');
            $found = ($code !== '' ? $byCode->first(fn ($e, $key) => ltrim((string) $key, '0') === $code) : null) ?? ($r['staff_code'] !== '' ? $byStaff->get(Str::lower($r['staff_code'])) : null);
            $same = $r['name'] === '' ? collect() : ($byName[$fold($r['name'])] ?? collect());
            $note = match (true) {
                $found && ($r['name'] === '' || $fold($found->name) === $fold($r['name'])) => null,
                $found !== null => "Mã này trên web là {$found->name}, khác tên trong file",
                $same->count() > 1 => 'Có '.$same->count().' người trùng tên này, chọn đúng người',
                $same->count() === 1 => null,
                default => 'Không tìm thấy người này trên web',
            };

            return ['line' => $r['line'], 'code' => $r['code'] ?: $r['staff_code'], 'name' => $r['name'], 'employee_id' => $note === null ? ($found ?? $same->first())->id : null, 'note' => $note,
                'errors' => $r['errors'], 'slots' => (object) array_map($clock, $r['slots'])];
        }, $read['rows'])];
    }

    /**
     * Ghi các buổi có trong file, buổi khác giữ nguyên.
     *
     * @param  list<array{employee_id: int, slots: array<string, string|null>}>  $rows  đã kiểm tra định dạng
     */
    public function save(User $user, DotLich $period, array $rows): int
    {
        $names = NhanVien::whereIn('id', array_column($rows, 'employee_id'))->pluck('name', 'id');

        return DB::transaction(function () use ($user, $period, $rows, $names) {
            DotLich::whereKey($period->id)->lockForUpdate()->first();
            $current = LichLamViec::where('schedule_period_id', $period->id)->whereIn('employee_id', array_column($rows, 'employee_id'))->get()->groupBy('employee_id');
            $insert = $errors = [];
            foreach ($rows as $row) {
                $id = $row['employee_id'];
                $slots = ($current[$id] ?? collect())->mapWithKeys(fn ($s) => [$s->slot() => [$s->starts_min, $s->ends_min]])->all();
                foreach ($row['slots'] as $key => $label) {
                    unset($slots[$key]);
                    if ($label !== null && $label !== '') {
                        $slots[$key] = array_map(LichLamViec::minutes(...), explode('–', $label));
                    }
                }
                foreach ($slots as $key => [$from, $to]) {
                    [$weekday, $kind, $session] = explode('-', $key);
                    if ($to <= $from || ($session === 'pm' && $from < ($slots["{$weekday}-{$kind}-am"][1] ?? 0))) {
                        $errors[] = "{$names[$id]}, ".DocLichCoDinh::name($key).': '.($to <= $from ? 'giờ ra phải sau giờ vào' : 'chồng lên buổi sáng').'.';
                    }
                    $insert[] = ['schedule_period_id' => $period->id, 'employee_id' => $id, 'weekday' => $weekday, 'session' => $session, 'kind' => $kind, 'starts_min' => $from, 'ends_min' => $to];
                }
            }
            if ($errors) {
                throw ValidationException::withMessages(['rows' => array_slice($errors, 0, 10)]);
            }
            LichLamViec::where('schedule_period_id', $period->id)->whereIn('employee_id', $names->keys())->delete();
            foreach (array_chunk($insert, 300) as $chunk) {
                LichLamViec::insert($chunk);
            }
            Log::channel('thao_tac')->info('Nhập lịch cố định từ Excel', ['user' => $user->username, 'period' => $period->id, 'employees' => $names->keys()->all()]);

            return count($rows);
        });
    }

    /** Người đang làm việc. */
    private function people()
    {
        return NhanVien::where(fn ($w) => $w->whereNull('left_on')->orWhereDate('left_on', '>=', today()))->orderByRaw('hr_id is null')->orderBy('hr_id')->orderBy('id')->get();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
