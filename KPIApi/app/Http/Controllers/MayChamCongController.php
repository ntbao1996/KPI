<?php

namespace App\Http\Controllers;

use App\Models\MayChamCong;
use App\Services\DongBoService;
use App\ThietBi\DanhSachKetNoi;
use App\ThietBi\FileAttLog;
use App\ThietBi\LoiThietBi;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MayChamCongController extends Controller
{
    public function __construct(private readonly DanhSachKetNoi $drivers, private readonly DongBoService $sync) {}

    public function index(): JsonResponse
    {
        return response()->json(['devices' => MayChamCong::orderBy('name')->get(), 'drivers' => $this->drivers->labels()]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new MayChamCong);
    }

    public function update(Request $request, MayChamCong $device)
    {
        return $this->save($request, $device);
    }

    public function destroy(MayChamCong $device)
    {
        return $this->attempt($device, fn () => $this->sync->delete($device) ? 'đã xóa.' : 'đã xóa khỏi danh sách, lượt chấm đã tải được giữ lại.');
    }

    public function test(MayChamCong $device)
    {
        return $this->attempt($device, function () use ($device) {
            $serial = $this->sync->test($device);

            return $serial ? "kết nối được, serial {$serial}." : 'kết nối được.';
        });
    }

    public function sync(MayChamCong $device)
    {
        return $this->attempt($device, fn () => (string) $this->sync->sync($device));
    }

    public function import(Request $request)
    {
        $data = $request->validate(['device_id' => 'required|exists:devices,id', 'file' => 'required|file|max:51200']);
        $device = MayChamCong::findOrFail($data['device_id']);

        return $this->attempt($device, fn () => (string) $this->sync->store($device, FileAttLog::parse($data['file']->getRealPath())));
    }

    private function save(Request $request, MayChamCong $device): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'driver' => ['required', Rule::in(array_keys($this->drivers->labels()))],
            'host' => 'required|string|max:255',
            'port' => 'required|integer|between:1,65535',
            'machine_number' => 'required|integer|between:1,255',
            'comm_password' => 'nullable|integer|between:0,2147483647',
        ]);
        // Để trống khi sửa nghĩa là giữ mật khẩu cũ.
        if ($device->exists && ($data['comm_password'] ?? null) === null) {
            unset($data['comm_password']);
        }
        // Thêm lại máy đã xóa thì dùng lại dòng cũ, để lượt chấm tải về không bị nhân đôi.
        $old = $device->exists ? null : MayChamCong::onlyTrashed()->where(['host' => $data['host'], 'port' => $data['port']])->latest('deleted_at')->first();
        $old?->restore();
        ($old ?? $device)->fill([...($device->exists ? [] : ['comm_password' => null]), ...$data, 'enabled' => $request->boolean('enabled')])->save();

        return response()->json(['message' => "Đã lưu máy {$data['name']}.".($old ? ' Đây là máy đã xóa trước đó nên các lượt chấm cũ được nối lại.' : '')]);
    }

    private function attempt(MayChamCong $device, Closure $work): JsonResponse
    {
        try {
            return response()->json(['message' => "{$device->name}: {$work()}"]);
        } catch (LoiThietBi $e) {
            return response()->json(['message' => "{$device->name}: {$e->getMessage()}"], 422);
        }
    }
}
