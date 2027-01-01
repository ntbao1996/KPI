# Chấm công

Web nội bộ tải dữ liệu từ máy chấm công về MySQL. Chia thư mục theo kiểu Leopard (`LeoEmrApi`, `LeoEmrWeb`).

| Thư mục | Nội dung |
|---|---|
| `KPIApi/` | Laravel 13 (PHP 8.3 trở lên). Chỉ trả JSON: đường dẫn ở `routes/api.php`, xử lý ở `app/Http/Controllers/`. |
| `KPIWeb/` | Giao diện PHP và Alpine.js, không đụng database. |
| `KPIDeviceBridge/` | Chương trình 32-bit gọi SDK của hãng. Bản đã build nằm ở `KPIApi/bin/`. |

Xem thêm: quy tắc tính công ở [Quy_tac_tinh_cong.html](Quy_tac_tinh_cong.html), kế hoạch ở [KE_HOACH.md](KE_HOACH.md), nhật ký ở [NHAT_KY.md](NHAT_KY.md).

Trong `KPIWeb`:

- `index.php`: khung chung, menu và danh sách trang.
- `v2lp-kpi-ntb/<trang>.php`, `js/v2lp-kpi-ntb/<trang>.js`: giao diện và xử lý của từng trang.
- `js/ham_chung.js`: gọi API và báo lỗi. `app/cau_hinh.php`: địa chỉ API. `css/`, `lib/`: giao diện và thư viện.

Thêm trang: tính năng mới đặt trong thư mục riêng `v2lp-kpi-ntb-<tên-trang>/` và `js/v2lp-kpi-ntb-<tên-trang>/`, rồi khai báo trong `$pages` và `$folders` của `index.php`.

## Chạy hằng ngày

Bật MySQL trong XAMPP rồi bấm đúp `chay_web.bat`. File này mở API, web, trình duyệt và tự tải các máy đang bật mỗi 15 phút (`ATTENDANCE_SYNC_INTERVAL` trong `KPIApi/.env`). Đóng cửa sổ là tắt web.

## Chạy lần đầu

Cách nhanh: bật MySQL trong XAMPP rồi bấm đúp `dung_mysql.bat`. File này làm các bước tạo database, tạo bảng, nhập nhân viên và tạo quản trị (bước 1, 2, 5, 6), có hỏi trước khi lưu và chạy lại được.
Làm tay thì theo các bước sau:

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
6. Tạo quản trị đầu tiên: `php artisan account:create-admin <tên-đăng-nhập> "<Tên hiển thị>"`, gõ mật khẩu khi được hỏi.
   Đăng nhập trên web rồi cấp tài khoản cho người khác ở trang Tài khoản.

Máy chạy web phải là Windows và đã đăng ký SDK 32-bit của hãng (`zkemkeeper.dll`, `FP_CLOCK.ocx`).

Đổi cổng thì đặt biến môi trường `CHAMCONG_API_URL` cho web và `WEB_ORIGINS` trong `KPIApi/.env`.
Web và API phải mở bằng cùng tên máy (đều là `127.0.0.1`), nếu không trình duyệt không gửi cookie đăng nhập.

## Lệnh hay dùng

Chạy trong `KPIApi`, trừ lệnh `dotnet`.

- `php artisan attendance:sync`: tải mọi máy đang bật; thêm ID để tải một máy.
- `php artisan hr:import`: đọc `quan_ly_nhan_su.sql` và `Bang_doi_chieu_ma_cham_cong.csv` trong `Dữ liệu phân tích`.
  Chạy lại được sau khi điền thêm mã vào CSV; phần đã sửa trên web được giữ nguyên và báo ra màn hình.
  Đổi nơi lấy file bằng `ATTENDANCE_HR_SQL` và `ATTENDANCE_HR_CODES` trong `.env`.
- `php artisan test`: chạy test, dùng SQLite trong bộ nhớ, không đụng MySQL.
- Sửa cầu nối thì build lại và chép vào `KPIApi/bin`:
  `dotnet build KPIDeviceBridge -c Release`

## Sao lưu

Bấm đúp `sao_luu_mysql.bat`: chọn 1 để sao lưu ngay, 2 để đặt lịch 12:00 hằng ngày, 3 để thử khôi phục vào database tạm.

- Bản sao nằm trong `KPIApi/storage/app/sao_luu`, giữ 30 ngày gần nhất và bản cuối mỗi tháng trong 12 tháng. Nhật ký: `sao_luu.log` cùng chỗ.
- Bản sao có dữ liệu nhân viên và không vào Git. Để chép thêm một bản sang ổ khác, đặt `BACKUP_COPY_DIR=<thư mục có sẵn>` trong `KPIApi/.env`.
- Giữ riêng một bản `KPIApi/.env`: thiếu `APP_KEY` thì mật khẩu máy chấm công trong bản sao không đọc được.
- Khôi phục thật: tạo database mới, giải nén file `.sql.gz` rồi nạp bằng `mysql`, cấp quyền cho tài khoản, sau đó đổi `DB_DATABASE`. Không nạp đè lên database đang dùng.

## Quyền

- Quyền tick trên từng tài khoản ở trang Tài khoản. Vai trò (nhân viên, Nhân sự, quản trị) là mẫu để tick sẵn; quản trị luôn có đủ quyền. Tài khoản và Kết nối API chỉ quản trị dùng được.
- Nhân viên nghỉ việc: chọn Nghỉ việc và ngày làm cuối cùng ở trang Nhân viên; hết ngày đó tài khoản tự khóa. Cột `employees.left_on`, không có cột trạng thái riêng.
- Danh sách quyền và mẫu của vai trò khai ở `app/Services/DanhMucQuyen.php`; quyền đã tick nằm ở cột `users.permissions`, trống là theo vai trò. Thêm chức năng thì thêm quyền ở đó, gắn vào đường dẫn trong `routes/api.php`, và ẩn nút bằng `can('nhóm.quyền')` ở KPIWeb.
- Người chấm ABC lấy từ ô "Người chấm ABC" của từng nhân viên, không phải vai trò riêng.
- Đường dẫn API mới phải nằm trong một nhóm `DaDangNhap` ở `routes/api.php`; `PhanQuyenTest` báo lỗi nếu quên.
- Đường dẫn trả dữ liệu theo người phải lọc bằng `app/Services/PhamViXem.php`.
- Đơn từ: quyền duyệt từng đơn nằm ở `app/Services/DuyetDonService.php`. Tài khoản duyệt đơn phải được gắn với nhân viên, để chặn tự duyệt đơn của mình.
- Nhân viên chưa có tài khoản thì được đề xuất ở trang Tài khoản, phần Chờ duyệt; quản trị duyệt mới tạo (`app/Services/CapTaiKhoanService.php`). Nguyễn Văn An là `nvan`, trùng thì `nvan2`. Dùng mật khẩu chung do quản trị đặt, chỉ lưu bản băm; 7 ngày không đăng nhập thì hết hạn.
- Quên mật khẩu: quản trị bấm Cấp mật khẩu ở trang Tài khoản. Quản trị quên thì bấm đúp `dat_lai_mat_khau.bat`.

## Bảo mật

- Bản thật để `APP_ENV=production`, `APP_DEBUG=false`. Bản demo chạy với biến môi trường `APP_ENV=local`.
- `KPIApi/storage/logs/thao_tac-<năm>-<tháng>.log` ghi ai thay đổi gì, đăng nhập và xuất file lúc nào, giữ 24 tháng. Không ghi nội dung gửi lên. Dòng có `local` là của bản demo.
- `dung_mysql.bat` giới hạn `.env` và `storage` cho người đang dùng, quản trị Windows và hệ thống. Tạo lại `.env` hoặc chuyển máy thì chạy lại file này.
- Trang web chỉ chạy mã trong `js/` và `lib/`; không viết `<script>` hay `style=` ngay trong trang vì sẽ bị chặn.
- Định kỳ chạy `composer audit` trong `KPIApi`; có cảnh báo thì `composer update <gói>` rồi chạy lại test.

## Thêm loại máy

Trong `KPIApi`, viết lớp theo `app/ThietBi/KetNoiMay.php`, đăng ký trong `app/Providers/AppServiceProvider.php`.
"Máy giả (demo)" chỉ có khi `APP_ENV` là `local` hoặc `testing`; bản thật để `production` để không ai nạp lượt chấm giả.

## Giới hạn hiện tại

- `ChiMayChu` vẫn chặn mọi máy khác gọi API. Chỉ bỏ khi web đã có HTTPS, và khi đó đặt `SESSION_SECURE_COOKIE=true`.
- Tháng chưa chốt thì sửa lịch hoặc duyệt đơn cũ vẫn làm đổi công. Chốt ở Bảng công, phần Theo tháng, cần quyền Chốt tháng; mở lại cần quyền Mở lại tháng đã chốt.
- Một đơn nghỉ phép, chế độ, không lương dài tối đa 200 ngày; nghỉ tuần đăng ký từng ngày.
- Dữ liệu nhân sự (`.sql`, `.csv`, Excel) không được đưa vào Git.
- Driver ZKTeco chưa thử với máy thật. Driver FP_CLOCK đã đọc được lượt chấm và tên; tên trên máy không dấu.
- Web chỉ ghi lên máy FP_CLOCK ở tab Tạo mã của trang Nhân viên: thêm mã và tên mới, không sửa, không xóa, không đụng vân tay. Các chức năng khác chỉ đọc.
- Mật khẩu kết nối máy được mã hóa bằng `APP_KEY`; đổi hoặc mất khóa này thì phải nhập lại.
