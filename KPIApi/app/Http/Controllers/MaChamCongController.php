<?php

namespace App\Http\Controllers;

use App\Models\MayChamCong;
use App\Models\User;
use App\Services\TaoMaService;
use App\ThietBi\LoiThietBi;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tab Tạo mã ở trang Nhân viên. */
class MaChamCongController extends Controller
{
    public function __construct(private readonly TaoMaService $codes) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'devices' => $this->codes->devices(),
            'next' => $this->codes->nextCode(),
            'unknown' => User::unknownCodes()->count(),
            'people' => $this->codes->people()->map(fn ($e) => $e->only(['id', 'name', 'staff_code', 'job_title']) + ['department' => $e->department?->name, 'device_name' => TaoMaService::deviceName($e)]),
        ]);
    }

    public function show(MayChamCong $device): JsonResponse
    {
        return $this->onDevice(fn () => ['rows' => $this->codes->onDevice($device), 'read_at' => now()->toDateTimeString()]);
    }

    public function store(Request $request, MayChamCong $device): JsonResponse
    {
        $data = $request->validate([
            'people' => 'required|array|max:100',
            'people.*.employee_id' => 'required|integer|distinct',
            'people.*.code' => ['required', 'string', 'regex:/^[1-9]\d{0,7}$/', 'distinct'],
        ], ['people.required' => 'Chưa chọn ai.', 'people.*.code.regex' => 'Mã chỉ gồm chữ số, không bắt đầu bằng 0, tối đa 8 số.', 'people.*.code.distinct' => 'Có hai người cùng một mã.', 'people.*.code.required' => 'Có người chưa có mã.']);

        return $this->onDevice(function () use ($request, $device, $data) {
            $results = $this->codes->create($request->user(), $device, array_column($data['people'], 'code', 'employee_id'));
            $added = count(array_filter($results, fn ($r) => $r['status'] === 'added'));

            return ['results' => $results, 'message' => "Máy đã nhận {$added}/".count($results).' mã.'.($added ? ' Nhân viên đến máy lấy vân tay đúng mã của mình.' : '')];
        });
    }

    private function onDevice(Closure $work): JsonResponse
    {
        try {
            return response()->json($work());
        } catch (LoiThietBi $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
