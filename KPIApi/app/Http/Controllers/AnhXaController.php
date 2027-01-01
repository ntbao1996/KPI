<?php

namespace App\Http\Controllers;

use App\KetNoiApi\LoiKetNoiApi;
use App\KetNoiApi\TaiNguoiNgoai;
use App\Models\KetNoiApi;
use App\Models\NhanVien;
use App\Models\User;
use App\NhanSu\DocNguoiNgoai;
use App\NhanSu\FileMau;
use App\Services\AnhXaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Ánh xạ nhân viên với mã trên máy chấm công và với hệ thống khác. */
class AnhXaController extends Controller
{
    private const GROUPS = ['suggested' => 'Gợi ý theo tên', 'codes' => 'Mã chưa biết của ai', 'no_code' => 'Nhân viên chưa có mã', 'external' => 'Từ file, chưa ghép', 'linked' => 'Đã ghép', 'ignored' => 'Không chấm công'];

    private const LIMIT = 200;

    public function __construct(private readonly AnhXaService $service) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['group' => 'nullable|in:'.implode(',', array_keys(self::GROUPS)), 'q' => 'nullable|string|max:150'], [], ['group' => 'nhóm', 'q' => 'tên']);
        $q = trim($data['q'] ?? '');
        $pairs = $this->service->suggestions();
        $lastSeen = User::max('external_seen_at');
        $employees = NhanVien::with('department')->get()->sortBy(fn ($e) => NhanVien::plainName($e->name))->keyBy('id');
        $linkedRows = fn () => User::whereNotNull('employee_id')->where(fn ($w) => $w->whereNotNull('code')->orWhereNotNull('external_id'));
        $queries = [
            'suggested' => fn () => User::whereKey(array_keys($pairs)),
            'codes' => fn () => User::unknownCodes()->whereKeyNot(array_keys($pairs)),
            'external' => fn () => User::unlinkedExternal()->where('ignored', false)->whereKeyNot(array_keys($pairs)),
            'linked' => $linkedRows,
            'ignored' => fn () => User::unlinkedExternal()->where('ignored', true),
        ];
        $noCode = $employees->filter(fn ($e) => $e->code === null);
        $counts = array_replace(self::GROUPS, array_map(fn ($query) => $query()->count(), $queries), ['no_code' => $noCode->count()]);
        $group = $data['group'] ?? array_key_first(array_filter($counts) ?: $counts);

        // So tên không dấu, vì tên đọc từ máy chấm công không có dấu.
        $plain = NhanVien::plainName($q);
        $matches = fn (?User $a, ?NhanVien $e) => $q === '' || in_array($q, [$a?->code, $a?->external_staff_code, $e?->staff_code], true) || mb_stripos((string) $a?->external_username, $q) !== false
            || ($plain !== '' && collect([$a?->device_name, $a?->external_name, $e?->name])->contains(fn ($name) => str_contains(NhanVien::plainName((string) $name), $plain)));
        $owner = fn (User $a) => $employees[$a->employee_id ?? $pairs[$a->id] ?? 0] ?? null;

        $rows = $group === 'no_code'
            ? $noCode->filter(fn ($e) => $matches($e->account, $e))->map(fn ($e) => [$e->account, $e])
            : $queries[$group]()->get()->map(fn ($a) => [$a, $owner($a)])->filter(fn ($r) => $matches(...$r));
        $rows = $rows->toBase()->sortBy(fn ($r) => $group === 'codes' ? sprintf('%020d%s', (int) $r[0]->code, $r[0]->code) : ($r[0]?->external_locked ? '1' : '0').NhanVien::plainName((string) ($r[1]?->name ?? $r[0]->external_name)))->values();
        $shown = $rows->take(self::LIMIT);
        $stats = $this->service->punchStats($shown->map(fn ($r) => $r[0]?->code)->filter());

        return response()->json([
            'groups' => self::GROUPS, 'counts' => $counts, 'group' => $group, 'q' => $q, 'loaded_at' => $lastSeen, 'has_api' => KetNoiApi::where('enabled', true)->exists(),
            'total' => $rows->count(),
            'rows' => $shown->map(fn ($r) => $this->row($r[0], $r[1], $stats, $lastSeen)),
            // Nhân viên còn thiếu đúng phần đang cần ghép.
            'free' => match ($group) {
                'codes' => $noCode->values()->map->only(['id', 'name']),
                'external' => $employees->filter(fn ($e) => $e->account?->external_id === null)->values()->map(fn ($e) => $e->only(['id', 'name', 'code'])),
                default => [],
            },
        ]);
    }

    private function row(?User $a, ?NhanVien $e, $stats, ?string $lastSeen): array
    {
        return [
            'id' => $a?->id,
            'code' => $a?->code, 'device_name' => $a?->device_name, 'punches' => $stats[$a?->code]->total ?? 0, 'last_at' => $stats[$a?->code]->last_at ?? null,
            'person' => $a?->external_id === null ? null : ['name' => $a->external_name, 'username' => $a->external_username, 'staff_code' => $a->external_staff_code, 'position' => $a->external_position,
                'department_code' => $a->external_department, 'is_locked' => $a->external_locked, 'gone' => $a->getRawOriginal('external_seen_at') !== $lastSeen],
            'employee' => $e ? ['id' => $e->id, 'name' => $e->name, 'staff_code' => $e->staff_code, 'position' => $e->position, 'department' => $e->department?->name] : null,
            'differences' => (object) ($a?->employee_id ? $this->service->differences($a->setRelation('employee', $e)) : []),
            'other_name' => $a?->employee_id && $a->device_name !== null && NhanVien::plainName($a->device_name) !== NhanVien::plainName($e->name),
        ];
    }

    public function template(FileMau $template): BinaryFileResponse
    {
        return $template->download(FileMau::ACCOUNTS, 'Mau-tai-khoan.xlsx');
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:40960']);
        try {
            $message = $this->service->import(new DocNguoiNgoai(file_get_contents($data['file']->getRealPath())));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return $this->imported($message);
    }

    /** Tải danh sách từ hệ thống khác theo cấu hình ở trang Kết nối API. */
    public function fetch(TaiNguoiNgoai $client): JsonResponse
    {
        $connection = KetNoiApi::current();
        abort_unless($connection->exists && $connection->enabled, 422, 'Kết nối API chưa được cấu hình hoặc đang tắt.');
        try {
            $source = $client->fetch($connection);
        } catch (LoiKetNoiApi $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->imported($this->service->import($source));
    }

    private function imported(string $message): JsonResponse
    {
        // Mở ngay nhóm có người vừa nạp cần xử lý.
        $group = match (true) {
            $this->service->suggestions() !== [] => 'suggested',
            User::unlinkedExternal()->where('ignored', false)->exists() => 'external',
            default => 'linked',
        };

        return response()->json(['message' => $message, 'group' => $group]);
    }

    public function link(Request $request): JsonResponse
    {
        $data = $request->validate(['pairs' => 'required|array|max:500', 'pairs.*.employee_id' => 'required|integer', 'pairs.*.person_id' => 'required|integer|distinct'],
            ['distinct' => 'Có người bị chọn hai lần.', 'pairs.required' => 'Chưa chọn cặp nào.'], ['pairs.*.employee_id' => 'nhân viên', 'pairs.*.person_id' => 'người cần ghép']);

        return response()->json(['message' => "Đã ghép {$this->service->link($data['pairs'])} người."], 201);
    }

    public function add(Request $request): JsonResponse
    {
        ['added' => $added, 'skipped' => $skipped] = $this->service->add($this->ids($request));
        if ($added === 0) {
            throw ValidationException::withMessages(['ids' => $skipped ?: 'Người này không còn trong danh sách.']);
        }

        return response()->json(['message' => "Đã thêm {$added} nhân viên.".($skipped ? ' Chưa thêm '.count($skipped).' người: '.implode('; ', $skipped).'.' : '')], 201);
    }

    /** Đánh dấu tài khoản không phải người chấm công, hoặc bỏ đánh dấu. */
    public function ignore(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $ignored = $request->validate(['ignored' => 'required|boolean'])['ignored'];
        $count = User::unlinkedExternal()->whereKey($ids)->update(['ignored' => $ignored]);

        return response()->json(['message' => $ignored ? "Đã đánh dấu {$count} người không chấm công." : "Đã đưa {$count} người trở lại danh sách."]);
    }

    /** Xóa người đã nạp nhưng chưa ghép: theo danh sách chọn, hoặc tất cả. */
    public function deletePeople(Request $request): JsonResponse
    {
        $count = $this->service->deletePeople($request->boolean('all') ? null : $this->ids($request));

        return response()->json(['message' => "Đã xóa {$count} người khỏi danh sách đã nạp."]);
    }

    public function unlink(Request $request, User $account): JsonResponse
    {
        $part = $request->validate(['part' => 'required|in:code,external'], [], ['part' => 'phần cần gỡ'])['part'];

        return response()->json(['message' => $this->service->unlink($account, $part)]);
    }

    /** Lấy một thông tin theo hệ thống kia, khi người dùng chọn. */
    public function apply(Request $request, User $account): JsonResponse
    {
        $field = $request->validate(['field' => 'required|in:name,position'], [], ['field' => 'thông tin'])['field'];
        $change = $account->employee ? $this->service->differences($account)[$field] ?? null : null;
        abort_if($change === null, 422, 'Hai bên đã giống nhau.');
        $account->employee->update([$field => $change['theirs']]);

        return response()->json(['message' => "Đã cập nhật {$account->employee->name}."]);
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        return $request->validate(['ids' => 'required|array|max:500', 'ids.*' => 'integer|distinct'], ['ids.required' => 'Chưa chọn người nào.'])['ids'];
    }
}
