<?php

namespace App\Http\Controllers;

use App\Models\DotLich;
use App\NhanSu\DocLichCoDinh;
use App\Services\NhapLichCoDinhService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** File mẫu và nhập lịch cố định từ Excel. */
class NhapLichCoDinhController extends Controller
{
    public function __construct(private readonly NhapLichCoDinhService $service) {}

    public function template(DotLich $period): BinaryFileResponse
    {
        return response()->download($this->service->template($period), 'mau_lich_co_dinh.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** Đọc file và dò người, chưa lưu gì. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:10240'], ['file.max' => 'File không được quá 10 MB.'], ['file' => 'file lịch cố định']);

        return response()->json($this->service->preview($data['file']->getContent()));
    }

    public function import(Request $request, DotLich $period): JsonResponse
    {
        $clock = '(?:[01]\d|2[0-3]):[0-5]\d';
        $data = $request->validate([
            'rows' => 'required|array|list|max:1000', 'rows.*.employee_id' => 'required|integer|distinct|exists:employees,id',
            'rows.*.slots' => ['required', 'array:'.implode(',', DocLichCoDinh::keys())], 'rows.*.slots.*' => ['nullable', 'string', "regex:/^{$clock}–{$clock}$/uD"],
        ], ['rows.*.employee_id.distinct' => 'Hai dòng đang chọn cùng một nhân viên. Bỏ bớt một dòng.'], ['rows' => 'nhân viên', 'rows.*.employee_id' => 'nhân viên', 'rows.*.slots' => 'buổi làm', 'rows.*.slots.*' => 'giờ làm']);
        $count = $this->service->save($request->user(), $period, $data['rows']);

        return response()->json(['message' => "Đã nhập lịch cố định của {$count} người vào đợt {$period->name}."]);
    }
}
