<?php

namespace App\Http\Controllers;

use App\Models\NgoaiLe;
use App\Models\NhanVien;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Người được miễn tính đi trễ lâu dài. Miễn một buổi cụ thể thuộc phần đăng ký và duyệt. */
class NgoaiLeController extends Controller
{
    private const SESSIONS = ['all' => 'Cả ngày', 'am' => 'Buổi sáng', 'pm' => 'Buổi chiều'];

    public function index(): JsonResponse
    {
        return response()->json([
            'sessions' => self::SESSIONS,
            'exemptions' => NgoaiLe::with('employee:id,name')->orderBy('id')->get()
                ->map(fn ($x) => $x->only(['id', 'employee_id', 'session', 'starts_on', 'ends_on', 'reason']) + ['name' => $x->employee->name]),
            'people' => NhanVien::whereNotNull('hr_id')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new NgoaiLe);
    }

    public function update(Request $request, NgoaiLe $exemption): JsonResponse
    {
        return $this->save($request, $exemption);
    }

    public function destroy(NgoaiLe $exemption): JsonResponse
    {
        $exemption->delete();

        return response()->json(['message' => "Đã xóa ngoại lệ của {$exemption->employee->name}."]);
    }

    private function save(Request $request, NgoaiLe $exemption): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'session' => 'required|in:all,am,pm',
            'starts_on' => 'required|date_format:Y-m-d',
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'reason' => 'required|string|max:255',
        ], [], ['employee_id' => 'nhân viên', 'session' => 'buổi', 'starts_on' => 'từ ngày', 'ends_on' => 'đến ngày', 'reason' => 'lý do']);
        $exemption->fill($data + ['ends_on' => null])->save();

        return response()->json(['message' => "Đã lưu ngoại lệ của {$exemption->employee->name}."]);
    }
}
