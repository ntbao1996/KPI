<?php

namespace App\Http\Controllers;

use App\Models\ChamBu;
use App\Models\LuotCham;
use App\Models\MayChamCong;
use App\Models\NhanVien;
use App\Services\ChamBuService;
use App\Services\DongBoService;
use App\ThietBi\LoiThietBi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Nút Chấm bù, Chỉnh giờ và Tải dữ liệu ở trang Dữ liệu chấm. */
class ChamBuController extends Controller
{
    /** Người chấm bù được: có mã chấm công, trừ chính mình. Trang tự ẩn người đã nghỉ trước ngày đang chọn. */
    public function people(Request $request): JsonResponse
    {
        return response()->json(['people' => NhanVien::whereHas('account', fn ($a) => $a->whereNotNull('code'))->whereKeyNot($request->user()->employee_id ?? 0)->orderBy('name')->get()
            ->map(fn (NhanVien $e) => ['id' => $e->id, 'name' => $e->name, 'code' => $e->code, 'left' => $e->left_on?->format('Y-m-d')])]);
    }

    /** Có punch_id là chỉnh giờ lượt đó trong cùng ngày; không có là thêm lượt thiếu. */
    public function store(Request $request, ChamBuService $service): JsonResponse
    {
        $data = $request->validate([
            'punch_id' => 'nullable|integer|exists:punches,id',
            'employee_id' => 'required_without:punch_id|nullable|integer|exists:employees,id',
            'date' => 'required_without:punch_id|nullable|date_format:Y-m-d',
            'time' => 'required|date_format:H:i',
            'reason' => 'required|string|min:3|max:255',
        ], ['required_without' => 'Chưa chọn :attribute.', 'reason.required' => 'Phải điền lý do.'], ['punch_id' => 'lượt chấm', 'employee_id' => 'nhân viên', 'date' => 'ngày', 'time' => 'giờ', 'reason' => 'lý do']);
        $fix = isset($data['punch_id'])
            ? $service->edit($request->user(), LuotCham::findOrFail($data['punch_id']), $data['time'], $data['reason'])
            : $service->add($request->user(), NhanVien::findOrFail($data['employee_id']), $data['date'], $data['time'], $data['reason']);
        $at = $fix->punched_at->format('H:i \n\g\à\y d/m/Y');

        return response()->json(['message' => $fix->punch_id ? "Đã chỉnh giờ của {$fix->employee->name} từ {$fix->original_at->format('H:i')} thành {$at}." : "Đã chấm bù cho {$fix->employee->name} lúc {$at}."], 201);
    }

    public function cancel(Request $request, ChamBu $correction, ChamBuService $service): JsonResponse
    {
        $service->cancel($request->user(), $correction);

        return response()->json(['message' => $correction->punch_id ? "Đã hủy chỉnh giờ của {$correction->employee->name}, trở về giờ máy ghi {$correction->original_at->format('H:i')}." : "Đã hủy chấm bù của {$correction->employee->name}."]);
    }

    /** Tải từ mọi máy đang bật, chỉ lưu lượt chưa có. Một máy lỗi thì các máy khác vẫn được tải. */
    public function sync(DongBoService $sync): JsonResponse
    {
        $devices = MayChamCong::where('enabled', true)->orderBy('name')->get();
        if ($devices->isEmpty()) {
            return response()->json(['message' => 'Chưa có máy chấm công nào đang bật.'], 422);
        }
        $lines = [];
        $failed = false;
        foreach ($devices as $device) {
            try {
                $done = $sync->sync($device);
                $lines[] = "{$device->name}: ".($done->added ? "thêm {$done->added} lượt mới" : 'không có lượt mới').($done->newCodes ? ", {$done->newCodes} mã chưa biết" : '').'.';
            } catch (LoiThietBi $e) {
                $failed = true;
                $lines[] = "{$device->name}: {$e->getMessage()}";
            }
        }

        return response()->json(['message' => implode(' ', $lines)], $failed ? 422 : 200);
    }
}
