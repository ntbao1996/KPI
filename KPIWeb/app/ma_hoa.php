<?php

// Mã hóa tham số trên địa chỉ trang, cùng cách với js/ma_hoa.js (ChaCha20-Poly1305).
// Trình duyệt cũng giữ khóa để tạo link, nên đây chỉ là che và chống sửa tay; quyền xem dữ liệu vẫn do KPIApi kiểm tra.

/** Khóa 32 byte, dạng base64. Lấy từ biến môi trường CHAMCONG_URL_KEY, không có thì web tự tạo app/khoa_url.php ở lần chạy đầu. */
function khoaUrl(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $file = __DIR__.'/khoa_url.php';
    $key = getenv('CHAMCONG_URL_KEY') ?: (is_file($file) ? require $file : null);
    if ($key === null) {
        $temp = tempnam(__DIR__, 'khoa');
        if ($temp === false || file_put_contents($temp, "<?php\n\n// Khóa mã hóa tham số trên địa chỉ trang. Không đưa lên Git. Xóa file này thì web tạo khóa mới, link đã lưu sẽ hết dùng được.\nreturn '".base64_encode(random_bytes(32))."';\n") === false) {
            http_response_code(500);
            exit('Không ghi được file khóa trong KPIWeb/app.');
        }
        // Hai trang cùng tạo một lúc thì chỉ giữ file của trang xong trước.
        is_file($file) ? unlink($temp) : (@rename($temp, $file) || @unlink($temp));
        $key = require $file;
    }
    if (strlen((string) base64_decode((string) $key, true)) !== 32) {
        http_response_code(500);
        exit('Khóa mã hóa URL phải là 32 byte dạng base64.');
    }

    return $key;
}

/** Chữ thường thành chuỗi dùng được trong địa chỉ. */
function maHoa(string $text): string
{
    $nonce = random_bytes(12);
    $data = openssl_encrypt($text, 'chacha20-poly1305', base64_decode(khoaUrl()), OPENSSL_RAW_DATA, $nonce, $tag);

    return rtrim(strtr(base64_encode($nonce.$tag.$data), '+/', '-_'), '=');
}

/** Ngược lại với maHoa; null khi chuỗi hỏng, bị sửa hoặc sai khóa. */
function giaiMa(string $code): ?string
{
    $raw = base64_decode(strtr($code, '-_', '+/'), true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $text = openssl_decrypt(substr($raw, 28), 'chacha20-poly1305', base64_decode(khoaUrl()), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

    return $text === false ? null : $text;
}

/** Địa chỉ một trang, ví dụ pageUrl(['page' => 'nhan_vien']). */
function pageUrl(array $values): string
{
    return '?d='.maHoa(http_build_query($values));
}
