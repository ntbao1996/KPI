<?php

namespace App\ThietBi;

use App\Models\MayChamCong;

/** Thêm loại máy mới: viết một lớp theo giao diện này rồi đăng ký trong AppServiceProvider. */
interface KetNoiMay
{
    public function label(): string;

    /** Kết nối thử, trả về số serial nếu có. */
    public function test(MayChamCong $device): ?string;

    /** Đọc toàn bộ nhân viên và log. Không được xóa hay sửa dữ liệu trên máy. */
    public function read(MayChamCong $device): DuLieuMay;
}
