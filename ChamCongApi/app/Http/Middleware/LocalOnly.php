<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Web chưa có đăng nhập nên chỉ cho mở trên chính máy chủ. Thay bằng middleware auth khi có đăng nhập. */
class LocalOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->ip(), ['127.0.0.1', '::1'], true), 403, 'Chỉ mở được trên máy chủ.');

        return $next($request);
    }
}
