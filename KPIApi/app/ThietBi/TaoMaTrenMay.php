<?php

namespace App\ThietBi;

use App\Models\MayChamCong;

/** Máy cho web xem danh sách mã và thêm người mới. Chỉ thêm, không sửa hay xóa người đang có. */
interface TaoMaTrenMay
{
    public function canCreate(): bool;

    /**
     * @param  list<string>  $known  mã web đang có
     * @return list<array{code: string, name: string, fingers: int, admin: bool, status: string}> status: ready, waiting (chờ lấy vân tay), missing (máy không có)
     */
    public function codes(MayChamCong $device, array $known): array;

    /**
     * @param  list<array{code: string, name: string}>  $people
     * @return list<array{code: string, name: string, status: string}> status: added, exists (mã đã có người dùng, không ghi), failed; name là tên đọc lại từ máy
     */
    public function addPeople(MayChamCong $device, array $people): array;
}
