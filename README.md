# Chấm công

Web nội bộ tải dữ liệu từ máy chấm công về MySQL. Chia thư mục theo kiểu Leopard (`LeoEmrApi`, `LeoEmrWeb`).

| Thư mục | Nội dung |
|---|---|
| `KPIApi/` | Laravel 13 (PHP 8.3 trở lên). Chỉ trả JSON: đường dẫn ở `routes/api.php`, xử lý ở `app/Http/Controllers/`. |
| `KPIWeb/` | Giao diện PHP và Alpine.js, không đụng database. |
| `KPIDeviceBridge/` | Chương trình 32-bit gọi SDK của hãng. Bản đã build nằm ở `KPIApi/bin/`. |

Xem thêm: kế hoạch ở [KE_HOACH.md](KE_HOACH.md), nhật ký ở [NHAT_KY.md](NHAT_KY.md).

Trong `KPIWeb`:

- `index.php`: khung chung, menu và danh sách trang.
- `v2lp-kpi-ntb/<trang>.php`, `js/v2lp-kpi-ntb/<trang>.js`: giao diện và xử lý của từng trang.
- `js/ham_chung.js`: gọi API và báo lỗi. `app/cau_hinh.php`: địa chỉ API. `css/`, `lib/`: giao diện và thư viện.

Thêm trang: tính năng mới đặt trong thư mục riêng `v2lp-kpi-ntb-<tên-trang>/` và `js/v2lp-kpi-ntb-<tên-trang>/`, rồi khai báo trong `$pages` và `$folders` của `index.php`.

## Chạy lần đầu

1. Bật MySQL, tạo database và tài khoản riêng:

   ```sql
   CREATE DATABASE chamcong CHARACTER SET utf8mb4;
   CREATE USER 'chamcong'@'localhost' IDENTIFIED BY '<mật khẩu>';
   GRANT ALL ON chamcong.* TO 'chamcong'@'localhost';
   ```

2. Điền `DB_PASSWORD` trong `KPIApi/.env`. Nếu chưa có `.env` hoặc `vendor` (máy mới):
   `composer install`, chép `.env.example` thành `.env`, rồi `php artisan key:generate`.
3. Trong `KPIApi`, chạy `php artisan migrate`, rồi `php artisan serve` (cổng 8000).
   Mở cửa sổ khác tại thư mục này, chạy `php -S 127.0.0.1:8080 -t KPIWeb` rồi vào http://127.0.0.1:8080.
4. Để tự tải định kỳ, mở thêm cửa sổ trong `KPIApi` chạy `php artisan schedule:work`.

5. Nhập nhân viên, lịch và mã chấm công: xem trước bằng `php artisan hr:import --dry-run`, rồi chạy `php artisan hr:import`.

Máy chạy web phải là Windows và đã đăng ký SDK 32-bit của hãng (`zkemkeeper.dll`, `FP_CLOCK.ocx`).

Đổi cổng thì đặt biến môi trường `CHAMCONG_API_URL` cho web và `WEB_ORIGINS` trong `KPIApi/.env`.

## Lệnh hay dùng

Chạy trong `KPIApi`, trừ lệnh `dotnet`.

- `php artisan attendance:sync`: tải mọi máy đang bật; thêm ID để tải một máy.
- `php artisan hr:import`: đọc `quan_ly_nhan_su.sql` và `Bang_doi_chieu_ma_cham_cong.csv` trong `Dữ liệu phân tích`.
  Chạy lại được sau khi điền thêm mã vào CSV; phần đã sửa trên web được giữ nguyên và báo ra màn hình.
  Đổi nơi lấy file bằng `ATTENDANCE_HR_SQL` và `ATTENDANCE_HR_CODES` trong `.env`.
- `php artisan test`: chạy test, dùng SQLite trong bộ nhớ, không đụng MySQL.
- Sửa cầu nối thì build lại và chép vào `KPIApi/bin`:
  `dotnet build KPIDeviceBridge -c Release`

## Thêm loại máy

Trong `KPIApi`, viết lớp theo `app/ThietBi/KetNoiMay.php`, đăng ký trong `app/Providers/AppServiceProvider.php`.
"Máy giả (demo)" chỉ có khi `APP_ENV` là `local` hoặc `testing`.

## Giới hạn hiện tại

- Chưa có đăng nhập, nên `ChiMayChu` chặn mọi máy khác gọi API. Thay bằng `auth` khi có đăng nhập.
- Công tháng là tạm tính (`app/TinhCong/`): chưa có đăng ký nghỉ, làm thêm và chưa chốt tháng.
- Dữ liệu nhân sự (`.sql`, `.csv`, Excel) không được đưa vào Git.
- Driver ZKTeco và FP_CLOCK chưa thử với máy thật. Driver FP_CLOCK chưa đọc tên nhân viên.
- Mật khẩu kết nối máy được mã hóa bằng `APP_KEY`; đổi hoặc mất khóa này thì phải nhập lại.
