<?php

namespace App\Http\Controllers;

use App\KetNoiApi\LoiKetNoiApi;
use App\KetNoiApi\TaiTuApi;
use App\Models\KetNoiApi;
use App\NhanSu\DocKhoaPhong;
use App\Services\KhoaPhongNgoaiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Danh mục khoa phòng của hệ thống khác và việc ghép với khoa/phòng trên web. */
class KhoaPhongNgoaiController extends Controller
{
    public function __construct(private readonly KhoaPhongNgoaiService $service) {}

    public function index(): JsonResponse
    {
        return response()->json(['departments' => $this->service->list(), 'apis' => KetNoiApi::choices('departments')]);
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:40960']);
        try {
            return response()->json(['message' => $this->service->import(new DocKhoaPhong(file_get_contents($data['file']->getRealPath())))]);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
    }

    public function fetch(Request $request, TaiTuApi $client): JsonResponse
    {
        try {
            return response()->json(['message' => $this->service->import($client->departments(KetNoiApi::forFetch('departments', $request->integer('api_id'))))]);
        } catch (LoiKetNoiApi $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function add(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => 'required|array|max:1000', 'ids.*' => 'integer|distinct'], ['ids.required' => 'Chưa chọn khoa phòng nào.'], ['ids' => 'khoa phòng', 'ids.*' => 'khoa phòng'])['ids'];
        $result = $this->service->add($ids);

        return response()->json(['message' => "Đã thêm {$result['added']} khoa phòng và ghép luôn.".($result['skipped'] ? ' Bỏ qua '.count($result['skipped']).' khoa phòng: '.implode('; ', $result['skipped']).'.' : '')]);
    }

    public function update(Request $request): JsonResponse
    {
        $links = $request->validate(['links' => 'required|array|max:1000', 'links.*' => 'nullable|integer'], [], ['links' => 'danh sách ghép', 'links.*' => 'khoa phòng'])['links'];

        return response()->json(['message' => "Đã lưu, thay đổi {$this->service->link($links)} khoa phòng."]);
    }
}
