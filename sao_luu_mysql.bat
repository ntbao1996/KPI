@echo off
chcp 65001 >nul
where php >nul 2>nul || (echo Khong tim thay php. Them thu muc php cua XAMPP vao PATH roi chay lai. & if not "%~1"=="tu_dong" pause & exit /b 1)
php -r "eval(strstr(file_get_contents($argv[1]), '# BAT DAU'.' PHP'));" "%~f0" "%~1"
set KQ=%errorlevel%
if not "%~1"=="tu_dong" (echo. & pause)
exit /b %KQ%

# BAT DAU PHP. Sao lưu database của KPIApi. Bấm đúp để chọn việc; lịch hằng ngày gọi với tham số tu_dong.
# Bản sao chứa dữ liệu nhân viên, nằm trong KPIApi/storage/app/sao_luu (Git bỏ qua).

const KEEP_DAYS = 30;    // giữ mọi bản trong 30 ngày
const KEEP_MONTHS = 12;  // và bản cuối của mỗi tháng trong 12 tháng
const TASK = 'KPI - Sao luu MySQL';

$bat = $argv[1];
$auto = ($argv[2] ?? '') === 'tu_dong';
$api = dirname($bat).DIRECTORY_SEPARATOR.'KPIApi';
$folder = $api.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'sao_luu';

function note(string $text): void
{
    global $folder;
    echo $text, "\n";
    @file_put_contents($folder.'/sao_luu.log', date('Y-m-d H:i:s ').$text."\n", FILE_APPEND);
}

function stop(string $text): never
{
    global $auto;
    note("DỪNG: {$text}");
    if ($auto) { // chạy ẩn nên phải báo lên màn hình
        proc_close(proc_open(['msg', '*', '/time:86400', 'KPI: sao luu MySQL bi loi. Mo KPIApi\storage\app\sao_luu\sao_luu.log de xem.'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes));
    }
    exit(1);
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

function connect(string $user, string $password, string $database = ''): PDO
{
    global $env;

    return new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};charset=utf8mb4".($database === '' ? '' : ";dbname={$database}"),
        $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
}

/** Chạy mysqldump hoặc mysql. Mật khẩu truyền qua biến môi trường để không hiện trên dòng lệnh. Trả về lỗi, rỗng là xong. */
function client(array $names, string $user, string $password, array $args, ?string $input = null): string
{
    global $env, $db;
    $bin = $db->query('SELECT @@basedir')->fetchColumn().'/bin/';
    $exe = array_values(array_filter(array_map(fn ($name) => $bin.$name.'.exe', $names), 'is_file'))[0] ?? stop("Không thấy {$names[0]}.exe trong {$bin}.");
    $process = proc_open([$exe, '--no-defaults', "--host={$env['DB_HOST']}", "--port={$env['DB_PORT']}", "--user={$user}", '--default-character-set=utf8mb4', ...$args],
        [$input === null ? ['file', 'NUL', 'r'] : ['file', $input, 'r'], ['file', 'NUL', 'w'], ['pipe', 'w']], $pipes, null, ['MYSQL_PWD' => $password] + getenv());
    is_resource($process) || stop("Không chạy được {$exe}.");
    $error = trim((string) stream_get_contents($pipes[2]));
    $code = proc_close($process);

    return $code === 0 ? '' : ($error ?: "mã lỗi {$code}");
}

/** @return list<string> các bản sao lưu, mới nhất trước */
function backups(string $in): array
{
    global $env;
    $files = preg_grep('/^'.preg_quote($env['DB_DATABASE'], '/').'_\d{4}-\d{2}-\d{2}_\d{6}\.sql\.gz$/', @scandir($in) ?: []);
    rsort($files);

    return $files;
}

/** Bỏ bản cũ. Chỉ gọi sau khi có bản mới thành công, và chỉ đụng tới file do chính file này đặt tên. */
function prune(string $in): int
{
    $removed = 0;
    $months = [];
    foreach (backups($in) as $file) {
        preg_match('/_(\d{4}-\d{2})-\d{2}_/', $file, $m);
        $lastOfMonth = ! isset($months[$m[1]]);
        $months[$m[1]] = true;
        $day = substr($file, strpos($file, $m[1]), 10);
        if ($day < date('Y-m-d', strtotime('-'.KEEP_DAYS.' days')) && ! ($lastOfMonth && $m[1] >= date('Y-m', strtotime('first day of -'.KEEP_MONTHS.' months')))) {
            $removed += (int) @unlink($in.'/'.$file);
        }
    }

    return $removed;
}

function backup(): void
{
    global $env, $folder;
    $name = $env['DB_DATABASE'].'_'.date('Y-m-d_His').'.sql.gz';
    $raw = $folder.'/dang_ghi_'.getmypid().'.tmp';
    try {
        $error = client(['mysqldump', 'mariadb-dump'], $env['DB_USERNAME'], $env['DB_PASSWORD'],
            ['--single-transaction', '--quick', '--no-tablespaces', '--hex-blob', "--result-file={$raw}", $env['DB_DATABASE']]);
        $error === '' || stop("mysqldump báo lỗi: {$error}");
        // Bản đủ luôn kết thúc bằng dòng này.
        str_contains((string) file_get_contents($raw, false, null, max(0, filesize($raw) - 200)), '-- Dump completed') || stop('Bản sao lưu bị cắt giữa chừng.');
        $in = fopen($raw, 'rb');
        $out = gzopen($raw.'.gz', 'wb6');
        while (! feof($in)) {
            $part = (string) fread($in, 1 << 20);
            gzwrite($out, $part) === strlen($part) || stop('Không ghi được bản nén, có thể hết chỗ trên ổ đĩa.');
        }
        fclose($in);
        gzclose($out) || stop('Không ghi được bản nén, có thể hết chỗ trên ổ đĩa.');
        rename($raw.'.gz', $folder.'/'.$name) || stop('Không lưu được bản sao lưu.');
    } finally {
        @unlink($raw);
    }
    note("Đã sao lưu: {$name}, ".round(filesize($folder.'/'.$name) / 1024).' KB. Đã bỏ '.prune($folder).' bản cũ.');

    $second = trim($env['BACKUP_COPY_DIR'] ?? '');
    if ($second !== '') {
        is_dir($second) && @copy($folder.'/'.$name, $second.'/'.$name) && filesize($second.'/'.$name) === filesize($folder.'/'.$name)
            || stop("Không chép được bản thứ hai sang {$second}. Bản trên máy này vẫn còn.");
        prune($second);
        note("Đã chép bản thứ hai sang {$second}.");
    }
}

/** Nạp bản mới nhất vào một database tạm để chắc là khôi phục được, xong thì xóa database tạm đó. */
function testRestore(): void
{
    global $env, $folder, $db;
    $file = backups($folder)[0] ?? stop('Chưa có bản sao lưu nào.');
    $temp = $env['DB_DATABASE'].'_thu_khoi_phuc';
    echo "Thử với bản {$file}. Database thật không bị đụng tới.\nTài khoản quản trị MySQL (Enter = root): ";
    $admin = trim((string) fgets(STDIN)) ?: 'root';
    $secret = password('Mật khẩu MySQL (XAMPP chưa đặt mật khẩu thì bấm Enter)');
    $root = connect($admin, $secret);
    $root->query('SHOW DATABASES LIKE '.$root->quote(addcslashes($temp, '_')))->fetchColumn() && stop("Đã có database {$temp}. Xem lại và tự xóa nếu không cần, rồi chạy lại.");
    $raw = $folder.'/dang_doc_'.getmypid().'.tmp';
    $root->exec("CREATE DATABASE `{$temp}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        copy('compress.zlib://'.$folder.'/'.$file, $raw) || stop('Không giải nén được bản sao lưu.');
        $error = client(['mysql', 'mariadb'], $admin, $secret, [$temp], $raw);
        $restored = connect($admin, $secret, $temp);
        $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $found = $restored->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $lines = [];
        foreach (array_intersect($tables, $found) as $table) {
            $count = fn (PDO $from) => (int) $from->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
            $lines[] = sprintf('  %-24s bản sao lưu %8d   hiện tại %8d', $table, $count($restored), $count($db));
        }
    } finally {
        $root->exec("DROP DATABASE `{$temp}`"); // database tạm vừa tạo ở trên
        @unlink($raw);
    }
    $error === '' || stop("Khôi phục thử bị lỗi: {$error}");
    $missing = array_diff($tables, $found);
    $missing && stop('Bản sao lưu thiếu bảng: '.implode(', ', $missing));
    echo implode("\n", $lines), "\nSố dòng chỉ khác nhau khi dữ liệu đã thay đổi sau lúc sao lưu.\n";
    note("Khôi phục thử được: {$file}, ".count($found).' bảng.');
}

/** Đặt lịch trong Task Scheduler của Windows, chạy ẩn. Máy tắt lúc 12:00 thì chạy bù khi mở lại. */
function schedule(): void
{
    global $bat;
    $quote = fn (string $text) => "'".str_replace("'", "''", $text)."'";
    $run = '-NoProfile -WindowStyle Hidden -Command "& '.$quote($bat).' tu_dong; exit $LASTEXITCODE"';
    $script = "\$ErrorActionPreference = 'Stop'; \$a = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument ".$quote($run).'; $t = New-ScheduledTaskTrigger -Daily -At 12:00; '
        .'$s = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries; '
        .'Register-ScheduledTask -TaskName '.$quote(TASK).' -Action $a -Trigger $t -Settings $s -Force | Out-Null';
    // Mã hóa base64 để dấu nháy và đường dẫn có dấu không bị hỏng.
    $process = proc_open(['powershell', '-NoProfile', '-EncodedCommand', base64_encode(iconv('UTF-8', 'UTF-16LE', "\$ProgressPreference = 'SilentlyContinue'; ".$script))], [2 => ['file', 'NUL', 'w']], $pipes);
    is_resource($process) && proc_close($process) === 0 || stop('Windows không cho đặt lịch.');
    note('Đã đặt lịch sao lưu 12:00 hằng ngày, tên "'.TASK.'" trong Task Scheduler. Windows phải đang đăng nhập và MySQL đang chạy.');
}

is_dir($folder) || mkdir($folder, 0777, true) || exit("Không tạo được {$folder}.\n");
extension_loaded('pdo_mysql') && extension_loaded('zlib') || stop('PHP phải bật pdo_mysql và zlib.');
is_file($api.'/vendor/autoload.php') && is_file($api.'/.env') || stop('Chưa dựng phần mềm. Chạy dung_mysql.bat trước.');
require $api.'/vendor/autoload.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');
$env = Dotenv\Dotenv::parse(file_get_contents($api.'/.env'));
try {
    $db = connect($env['DB_USERNAME'], $env['DB_PASSWORD'], $env['DB_DATABASE']);
    if ($auto) {
        backup();
        exit(0);
    }
    $list = backups($folder);
    echo "=== Sao lưu MySQL phần mềm chấm công ===\nĐang có ".count($list).' bản'.($list ? ", mới nhất {$list[0]}" : '').".\n\n"
        ."  1. Sao lưu ngay\n  2. Đặt lịch tự sao lưu hằng ngày lúc 12:00\n  3. Thử khôi phục bản mới nhất vào database tạm\n\nChọn 1, 2 hoặc 3: ";
    match (trim((string) fgets(STDIN))) {
        '1' => backup(),
        '2' => schedule(),
        '3' => testRestore(),
        default => print "Không chọn gì.\n",
    };
} catch (PDOException $e) {
    stop('Không làm việc được với MySQL: '.$e->getMessage());
}
