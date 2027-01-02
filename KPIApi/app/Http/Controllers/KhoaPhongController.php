<?php

namespace App\Http\Controllers;

use App\Models\KhoaPhong;
use App\Models\NhanVien;
use Illuminate\Http\JsonResponse;

/** Danh mục khoa phòng trên web. */
class KhoaPhongController extends DanhMucController
{
    protected const TABLE_MODEL = KhoaPhong::class;

    protected const LABEL = 'khoa phòng';

    protected const USED_BY = ['employees' => 'nhân viên', 'external' => 'khoa phòng ở hệ thống khác đang ghép'];

    /** Thêm tên trưởng khoa phòng; người sửa được thì có danh sách để chọn. */
    public function index(): JsonResponse
    {
        $data = parent::index()->getData(true);
        $heads = NhanVien::whereKey(array_filter(array_column($data['rows'], 'head_id')))->toBase()->pluck('name', 'id');
        $data['rows'] = array_map(fn ($r) => $r + ['head_name' => $heads[$r['head_id']] ?? null], $data['rows']);
        $data['people'] = request()->user()->mayDo('departments.edit') ? NhanVien::working()->orderBy('name')->toBase()->get(['id', 'name', 'department_id']) : [];

        return response()->json($data);
    }

    protected function moreRules(): array
    {
        return ['head_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
            NhanVien::working()->whereKey($value)->exists() || $fail('Trưởng khoa phòng phải là nhân viên đang làm việc.');
        }]];
    }
}
