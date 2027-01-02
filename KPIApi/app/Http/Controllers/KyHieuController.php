<?php

namespace App\Http\Controllers;

use App\Services\KyHieuService;
use App\Services\MocTreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Nút Quy tắc ghi ở trang Lịch làm việc và Bảng công. */
class KyHieuController extends Controller
{
    /** Ai đăng nhập cũng xem được bảng ký hiệu; các lần đổi chỉ trả cho người sửa được. */
    public function show(Request $request): JsonResponse
    {
        $edit = $request->user()->mayDo('timesheets.marks');
        [$paid, $used] = [KyHieuService::latestPaid(), $edit ? KyHieuService::used() : []];

        return response()->json([
            'items' => collect(KyHieuService::items())->map(fn ($i, $key) => ['key' => $key, 'paid' => $paid[$key] ?? null, 'locked' => ! $i['custom'] || in_array($key, $used, true)] + $i)->values(),
            'colors' => MocTreService::COLORS,
            'history' => $edit ? KyHieuService::history() : [],
        ]);
    }

    public function update(Request $request, KyHieuService $marks): JsonResponse
    {
        $request->merge(['items' => array_map(fn ($i) => is_array($i) && is_string($i['code'] ?? null) ? ['code' => in_array($i['key'] ?? null, KyHieuService::workKeys(), true) ? trim($i['code']) : Str::upper(trim($i['code']))] + $i : $i, (array) $request->input('items'))]);
        $isWork = fn (string $field) => in_array($request->input(Str::beforeLast($field, '.').'.key'), KyHieuService::workKeys(), true);
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'items' => 'required|array|list|max:30',
            'items.*.key' => 'nullable|string|max:10|distinct',
            'items.*.code' => ['required', 'string', 'max:10', 'distinct:ignore_case', function ($field, $value, $fail) use ($isWork) {
                // Buổi làm được ghi bằng chữ như "Cả ngày", loại khác là ký hiệu ngắn.
                if (is_string($value) && ! preg_match($isWork($field) ? '/^[\p{L}\p{N} ]+$/uD' : '/^[\p{L}\p{N}]{1,5}$/uD', $value)) {
                    $fail('Ký hiệu chỉ gồm chữ và số, tối đa 5 ký tự, không ghi /2 vì web tự thêm.');
                }
            }],
            'items.*.name' => 'required|string|max:40',
            'items.*.note' => 'nullable|string|max:150',
            'items.*.color' => ['nullable', 'required_unless:items.*.key,'.implode(',', KyHieuService::workKeys()), 'string', 'regex:/^(#[0-9a-f]{6}|'.implode('|', array_keys(MocTreService::COLORS)).')$/D'],
            'items.*.paid' => 'nullable|boolean',
        ], ['items.*.code.distinct' => 'Hai dòng không được trùng ký hiệu.', 'items.*.color.required_unless' => 'Chưa chọn màu.'],
            ['from' => 'áp dụng từ ngày', 'items' => 'bảng ký hiệu', 'items.*.code' => 'ký hiệu', 'items.*.name' => 'tên', 'items.*.note' => 'ghi chú', 'items.*.color' => 'màu', 'items.*.paid' => 'hưởng lương']);
        $marks->save($request->user(), $data['items'], $data['from'] ?? null);

        return response()->json(['message' => 'Đã lưu quy tắc ghi.']);
    }
}
