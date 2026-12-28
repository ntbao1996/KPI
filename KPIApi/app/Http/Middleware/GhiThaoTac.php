<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Ghi ai làm gì, lúc nào: mọi thay đổi, đăng nhập và xuất file. Không ghi nội dung gửi lên vì có mật khẩu và dữ liệu nhân viên. */
class GhiThaoTac
{
    public function handle(Request $request, Closure $next): Response
    {
        $before = $request->user()?->username;
        $response = $next($request);
        if (! $request->isMethodSafe() || str_ends_with($request->path(), '/export')) {
            // Ghi nhật ký bị lỗi thì không làm hỏng thao tác đã xong.
            rescue(fn () => Log::channel('thao_tac')->info($request->method().' '.$request->getPathInfo(), [
                'user' => $before ?? $request->user()?->username, 'status' => $response->getStatusCode(), 'ip' => $request->ip(),
            ] + ($request->is('api/auth/login') ? ['login' => $this->username($request)] : [])));
        }

        return $response;
    }

    /** Có người gõ nhầm mật khẩu vào ô tên đăng nhập, nên tên không tồn tại thì không ghi ra. */
    private function username(Request $request): string
    {
        $name = $request->input('username');

        return is_string($name) && preg_match(User::USERNAME_PATTERN, $name) && User::where('username', strtolower($name))->exists() ? strtolower($name) : '(không có tài khoản này)';
    }
}
