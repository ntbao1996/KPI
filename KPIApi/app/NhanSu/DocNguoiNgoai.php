<?php

namespace App\NhanSu;

use RuntimeException;

/**
 * Đọc danh sách người dùng của hệ thống khác.
 * Chỉ lấy các trường ở FIELDS. Mật khẩu, chữ ký, vân tay, liên hệ bị bỏ ngay tại đây.
 */
final class DocNguoiNgoai extends DocDanhSach
{
    /** Trường của hệ thống kia => cột, độ dài tối đa. */
    private const FIELDS = [
        'manguoidung' => ['external_id', 64], 'tennguoidung' => ['name', 255], 'khoa' => ['is_locked', 5],
        'manv' => ['staff_code', 50], 'tendangnhap' => ['username', 100], 'chucvu' => ['position', 255],
        'makhoa' => ['department_code', 100], 'ngay_update' => ['source_updated_at', 30],
    ];

    private const REQUIRED = ['manguoidung', 'tennguoidung', 'khoa'];

    /** @var array<string, array<string, mixed>> người theo external_id */
    public array $people = [];

    /** Số dòng bỏ qua vì thiếu mã hoặc tên. */
    public int $skipped = 0;

    public function __construct(string $content)
    {
        foreach ($this->rows($content, 'manguoidung', array_keys(self::FIELDS)) as $row) {
            $this->add($row);
        }
        if (! $this->people) {
            throw new RuntimeException('File không có người nào.');
        }
    }

    private function add(array $row): void
    {
        $this->requireFields($row, self::REQUIRED);
        $person = [];
        foreach (self::FIELDS as $field => [$column, $length]) {
            $person[$column] = $this->text($row[$field] ?? null, $length);
        }
        if ($person['external_id'] === null || $person['name'] === null) {
            $this->skipped++;

            return;
        }
        if (isset($this->people[$person['external_id']])) {
            throw new RuntimeException("Mã người dùng {$person['external_id']} xuất hiện hai lần.");
        }
        if (! in_array($person['is_locked'], ['0', '1', null], true)) {
            throw new RuntimeException("Trường khoa của {$person['name']} phải là 0 hoặc 1.");
        }
        $person['is_locked'] = $person['is_locked'] === '1';
        // Ô ngày trong Excel là số ngày tính từ 30/12/1899.
        if (is_numeric($person['source_updated_at']) && $person['source_updated_at'] > 0 && $person['source_updated_at'] < 2958466) {
            $person['source_updated_at'] = gmdate('Y-m-d H:i:s', (int) round(($person['source_updated_at'] - 25569) * 86400));
        }
        // Hệ thống kia dùng 0000-00-00 cho ngày trống.
        $updated = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $person['source_updated_at']);
        $person['source_updated_at'] = $updated && $updated->format('Y-m-d H:i:s') === $person['source_updated_at'] ? $person['source_updated_at'] : null;
        $this->people[$person['external_id']] = $person;
    }
}
