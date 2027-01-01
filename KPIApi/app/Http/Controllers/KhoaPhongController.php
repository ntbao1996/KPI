<?php

namespace App\Http\Controllers;

use App\Models\KhoaPhong;

/** Danh mục khoa phòng trên web. */
class KhoaPhongController extends DanhMucController
{
    protected const TABLE_MODEL = KhoaPhong::class;

    protected const LABEL = 'khoa phòng';

    protected const USED_BY = ['employees' => 'nhân viên', 'external' => 'khoa phòng ở hệ thống khác đang ghép'];
}
