<?php

namespace App\KetNoiApi;

use App\Models\KetNoiApi;
use App\NhanSu\DocNguoiNgoai;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** Đăng nhập hệ thống khác, lấy token rồi tải danh sách người dùng. Token chỉ giữ trong lúc chạy. */
final class TaiNguoiNgoai
{
    public function fetch(KetNoiApi $c): DocNguoiNgoai
    {
        $c->exists || throw new LoiKetNoiApi('Chưa lưu cấu hình kết nối.');
        $lock = Cache::lock('api_connection', $c->timeout * 2 + 30);
        $lock->get() || throw new LoiKetNoiApi('Đang có lần tải khác chạy, thử lại sau.');
        set_time_limit($c->timeout * 2 + 60);
        try {
            $people = $this->read($c);
            $c->forceFill(['last_run_at' => now(), 'last_error' => null])->save();

            return $people;
        } catch (LoiKetNoiApi $e) {
            $c->forceFill(['last_error' => Str::limit($e->getMessage(), 490)])->save();
            throw $e;
        } finally {
            $lock->release();
        }
    }

    private function read(KetNoiApi $c): DocNguoiNgoai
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

        $header = trim($c->token_prefix.' '.trim($token));
        $list = $this->call('Lấy danh sách', $c, fn (PendingRequest $http) => $http->withHeaders([$c->token_header => $header])->send($c->list_method, $c->list_url), [$password, $token]);

        return $this->people($c, $list);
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

    private function people(KetNoiApi $c, array $data): DocNguoiNgoai
    {
        $list = $c->list_path === null ? $data : data_get($data, $c->list_path);
        if (! is_array($list)) {
            throw new LoiKetNoiApi("Lấy danh sách: không thấy danh sách ở vị trí \"{$c->list_path}\". Kết quả có: {$this->keys($data)}.");
        }
        try {
            $people = new DocNguoiNgoai(json_encode($list, JSON_THROW_ON_ERROR));
        } catch (RuntimeException $e) {
            throw new LoiKetNoiApi("Lấy danh sách: {$e->getMessage()} Kết quả có: {$this->keys($data)}.");
        }
        // Chỉ nhận được một trang thì báo, không lưu thiếu người.
        $rows = count($people->people) + $people->skipped;
        foreach (['', 'meta.', 'data.', 'pagination.'] as $at) {
            [$pages, $total] = [data_get($data, "{$at}last_page"), data_get($data, "{$at}total")];
            if ((is_numeric($pages) && $pages > 1) || (is_numeric($total) && $total > $rows)) {
                throw new LoiKetNoiApi("Lấy danh sách: API chia trang, mới nhận {$rows} người nên chưa lưu. Thêm tham số lấy tất cả vào địa chỉ, nếu API có.");
            }
        }

        return $people;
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
