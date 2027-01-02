<?php

namespace App\Http\Controllers;

use App\Models\NhanVien;
use App\Services\PhanHoiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Màn hình Thông báo trễ, sớm. Ai xử lý được cho ai nằm ở PhanHoiService. */
class PhanHoiController extends Controller
{
    private const FAULT = ['date' => 'required|date_format:Y-m-d', 'session' => 'required|in:am,pm', 'kind' => 'required|in:late,early'];

    private const NAMES = ['date' => 'ngày', 'session' => 'buổi', 'kind' => 'loại', 'month' => 'tháng', 'view' => 'cách xem', 'reason' => 'lý do', 'note' => 'lý do',
        'decision' => 'kết quả xử lý', 'employee_id' => 'nhân viên', 'from' => 'từ ngày', 'to' => 'đến ngày'];

    public function __construct(private readonly PhanHoiService $service) {}

    /** mine: của mình; todo: phản hồi chờ mình xử lý; done: đã xử lý trong tháng. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['view' => 'nullable|in:mine,todo,done', 'month' => 'nullable|date_format:Y-m'], [], self::NAMES);
        $user = $request->user();
        $first = $this->month($data['month'] ?? null);
        $view = $data['view'] ?? 'mine';

        return response()->json([
            'view' => $view, 'month' => $first->format('Y-m'), 'from' => config('cham_cong.notice_from'),
            'linked' => $user->employee_id !== null, 'reviewer' => $this->service->isReviewer($user),
            'rows' => match ($view) {
                'mine' => $this->service->mine($user, $first), 'todo' => $this->service->todo($user), 'done' => $this->service->done($user, $first),
            },
        ]);
    }

    public function count(Request $request): JsonResponse
    {
        return response()->json($this->service->count($request->user()));
    }

    /** Phản hồi và kết quả xử lý trong khoảng đang xem ở trang Đi trễ, về sớm. */
    public function between(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d'], [], self::NAMES);

        return response()->json($this->service->between($request->user(), $data['from'], $data['to']));
    }

    public function seen(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m'], [], self::NAMES);
        $this->service->markSeen($request->user(), $this->month($data['month']));

        return response()->json(['message' => 'Đã xem.']);
    }

    public function reply(Request $request): JsonResponse
    {
        $data = $request->validate(self::FAULT + ['reason' => 'required|string|max:255'], ['reason.required' => 'Chưa nhập lý do.'], self::NAMES);
        $this->service->reply($request->user(), $data['date'], $data['session'], $data['kind'], $data['reason']);

        return response()->json(['message' => 'Đã gửi phản hồi. Trưởng khoa phòng, nhân sự hoặc quản trị sẽ xử lý.']);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $data = $request->validate(self::FAULT, [], self::NAMES);
        $this->service->withdraw($request->user(), $data['date'], $data['session'], $data['kind']);

        return response()->json(['message' => 'Đã rút phản hồi.']);
    }

    public function decide(Request $request): JsonResponse
    {
        $data = $request->validate(self::FAULT + ['employee_id' => 'required|integer', 'decision' => 'required|in:waived,kept,undo', 'note' => 'required_unless:decision,undo|nullable|string|max:255'],
            ['note.required_unless' => 'Chưa nhập lý do.'], self::NAMES);
        $employee = NhanVien::with('department')->findOrFail($data['employee_id']);
        $this->service->decide($request->user(), $employee, $data['date'], $data['session'], $data['kind'], $data['decision'], $data['note'] ?? null);

        return response()->json(['message' => ['waived' => 'Đã không ghi nhận, lần này không tính lỗi', 'kept' => 'Đã giữ ghi nhận', 'undo' => 'Đã hủy kết quả xử lý'][$data['decision']].": {$employee->name}, ".Carbon::parse($data['date'])->format('d/m/Y').'.']);
    }

    private function month(?string $month): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $month ?? today()->format('Y-m'));
    }
}
