<?php

namespace App\Http\Controllers;

use App\Models\NhomLich;

/** Danh mục chức danh: cách chia trong bảng giờ làm việc. */
class DonViController extends DanhMucController
{
    protected const TABLE_MODEL = NhomLich::class;

    protected const LABEL = 'chức danh';
}
