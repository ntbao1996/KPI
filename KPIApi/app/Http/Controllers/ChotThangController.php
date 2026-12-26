<?php

namespace App\Http\Controllers;

use App\Models\ChotThang;
use App\Services\ChotThangService;
use App\Services\XuatBangCongService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Kiểm tra, chốt, mở lại tháng và xuất Excel. */
class ChotThangController extends Controller
{
    public function __construct(private readonly ChotThangService $service) {}

    public function check(string $month): JsonResponse
    {
        $first = $this->first($month);
        $closing = ChotThang::active($month);

        return response()->json([
            'month' => $month, 'closed' => $closing !== null,
            ...($closing ? ['blocking' => [], 'warnings' => []] : $this->service->check($first, $this->service->people($first, null))),
            'history' => ChotThang::with(['closer:id,name', 'reopener:id,name'])->where('month', $month)->orderBy('version')->get()
                ->map(fn ($c) => "Lần {$c->version}: {$c->closer->name} chốt lúc {$c->closed_at->format('H:i d/m/Y')}".($c->note ? " ({$c->note})" : '')
                    .($c->reopened_at ? "; {$c->reopener->name} mở lại lúc {$c->reopened_at->format('H:i d/m/Y')}, lý do: {$c->reopen_reason}" : '')),
        ]);
    }

    public function store(Request $request, string $month): JsonResponse
    {
        $data = $request->validate(['note' => 'nullable|string|max:255'], [], ['note' => 'ghi chú']);
        $closing = $this->service->close($request->user(), $this->first($month), $data['note'] ?? null);

        return response()->json(['message' => "Đã chốt tháng {$this->first($month)->format('m/Y')} (lần {$closing->version})."], 201);
    }

    public function reopen(Request $request, string $month): JsonResponse
    {
        $first = $this->first($month);
        $data = $request->validate(['reason' => 'required|string|max:255'], [], ['reason' => 'lý do mở lại']);
        $this->service->reopen($request->user(), $month, $data['reason']);

        return response()->json(['message' => "Đã mở lại tháng {$first->format('m/Y')}. Bản đã chốt vẫn được giữ."]);
    }

    public function export(string $month, XuatBangCongService $export): BinaryFileResponse
    {
        $first = $this->first($month);
        $closing = ChotThang::active($month);
        $path = $export->export($first, $closing, $this->service->people($first, $closing));

        return response()->download($path, "Bang-cong-{$month}".($closing ? '' : '-TAM-TINH').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    private function first(string $month): Carbon
    {
        abort_unless(Carbon::hasFormat($month, 'Y-m'), 404);

        return Carbon::createFromFormat('!Y-m', $month);
    }
}
