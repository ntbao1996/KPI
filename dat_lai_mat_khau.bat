@echo off
chcp 65001 >nul
where php >nul 2>nul || (echo Khong tim thay php. Them thu muc php cua XAMPP vao PATH roi chay lai. & pause & exit /b 1)
php -r "eval(strstr(file_get_contents($argv[1]), '# BAT DAU'.' PHP'));" "%~f0"
set KQ=%errorlevel%
echo.
pause
exit /b %KQ%

# BAT DAU PHP. Đặt lại mật khẩu cho tài khoản quản trị khi quên: bấm đúp để chạy, MySQL phải đang bật.
# Người khác quên mật khẩu thì quản trị đặt lại ở trang Tài khoản.

$api = dirname($argv[1]).DIRECTORY_SEPARATOR.'KPIApi';

function stop(string $text): never
{
    echo "\nDỪNG: {$text}\n";
    exit(1);
}

/** Đọc mật khẩu, mỗi ký tự hiện một dấu *. */
function password(string $question): string
{
    echo "{$question}: ";
    $script = "\$ErrorActionPreference = 'Stop'; [Console]::OutputEncoding = New-Object Text.UTF8Encoding \$false; \$s = ''; while (\$true) { \$k = [Console]::ReadKey(\$true); "
        ."if (\$k.Key -eq 'Enter') { break } "
        ."if (\$k.Key -eq 'Backspace') { if (\$s.Length) { \$s = \$s.Substring(0, \$s.Length - 1); [Console]::Error.Write([string][char]8 + ' ' + [char]8) }; continue } "
        ."if ([int]\$k.KeyChar -ge 32) { \$s += \$k.KeyChar; [Console]::Error.Write('*') } }; [Console]::Out.Write(\$s)";
    $process = proc_open(['powershell', '-NoProfile', '-Command', $script], [STDIN, ['pipe', 'w'], STDERR], $pipes);
    is_resource($process) || stop('Không mở được PowerShell để đọc mật khẩu.');
    $value = (string) stream_get_contents($pipes[1]);
    $code = proc_close($process);
    echo "\n";
    $code === 0 || stop('Không đọc được mật khẩu. Hãy bấm đúp để mở file này trong cửa sổ lệnh thường.');

    return $value;
}

echo "=== Đặt lại mật khẩu quản trị ===\n\n";
require $api.'/vendor/autoload.php';
$app = require $api.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $admins = App\Models\User::where('role', 'admin')->whereNotNull('username')->orderBy('username')->get()->keyBy('username');
} catch (Illuminate\Database\QueryException) {
    stop('Không mở được dữ liệu. Bật MySQL trong XAMPP rồi chạy lại.');
}
$admins->isNotEmpty() || stop('Chưa có tài khoản quản trị. Chạy dung_mysql.bat để tạo.');
echo 'Tài khoản quản trị: ', $admins->keys()->implode(', '), "\n";
$name = $admins->keys()->first();
if ($admins->count() > 1) {
    echo 'Đặt lại cho tài khoản nào: ';
    $name = strtolower(trim((string) fgets(STDIN)));
}
$user = $admins[$name] ?? stop("Không có quản trị tên \"{$name}\".");
echo "Đặt mật khẩu mới cho: {$name}\n";
for ($try = 1; $try <= 3; $try++) {
    $data = ['password' => password('Mật khẩu mới, ít nhất 10 ký tự'), 'password_confirmation' => password('Gõ lại mật khẩu mới')];
    $check = Illuminate\Support\Facades\Validator::make($data, ['password' => App\Models\User::PASSWORD_RULES], App\Models\User::PASSWORD_MESSAGES, ['password' => 'mật khẩu']);
    if ($check->passes()) {
        $user->update(['password' => $data['password'], 'is_active' => true, 'must_change_password' => false]);
        Illuminate\Support\Facades\Log::channel('thao_tac')->info('dat_lai_mat_khau.bat', ['login' => $name]);
        exit("\nXONG. Đăng nhập bằng tên {$name} và mật khẩu vừa đặt.\n");
    }
    echo implode("\n", $check->errors()->all()), "\n\n";
}
stop('Chưa đổi được mật khẩu. Chạy lại file này để thử lại.');
