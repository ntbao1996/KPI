<?php

namespace App\Http\Controllers;

use App\Models\KhoaPhong;
use App\Models\NhomLich;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Số lượt chấm mỗi ngày của khoa/phòng và nhóm. */
class DonViController extends Controller
{
    public function index(): JsonResponse
    {
        $columns = ['id', 'name', 'punches_per_day'];

        return response()->json([
            'groups' => NhomLich::orderBy('name')->get($columns), 'departments' => KhoaPhong::orderBy('name')->get($columns),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $rules = ['array'];
        $data = $request->validate(['groups' => $rules, 'departments' => $rules, 'groups.*' => 'nullable|in:2,4', 'departments.*' => 'nullable|in:2,4']);
        DB::transaction(function () use ($data) {
            foreach (['groups' => NhomLich::class, 'departments' => KhoaPhong::class] as $key => $model) {
                foreach ($data[$key] ?? [] as $id => $value) {
                    $model::whereKey($id)->update(['punches_per_day' => $value]);
                }
            }
        });

        return response()->json(['message' => 'Đã lưu số lượt chấm.']);
    }
}
