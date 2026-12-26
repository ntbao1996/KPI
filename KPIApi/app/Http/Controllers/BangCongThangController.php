<?php

namespace App\Http\Controllers;

use App\Models\ChotThang;
use App\Models\NhanVien;
use App\Services\BangCongService;
use App\Services\BangCongThangService;
use App\Services\ChotThangService;
use App\Services\PhamViXem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Bảng công tháng: tính lại mỗi lần xem, trừ tháng đã chốt thì đọc bản đã lưu. */
class BangCongThangController extends Controller
{
    public function __construct(private readonly BangCongService $daily, private readonly BangCongThangService $monthly, private readonly ChotThangService $months, private readonly PhamViXem $scope) {}

    public function index(Request $request): JsonResponse
    {
        $first = $this->month($request);
        $q = trim($request->validate(['q' => 'nullable|string|max:150'], [], ['q' => 'mã hoặc tên'])['q'] ?? '');
        $closing = ChotThang::active($first->format('Y-m'));
        [$known, $noCode] = $this->months->people($first, $closing, $request->user(), $q)->partition(fn ($p) => $p['result'] !== null);

        return response()->json([
            'month' => $first->format('Y-m'), 'q' => $q, 'closing' => $this->closing($closing),
            'rows' => $known->map(fn ($p) => $this->person($p) + collect($p['result'])->except('faults')->all())->values(),
            'no_code' => $noCode->pluck('name')->values(),
            'unmarked_fridays' => $closing ? [] : $this->daily->unmarkedFridays($first, $first->copy()->endOfMonth()->startOfDay()),
        ]);
    }

    /** Cách ra từng con số của một người. */
    public function show(Request $request, NhanVien $employee): JsonResponse
    {
        abort_unless($this->scope->allows($request->user(), $employee), 403, 'Bạn không được xem bảng công của người này.');
        $first = $this->month($request);
        $closing = ChotThang::active($first->format('Y-m'));
        if ($closing) {
            $saved = $closing->results()->where('employee_id', $employee->id)->first();
            abort_if($saved?->result === null, 422, 'Người này không có kết quả trong bản đã chốt.');
            [$month, $days] = [$saved->result, $saved->days];
            $person = ['employee_id' => $employee->id, 'code' => $saved->code, 'name' => $saved->name, 'group' => $saved->group_name];
        } else {
            abort_if($employee->code === null, 422, 'Người này chưa có mã chấm công nên chưa tính được.');
            ['month' => $month, 'days' => $days] = $this->monthly->months(Collection::make([$employee]), $first)[$employee->id];
            $person = ['employee_id' => $employee->id, 'code' => $employee->code, 'name' => $employee->name, 'group' => $employee->workGroup?->name];
        }

        return response()->json([
            'month' => $first->format('Y-m'), 'employee' => $person, 'result' => $month, 'closing' => $this->closing($closing),
            'days' => collect($days)->map(fn ($d, $date) => ['date' => $date, 'work_minutes' => $d['work_minutes'], 'overtime_minutes' => $d['overtime']['minutes'] ?? 0])->values(),
        ]);
    }

    private function month(Request $request): Carbon
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m'], [], ['month' => 'tháng']);

        return Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));
    }

    private function person(array $p): array
    {
        return ['employee_id' => $p['employee_id'], 'code' => $p['code'], 'name' => $p['name'], 'group' => $p['group']];
    }

    private function closing(?ChotThang $closing): ?array
    {
        return $closing ? ['version' => $closing->version, 'at' => $closing->closed_at->format('Y-m-d H:i'), 'by' => $closing->closer->name] : null;
    }
}
