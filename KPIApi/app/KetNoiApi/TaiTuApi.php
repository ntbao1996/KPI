<?php

namespace App\KetNoiApi;

use App\Models\KetNoiApi;
use App\NhanSu\DocKhoaPhong;
use App\NhanSu\DocNhanVien;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** Đăng nhập hệ thống khác, lấy token rồi tải danh mục khoa phòng, danh mục nhân viên. Token chỉ giữ trong lúc chạy. */
final class TaiTuApi
{
    public function staff(KetNoiApi $c): DocNhanVien
    {
        return $this->run($c, fn (string $token) => $this->readStaff($c, $token));
    }

    public function departments(KetNoiApi $c): DocKhoaPhong
    {
        $c->department_url !== null || throw new LoiKetNoiApi('Chưa khai địa chỉ danh mục khoa phòng ở trang Kết nối API.');

        return $this->run($c, fn (string $token) => $this->readDepartments($c, $token));
    }

    /** @return array{DocNhanVien, ?DocKhoaPhong} cả hai danh mục, dùng chung một lần đăng nhập; khoa phòng trống khi chưa khai địa chỉ */
    public function both(KetNoiApi $c): array
    {
        return $this->run($c, fn (string $token) => [$this->readStaff($c, $token), $c->department_url === null ? null : $this->readDepartments($c, $token)]);
    }

    private function run(KetNoiApi $c, callable $read): mixed
    {
        $c->exists || throw new LoiKetNoiApi('Chưa lưu cấu hình kết nối.');
        $lock = Cache::lock('api_connection', $c->timeout * 3 + 30);
        $lock->get() || throw new LoiKetNoiApi('Đang có lần tải khác chạy, thử lại sau.');
        set_time_limit($c->timeout * 3 + 60);
        try {
            $data = $read($this->token($c));
            $c->forceFill(['last_run_at' => now(), 'last_error' => null])->save();

            return $data;
        } catch (LoiKetNoiApi $e) {
            $c->forceFill(['last_error' => Str::limit($e->getMessage(), 490)])->save();
            throw $e;
        } finally {
            $lock->release();
        }
    }

    private function token(KetNoiApi $c): string
    {
        try {
            $password = $c->password;
        } catch (DecryptException) {
            throw new LoiKetNoiApi('Không đọc được mật khẩu đã lưu. Hãy nhập lại mật khẩu rồi lưu.');
        }
        $body = [$c->username_field => $c->username, $c->password_field => $password];
        $login = $this->call('Đăng nhập', $c, fn (PendingRequest $http) => ($c->login_format === 'form' ? $http->asForm() : $http->asJson())->post($c->login_url, $body), [$password]);
        $token = data_get($login, $c->token_path);
        if (! is_string($token) || trim($token) === '') {
            throw new LoiKetNoiApi("Đăng nhập: không thấy token ở vị trí \"{$c->token_path}\". Kết quả có: {$this->keys($login)}.");
        }

        return trim($token);
    }

    private function readStaff(KetNoiApi $c, string $token): DocNhanVien
    {
        return $this->list('Danh mục nhân viên', $c, $token, $c->list_method, $c->list_url, $c->list_path, DocNhanVien::class, fn ($d) => count($d->people));
    }

    private function readDepartments(KetNoiApi $c, string $token): DocKhoaPhong
    {
        return $this->list('Danh mục khoa phòng', $c, $token, $c->department_method, $c->department_url, $c->department_path, DocKhoaPhong::class, fn ($d) => count($d->departments));
    }

    /** @param  list<string>  $secrets  không được xuất hiện trong thông báo lỗi */
    private function call(string $step, KetNoiApi $c, callable $send, array $secrets): array
    {
        try {
            // Không đi theo chuyển hướng, để mật khẩu và token không bị gửi sang nơi khác.
            /** @var Response $response */
            $response = $send(Http::timeout($c->timeout)->connectTimeout(min(10, $c->timeout))->withoutRedirecting()->acceptJson());
        } catch (ConnectionException $e) {
            throw new LoiKetNoiApi("{$step}: không kết nối được. ".Str::before($e->getMessage(), ' (see '));
        } catch (InvalidArgumentException) {
            throw new LoiKetNoiApi("{$step}: địa chỉ hoặc token không hợp lệ.");
        }
        if ($response->redirect()) {
            throw new LoiKetNoiApi("{$step}: API chuyển sang địa chỉ khác. Kiểm tra lại địa chỉ, ví dụ http hay https.");
        }
        $data = json_decode($response->body(), true);
        if (! $response->successful()) {
            $said = is_array($data) && is_string($data['message'] ?? null) ? Str::limit($data['message'], 200) : '';
            $said = Str::contains($said, array_filter($secrets)) ? '' : $said;
            throw new LoiKetNoiApi("{$step}: API trả lỗi {$response->status()}".($said === '' ? '.' : ", \"{$said}\"."));
        }

        return is_array($data) ? $data : throw new LoiKetNoiApi("{$step}: kết quả không phải JSON. Kiểm tra lại địa chỉ.");
    }

    /** @param  class-string  $reader  lớp đọc danh sách */
    private function list(string $step, KetNoiApi $c, string $token, string $method, string $url, ?string $path, string $reader, callable $count): mixed
    {
        $data = $this->call($step, $c, fn (PendingRequest $http) => $http->withHeaders([$c->token_header => trim("{$c->token_prefix} {$token}")])->send($method, $url), [(string) $c->password, $token]);
        $list = $path === null ? $data : data_get($data, $path);
        if (! is_array($list)) {
            throw new LoiKetNoiApi("{$step}: không thấy danh sách ở vị trí \"{$path}\". Kết quả có: {$this->keys($data)}.");
        }
        try {
            $read = new $reader(json_encode($list, JSON_THROW_ON_ERROR));
        } catch (RuntimeException $e) {
            throw new LoiKetNoiApi("{$step}: {$e->getMessage()} Kết quả có: {$this->keys($data)}.");
        }
        // Chỉ nhận được một trang thì báo, không lưu thiếu.
        $rows = $count($read) + $read->skipped;
        foreach (['', 'meta.', 'data.', 'pagination.'] as $at) {
            [$pages, $total] = [data_get($data, "{$at}last_page"), data_get($data, "{$at}total")];
            if ((is_numeric($pages) && $pages > 1) || (is_numeric($total) && $total > $rows)) {
                throw new LoiKetNoiApi("{$step}: API chia trang, mới nhận {$rows} dòng nên chưa lưu. Thêm tham số lấy tất cả vào địa chỉ, nếu API có.");
            }
        }

        return $read;
    }

    /** Tên các trường ở hai mức đầu, không kèm giá trị. */
    private function keys(array $data): string
    {
        $names = [];
        foreach (array_is_list($data) ? [] : $data as $key => $value) {
            $inside = is_array($value) && ! array_is_list($value) ? array_slice(array_keys($value), 0, 10) : [];
            array_push($names, ...($inside ? array_map(fn ($k) => "{$key}.{$k}", $inside) : [(string) $key]));
        }

        return $names ? Str::limit(implode(', ', array_slice($names, 0, 15)), 250) : '(không có tên trường)';
    }
}
