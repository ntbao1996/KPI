<?php

namespace App\Devices;

use App\Models\Device;

/** Thêm loại máy mới: viết một lớp theo giao diện này rồi đăng ký trong AppServiceProvider. */
interface DeviceDriver
{
    public function label(): string;

    /** Kết nối thử, trả về số serial nếu có. */
    public function test(Device $device): ?string;

    /** Đọc toàn bộ nhân viên và log. Không được xóa hay sửa dữ liệu trên máy. */
    public function read(Device $device): DeviceData;
}
