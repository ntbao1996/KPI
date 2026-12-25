<?php

namespace App\Http\Controllers;

use App\Devices\AttLogFile;
use App\Devices\DeviceException;
use App\Devices\DriverRegistry;
use App\Models\Device;
use App\Services\SyncService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeviceController extends Controller
{
    public function __construct(private readonly DriverRegistry $drivers, private readonly SyncService $sync) {}

    public function index(): JsonResponse
    {
        return response()->json(['devices' => Device::orderBy('name')->get(), 'drivers' => $this->drivers->labels()]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Device);
    }

    public function update(Request $request, Device $device)
    {
        return $this->save($request, $device);
    }

    public function test(Device $device)
    {
        return $this->attempt($device, function () use ($device) {
            $serial = $this->sync->test($device);

            return $serial ? "kết nối được, serial {$serial}." : 'kết nối được.';
        });
    }

    public function sync(Device $device)
    {
        return $this->attempt($device, fn () => (string) $this->sync->sync($device));
    }

    public function import(Request $request)
    {
        $data = $request->validate(['device_id' => 'required|exists:devices,id', 'file' => 'required|file|max:51200']);
        $device = Device::findOrFail($data['device_id']);

        return $this->attempt($device, fn () => (string) $this->sync->store($device, AttLogFile::parse($data['file']->getRealPath())));
    }

    private function save(Request $request, Device $device): JsonResponse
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
        if (($data['comm_password'] ?? null) === null) {
            unset($data['comm_password']);
        }
        $device->fill([...$data, 'enabled' => $request->boolean('enabled')])->save();

        return response()->json(['message' => "Đã lưu máy {$device->name}."]);
    }

    private function attempt(Device $device, Closure $work): JsonResponse
    {
        try {
            return response()->json(['message' => "{$device->name}: {$work()}"]);
        } catch (DeviceException $e) {
            return response()->json(['message' => "{$device->name}: {$e->getMessage()}"], 422);
        }
    }
}
