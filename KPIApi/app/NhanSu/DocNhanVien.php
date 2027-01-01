<?php

namespace App\NhanSu;

use RuntimeException;

/**
 * Đọc danh sách nhân viên từ file nhân sự (Excel .xlsx, JSON hoặc bảng có dòng tên cột).
 * Chỉ lấy các cột ở FIELDS. CCCD, địa chỉ, ngân hàng, bảo hiểm, sức khỏe bị bỏ ngay tại đây.
 */
final class DocNhanVien extends DocDanhSach
{
    private const FIELDS = [
        'manv' => ['staff_code', 50], 'hovaten' => ['name', 150], 'gioitinh' => ['gender', 20], 'ngaysinh' => ['birthday', 20], 'didong' => ['phone', 30],
        'email' => ['email', 150], 'chucdanhnghenghiep' => ['job_title', 150], 'makhoaphong' => ['department_code', 50], 'tenkhoaphong' => ['department', 120],
    ];

    /** @var array<string, array<string, ?string>> nhân viên theo mã nhân viên */
    public array $people = [];

    /** Số dòng bỏ qua vì thiếu mã hoặc tên. */
    public int $skipped = 0;

    /** Số ô điện thoại, email, ngày sinh không hợp lệ nên để trống. */
    public int $invalid = 0;

    public function __construct(string $content)
    {
        foreach ($this->rows($content, 'manv', array_keys(self::FIELDS)) as $row) {
            $this->requireFields($row, ['manv', 'hovaten']);
            $person = [];
            foreach (self::FIELDS as $field => [$column, $length]) {
                $person[$column] = $this->text($row[$field] ?? null, $length);
            }
            if ($person['staff_code'] === null || $person['name'] === null) {
                $this->skipped++;

                continue;
            }
            if (isset($this->people[$person['staff_code']])) {
                throw new RuntimeException("Mã nhân viên {$person['staff_code']} xuất hiện hai lần.");
            }
            foreach (['gender' => $this->gender(...), 'birthday' => $this->birthday(...), 'phone' => $this->phone(...), 'email' => fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) ?: null] as $column => $read) {
                if ($person[$column] !== null && ($person[$column] = $read($person[$column])) === null) {
                    $this->invalid++;
                }
            }
            $this->people[$person['staff_code']] = $person;
        }
        $this->people || throw new RuntimeException('File không có nhân viên nào.');
    }

    /** 1 là nam, 2 là nữ. */
    private function gender(string $value): ?string
    {
        return ['1' => 'male', 'nam' => 'male', '2' => 'female', 'nữ' => 'female'][mb_strtolower($value)] ?? null;
    }

    private function birthday(string $value): ?string
    {
        // Ô ngày trong Excel là số ngày tính từ 30/12/1899.
        $date = is_numeric($value) && $value > 0 && $value < 100000 ? gmdate('Y-m-d', ((int) $value - 25569) * 86400) : null;
        foreach ($date ? [] : ['Y-m-d', 'd/m/Y', 'Ymd'] as $format) {
            $read = \DateTimeImmutable::createFromFormat("!{$format}", $value);
            if ($read && $read->format($format) === $value) {
                $date = $read->format('Y-m-d');
                break;
            }
        }

        return $date !== null && $date >= '1900-01-01' && $date <= date('Y-m-d') ? $date : null;
    }

    /** Excel bỏ số 0 đầu của số điện thoại. */
    private function phone(string $value): ?string
    {
        $digits = preg_replace('/[\s.\-]/', '', $value);
        $digits = preg_match('/^[1-9]\d{8}$/', $digits) ? "0{$digits}" : $digits;

        return preg_match('/^0\d{9,10}$/', $digits) ? $digits : null;
    }
}
