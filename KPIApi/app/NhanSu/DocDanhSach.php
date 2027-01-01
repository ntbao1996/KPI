<?php

namespace App\NhanSu;

use RuntimeException;

/** Đọc danh sách người: JSON như API trả về, file Excel .xlsx, hoặc bảng có dòng tên cột (cách nhau bằng tab, dấu phẩy, chấm phẩy). */
abstract class DocDanhSach
{
    /**
     * @param  string  $key  cột bắt buộc, để tìm đúng trang tính
     * @param  list<string>  $fields  các cột cần lấy
     * @return iterable<array<string, mixed>>
     */
    protected function rows(string $content, string $key, array $fields): iterable
    {
        if (str_starts_with($content, "PK\x03\x04")) {
            return DocBangExcel::read($content, $key, $fields);
        }
        if (str_starts_with($content, "\xD0\xCF\x11\xE0")) {
            throw new RuntimeException('File Excel đời cũ (.xls) hoặc có đặt mật khẩu. Mở bằng Excel rồi lưu lại dạng .xlsx, không mật khẩu.');
        }
        $content = trim(preg_replace('/^\xEF\xBB\xBF/', '', $content));
        mb_check_encoding($content, 'UTF-8') || throw new RuntimeException('File không phải UTF-8.');
        $content !== '' || throw new RuntimeException('File trống.');

        return in_array($content[0] ?? '', ['[', '{'], true) ? $this->json($content) : $this->table($content);
    }

    protected function requireFields(array $row, array $fields): void
    {
        $missing = array_filter($fields, fn ($field) => ! array_key_exists($field, $row));
        if ($missing) {
            throw new RuntimeException('Dữ liệu thiếu trường '.implode(', ', $missing).'.');
        }
    }

    protected function text(mixed $value, int $length): ?string
    {
        $value = is_scalar($value) ? trim((string) (is_bool($value) ? (int) $value : $value)) : '';

        return $value === '' ? null : mb_substr($value, 0, $length);
    }

    /** @return list<array<string, mixed>> */
    private function json(string $content): array
    {
        $data = json_decode($content, true);
        is_array($data) || throw new RuntimeException('File JSON bị lỗi: '.json_last_error_msg().'.');
        if (! array_is_list($data)) {
            $lists = array_values(array_filter($data, fn ($v) => is_array($v) && $v !== [] && array_is_list($v) && is_array($v[0])));
            count($lists) === 1 || throw new RuntimeException('Không tìm thấy danh sách người trong JSON.');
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
