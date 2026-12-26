<?php

namespace App\Http\Controllers;

use App\Models\CaTruc;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Services\KhoaThangService;
use App\TinhCong\XepLoaiTruc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Lịch tháng: ngày lễ, ngày mổ và người trực. */
class LichTrucController extends Controller
{
    public function __construct(private readonly KhoaThangService $lock) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m'], [], ['month' => 'tháng']);
        $first = Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));
        $range = [$first->format('Y-m-d'), $first->copy()->endOfMonth()->format('Y-m-d')];
        $calendar = NgayLich::whereBetween('date', $range)->get()->keyBy('date');
        $duties = CaTruc::with('employee:id,name')->whereBetween('date', $range)->orderBy('id')->get()->groupBy('date');

        $days = [];
        for ($day = $first->copy(); $day->month === $first->month; $day->addDay()) {
            $date = $day->format('Y-m-d');
            $marks = $calendar[$date] ?? null;
            $days[] = [
                'date' => $date, 'weekday' => $day->dayOfWeekIso,
                'is_holiday' => $marks->is_holiday ?? false, 'has_surgery' => $marks->has_surgery ?? null, 'note' => $marks->note ?? null,
                'duty_type' => XepLoaiTruc::classify($day, $marks->is_holiday ?? false, $marks->has_surgery ?? false),
                'duties' => ($duties[$date] ?? collect())->map(fn ($d) => ['id' => $d->id, 'name' => $d->employee->name])->values(),
            ];
        }

        return response()->json([
            'month' => $first->format('Y-m'), 'days' => $days,
            'people' => NhanVien::whereNotNull('hr_id')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function updateDay(Request $request, string $date): JsonResponse
    {
        abort_unless(Carbon::hasFormat($date, 'Y-m-d'), 404);
        $data = $request->validate([
            'is_holiday' => 'required|boolean', 'has_surgery' => 'present|nullable|boolean', 'note' => 'nullable|string|max:255',
        ], ['boolean' => ':Attribute không hợp lệ.', 'present' => 'Thiếu :attribute.'], ['is_holiday' => 'ngày lễ', 'has_surgery' => 'ngày mổ']);
        $this->lock->assertOpen($date);
        NgayLich::updateOrCreate(['date' => $date], $data + ['note' => null]);

        return response()->json(['message' => 'Đã lưu ngày '.Carbon::parse($date)->format('d/m/Y').'.']);
    }

    public function storeDuty(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'employee_id' => ['required', 'exists:employees,id', Rule::unique('duties')->where('date', $request->string('date')->value())],
        ], ['employee_id.unique' => 'Người này đã có ca trực ngày đó.'], ['date' => 'ngày trực', 'employee_id' => 'người trực']);
        $this->lock->assertOpen($data['date']);
        $duty = CaTruc::create($data);

        return response()->json(['message' => "Đã thêm ca trực của {$duty->employee->name}."], 201);
    }

    public function destroyDuty(CaTruc $duty): JsonResponse
    {
        $this->lock->assertOpen($duty->date);
        $duty->delete();

        return response()->json(['message' => "Đã xóa ca trực của {$duty->employee->name}."]);
    }
}
