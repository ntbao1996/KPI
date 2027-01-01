<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phải đăng nhập và đủ quyền. Tham số: self (chỉ cần đăng nhập, kể cả khi chưa đổi mật khẩu tạm), employee, admin hoặc tên quyền trong DanhMucQuyen.
 * AuthenticatesRequests để Laravel chạy lớp này trước khi tìm dữ liệu theo id trên đường dẫn.
 */
class DaDangNhap implements AuthenticatesRequests
{
    public const SESSION_KEY = 'password_mark';

    public function handle(Request $request, Closure $next, string $need = 'admin'): Response
    {
        $user = $request->user();
        // Khóa tài khoản, nhân viên nghỉ việc hoặc đổi mật khẩu thì phiên cũ hết hiệu lực ngay.
        if ($user && (! $user->is_active || $user->hasLeft() || ! hash_equals($user->passwordMark(), (string) $request->session()->get(self::SESSION_KEY)))) {
            Auth::logout();
            $request->session()->invalidate();
            $user = null;
        }
        if (! $user) {
            return response()->json(['message' => 'Chưa đăng nhập hoặc phiên đã hết hạn.'], 401);
        }
        if ($need !== 'self') {
            if ($user->must_change_password) {
                return response()->json(['message' => 'Phải đổi mật khẩu tạm trước.', 'must_change_password' => true], 403);
            }
            abort_unless($user->mayDo($need), 403, 'Bạn không có quyền dùng phần này.');
        }

        return $next($request);
    }
}
