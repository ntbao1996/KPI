<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class LenhTaoQuanTri extends Command
{
    protected $signature = 'account:create-admin {username : Tên đăng nhập} {name : Tên hiển thị}';

    protected $description = 'Tạo tài khoản quản trị; mật khẩu gõ khi được hỏi';

    public function handle(): int
    {
        $data = [
            'username' => Str::lower($this->argument('username')),
            'name' => $this->argument('name'),
            'password' => (string) $this->secret('Mật khẩu (ít nhất 10 ký tự)'),
            'password_confirmation' => (string) $this->secret('Gõ lại mật khẩu'),
        ];
        $check = Validator::make($data, ['username' => User::USERNAME_RULES, 'name' => 'required|string|max:150', 'password' => User::PASSWORD_RULES],
            ['username.unique' => 'Tên đăng nhập này đã có người dùng.', 'username.regex' => User::USERNAME_MESSAGE] + User::PASSWORD_MESSAGES,
            ['username' => 'tên đăng nhập', 'name' => 'tên hiển thị', 'password' => 'mật khẩu']);
        if ($check->fails()) {
            foreach ($check->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        User::create($check->safe(['username', 'name', 'password']) + ['role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
        $this->info("Đã tạo quản trị {$data['username']}.");

        return self::SUCCESS;
    }
}
