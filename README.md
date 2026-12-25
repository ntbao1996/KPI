# Chấm công

Web nội bộ tải dữ liệu từ máy chấm công về MySQL. Viết bằng Laravel 13, PHP 8.3 trở lên.

- `laravel/`: ứng dụng web.
- `src/ChamCong.DeviceBridge/`: chương trình 32-bit gọi SDK của hãng. Bản đã build nằm ở `laravel/bin/`.
- `src/ChamCong.Web/`: bản .NET cũ, không còn dùng.

## Chạy lần đầu

1. Bật MySQL, tạo database và tài khoản riêng:

   ```sql
   CREATE DATABASE chamcong CHARACTER SET utf8mb4;
   CREATE USER 'chamcong'@'localhost' IDENTIFIED BY '<mật khẩu>';
   GRANT ALL ON chamcong.* TO 'chamcong'@'localhost';
   ```

2. Điền `DB_PASSWORD` trong `laravel/.env`. Nếu chưa có `.env` hoặc `vendor` (máy mới):
   `composer install`, chép `.env.example` thành `.env`, rồi `php artisan key:generate`.
3. Trong thư mục `laravel`, chạy `php artisan migrate`, rồi `php artisan serve` và mở http://127.0.0.1:8000.
4. Để tự tải định kỳ, mở thêm cửa sổ chạy `php artisan schedule:work`.

5. Nhập nhân viên, lịch và mã chấm công: xem trước bằng `php artisan hr:import --dry-run`, rồi chạy `php artisan hr:import`.

Máy chạy web phải là Windows và đã đăng ký SDK 32-bit của hãng (`zkemkeeper.dll`, `FP_CLOCK.ocx`).

## Lệnh hay dùng

- `php artisan attendance:sync`: tải mọi máy đang bật; thêm ID để tải một máy.
- `php artisan hr:import`: đọc `quan_ly_nhan_su.sql` và `Bang_doi_chieu_ma_cham_cong.csv` trong `Dữ liệu phân tích`.
  Chạy lại được sau khi điền thêm mã vào CSV; phần đã sửa trên web được giữ nguyên và báo ra màn hình.
  Đổi nơi lấy file bằng `ATTENDANCE_HR_SQL` và `ATTENDANCE_HR_CODES` trong `.env`.
- `php artisan test`: chạy test, dùng SQLite trong bộ nhớ, không đụng MySQL.
- Sửa cầu nối thì build lại và chép vào `laravel/bin`:
  `dotnet build src/ChamCong.DeviceBridge -c Release`

## Thêm loại máy

Viết lớp theo `app/Devices/DeviceDriver.php`, đăng ký trong `app/Providers/AppServiceProvider.php`.
"Máy giả (demo)" chỉ có khi `APP_ENV` là `local` hoặc `testing`.

## Giới hạn hiện tại

- Chưa có đăng nhập, nên `LocalOnly` chặn mọi máy khác. Thay bằng `auth` khi có đăng nhập.
- Chưa tính công. Mới có nhân viên, lịch và lượt chấm.
- Dữ liệu nhân sự (`.sql`, `.csv`, Excel) không được đưa vào Git.
- Driver ZKTeco và FP_CLOCK chưa thử với máy thật. Driver FP_CLOCK chưa đọc tên nhân viên.
- Mật khẩu kết nối máy được mã hóa bằng `APP_KEY`; đổi hoặc mất khóa này thì phải nhập lại.
