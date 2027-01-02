<?php

namespace App\Http\Controllers;

use App\LichTruc\FileLichTruc;
use App\Models\CaTruc;
use App\Services\DoiTheoCaTrucService;
use App\Services\NapLichTrucService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** File mẫu, xuất Excel và nạp lịch trực tháng từ Excel hoặc ảnh. */
class FileLichTrucController extends Controller
{
    public function export(Request $request, FileLichTruc $file): BinaryFileResponse
    {
        $blank = $request->boolean('blank');
        $first = $this->month($request);

        return response()->download($file->write($first, $blank), ($blank ? 'mau_lich_truc_' : 'lich_truc_').$first->format('m-Y').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** Đọc file và dò tên, chưa lưu gì. */
    public function preview(Request $request, NapLichTrucService $service): JsonResponse
    {
        $first = $this->month($request);
        $data = $request->validate(['file' => 'required|file|max:15360'], ['file.max' => 'File không được quá 15 MB.'], ['file' => 'file lịch trực']);

        return response()->json($service->preview($first, $data['file']->getContent()));
    }

    public function import(Request $request, NapLichTrucService $service, DoiTheoCaTrucService $week): JsonResponse
    {
        $first = $this->month($request);
        $data = $request->validate([
            'replace' => 'boolean', 'duties' => 'required|array|max:1000',
            'duties.*.date' => ['required', 'date_format:Y-m-d', 'starts_with:'.$first->format('Y-m-')],
            'duties.*.role' => ['required', Rule::in(array_keys(CaTruc::ROLES))], 'duties.*.employee_id' => 'required|integer|exists:employees,id',
        ], [], ['duties' => 'người trực', 'duties.*.date' => 'ngày trực', 'duties.*.role' => 'loại trực', 'duties.*.employee_id' => 'người trực']);
        $replace = $request->boolean('replace');
        abort_if($replace && ! $request->user()->mayDo('calendar.delete'), 403, 'Thay người trực đã có phải có quyền xóa lịch trực.');
        [$done, $note] = $week->run($request->user(), $first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d'), fn () => $service->save($first, $data['duties'], $replace));

        $message = "Đã nạp {$done['added']} ca trực tháng {$first->format('m/Y')}.";
        $done['kept'] && $message .= " Giữ nguyên những ô đã có người trực, bỏ qua {$done['kept']} ca trong file.";
        array_sum($done['marked']) && $message .= " Đã đánh dấu {$done['marked']['surgery']} ngày có mổ, {$done['marked']['none']} ngày không mổ.";
        if ($n = count($done['skipped'])) {
            $message .= " Không nạp được {$n} ca, vì người đó đã có ca cùng đêm, chưa vào làm hoặc đã nghỉ: ".implode('; ', array_slice($done['skipped'], 0, 5)).($n > 5 ? '…' : '').'.';
        }

        return response()->json(['message' => $message.$note]);
    }

    private function month(Request $request): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $request->validate(['month' => 'required|date_format:Y-m'], [], ['month' => 'tháng'])['month']);
    }
}
