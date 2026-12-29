@echo off
chcp 65001 >nul
title Cham cong - dang chay, dong cua so nay la tat web
where php >nul 2>nul || (echo Khong tim thay php. Them thu muc php cua XAMPP vao PATH roi chay lai. & pause & exit /b 1)
php -r "eval(strstr(file_get_contents($argv[1]), '# BAT DAU'.' PHP'));" "%~f0" "%~1"
set KQ=%errorlevel%
echo.
pause
exit /b %KQ%

# BAT DAU PHP. Chạy web chấm công và tự tải máy chấm công. Bấm đúp để mở, đóng cửa sổ là tắt.
# Chỉ mở trên chính máy này (127.0.0.1). Tham số khong_mo: không mở trình duyệt.

const API_PORT = 8000;
const WEB_PORT = 8080;

$root = dirname($argv[1]);
$api = $root.DIRECTORY_SEPARATOR.'KPIApi';

function stop(string $text): never
{
    echo "\nDỪNG: {$text}\n";
    exit(1);
}

function say(string $text): void
{
    echo date('H:i:s '), $text, "\n";
}

function listening(int $port): bool
{
    $socket = @fsockopen('127.0.0.1', $port, $code, $message, 1);

    return $socket && fclose($socket);
}

/** Mã HTTP trang trả về, 0 là không gọi được. */
function status(string $url): int
{
    $headers = @get_headers($url, false, stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true, 'header' => 'Accept: application/json']]));

    return $headers ? (int) substr($headers[0], 9, 3) : 0;
}

/** Chạy ngầm trong cùng cửa sổ, nên đóng cửa sổ là tắt theo. */
function start(array $command, string $folder)
{
    $nul = ['file', 'NUL', 'w'];
    $process = proc_open($command, [['file', 'NUL', 'r'], $nul, $nul], $pipes, $folder);

    return is_resource($process) ? $process : stop('Không chạy được '.implode(' ', $command).'.');
}

echo "=== Web chấm công ===\n\n";
is_file($api.'/vendor/autoload.php') && is_file($api.'/.env') || stop('Chưa dựng phần mềm. Chạy dung_mysql.bat trước.');
require $api.'/vendor/autoload.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');
$env = Dotenv\Dotenv::parse(file_get_contents($api.'/.env'));
$mysql = (int) ($env['DB_PORT'] ?? 3306);
$web = 'http://127.0.0.1:'.WEB_PORT;
$open = fn () => ($argv[2] ?? '') === 'khong_mo' || proc_close(proc_open(['explorer', $web], [], $pipes));

if (listening(WEB_PORT) && listening(API_PORT)) {
    echo "Web đang chạy sẵn ở {$web}, không cần chạy thêm.\n";
    $open();
    exit(0);
}
foreach ([API_PORT, WEB_PORT] as $port) {
    listening($port) && stop("Cổng {$port} đang có chương trình khác dùng. Tắt chương trình đó rồi chạy lại.");
}
if (! listening($mysql)) {
    say('MySQL chưa chạy. Mở XAMPP Control Panel, bấm Start ở dòng MySQL. Đang chờ…');
    while (! listening($mysql)) {
        sleep(2);
    }
    say('MySQL đã chạy.');
}

$jobs = [
    'API' => [[PHP_BINARY, '-S', '127.0.0.1:'.API_PORT, '-t', 'public', 'public/index.php'], $api],
    'Web' => [[PHP_BINARY, '-S', '127.0.0.1:'.WEB_PORT, '-t', 'KPIWeb'], $root],
    'Tự tải máy chấm công' => [[PHP_BINARY, 'artisan', 'schedule:work'], $api],
];
$running = array_map(fn ($job) => start(...$job), $jobs);
for ($try = 0; $try < 20 && ! (listening(API_PORT) && listening(WEB_PORT)); $try++) {
    usleep(500000);
}
// Chưa đăng nhập nên 401 là API và database đều chạy tốt.
$code = status('http://127.0.0.1:'.API_PORT.'/api/auth/me');
if ($code !== 401) {
    array_map(proc_terminate(...), $running);
    stop("API không chạy được (mã {$code}). Chạy dung_mysql.bat để kiểm tra database; chi tiết lỗi ở KPIApi\\storage\\logs.");
}
$minutes = (int) ($env['ATTENDANCE_SYNC_INTERVAL'] ?? 15);
say("Web đang chạy: {$web}");
say($minutes > 0 ? "Tự tải các máy đang bật mỗi {$minutes} phút." : 'Tự tải máy chấm công đang tắt (ATTENDANCE_SYNC_INTERVAL=0).');
echo "\nGiữ cửa sổ này mở. Đóng cửa sổ là tắt web.\n\n";
$open();

$restarts = [];
$mysqlUp = true;
for ($tick = 0; ; $tick++) {
    sleep(2);
    foreach ($running as $name => $process) {
        if (proc_get_status($process)['running']) {
            continue;
        }
        $restarts = array_filter($restarts, fn ($at) => $at > time() - 60);
        if (count($restarts) >= 5) {
            array_map(proc_terminate(...), $running);
            stop("{$name} tắt liên tục. Xem lỗi ở KPIApi\\storage\\logs.");
        }
        $restarts[] = time();
        say("{$name} bị tắt, đang mở lại.");
        $running[$name] = start(...$jobs[$name]);
    }
    if ($tick % 5 === 0 && listening($mysql) !== $mysqlUp) {
        $mysqlUp = ! $mysqlUp;
        say($mysqlUp ? 'MySQL đã chạy lại.' : 'MySQL đã tắt, web tạm thời không dùng được. Bấm Start ở dòng MySQL trong XAMPP.');
    }
}
