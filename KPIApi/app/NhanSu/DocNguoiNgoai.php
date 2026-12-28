<?php

namespace App\NhanSu;

use RuntimeException;

/**
 * Đọc danh sách người dùng của hệ thống khác: JSON như API trả về, hoặc bảng có dòng tên cột (cách nhau bằng tab, dấu phẩy, chấm phẩy).
 * Chỉ lấy các trường ở FIELDS. Mật khẩu, chữ ký, vân tay, liên hệ bị bỏ ngay tại đây.
 */
final class DocNguoiNgoai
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
        $content = trim(preg_replace('/^\xEF\xBB\xBF/', '', $content));
        mb_check_encoding($content, 'UTF-8') || throw new RuntimeException('File không phải UTF-8.');
        $rows = in_array($content[0] ?? '', ['[', '{'], true) ? $this->json($content) : $this->table($content);
        foreach ($rows as $row) {
            $this->add($row);
        }
        if (! $this->people) {
            throw new RuntimeException('File không có người nào.');
        }
    }

    private function add(array $row): void
    {
        $missing = array_filter(self::REQUIRED, fn ($field) => ! array_key_exists($field, $row));
        if ($missing) {
            throw new RuntimeException('Dữ liệu thiếu trường '.implode(', ', $missing).'.');
        }
        $person = [];
        foreach (self::FIELDS as $field => [$column, $length]) {
            $value = is_scalar($row[$field] ?? null) ? trim((string) (is_bool($row[$field]) ? (int) $row[$field] : $row[$field])) : '';
            $person[$column] = $value === '' ? null : mb_substr($value, 0, $length);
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
        // Hệ thống kia dùng 0000-00-00 cho ngày trống.
        $updated = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $person['source_updated_at']);
        $person['source_updated_at'] = $updated && $updated->format('Y-m-d H:i:s') === $person['source_updated_at'] ? $person['source_updated_at'] : null;
        $this->people[$person['external_id']] = $person;
    }

    /** @return list<array<string, mixed>> */
    private function json(string $content): array
    {
        $data = json_decode($content, true);
        is_array($data) || throw new RuntimeException('File JSON bị lỗi: '.json_last_error_msg().'.');
        if (! array_is_list($data)) {
            $lists = array_values(array_filter($data, fn ($v) => is_array($v) && $v !== [] && array_is_list($v) && is_array($v[0])));
            count($lists) === 1 || throw new RuntimeException('Không tìm thấy danh sách người dùng trong JSON.');
            $data = $lists[0];
        }

        return array_filter($data, is_array(...)) === $data ? $data : throw new RuntimeException('Danh sách trong JSON không đúng dạng.');
    }

    /** @return iterable<array<string, string>> */
    private function table(string $content): iterable
    {
        $first = strtok($content, "\r\n") ?: '';
        $counts = array_map(fn ($mark) => substr_count($first, $mark), ["\t" => "\t", ',' => ',', ';' => ';']);
        arsort($counts);
        $mark = array_key_first($counts);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        $header = array_map(fn ($name) => mb_strtolower(trim((string) $name)), fgetcsv($stream, null, $mark, '"', ''));
        while (($cells = fgetcsv($stream, null, $mark, '"', '')) !== false) {
            if ($cells === [null]) {
                continue;
            }
            // Dòng cuối có thể thiếu các ô trống ở đuôi; thừa ô thì cột đã bị lệch.
            count($cells) <= count($header) || throw new RuntimeException('Có dòng nhiều ô hơn dòng tên cột, không đọc chắc được.');
            yield array_combine($header, array_pad($cells, count($header), ''));
        }
        fclose($stream);
    }
}
