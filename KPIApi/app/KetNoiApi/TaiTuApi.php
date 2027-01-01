<?php

namespace App\KetNoiApi;

use App\Models\KetNoiApi;
use App\NhanSu\DocKhoaPhong;
use App\NhanSu\DocNhanVien;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** Gọi API của hệ thống khác: lấy token, rồi dùng token tải danh mục khoa phòng, danh mục nhân viên. Token chỉ giữ trong lúc chạy. */
final class TaiTuApi
{
    public function staff(KetNoiApi $api): DocNhanVien
    {
        return $this->list($api, DocNhanVien::class, fn ($d) => count($d->people));
    }

    public function departments(KetNoiApi $api): DocKhoaPhong
    {
        return $this->list($api, DocKhoaPhong::class, fn ($d) => count($d->departments) + $d->repeated);
    }

    /** Thử lấy token, không trả token ra ngoài. */
    public function login(KetNoiApi $api): string
    {
        $this->exclusive(fn () => $this->token($api));

        return 'Lấy được token.';
    }

    private function exclusive(callable $work): mixed
    {
        // Một lần tải gọi nhiều nhất hai API, mỗi API chờ tối đa 60 giây.
        $lock = Cache::lock('api_connection', 150);
        $lock->get() || throw new LoiKetNoiApi('Đang có lần tải khác chạy, thử lại sau.');
        set_time_limit(180);
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** Chạy rồi ghi lại kết quả lần gọi vào dòng của API. */
    private function record(KetNoiApi $api, callable $work): mixed
    {
        try {
            $result = $work();
            $api->forceFill(['last_run_at' => now(), 'last_error' => null])->save();

            return $result;
        } catch (LoiKetNoiApi $e) {
            $api->forceFill(['last_error' => Str::limit($e->getMessage(), 490)])->save();
            throw $e;
        }
    }

    private function token(KetNoiApi $api): string
    {
        return $this->record($api, function () use ($api) {
            $body = [$api->username_field => $api->username, $api->password_field => $this->password($api)];
            $login = $this->call($api, fn (PendingRequest $http) => ($api->login_format === 'form' ? $http->asForm() : $http->asJson())->post($api->url, $body), [$this->password($api)]);
            $token = data_get($login, $api->token_path);
            // Có API trả mã 200 cả khi từ chối đăng nhập, chỉ để token trống.
            if (in_array($token, [null, '', false, []], true) && Arr::has($login, $api->token_path)) {
                $said = $this->said($login, [$this->password($api)]);
                throw new LoiKetNoiApi("{$api->name}: API không cấp token".($said === '' ? '' : ", báo \"{$said}\"").'. Kiểm tra tài khoản, mật khẩu và tên trường tài khoản, mật khẩu ở mục Nâng cao.');
            }
            if (! is_string($token) || trim($token) === '') {
                throw new LoiKetNoiApi("{$api->name}: không thấy token ở vị trí \"{$api->token_path}\". Kết quả có: {$this->keys($login)}.");
            }

            return trim($token);
        });
    }

    private function password(KetNoiApi $api): string
    {
        try {
            return (string) $api->password;
        } catch (DecryptException) {
            throw new LoiKetNoiApi("{$api->name}: không đọc được mật khẩu đã lưu. Hãy nhập lại mật khẩu rồi lưu.");
        }
    }

    /** @param  class-string  $reader  lớp đọc danh sách */
    private function list(KetNoiApi $api, string $reader, callable $count): mixed
    {
        return $this->exclusive(fn () => $this->record($api, function () use ($api, $reader, $count) {
            $login = $api->tokenApi;
            $login->enabled || throw new LoiKetNoiApi("{$api->name}: API lấy token \"{$login->name}\" đang tắt.");
            $token = $this->token($login);
            $data = $this->call($api, fn (PendingRequest $http) => $http->withHeaders([$login->token_header => trim("{$login->token_prefix} {$token}")])->send($api->method, $api->url), [$this->password($login), $token]);
            $list = $api->list_path === null ? $data : data_get($data, $api->list_path);
            if (! is_array($list)) {
                throw new LoiKetNoiApi("{$api->name}: không thấy danh sách ở vị trí \"{$api->list_path}\". Kết quả có: {$this->keys($data)}.");
            }
            try {
                $read = new $reader(json_encode($list, JSON_THROW_ON_ERROR));
            } catch (RuntimeException $e) {
                throw new LoiKetNoiApi("{$api->name}: {$e->getMessage()} Kết quả có: {$this->keys($data)}.");
            }
            // Chỉ nhận được một trang thì báo, không lưu thiếu.
            $rows = $count($read) + $read->skipped;
            foreach (['', 'meta.', 'data.', 'pagination.'] as $at) {
                [$pages, $total] = [data_get($data, "{$at}last_page"), data_get($data, "{$at}total")];
                if ((is_numeric($pages) && $pages > 1) || (is_numeric($total) && $total > $rows)) {
                    throw new LoiKetNoiApi("{$api->name}: API chia trang, mới nhận {$rows} dòng nên chưa lưu. Thêm tham số lấy tất cả vào địa chỉ, nếu API có.");
                }
            }

            return $read;
        }));
    }

    /** @param  list<string>  $secrets  không được xuất hiện trong thông báo lỗi */
    private function call(KetNoiApi $api, callable $send, array $secrets): array
    {
        try {
            // Không đi theo chuyển hướng, để mật khẩu và token không bị gửi sang nơi khác.
            /** @var Response $response */
            $response = $send(Http::timeout($api->timeout)->connectTimeout(min(10, $api->timeout))->withoutRedirecting()->acceptJson());
        } catch (ConnectionException $e) {
            throw new LoiKetNoiApi("{$api->name}: không kết nối được. ".Str::before($e->getMessage(), ' (see ').$this->hint($api, $e->getMessage()));
        } catch (InvalidArgumentException) {
            throw new LoiKetNoiApi("{$api->name}: địa chỉ hoặc token không hợp lệ.");
        }
        if ($response->redirect()) {
            throw new LoiKetNoiApi("{$api->name}: API chuyển sang địa chỉ khác. Kiểm tra lại địa chỉ, ví dụ http hay https.");
        }
        $data = json_decode($response->body(), true);
        if (! $response->successful()) {
            $said = $this->said($data, $secrets);
            throw new LoiKetNoiApi("{$api->name}: API trả lỗi {$response->status()}".($said === '' ? '.' : ", \"{$said}\"."));
        }

        return is_array($data) ? $data : throw new LoiKetNoiApi("{$api->name}: kết quả không phải JSON. Kiểm tra lại địa chỉ.");
    }

    /** Lời báo của API, bỏ trống nếu có chứa mật khẩu hoặc token. */
    private function said(mixed $data, array $secrets): string
    {
        $said = is_array($data) && is_string($data['message'] ?? null) ? trim($data['message']) : '';

        return Str::contains($said, array_filter($secrets)) ? '' : Str::limit($said, 200);
    }

    /** Gợi ý cách sửa khi không tìm ra máy chủ. */
    private function hint(KetNoiApi $api, string $error): string
    {
        return match (true) {
            ! str_contains($error, 'Could not resolve host') => '',
            $api->network === 'online' => '. Kiểm tra lại địa chỉ và kết nối Internet.',
            default => '. Máy chạy web không tra được tên máy chủ nội bộ này; nhờ bộ phận mạng đặt DNS nội bộ cho máy.',
        };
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
