<?php

// Khung chung. Mỗi trang gồm v2lp-kpi-ntb/<trang>.php (giao diện) và js/v2lp-kpi-ntb/<trang>.js (xử lý).
$ini = require __DIR__.'/app/cau_hinh.php';
$pages = [
    'luot_cham' => 'Dữ liệu chấm công',
    'nhan_vien' => 'Nhân viên',
    'sua_nhan_vien' => 'Sửa nhân viên',
    'don_vi' => 'Số lượt chấm mỗi ngày',
    'lich_lam_viec' => 'Lịch làm việc',
    'lich_nhan_vien' => 'Lịch của nhân viên',
    'may_cham_cong' => 'Máy chấm công',
];
$menu = ['luot_cham' => 'Dữ liệu', 'nhan_vien' => 'Nhân viên', 'lich_lam_viec' => 'Lịch làm việc', 'may_cham_cong' => 'Máy chấm công'];

$page = $_GET['page'] ?? 'luot_cham';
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
  <link rel="stylesheet" href="<?= $asset('css/giao_dien.css') ?>">
  <script src="<?= $asset('js/ham_chung.js') ?>"></script>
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
