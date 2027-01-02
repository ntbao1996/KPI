<?php

// Khung chung. Mỗi trang gồm v2lp-kpi-ntb/<trang>.php (giao diện) và js/v2lp-kpi-ntb/<trang>.js (xử lý).
$ini = require __DIR__.'/app/cau_hinh.php';
require __DIR__.'/app/phan_trang.php';
require __DIR__.'/app/ma_hoa.php';
$pages = [
    'luot_cham' => 'Dữ liệu chấm công',
    'nhan_vien' => 'Nhân viên',
    'sua_nhan_vien' => 'Sửa nhân viên',
    'khoa_phong' => 'Khoa phòng',
    'chuc_danh' => 'Chức danh',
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
    'tre_som' => 'Đi trễ, về sớm',
    'thong_bao' => 'Thông báo và công của tôi',
];
// Trang mới nằm trong thư mục riêng; các trang còn lại ở v2lp-kpi-ntb.
$folders = ['bang_cong' => 'v2lp-kpi-ntb-bang-cong', 'tre_som' => 'v2lp-kpi-ntb-tre-som', 'thong_bao' => 'v2lp-kpi-ntb-thong-bao', 'lich_truc' => 'v2lp-kpi-ntb-lich-truc', 'ngoai_le' => 'v2lp-kpi-ntb-ngoai-le', 'dang_nhap' => 'v2lp-kpi-ntb-dang-nhap', 'don_tu' => 'v2lp-kpi-ntb-don-tu', 'tai_khoan' => 'v2lp-kpi-ntb-tai-khoan', 'ket_noi_api' => 'v2lp-kpi-ntb-ket-noi-api', 'khoa_phong' => 'v2lp-kpi-ntb-danh-muc', 'chuc_danh' => 'v2lp-kpi-ntb-danh-muc'];
// Hai trang giống nhau thì dùng chung một file.
$files = ['khoa_phong' => 'danh_muc', 'chuc_danh' => 'danh_muc'];
// Menu cha => tên, các trang con. Icon của menu cha là nhom_<khóa> trong app/bieu_tuong.php.
$menu = [
    'cham_cong' => ['Chấm công', ['bang_cong' => 'Bảng công', 'tre_som' => 'Trễ, sớm', 'thong_bao' => 'Thông báo', 'don_tu' => 'Đơn từ', 'luot_cham' => 'Dữ liệu chấm']],
    'nhan_su' => ['Nhân sự', ['nhan_vien' => 'Nhân viên', 'lich_lam_viec' => 'Lịch làm việc', 'lich_truc' => 'Lịch trực', 'ngoai_le' => 'Ngoại lệ']],
    'danh_muc' => ['Danh mục', ['khoa_phong' => 'Khoa phòng', 'chuc_danh' => 'Chức danh']],
    'he_thong' => ['Hệ thống', ['may_cham_cong' => 'Máy chấm công', 'tai_khoan' => 'Tài khoản', 'ket_noi_api' => 'Kết nối API']],
];
// Trang con thì sáng mục cha.
$parents = ['sua_nhan_vien' => 'nhan_vien', 'lich_nhan_vien' => 'lich_lam_viec'];
// Quyền cần có để thấy mục trên menu. API mới là nơi chặn thật.
$needs = [
    'bang_cong' => 'employee', 'tre_som' => 'employee', 'thong_bao' => 'employee', 'don_tu' => 'employee', 'luot_cham' => 'punches.view', 'nhan_vien' => 'employees.view', 'lich_lam_viec' => 'schedules.view', 'lich_truc' => 'calendar.view',
    'ngoai_le' => 'exemptions.view', 'khoa_phong' => 'departments.view', 'chuc_danh' => 'units.view', 'may_cham_cong' => 'devices.view', 'tai_khoan' => 'admin', 'ket_noi_api' => 'admin',
];
// Tên nhóm hiện khi thấy được ít nhất một mục trong nhóm.
$canAny = fn (array $keys) => implode(' || ', array_map(fn ($key) => "can('{$needs[$key]}')", $keys));

$paths = require __DIR__.'/app/bieu_tuong.php';
$icon = fn (string $key) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'.($paths[$key] ?? 'M6 12h12').'"/></svg>';

// Địa chỉ trang có dạng ?d=<chuỗi mã hóa>. Địa chỉ cũ ?page=... vẫn mở được và chuyển sang dạng mới.
if (isset($_GET['d'])) {
    $plain = is_string($_GET['d']) ? giaiMa($_GET['d']) : null;
    if ($plain === null) {
        http_response_code(400);
        header('Content-Type: text/html; charset=utf-8');
        exit('<!DOCTYPE html><html lang="vi"><title>Link không hợp lệ</title><p>Link không hợp lệ hoặc đã bị sửa. <a href="./">Về trang đầu</a></p></html>');
    }
    parse_str($plain, $_GET);
} elseif (isset($_GET['page']) && is_string($_GET['page']) && isset($pages[$_GET['page']])) {
    header('Cache-Control: no-store');
    header('Location: '.pageUrl(array_filter($_GET, is_string(...))), true, 302);
    exit;
}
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
$file = $files[$page] ?? $page;
// Thêm giờ sửa file để trình duyệt không dùng bản cũ.
$asset = fn (string $path) => $path.'?v='.filemtime(__DIR__.'/'.$path);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="api-url" content="<?= htmlspecialchars($ini['api_url']) ?>">
  <meta name="url-key" content="<?= khoaUrl() ?>">
  <title><?= $pages[$page] ?> - Chấm công</title>
  <link rel="stylesheet" href="<?= $asset('css/giao_dien.css') ?>">
  <link rel="stylesheet" href="<?= $asset('css/bieu_tuong_nut.css') ?>">
  <link rel="stylesheet" href="<?= $asset('css/chon_ngay.css') ?>">
  <script src="<?= $asset('js/ma_hoa.js') ?>"></script>
  <script src="<?= $asset('js/ham_chung.js') ?>"></script>
  <script src="<?= $asset('js/chon_ngay.js') ?>"></script>
  <script src="<?= $asset("js/{$folder}/{$file}.js") ?>"></script>
  <script defer src="<?= $asset('lib/alpinejs/alpine.min.js') ?>"></script>
</head>
<body x-data="session()"<?= $page === 'dang_nhap' ? ' class="guest" :class="{ guest: !account }"' : '' ?>>
  <nav aria-label="Menu chính" @mouseover="showTip($event)" @focusin="showTip($event)" @mouseout="tip = ''" @focusout="tip = ''" @scroll="tip = ''; fly = ''" @click.outside="fly = ''" @keydown.escape="fly = ''" data-group="<?= array_key_first(array_filter($menu, fn ($g) => isset($g[1][$parents[$page] ?? $page]))) ?>">
    <div class="brand"><strong>Chấm công</strong><button type="button" @click="toggleMenu()" :aria-expanded="String(!mini)"><span class="in"><?= $icon('thu_nho') ?></span><span class="out"><?= $icon('mo_rong') ?></span><span class="name" x-text="mini ? 'Mở rộng menu' : 'Thu nhỏ menu'">Thu nhỏ menu</span></button></div>
<?php $current = $parents[$page] ?? $page; ?>
<?php foreach ($menu as $group => [$title, $items]) { ?>
    <button type="button" class="group<?= isset($items[$current]) ? ' here' : '' ?>" x-show="<?= $canAny(array_keys($items)) ?>" x-cloak @click="toggleGroup('<?= $group ?>', $el)" :aria-expanded="String(groupOpen('<?= $group ?>'))" aria-controls="menu-<?= $group ?>"><?= $icon("nhom_{$group}") ?><span class="name"><?= $title ?></span><?php if (isset($items['thong_bao'])) { ?><span class="badge" x-show="notices && !groupOpen('<?= $group ?>')" x-text="notices > 99 ? '99+' : notices" x-cloak></span><?php } ?><span class="arrow"><?= $icon('mui_ten') ?></span></button>
    <div class="items" id="menu-<?= $group ?>" x-show="groupOpen('<?= $group ?>')" :class="{ fly: floating }" :style="flyAt" x-cloak>
<?php foreach ($items as $key => $label) { ?>
      <a href="<?= pageUrl(['page' => $key]) ?>" x-show="<?= $canAny([$key]) ?>"<?= $key === $current ? ' aria-current="page"' : '' ?>><?= $icon($key) ?><span class="name"><?= $label ?></span><?php if ($key === 'thong_bao') { ?><span class="badge" x-show="notices" x-text="notices > 99 ? '99+' : notices" x-cloak></span><?php } ?></a>
<?php } ?>
    </div>
<?php } ?>
    <span class="account" x-show="account" x-cloak><span class="who" x-text="account?.name"></span><a href="<?= pageUrl(['page' => 'dang_nhap']) ?>"<?= $page === 'dang_nhap' ? ' aria-current="page"' : '' ?>><?= $icon('doi_mat_khau') ?><span class="name">Đổi mật khẩu</span></a><button type="button" class="alt" @click="logout()"><?= $icon('dang_xuat') ?><span class="name">Đăng xuất</span></button></span>
  </nav>
  <div class="tip" x-ref="tip" x-show="tip" x-text="tip" x-cloak aria-hidden="true"></div>
  <main x-data="view()">
    <h1 x-text="title || '<?= $pages[$page] ?>'"><?= $pages[$page] ?></h1>
    <p class="msg ok" x-show="ok" x-text="ok" x-cloak role="status"></p>
    <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
    <p class="busy" x-show="busy" x-cloak role="status">Đang xử lý…</p>
<?php require __DIR__."/{$folder}/{$file}.php"; ?>
  </main>
</body>
</html>
