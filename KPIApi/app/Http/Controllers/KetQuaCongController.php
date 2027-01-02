<?php

namespace App\Http\Controllers;

use App\Models\ChotThang;
use App\Services\BangCongService;
use App\Services\ChotThangService;
use App\Services\KetQuaCongService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Nút Tính công: tính cả tháng từ lịch cố định, lịch tuần, lịch trực, đơn và lượt chấm. Không lưu; muốn giữ số liệu thì chốt tháng. */
class KetQuaCongController extends Controller
{
    public function __construct(private readonly ChotThangService $months, private readonly KetQuaCongService $service) {}

    public function show(Request $request, BangCongService $daily): JsonResponse
    {
        [$first, $closing] = $this->month($request);
        [$known, $noCode] = $this->months->people($first, $closing, $request->user())->partition(fn ($p) => $p['result'] !== null);

        return response()->json([
            'month' => $first->format('Y-m'), 'at' => now()->format('Y-m-d H:i'), 'days' => $this->service->days($first), 'rows' => $this->service->rows($known),
            'columns' => array_map(fn ($key, $c) => ['key' => $key, 'name' => $c[0], 'hint' => $c[1]], array_keys($this->service->columns()), $this->service->columns()),
            'legend' => $this->service->legend(), 'no_code' => $noCode->pluck('name')->values(),
            'closing' => $closing ? ['version' => $closing->version, 'at' => $closing->closed_at->format('Y-m-d H:i'), 'by' => $closing->closer->name] : null,
            // Tháng đã chốt thì số liệu là bản đã lưu, dữ liệu hiện tại có thể đã khác.
            'sources' => $closing ? null : $this->service->sources($first, $known),
            'open' => $known->pluck('result.open')->flatten()->unique()->values(),
            'unmarked_fridays' => $closing ? [] : $daily->unmarkedFridays($first, $first->copy()->endOfMonth()->startOfDay()),
        ]);
    }

    /** ids: chỉ những người đang lọc trên web. */
    public function export(Request $request): BinaryFileResponse
    {
        [$first, $closing] = $this->month($request);
        $ids = $request->validate(['ids' => ['nullable', 'string', 'max:20000', 'regex:/^\d{1,18}(,\d{1,18})*$/']], [], ['ids' => 'nhân viên'])['ids'] ?? null;
        $people = $this->months->people($first, $closing);
        if ($ids !== null) {
            $people = $people->whereIn('employee_id', array_map(intval(...), explode(',', $ids)))->values();
        }

        return response()->download($this->service->export($first, $closing, $people), 'Ket-qua-tinh-cong-'.$first->format('Y-m').($closing ? '' : '-TAM-TINH').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** @return array{Carbon, ?ChotThang} */
    private function month(Request $request): array
    {
        $month = $request->validate(['month' => 'required|date_format:Y-m'], [], ['month' => 'tháng'])['month'];

        return [Carbon::createFromFormat('!Y-m', $month), ChotThang::active($month)];
    }
}
