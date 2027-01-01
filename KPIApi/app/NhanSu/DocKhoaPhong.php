<?php

namespace App\NhanSu;

use RuntimeException;

/** Đọc danh mục khoa phòng của hệ thống khác. Chỉ lấy các cột ở FIELDS; số liệu điều dưỡng, hộ lý bị bỏ. */
final class DocKhoaPhong extends DocDanhSach
{
    private const FIELDS = ['makhoaphong' => ['code', 50], 'tenkhoaphong' => ['name', 255], 'makhoa' => ['short_code', 100], 'anhien_khoaphong' => ['is_visible', 5]];

    /** @var array<string, array{code: string, name: string, short_code: ?string, is_visible: bool}> theo mã khoa phòng */
    public array $departments = [];

    /** Số dòng bỏ qua vì thiếu mã hoặc tên. */
    public int $skipped = 0;

    /** Số dòng lặp lại khoa phòng đã có, đã gộp. API có thể trả danh sách nhân viên, mỗi người kèm khoa phòng của mình. */
    public int $repeated = 0;

    public function __construct(string $content)
    {
        foreach ($this->rows($content, 'makhoaphong', array_keys(self::FIELDS)) as $row) {
            $this->requireFields($row, ['makhoaphong', 'tenkhoaphong']);
            $department = [];
            foreach (self::FIELDS as $field => [$column, $length]) {
                $department[$column] = $this->text($row[$field] ?? null, $length);
            }
            if ($department['code'] === null || $department['name'] === null) {
                $this->skipped++;

                continue;
            }
            $department['is_visible'] = $department['is_visible'] !== '0';
            if ($same = $this->departments[$department['code']] ?? null) {
                $same === $department || throw new RuntimeException("Mã khoa phòng {$department['code']} xuất hiện hai lần với thông tin khác nhau: \"{$same['name']}\" và \"{$department['name']}\".");
                $this->repeated++;

                continue;
            }
            $this->departments[$department['code']] = $department;
        }
        $this->departments || throw new RuntimeException('Danh mục không có khoa phòng nào.');
    }
}
