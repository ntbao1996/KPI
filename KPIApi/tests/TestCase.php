<?php

namespace Tests;

use App\Http\Middleware\DaDangNhap;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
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
}
