<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DaDangNhap;
use App\Models\User;
use App\Services\CapTaiKhoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Đăng nhập, đăng xuất, đổi mật khẩu của chính mình. */
class DangNhapController extends Controller
{
    private const MAX_FAILS = 5;

    private const WAIT_SECONDS = 60;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['username' => 'required|string|max:50', 'password' => 'required|string|max:255'],
            [], ['username' => 'tên đăng nhập', 'password' => 'mật khẩu']);
        $username = Str::lower($data['username']);
        $key = "login:{$username}|{$request->ip()}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILS)) {
            return response()->json(['message' => 'Đăng nhập sai quá nhiều lần. Thử lại sau '.RateLimiter::availableIn($key).' giây.'], 429);
        }
        // Tính lượt trước khi kiểm tra để gửi dồn nhiều yêu cầu cùng lúc cũng không vượt được giới hạn.
        RateLimiter::hit($key, self::WAIT_SECONDS);
        // MySQL coi "admín" và "admin" là một, nên tên lạ phải bị từ chối, nếu không sẽ lách được giới hạn số lần sai.
        $signedIn = preg_match(User::USERNAME_PATTERN, $username) && Auth::attempt(['username' => $username, 'password' => $data['password'], 'is_active' => true]);
        if (! $signedIn || Auth::user()->hasLeft()) {
            $signedIn && Auth::logout();
            throw ValidationException::withMessages(['username' => 'Sai tên đăng nhập hoặc mật khẩu, hoặc tài khoản đã bị khóa.']);
        }
        RateLimiter::clear($key);
        $user = Auth::user();
        if ($user->isUnclaimed() && $user->password_expires_at->isPast()) {
            Auth::logout();
            throw ValidationException::withMessages(['username' => 'Mật khẩu tạm đã quá hạn. Nhờ quản trị bấm Cấp mật khẩu.']);
        }
        $request->session()->put(DaDangNhap::SESSION_KEY, $user->passwordMark());

        return response()->json($this->person($user));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->person($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();

        return response()->json(['message' => 'Đã đăng xuất.']);
    }

    public function changePassword(Request $request, CapTaiKhoanService $accounts): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => 'required|string|max:255',
            'password' => User::PASSWORD_RULES,
        ], User::PASSWORD_MESSAGES, ['current_password' => 'mật khẩu hiện tại', 'password' => 'mật khẩu mới']);
        $key = "password:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILS)) {
            return response()->json(['message' => 'Nhập sai quá nhiều lần. Thử lại sau '.RateLimiter::availableIn($key).' giây.'], 429);
        }
        if (! Hash::check($data['current_password'], $user->password)) {
            RateLimiter::hit($key, self::WAIT_SECONDS);
            throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại không đúng.']);
        }
        if ($data['password'] === $data['current_password']) {
            throw ValidationException::withMessages(['password' => 'Mật khẩu mới phải khác mật khẩu hiện tại.']);
        }
        if ($accounts->isDefault($data['password'])) {
            throw ValidationException::withMessages(['password' => 'Không dùng mật khẩu chung làm mật khẩu của mình được.']);
        }
        RateLimiter::clear($key);
        $user->update(['password' => $data['password'], 'must_change_password' => false, 'password_expires_at' => null]);
        // Phiên này đi tiếp, các phiên khác của tài khoản bị thoát.
        $request->session()->regenerate();
        $request->session()->put(DaDangNhap::SESSION_KEY, $user->passwordMark());

        return response()->json(['message' => 'Đã đổi mật khẩu.']);
    }

    private function person(User $user): array
    {
        return $user->only(['name', 'username', 'role', 'must_change_password']) + ['permissions' => $user->permissionList()];
    }
}
