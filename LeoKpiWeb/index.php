<?php

// Khung chung. Mỗi trang gồm v2lp-kpi-ntb/<trang>.php (giao diện) và js/v2lp-kpi-ntb/<trang>.js (xử lý).
$ini = require __DIR__.'/app/ini.php';
$pages = [
    'punches' => 'Dữ liệu chấm công',
    'employees' => 'Nhân viên',
    'employee' => 'Sửa nhân viên',
    'units' => 'Số lượt chấm mỗi ngày',
    'schedules' => 'Lịch làm việc',
    'schedule' => 'Lịch của nhân viên',
    'devices' => 'Máy chấm công',
];
$menu = ['punches' => 'Dữ liệu', 'employees' => 'Nhân viên', 'schedules' => 'Lịch làm việc', 'devices' => 'Máy chấm công'];

$page = $_GET['page'] ?? 'punches';
if (! is_string($page) || ! isset($pages[$page])) {
    http_response_code(404);
    exit('Không có trang này.');
}
// Thêm giờ sửa file để trình duyệt không dùng bản cũ.
$asset = fn (string $path) => $path.'?v='.filemtime(__DIR__.'/'.$path);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="api-url" content="<?= htmlspecialchars($ini['api_url']) ?>">
  <title><?= $pages[$page] ?> - Chấm công</title>
  <link rel="stylesheet" href="<?= $asset('css/main.css') ?>">
  <script src="<?= $asset('js/helper.js') ?>"></script>
  <script src="<?= $asset("js/v2lp-kpi-ntb/{$page}.js") ?>"></script>
  <script defer src="<?= $asset('lib/alpinejs/alpine.min.js') ?>"></script>
</head>
<body>
  <nav><strong>Chấm công</strong><?php foreach ($menu as $key => $label) { ?><a href="?page=<?= $key ?>"><?= $label ?></a><?php } ?></nav>
  <main x-data="view()">
    <h1 x-text="title || '<?= $pages[$page] ?>'"><?= $pages[$page] ?></h1>
    <p class="msg ok" x-show="ok" x-text="ok" x-cloak role="status"></p>
    <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
    <p class="muted" x-show="busy" x-cloak>Đang xử lý…</p>
<?php require __DIR__."/v2lp-kpi-ntb/{$page}.php"; ?>
  </main>
</body>
</html>
