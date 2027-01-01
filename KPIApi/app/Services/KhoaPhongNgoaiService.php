<?php

namespace App\Services;

use App\Models\KhoaPhong;
use App\Models\KhoaPhongNgoai;
use App\Models\NhanVien;
use App\NhanSu\DocKhoaPhong;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Ghép khoa phòng của hệ thống khác với khoa/phòng trên web. Chỉ gợi ý; không đổi khoa/phòng của nhân viên. */
final class KhoaPhongNgoaiService
{
    /** Lưu danh mục. Các cặp đã ghép được giữ. */
    public function import(DocKhoaPhong $source): string
    {
        $before = KhoaPhongNgoai::count();
        $now = now()->startOfSecond();
        KhoaPhongNgoai::upsert(array_map(fn ($d) => $d + ['seen_at' => $now], array_values($source->departments)), ['code'], ['name', 'short_code', 'is_visible', 'seen_at']);
        $new = KhoaPhongNgoai::count() - $before;

        return 'Đã nạp '.count($source->departments)." khoa phòng, {$new} khoa phòng mới.".($source->skipped ? " Bỏ qua {$source->skipped} dòng thiếu mã hoặc tên." : '');
    }

    /** Danh mục kèm gợi ý theo tên; khoa đã ghép và có gợi ý xếp trước. */
    public function list(): Collection
    {
        $lastSeen = KhoaPhongNgoai::max('seen_at');
        $all = KhoaPhongNgoai::orderBy('name')->get();
        $only = fn ($list) => $list->toBase()->groupBy(fn ($d) => NhanVien::plainName($d->name))->filter(fn ($same, $name) => $name !== '' && $same->count() === 1)->map->first();
        [$ours, $theirs] = [$only(KhoaPhong::get(['id', 'name'])), $only($all)];

        return $all->toBase()->map(function ($d) use ($ours, $theirs, $lastSeen) {
            $name = NhanVien::plainName($d->name);

            return $d->only(['id', 'code', 'short_code', 'name', 'is_visible', 'department_id']) + [
                'suggested_id' => $d->department_id === null && $theirs->has($name) ? $ours->get($name)?->id : null,
                'gone' => $d->getRawOriginal('seen_at') !== $lastSeen,
            ];
        })->sortBy(fn ($d) => $d['department_id'] ? 0 : ($d['suggested_id'] ? 1 : 2))->values();
    }

    /**
     * Thêm khoa phòng bên kia vào danh sách trên web và ghép luôn. Trùng tên khoa phòng đang có thì bỏ qua để ghép.
     *
     * @param  list<int>  $ids
     * @return array{added: int, skipped: list<string>}
     */
    public function add(array $ids): array
    {
        return DB::transaction(function () use ($ids) {
            // So không dấu, không phân biệt hoa thường như MySQL.
            $key = fn (string $name) => Str::lower(Str::ascii(Str::squish($name)));
            $taken = KhoaPhong::pluck('name')->mapWithKeys(fn ($name) => [$key($name) => $name])->all();
            [$added, $skipped] = [0, []];
            foreach (KhoaPhongNgoai::whereKey($ids)->whereNull('department_id')->orderBy('name')->lockForUpdate()->get() as $row) {
                $name = Str::squish($row->name);
                $same = $taken[$key($name)] ?? null;
                if ($same !== null || mb_strlen($name) > 120) {
                    $skipped[] = "{$name}: ".($same !== null ? "đã có khoa phòng {$same}, hãy ghép thay vì thêm" : 'tên dài quá 120 ký tự');

                    continue;
                }
                $row->department_id = KhoaPhong::create(['name' => $name])->id;
                $row->save();
                $taken[$key($name)] = $name;
                $added++;
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }

    /** @param  array<int, ?int>  $links  id khoa phòng bên kia => id khoa/phòng trên web, null là bỏ ghép */
    public function link(array $links): int
    {
        return DB::transaction(function () use ($links) {
            $rows = KhoaPhongNgoai::whereKey(array_keys($links))->get();
            $wanted = array_unique(array_filter($links));
            if ($rows->count() !== count($links) || KhoaPhong::whereKey($wanted)->count() !== count($wanted)) {
                throw ValidationException::withMessages(['links' => 'Có khoa phòng không còn trong danh mục. Tải lại trang rồi thử lại.']);
            }
            $changed = 0;
            foreach ($rows as $row) {
                $row->department_id = $links[$row->id] === null ? null : (int) $links[$row->id];
                $changed += (int) $row->isDirty();
                $row->save();
            }

            return $changed;
        });
    }
}
