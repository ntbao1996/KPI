<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lệnh ghi phải có header riêng. Trang lạ muốn gửi header này thì trình duyệt hỏi CORS trước và bị chặn,
 * nên không thể lén gửi form tới API.
 */
class RequireAjax
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->isMethodSafe() || $request->ajax(), 403, 'Thiếu header X-Requested-With.');

        return $next($request);
    }
}
