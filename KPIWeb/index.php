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
    'bang_cong' => 'Bảng công theo ngày',
    'lich_truc' => 'Ngày lễ, ngày mổ, lịch trực',
    'ngoai_le' => 'Miễn tính đi trễ',
    'dang_nhap' => 'Đăng nhập',
    'don_tu' => 'Đơn từ',
    'tai_khoan' => 'Tài khoản',
    'ket_noi_api' => 'Kết nối API',
];
// Trang mới nằm trong thư mục riêng; các trang còn lại ở v2lp-kpi-ntb.
$folders = ['bang_cong' => 'v2lp-kpi-ntb-bang-cong', 'lich_truc' => 'v2lp-kpi-ntb-lich-truc', 'ngoai_le' => 'v2lp-kpi-ntb-ngoai-le', 'dang_nhap' => 'v2lp-kpi-ntb-dang-nhap', 'don_tu' => 'v2lp-kpi-ntb-don-tu', 'tai_khoan' => 'v2lp-kpi-ntb-tai-khoan', 'ket_noi_api' => 'v2lp-kpi-ntb-ket-noi-api'];
$menu = [
    'Chấm công' => ['bang_cong' => 'Bảng công', 'don_tu' => 'Đơn từ', 'luot_cham' => 'Dữ liệu chấm'],
    'Nhân sự' => ['nhan_vien' => 'Nhân viên', 'lich_lam_viec' => 'Lịch làm việc', 'lich_truc' => 'Lịch trực', 'ngoai_le' => 'Ngoại lệ'],
    'Hệ thống' => ['may_cham_cong' => 'Máy chấm công', 'tai_khoan' => 'Tài khoản', 'ket_noi_api' => 'Kết nối API'],
];
// Trang con thì sáng mục cha.
$parents = ['sua_nhan_vien' => 'nhan_vien', 'don_vi' => 'nhan_vien', 'lich_nhan_vien' => 'lich_lam_viec'];
// Vai trò cần có để thấy mục trên menu. API mới là nơi chặn thật.
$needs = ['bang_cong' => 'employee', 'don_tu' => 'employee', 'may_cham_cong' => 'admin', 'tai_khoan' => 'admin', 'ket_noi_api' => 'admin'];

$page = $_GET['page'] ?? 'bang_cong';
if (! is_string($page) || ! isset($pages[$page])) {
    http_response_code(404);
    exit('Không có trang này.');
}
// Chỉ chạy mã của web này, không cho trang khác nhúng vào khung. Alpine cần unsafe-eval.
$api = parse_url($ini['api_url']);
$origin = "{$api['scheme']}://{$api['host']}".(isset($api['port']) ? ":{$api['port']}" : '');
header("Content-Security-Policy: default-src 'none'; script-src 'self' 'unsafe-eval'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src {$origin}; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-cache');
header_remove('X-Powered-By');

$folder = $folders[$page] ?? 'v2lp-kpi-ntb';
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
  <script src="<?= $asset("js/{$folder}/{$page}.js") ?>"></script>
  <script defer src="<?= $asset('lib/alpinejs/alpine.min.js') ?>"></script>
</head>
<body x-data="session()"<?= $page === 'dang_nhap' ? ' class="guest" :class="{ guest: !account }"' : '' ?>>
  <nav aria-label="Menu chính">
    <strong>Chấm công</strong>
<?php foreach ($menu as $group => $items) { ?>
    <?php if ($group !== 'Chấm công') { ?><div class="group" x-show="can('<?= $needs[array_key_first($items)] ?? 'hr' ?>')" x-cloak><?= $group ?></div><?php } ?>

<?php foreach ($items as $key => $label) { ?>
    <a href="?page=<?= $key ?>" x-show="can('<?= $needs[$key] ?? 'hr' ?>')" x-cloak<?= $key === ($parents[$page] ?? $page) ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php } ?>
<?php } ?>
    <span class="account" x-show="account" x-cloak><span x-text="account?.name"></span><a href="?page=dang_nhap"<?= $page === 'dang_nhap' ? ' aria-current="page"' : '' ?>>Đổi mật khẩu</a><button type="button" class="alt" @click="logout()">Đăng xuất</button></span>
  </nav>
  <main x-data="view()">
    <h1 x-text="title || '<?= $pages[$page] ?>'"><?= $pages[$page] ?></h1>
    <p class="msg ok" x-show="ok" x-text="ok" x-cloak role="status"></p>
    <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
    <p class="busy" x-show="busy" x-cloak role="status">Đang xử lý…</p>
<?php require __DIR__."/{$folder}/{$page}.php"; ?>
  </main>
</body>
</html>
