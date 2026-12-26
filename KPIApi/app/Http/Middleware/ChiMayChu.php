<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chỉ cho mở trên chính máy chủ. Bỏ khi web đã có HTTPS, nếu không mật khẩu đi qua mạng không mã hóa. */
class ChiMayChu
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->ip(), ['127.0.0.1', '::1'], true), 403, 'Chỉ mở được trên máy chủ.');

        return $next($request);
    }
}
