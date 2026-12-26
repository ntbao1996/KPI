<?php

namespace App\Http\Controllers;

use App\Models\NhanVien;
use App\Services\BangCongService;
use App\Services\BangCongThangService;
use App\Services\PhamViXem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Bảng công tháng, tính lại mỗi lần xem. */
class BangCongThangController extends Controller
{
    public function __construct(private readonly BangCongService $daily, private readonly BangCongThangService $monthly, private readonly PhamViXem $scope) {}

    public function index(Request $request): JsonResponse
    {
        $first = $this->month($request);
        $q = trim($request->validate(['q' => 'nullable|string|max:150'], [], ['q' => 'mã hoặc tên'])['q'] ?? '');
        $last = $first->copy()->endOfMonth()->startOfDay();
        [$known, $noCode] = $this->scope->filter($request->user(), $this->daily->people($first, $last, $q))->partition(fn ($e) => $e->code !== null);

        $months = $this->monthly->months($known->values(), $first);

        return response()->json([
            'month' => $first->format('Y-m'), 'q' => $q,
            'rows' => $known->map(fn ($e) => $this->person($e) + collect($months[$e->id]['month'])->except('faults')->all())->values(),
            'no_code' => $noCode->pluck('name')->values(),
            'unmarked_fridays' => $this->daily->unmarkedFridays($first, $last),
        ]);
    }

    /** Cách ra từng con số của một người. */
    public function show(Request $request, NhanVien $employee): JsonResponse
    {
        abort_unless($this->scope->allows($request->user(), $employee), 403, 'Bạn không được xem bảng công của người này.');
        abort_if($employee->code === null, 422, 'Người này chưa có mã chấm công nên chưa tính được.');
        $first = $this->month($request);
        ['month' => $month, 'days' => $days] = $this->monthly->months(Collection::make([$employee]), $first)[$employee->id];

        return response()->json([
            'month' => $first->format('Y-m'), 'employee' => $this->person($employee), 'result' => $month,
            'days' => collect($days)->map(fn ($d, $date) => ['date' => $date, 'work_minutes' => $d['work_minutes'], 'overtime_minutes' => $d['overtime']['minutes'] ?? 0])->values(),
        ]);
    }

    private function month(Request $request): Carbon
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m'], [], ['month' => 'tháng']);

        return Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));
    }

    private function person(NhanVien $e): array
    {
        return ['employee_id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'group' => $e->workGroup?->name];
    }
}
