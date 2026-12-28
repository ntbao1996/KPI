@echo off
chcp 65001 >nul
where php >nul 2>nul || (echo Khong tim thay php. Them thu muc php cua XAMPP vao PATH roi chay lai. & pause & exit /b 1)
php -r "eval(strstr(file_get_contents($argv[1]), '# BAT DAU'.' PHP'));" "%~f0"
set KQ=%errorlevel%
echo.
pause
exit /b %KQ%

# BAT DAU PHP. Dựng database MySQL cho KPIApi: bấm đúp để chạy, chạy lại nhiều lần được.
# Không xóa database, bảng hay dữ liệu nào. Mật khẩu chỉ nằm trong KPIApi/.env.

$api = dirname($argv[1]).DIRECTORY_SEPARATOR.'KPIApi';
$envFile = $api.DIRECTORY_SEPARATOR.'.env';

function stop(string $text): never
{
    echo "\nDỪNG: {$text}\n";
    exit(1);
}

function yes(string $question): bool
{
    echo "{$question} (c = có, Enter = không): ";

    return in_array(strtolower(trim((string) fgets(STDIN))), ['c', 'co', 'có', 'y'], true);
}

/** Chạy lệnh artisan ngay trong cửa sổ này để lệnh tự hỏi được. */
function artisan(string ...$args): bool
{
    global $api;
    $process = proc_open([PHP_BINARY, 'artisan', ...$args], [STDIN, STDOUT, STDERR], $pipes, $api);

    return is_resource($process) && proc_close($process) === 0;
}

/** Chỉ người đang dùng, quản trị Windows và hệ thống đọc được: .env có mật khẩu, storage có bản sao lưu và nhật ký. */
function lockDown(string $path): void
{
    $rights = is_dir($path) ? ':(OI)(CI)F' : ':F';
    $process = proc_open(['icacls', str_replace('/', '\\', $path), '/inheritance:r', '/grant:r', getenv('USERDOMAIN').'\\'.getenv('USERNAME').$rights, "*S-1-5-32-544{$rights}", "*S-1-5-18{$rights}"],
        [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
    if (! is_resource($process) || proc_close($process) !== 0) {
        echo "LƯU Ý: chưa giới hạn được quyền đọc của {$path}.\n";
    }
}

/** Đọc mật khẩu, mỗi ký tự hiện một dấu *. */
function password(string $question): string
{
    echo "{$question}: ";
    $script = "[Console]::OutputEncoding = New-Object Text.UTF8Encoding \$false; \$s = ''; while (\$true) { \$k = [Console]::ReadKey(\$true); "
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

function connect(array $env, string $user, string $password, bool $database = false): PDO
{
    return new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};charset=utf8mb4".($database ? ";dbname={$env['DB_DATABASE']}" : ''),
        $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
}

echo "=== Dựng MySQL cho phần mềm chấm công ===\n\n[1/5] Kiểm tra\n";
extension_loaded('pdo_mysql') || stop('PHP chưa bật pdo_mysql. Bỏ dấu ; trước extension=pdo_mysql trong php.ini.');
is_file($api.'/vendor/autoload.php') || stop('Chưa có thư viện. Vào KPIApi chạy: composer install');
require $api.'/vendor/autoload.php';
if (! is_file($envFile)) {
    copy($api.'/.env.example', $envFile) || stop('Không tạo được KPIApi/.env.');
    echo "Đã tạo KPIApi/.env từ file mẫu.\n";
}
lockDown($envFile);
lockDown($api.'/storage');
$env = Dotenv\Dotenv::parse(file_get_contents($envFile)) + ['DB_PASSWORD' => '', 'APP_KEY' => ''];
($env['DB_CONNECTION'] ?? '') === 'mysql' || stop('DB_CONNECTION trong KPIApi/.env phải là mysql.');
in_array($env['DB_HOST'] ?? '', ['127.0.0.1', 'localhost'], true) || stop('File này chỉ dựng MySQL trên chính máy này; DB_HOST phải là 127.0.0.1.');
foreach (['DB_DATABASE' => 'tên database', 'DB_USERNAME' => 'tên tài khoản'] as $key => $label) {
    preg_match('/^[A-Za-z0-9_]{1,32}$/', $env[$key] ?? '') || stop("{$key} trong KPIApi/.env không hợp lệ ({$label}).");
}
$env['DB_USERNAME'] !== 'root' || stop('DB_USERNAME không được là root. Đặt là chamcong trong KPIApi/.env.');
ctype_digit($env['DB_PORT'] ?? '') || stop('DB_PORT trong KPIApi/.env không hợp lệ.');
$socket = @fsockopen('127.0.0.1', (int) $env['DB_PORT'], $code, $message, 3);
$socket || stop("MySQL chưa chạy ở cổng {$env['DB_PORT']}. Mở XAMPP Control Panel, bấm Start ở dòng MySQL rồi chạy lại file này.");
fclose($socket);
if ($env['APP_KEY'] === '') {
    artisan('key:generate', '--force') || stop('Không tạo được APP_KEY.');
}
artisan('config:clear', '--quiet');

echo "\n[2/5] Database và tài khoản riêng\n";
[$name, $user] = [$env['DB_DATABASE'], $env['DB_USERNAME']];
$db = null;
if ($env['DB_PASSWORD'] !== '') {
    try {
        $db = connect($env, $user, $env['DB_PASSWORD'], true);
        echo "Đã có sẵn và kết nối được, bỏ qua bước tạo.\n";
    } catch (PDOException) {
        echo "Mật khẩu trong .env chưa kết nối được nên cần tài khoản quản trị MySQL.\n";
    }
}
if ($db === null) {
    echo 'Tài khoản quản trị MySQL (Enter = root): ';
    $admin = trim((string) fgets(STDIN)) ?: 'root';
    $secret = password('Mật khẩu MySQL (XAMPP chưa đặt mật khẩu thì bấm Enter)');
    try {
        $root = connect($env, $admin, $secret);
        $exists = (bool) $root->query("SELECT COUNT(*) FROM mysql.user WHERE User = '{$user}'")->fetchColumn();
        if ($exists && ! yes("Tài khoản MySQL '{$user}' đã có. Đặt lại mật khẩu của tài khoản này?")) {
            stop('Chưa đổi gì. Điền đúng DB_PASSWORD vào KPIApi/.env rồi chạy lại.');
        }
        $password = $env['DB_PASSWORD'] !== '' ? $env['DB_PASSWORD'] : bin2hex(random_bytes(16));
        $quoted = $root->quote($password);
        $root->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        foreach (['localhost', '127.0.0.1'] as $host) {
            $root->exec("CREATE USER IF NOT EXISTS '{$user}'@'{$host}' IDENTIFIED BY {$quoted}");
            $root->exec("ALTER USER '{$user}'@'{$host}' IDENTIFIED BY {$quoted}");
            $root->exec("GRANT ALL PRIVILEGES ON `{$name}`.* TO '{$user}'@'{$host}'");
        }
        if ($env['DB_PASSWORD'] === '') {
            $text = preg_replace('/^DB_PASSWORD=[^\r\n]*/m', "DB_PASSWORD={$password}", file_get_contents($envFile), 1, $count);
            $text .= $count ? '' : "\nDB_PASSWORD={$password}\n";
            file_put_contents($envFile, $text) !== false || stop('Không ghi được mật khẩu vào KPIApi/.env.');
        }
        $db = connect($env, $user, $password, true);
    } catch (PDOException $e) {
        stop('MySQL báo lỗi: '.$e->getMessage());
    }
    echo "Đã tạo database {$name} và tài khoản {$user}. Mật khẩu được tạo ngẫu nhiên, lưu trong KPIApi/.env.\n";
}

echo "\n[3/5] Tạo bảng\n";
$tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
if ($tables && ! in_array('migrations', $tables, true)) {
    stop("Database {$name} đang có bảng của phần mềm khác. Đổi DB_DATABASE trong KPIApi/.env sang tên khác rồi chạy lại.");
}
$files = array_map(fn ($path) => basename($path, '.php'), glob($api.'/database/migrations/*.php'));
if ($tables && ! array_diff($files, $db->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN))) {
    echo "Đã đủ bảng, bỏ qua.\n";
} else {
    if ($tables && ! yes('Database đã có dữ liệu. Nên sao lưu trước khi cập nhật bảng. Tiếp tục?')) {
        stop('Chưa cập nhật bảng.');
    }
    artisan('migrate', '--force') || stop('Tạo bảng bị lỗi, xem thông báo ở trên.');
}

echo "\n[4/5] Nhân viên, lịch làm việc và mã chấm công\n";
$people = (int) $db->query('SELECT COUNT(*) FROM employees')->fetchColumn();
if ($people && ! yes("Đã có {$people} nhân viên. Đọc lại file nhân sự để cập nhật?")) {
    echo "Bỏ qua, giữ nguyên.\n";
} elseif (! artisan('hr:import', '--dry-run')) {
    echo "Chưa nhập được nhân viên. Sửa theo thông báo ở trên rồi chạy lại file này.\n";
} elseif (yes("\nLưu các dữ liệu trên vào MySQL?")) {
    artisan('hr:import') || stop('Nhập nhân viên bị lỗi, xem thông báo ở trên.');
} else {
    echo "Bỏ qua, chưa lưu. Chạy lại file này khi muốn nhập.\n";
}

echo "\n[5/5] Tài khoản quản trị\n";
if ($db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn()) {
    echo "Đã có tài khoản quản trị, bỏ qua.\n";
} else {
    // Tạo ngay tại đây, không truyền mật khẩu qua dòng lệnh. Luật giống lệnh account:create-admin.
    $app = require $api.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    do {
        echo "Tên đăng nhập (chữ thường không dấu, số): ";
        $data = ['username' => strtolower(trim((string) fgets(STDIN))), 'name' => 'Quản trị',
            'password' => password('Mật khẩu, ít nhất 10 ký tự'), 'password_confirmation' => password('Gõ lại mật khẩu')];
        $check = Illuminate\Support\Facades\Validator::make($data, ['username' => App\Models\User::USERNAME_RULES, 'password' => App\Models\User::PASSWORD_RULES],
            ['username.unique' => 'Tên đăng nhập này đã có người dùng.', 'username.regex' => App\Models\User::USERNAME_MESSAGE] + App\Models\User::PASSWORD_MESSAGES,
            ['username' => 'tên đăng nhập', 'password' => 'mật khẩu']);
        $done = $check->passes();
        if ($done) {
            App\Models\User::create($check->safe(['username', 'password']) + ['name' => $data['name'], 'role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
            echo "Đã tạo quản trị {$data['username']}.\n";
        } else {
            echo implode("\n", $check->errors()->all()), "\n";
        }
    } while (! $done && yes('Chưa tạo được. Thử lại?'));
    $done || stop('Chưa có tài khoản quản trị. Chạy lại file này để tạo.');
}

echo "\n=== XONG ===\nTắt bản demo nếu đang chạy, rồi mở hai cửa sổ lệnh:\n"
    ."  1. Trong KPIApi:           php artisan serve\n"
    ."  2. Trong thư mục này:      php -S 127.0.0.1:8080 -t KPIWeb\n"
    ."Vào http://127.0.0.1:8080, đăng nhập rồi khai báo máy chấm công.\n";
