<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\WorkGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Số lượt chấm mỗi ngày của khoa/phòng và nhóm. */
class UnitController extends Controller
{
    public function index()
    {
        return view('units', ['units' => [
            'groups' => ['Nhóm', WorkGroup::orderBy('name')->get()],
            'departments' => ['Khoa/phòng', Department::orderBy('name')->get()],
        ]]);
    }

    public function update(Request $request)
    {
        $rules = ['array'];
        $data = $request->validate(['groups' => $rules, 'departments' => $rules, 'groups.*' => 'nullable|in:2,4', 'departments.*' => 'nullable|in:2,4']);
        DB::transaction(function () use ($data) {
            foreach (['groups' => WorkGroup::class, 'departments' => Department::class] as $key => $model) {
                foreach ($data[$key] ?? [] as $id => $value) {
                    $model::whereKey($id)->update(['punches_per_day' => $value]);
                }
            }
        });

        return back()->with('ok', 'Đã lưu số lượt chấm.');
    }
}
