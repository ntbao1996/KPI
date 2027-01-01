<?php

namespace Tests;

use App\Http\Middleware\DaDangNhap;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['logging.channels.thao_tac' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $this->withHeader('X-Requested-With', 'XMLHttpRequest'); // như KPIWeb
    }

    protected function account(string $role, ?int $employeeId = null, array $extra = []): User
    {
        return User::grantLogin($extra + ['username' => $role.User::whereNotNull('username')->count(), 'name' => $role, 'password' => 'mat-khau-thu', 'role' => $role,
            'employee_id' => $employeeId, 'is_active' => true, 'must_change_password' => false]);
    }

    /** Đăng nhập thẳng, không qua API. */
    protected function signIn(User $user): static
    {
        return $this->actingAs($user)->withSession([DaDangNhap::SESSION_KEY => $user->passwordMark()]);
    }

    /** @return list<array{string, string, string}> phương thức, đường dẫn, quyền cần có */
    protected function endpoints(): array
    {
        $list = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || $route->uri() === 'api/auth/login') {
                continue;
            }
            $gate = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_contains($m, 'DaDangNhap:')) ?? ':none';
            $list[] = [$route->methods()[0], '/'.preg_replace('/\{\w+\}/', '999', $route->uri()), substr(strrchr($gate, ':'), 1)];
        }

        return $list;
    }
}
