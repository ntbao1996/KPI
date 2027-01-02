<?php

namespace App\Services;

/** Các quyền tick được trên từng tài khoản. Tài khoản và Kết nối API chỉ dành cho quản trị nên không có ở đây. */
final class DanhMucQuyen
{
    /** nhóm => [tên, quyền => cách gọi]. Tên quyền đầy đủ là "nhóm.quyền", dùng ở routes/api.php. */
    public const GROUPS = [
        'timesheets' => ['Bảng công của mọi người', ['view' => 'Xem', 'close' => 'Chốt tháng', 'export' => 'Xuất Excel', 'reopen' => 'Mở lại tháng đã chốt', 'rules' => 'Sửa các mức đi trễ, về sớm', 'marks' => 'Sửa quy tắc ghi ký hiệu', 'waive' => 'Xử lý phản hồi, không ghi nhận trễ sớm']],
        'requests' => ['Đơn từ của mọi người', ['view' => 'Xem', 'edit' => 'Nhập hộ', 'approve' => 'Duyệt cấp 2, hủy đơn đã duyệt']],
        'punches' => ['Dữ liệu chấm', ['view' => 'Xem', 'export' => 'Xuất CSV', 'correct' => 'Chấm bù, chỉnh giờ', 'sync' => 'Tải dữ liệu từ máy']],
        'employees' => ['Nhân viên', ['view' => 'Xem', 'edit' => 'Thêm, sửa', 'delete' => 'Xóa', 'import' => 'Nạp từ API, file', 'link' => 'Ghép mã', 'device' => 'Tạo mã trên máy chấm công']],
        'schedules' => ['Lịch làm việc', ['view' => 'Xem', 'edit' => 'Thêm, sửa, chốt tuần', 'override' => 'Sửa tuần đã chốt']],
        'calendar' => ['Lịch trực, ngày lễ, ngày mổ', ['view' => 'Xem', 'edit' => 'Thêm, sửa', 'delete' => 'Xóa']],
        'exemptions' => ['Ngoại lệ', ['view' => 'Xem', 'edit' => 'Thêm, sửa', 'delete' => 'Xóa']],
        'departments' => ['Khoa phòng', ['view' => 'Xem', 'edit' => 'Thêm, sửa', 'delete' => 'Xóa', 'link' => 'Nạp và ghép']],
        'units' => ['Chức danh', ['view' => 'Xem', 'edit' => 'Thêm, sửa', 'delete' => 'Xóa']],
        'devices' => ['Máy chấm công', ['view' => 'Xem', 'edit' => 'Thêm, sửa', 'delete' => 'Xóa', 'sync' => 'Tải dữ liệu, thử kết nối']],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        $all = [];
        foreach (self::GROUPS as $group => [, $actions]) {
            foreach (array_keys($actions) as $action) {
                $all[] = "{$group}.{$action}";
            }
        }

        return $all;
    }

    /**
     * Quyền có sẵn của vai trò, dùng khi tài khoản chưa được tick riêng.
     *
     * @return list<string>
     */
    public static function template(string $role): array
    {
        return match ($role) {
            'admin' => self::all(),
            'hr' => array_values(array_filter(self::all(), fn ($p) => ! in_array($p, ['timesheets.reopen', 'timesheets.rules', 'timesheets.marks', 'employees.device', 'schedules.override'], true) && ! str_starts_with($p, 'devices.'))),
            default => [],
        };
    }

    /**
     * Có quyền khác của một phần thì phải xem được phần đó.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function withView(array $permissions): array
    {
        $views = array_map(fn ($p) => strtok($p, '.').'.view', $permissions);

        return array_values(array_intersect(self::all(), [...$permissions, ...$views]));
    }

    /** @param  list<string>  $permissions */
    public static function describe(array $permissions): array
    {
        return array_map(function ($p) {
            [$group, $action] = explode('.', $p);

            return self::GROUPS[$group][0].': '.self::GROUPS[$group][1][$action];
        }, array_values($permissions));
    }
}
