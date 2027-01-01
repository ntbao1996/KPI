<?php

namespace App\NhanSu;

use App\Services\GhiExcelService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** File Excel mẫu cho các chỗ nạp danh sách: trang đầu chỉ có tên cột để điền, trang sau là hướng dẫn. */
final class FileMau
{
    /** Cột => bắt buộc, cách ghi, ví dụ. */
    public const STAFF = [
        'manv' => [true, 'Mã nhân viên, mỗi người một mã khác nhau', 'NV0001'],
        'hovaten' => [true, 'Họ và tên có dấu', 'Nguyễn Văn Mẫu'],
        'gioitinh' => [false, '1 là nam, 2 là nữ', '1'],
        'ngaysinh' => [false, 'Ngày/tháng/năm', '31/12/1990'],
        'didong' => [false, '10 số; Excel làm mất số 0 đầu cũng được', '0900000000'],
        'email' => [false, 'Địa chỉ email', 'mau@example.com'],
        'chucdanhnghenghiep' => [false, 'Chức danh nghề nghiệp', 'Điều dưỡng'],
        'makhoaphong' => [false, 'Mã khoa phòng ở hệ thống kia, đã ghép ở trang Khoa/phòng', 'KP0001'],
        'tenkhoaphong' => [false, 'Tên khoa/phòng đúng như trên web, khi không có mã. Chỉ dùng khi thêm nhân viên mới; người đã có thì giữ theo web', 'Khoa Dược'],
    ];

    public const ACCOUNTS = [
        'manguoidung' => [true, 'Mã người dùng ở hệ thống kia, không được trùng', 'nd-0001'],
        'tennguoidung' => [true, 'Họ và tên có dấu', 'Nguyễn Văn Mẫu'],
        'khoa' => [true, '0 là đang dùng, 1 là đã khóa', '0'],
        'manv' => [false, 'Mã nhân viên; trùng với mã trên web thì tự ghép', 'NV0001'],
        'tendangnhap' => [false, 'Tên đăng nhập ở hệ thống kia', 'nguyenvanmau'],
        'chucvu' => [false, 'Chức vụ', 'Điều dưỡng'],
        'makhoa' => [false, 'Mã khoa/phòng ở hệ thống kia', 'KH02'],
    ];

    public function __construct(private readonly GhiExcelService $writer) {}

    public function download(array $columns, string $name): BinaryFileResponse
    {
        $guide = array_map(fn ($column, $about) => [$column, $about[0] ? 'Có' : 'Không', $about[1], $about[2]], array_keys($columns), $columns);
        $path = $this->writer->write([
            ['name' => 'Danh sách', 'titles' => [], 'columns' => array_fill_keys(array_keys($columns), 22), 'rows' => []],
            ['name' => 'Hướng dẫn', 'titles' => ['Điền vào trang Danh sách, giữ nguyên dòng tên cột'], 'columns' => ['Cột' => 24, 'Bắt buộc' => 12, 'Cách ghi' => 60, 'Ví dụ' => 24], 'rows' => $guide],
        ]);

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }
}
