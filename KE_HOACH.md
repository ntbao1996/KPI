# Kế hoạch viết code phần tính công

Lập ngày 25/12/2026. Quy tắc nghiệp vụ nằm ở [Quy_tac_tinh_cong.html](Quy_tac_tinh_cong.html) (gọi tắt là QT). Khi hai file khác nhau thì theo QT.

## 1. Phạm vi

**Làm:** ghép nhân viên và lịch, tính công theo ngày và tháng, trực đêm, đăng ký, duyệt hai cấp, chốt tháng, xuất Excel.

**Không làm trong kế hoạch này:** tính lương, chấm KPI, chấm phiếu ABC trên web. Web chỉ gợi ý điểm trừ cho mục II.1.2.

**Đã có, giữ nguyên:** tải lượt chấm từ máy, chống trùng, nhập `attlog.dat`, xem và xuất lượt chấm. Bảng `punches` chỉ được thêm bởi phần đồng bộ, không màn hình nào sửa hoặc xóa.

**Cấu trúc:** phần tính công và API viết trong `KPIApi`; mỗi màn hình mới là một cặp file `v2lp-kpi-ntb/` và `js/v2lp-kpi-ntb/` trong `KPIWeb`.

## 2. Đã chốt ngày 25/12/2026

Tám điểm QT chưa nói tới, nay đã có câu trả lời và đã ghi vào QT.

| Mã | Điểm | Đã chốt | Dùng ở bước |
|---|---|---|---|
| K1 | Nghỉ phép (P), chế độ (CD), không lương (KL) | P và CD cộng đúng số giờ của buổi theo lịch; KL không cộng | 3 |
| K2 | Nghỉ bù sau trực, nghỉ bù của hộ lý làm chiều Chủ nhật | Cộng giờ như có làm. Nghỉ bù ngày lễ không cộng | 3 |
| K3 | Đi trễ, về sớm có giảm giờ công không | Không giảm | 3 |
| K4 | Giây trong lượt chấm | Bỏ giây: 07:05:59 là trễ 5 phút | 2 |
| K5 | Hai buổi liền nhau, người chấm 4 lượt | Chấm một lượt lúc chuyển buổi, quên thì báo thiếu lượt (7 người theo lịch hiện tại) | 2 |
| K6 | Làm thêm không đủ trừ các lần về sớm 1–5 phút | Trừ lần lượt theo ngày; lần nào không đủ trừ hết thì không trừ mà đếm | 3 |
| K7 | Thứ tự trừ vào làm thêm ngoài lịch | Về sớm trước, giờ thiếu sau | 3 |
| K8 | Vào làm hoặc nghỉ việc giữa tháng | Mức chuẩn chỉ tính các ngày còn làm việc | 3 |

Bốn chỗ ở mục 8 của QT cũng đang theo cách hiểu tạm: người chưa có người chấm ABC, về sớm không làm âm giờ làm thêm, thứ tự ưu tiên loại trực, lượt chuyển buổi không tính trễ hay sớm.

## 3. Dữ liệu còn thiếu

| Thiếu | Ảnh hưởng | Ai cung cấp |
|---|---|---|
| Mã chấm công của 30 người; xác nhận mã 180 | Những người này không tính công được | Bạn, điền vào `Bang_doi_chieu_ma_cham_cong.csv` |
| Xác nhận "Mã nhân viên" trên MitaPro chính là mã trên máy | Sai thì ghép nhầm toàn bộ | Bạn, đối chiếu vài người trên máy |
| Lịch thứ Sáu không mổ của từng người | Chưa tính trễ được các thứ Sáu không mổ | Phòng Hành chính - Nhân sự |
| Ngày lễ, ngày mổ, lịch trực từng tháng | Mức chuẩn và loại trực sai | Phòng Hành chính - Nhân sự, nhập trên web |
| IP, cổng, loại máy chấm công | Chưa thử được với máy thật | Bạn |

## 4. Thiết kế

### Nguyên tắc
- **Một database** `chamcong`. Bảng mới tạo bằng migration, tên bảng và cột giữ tiếng Anh như đang có; tên file và class đặt bằng tiếng Việt không dấu. Không ghi vào `quan_ly_nhan_su`.
- **Phần tính toán tách khỏi web và database**, đặt ở `app/TinhCong/`: nhận dữ liệu, trả kết quả. Nhờ vậy test được từng quy tắc mà không cần máy chấm công.
- **Lượt chấm gốc không đổi.** Mọi chỉnh sửa là một dòng riêng có lý do và người duyệt.
- **Không đoán.** Lượt chấm không khớp rõ ràng với lịch thì đánh dấu "cần xem".
- **Mốc số** (5 phút, bỏ qua 3 phút, 8 giờ, 24 giờ, bảng điểm trừ, giờ trực) để ở `config/cham_cong.php`.
- Tính bằng phút, số nguyên. Chỉ đổi ra giờ khi hiển thị.

### Bảng dữ liệu

| Bảng | Nội dung chính |
|---|---|
| `users` | Tài khoản: tên đăng nhập, mật khẩu, vai trò; mã chấm công `code`, tên trên máy, người ở hệ thống khác (`external_*`). Không có `username` thì chưa đăng nhập được |
| `employees` | Thông tin nhân viên: mã nhân viên `staff_code` (manv), họ tên, giới tính, ngày sinh, điện thoại, email, chức danh, chức vụ, khoa/phòng, nhóm, người chấm ABC, kiểu lượt riêng, ngày vào, ngày nghỉ |
| `departments`, `work_groups` | Khoa/phòng và nhóm; mỗi nơi có kiểu 2 hoặc 4 lượt |
| `schedule_periods`, `schedules` | Đợt lịch; giờ từng buổi theo người và thứ, có thêm loại `normal` hoặc `no_surgery` |
| `calendar_days` | Ngày lễ, ngày có mổ hoặc không mổ |
| `duties` | Người trực và ngày vào trực |
| `leave_requests` | Buổi nghỉ tuần, nghỉ bù, P, KL, CD; nghỉ bù trỏ về ca trực, Chủ nhật hoặc ngày lễ sinh ra nó |
| `overtime_requests` | Ngày, giờ bắt đầu, giờ kết thúc, lý do |
| `holiday_choices` | Đi làm ngày lễ thì nghỉ bù hay ghi làm thêm |
| `punch_corrections` | Giờ bổ sung cho lượt thiếu |
| `exemptions` | Ngoại lệ theo người (buổi, từ ngày, đến ngày) hoặc theo một buổi |
| `approvals` | Cấp 1 và cấp 2: ai, lúc nào, đồng ý hay từ chối, ghi chú |
| `month_closings`, `month_results` | Tháng đã chốt và kết quả tại lúc chốt |

Thứ tự lấy kiểu lượt: của người, rồi của nhóm, rồi của khoa/phòng, cuối cùng là 4.

### Các lớp tính toán (`app/TinhCong/`)

| Lớp | Việc |
|---|---|
| `LapKeHoachNgay` | Từ lịch, ngày lễ, ngày mổ, nghỉ và trực, lập các buổi phải làm và các lượt phải chấm |
| `GhepLuotCham` | Ghép lượt chấm vào các mốc phải chấm; báo thiếu lượt, cần xem |
| `TinhNgay` | Phút trễ, phút sớm, giờ công, vắng, giờ trực của một ngày |
| `GhepLamThem` | Phần giờ khai nằm trong giờ có mặt; loại phần trùng lịch và trùng ca trực |
| `TinhThang` | Mức chuẩn, vượt mức, trừ về sớm, trừ giờ thiếu |
| `TinhDiemTru` | Đếm lỗi và gợi ý điểm trừ |
| `XepLoaiTruc` | Loại trực: lễ, Chủ nhật, mổ, thường |

### Thứ tự tính một tháng
1. Lấy lượt chấm từ ngày cuối tháng trước đến trưa ngày 1 tháng sau, để đủ hai đầu ca trực qua đêm.
2. Lập kế hoạch từng ngày. Hôm đi trực, buổi chiều tính đến 17:00; hôm ra trực, buổi sáng tính từ 07:00.
3. Ghép lượt chấm và áp các giờ bổ sung đã duyệt. Lượt lúc giao ca dùng cho cả hai phía.
4. Tính trễ và sớm, áp ngoại lệ.
5. Cộng giờ theo lịch, so với mức chuẩn, ra phần vượt hoặc phần thiếu.
6. Từ làm thêm ngoài lịch đã duyệt, trừ về sớm 1–5 phút rồi trừ giờ thiếu.
7. Đếm lỗi, gợi ý điểm trừ, tối đa 7.

## 5. Các bước

Mỗi bước chạy được và có test đạt thì mới sang bước sau.

### Bước 0. Chuẩn bị
- Đưa `ChamCong` vào Git để có bản lưu trước khi sửa **(đã làm)**. `.env` và dữ liệu nhân sự không được đưa vào.
- Tạo database MySQL, chạy migration đang có.
- Thử đọc một máy chấm công thật.
- **Xong khi:** lượt chấm thật hiện trên web và mã khớp với vài người đã biết.
- Chưa thử được máy thật thì các bước 1 đến 6 vẫn làm được.

### Bước 1. Nhân viên và lịch (đã xong phần code, 25/12/2026)
- Đã nhập thử vào database tạm và đạt điều kiện "Xong khi". Còn phải chạy trên database thật.
- Migration cho nhân viên, khoa/phòng, nhóm, đợt lịch, lịch.
- Lệnh `php artisan hr:import` đọc dữ liệu từ `quan_ly_nhan_su.sql` và bảng đối chiếu mã. Chạy lại không tạo dòng trùng, không ghi đè phần đã sửa trên web. Có chế độ xem trước.
- Cột "Bạn xác nhận / sửa mã" được ưu tiên. Dòng "cần xác nhận" mà chưa xác nhận thì để trống mã.
- Màn hình nhân viên và lịch. Báo các mã có lượt chấm nhưng chưa gắn với ai.
- **Xong khi:** có đủ 84 nhân viên và 944 buổi của 78 người; tổng giờ tuần khớp view `v_tong_gio_tuan`.

### Bước 2. Tính từng ngày (đã xong phần code, 26/12/2026)
- Đã khớp 345/345 lượt trễ của file tháng 10. Còn phải chạy trên database thật và nhập 6 ngoại lệ trên web.
- Quy ước đã duyệt khi ghép lượt chấm: chia đôi khoảng giữa hai mốc; vào lấy lượt đầu, ra lấy lượt cuối; cách mốc quá 2 giờ thì "cần xem". Nếu quanh giờ nghỉ trưa một mốc trống mà mốc kia có hai lượt thì lượt đầu là ra, lượt cuối là vào.
- Buổi thiếu lượt chỉ hiện số phút trễ, sớm, chưa kết luận lỗi.
- `calendar_days`, `duties`, `exemptions` và các lớp `LapKeHoachNgay`, `GhepLuotCham`, `TinhNgay`, `XepLoaiTruc`.
- Màn hình bảng công theo ngày: giờ lịch, lượt chấm, trễ, sớm, thiếu lượt, cần xem.
- Màn hình nhập ngày lễ, ngày mổ, lịch trực và ngoại lệ; nạp sẵn 7 ngoại lệ trong QT.
- Thứ Sáu chưa đánh dấu mổ hoặc không mổ thì không tính trễ, và hiện nhắc nhở.
- **Xong khi:** đạt các test ở mục 6 và khớp file tháng 10 theo mục 7.

### Bước 3. Tính tháng (đã xong phần code, 26/12/2026)
- Điểm trừ khớp 55/55 người trong sheet `KTRA 3-CHOT` của file tháng 10. Số liệu còn thay đổi cho đến khi chốt tháng ở bước 6.
- Quy ước đã duyệt: làm thêm nối liền ca thì mốc ra dời đến hết giờ khai, đứng riêng thì phải có lượt vào và ra riêng; làm ngày lễ mà chưa chọn thì cộng vào tổng giờ và nhắc; tháng chưa hết hoặc thiếu lịch thì chưa kết luận vượt, thiếu, điểm trừ.
- `TinhThang`, `TinhDiemTru`. Trong bước này, đăng ký và làm thêm lấy từ dữ liệu test.
- Màn hình bảng công tháng; bấm vào một người để xem cách ra từng con số.
- **Xong khi:** đạt test tháng ở mục 6.

### Bước 4. Đăng nhập và phân quyền (đã xong phần code, 26/12/2026)
- Làm trước phần duyệt, vì duyệt phải biết ai đang bấm.
- Vai trò: nhân viên, người chấm ABC, Phòng Hành chính - Nhân sự, quản trị.
- Nhân viên chỉ xem được của mình; người chấm ABC xem được người mình chấm; Nhân sự xem được tất cả.
- Quản trị tạo tài khoản, không cho tự đăng ký. Giới hạn số lần đăng nhập sai.
- Giữ `ChiMayChu` cùng với đăng nhập. Chỉ mở ra mạng nội bộ sau khi test phân quyền đạt và đã có HTTPS.
- **Xong khi:** có test chứng minh người này không xem hoặc duyệt được dữ liệu ngoài quyền.

### Bước 5. Đăng ký và duyệt (đã xong phần code, 26/12/2026)
- Mọi loại đơn nằm chung bảng `requests`, lịch sử duyệt ở `approvals` (thay cho `leave_requests`, `overtime_requests`, `holiday_choices`, `punch_corrections` ở mục 4).
- Quy ước đã duyệt: nghỉ tuần chỉ một cấp, còn lại hai cấp; P, CD, KL gửi sau được nhưng ghi "đăng ký sau", nghỉ tuần và nghỉ bù phải gửi trước; Nhân sự nhập hộ được; nghỉ bù cho ca trực sắp tới được, nếu không trực thì không cộng giờ; làm ngày lễ mấy buổi thì bù mấy buổi.
- Form buổi nghỉ, nghỉ bù, làm thêm, ngày lễ, giờ bổ sung, ngoại lệ theo buổi.
- Duyệt hai cấp: người chấm ABC, rồi Nhân sự. Người chưa có người chấm ABC thì chỉ qua Nhân sự. Không ai được tự duyệt đơn của mình.
- Nghỉ bù: kiểm tra còn buổi, trong tháng của ngày ra trực; ra trực Chủ nhật thì không có.
- Màn hình làm thêm hiện giờ khai bên cạnh giờ chấm và phần được công nhận.
- Chỉ đơn đã duyệt đủ cấp mới được tính.
- **Xong khi:** đạt test luồng duyệt, từ chối và hết hạn nghỉ bù.

### Bước 6. Chốt tháng và xuất Excel (đã xong phần code, 26/12/2026)
- Mỗi lần chốt là một dòng ở `month_closings`, kết quả từng người ở `month_results`. Mở lại thì giữ bản cũ.
- Quy ước đã duyệt: Nhân sự chốt, chỉ quản trị mở lại; còn đơn chờ duyệt, thứ Sáu chưa đánh dấu hoặc ngày chưa có đợt lịch thì chưa chốt được; thiếu lượt, vắng, chưa có mã chỉ cảnh báo; P, CD, KL gửi được một đơn cho nhiều ngày; Excel không có cột làm thêm T7/CN, phần chia tuần và cột ABC.
- Trước khi chốt: liệt kê thiếu lượt, đơn chờ duyệt, thứ Sáu chưa đánh dấu, người chưa có mã.
- Khi chốt: lưu kết quả và khóa sửa trong tháng. Mở lại phải có lý do và được ghi lại.
- Xuất Excel gồm tổng giờ, vượt mức, làm thêm ngoài lịch, làm thêm ngày lễ, giờ thiếu, bốn loại trực, phép, số lần trễ và điểm trừ gợi ý. Không có tiền lương.
- **Xong khi:** sửa lịch hoặc đơn sau khi chốt không làm đổi kết quả đã chốt.

### Bổ sung: ánh xạ nhân viên với hệ thống khác
- **Giai đoạn 1 (đã xong phần code, 01/01/2027):** nạp danh sách từ file ở trang Nhân viên, phần Ánh xạ tài khoản; trùng mã nhân viên (manv) thì tự ghép, trùng tên thì gợi ý để người dùng xác nhận. Ánh xạ nằm chung ở bảng `users`.
- Khóa ánh xạ là `manguoidung`. `khoa` = 1 là tài khoản bị khóa. Không lưu mật khẩu, chữ ký, vân tay, thông tin liên hệ. Khác nhau thì chỉ báo, không tự ghi đè.
- **Giai đoạn 2 (đã xong phần code, 01/01/2027):** trang Kết nối API. Đăng nhập bằng tài khoản, mật khẩu để lấy token, rồi tải danh mục khoa phòng và danh mục nhân viên. Mỗi API khai một dòng, loại lấy token hoặc loại lấy thông tin. Khoa phòng ghép ở trang Khoa/phòng; nhân viên tải ở phần Nạp file nhân sự, xem trước rồi mới lưu. Danh sách tài khoản chỉ nạp bằng file. Mật khẩu mã hóa trong bảng `api_endpoints`. Còn phải thử với API thật.
- **Giai đoạn 3 (chưa làm):** tự tải mỗi ngày; người mới, bị khóa hoặc đổi thông tin thì chỉ báo.
- Hệ thống khác không cho biết mã trên máy chấm công; mã lấy từ máy, được gợi ý theo tên hoặc chọn tay.

### Bước 7. Chạy song song
- Chạy một tháng cùng với bảng Excel hiện tại, liệt kê mọi chênh lệch và lý do.
- **Xong khi:** Phòng Hành chính - Nhân sự xác nhận chênh lệch và đồng ý dùng.

## 6. Ca kiểm thử bắt buộc

### Trong ngày

| Tình huống | Kết quả |
|---|---|
| Lịch 07:00, chấm 07:03 | Không tính trễ |
| Chấm 07:04 và 07:05 | Trễ nhẹ |
| Chấm 07:06 | Lỗi trên 5 phút |
| Người chấm 4 lượt, thiếu lượt ra buổi sáng | Báo thiếu lượt, chưa tính công buổi sáng |
| Người chấm 2 lượt, có vào sáng và ra chiều | Tính đủ hai buổi |
| Lịch 07:00, chấm 07:03:59 và 07:05:59 | Bỏ qua; trễ nhẹ 5 phút |
| Người chấm 4 lượt, sáng đến 13:00, chiều từ 13:00, chấm 13:04 | Lượt 13:04 dùng cho cả hai buổi, không trễ |
| Như trên nhưng không chấm quanh 13:00 | Báo thiếu lượt |
| Đủ lượt nhưng đến trễ 20 phút | Giờ công của buổi vẫn đủ, đếm một lỗi trên 5 phút |
| Trực 17:00–07:00, sáng có lịch 06:30, chấm 07:01 | Lượt 07:01 vừa ra trực vừa vào sáng, không trễ |
| Đi trực, lịch chiều đến 17:30 | Buổi chiều tính đến 17:00 |
| Trực đêm 30/11, ra ngày 01/12 | Ca trực thuộc tháng 11, nghỉ bù dùng trong tháng 12 |
| Trực đêm thứ Bảy | Không có nghỉ bù |
| Ngày lễ rơi vào Chủ nhật có người trực | Loại trực ngày lễ |
| Làm liên tục từ 24 giờ | Có cảnh báo, vẫn lưu được |
| Người miễn trễ buổi chiều đến trễ 10 phút | Hiện số phút, không đếm lỗi |
| Khai làm thêm 17:00–19:00, chấm ra 18:40 | Được 100 phút |
| Khai làm thêm trùng giờ ca trực | Phần trùng không được tính |

### Trong tháng

| Tình huống | Kết quả |
|---|---|
| Tháng 11/2026, lễ 24/11 | Mức chuẩn 192 giờ |
| Tháng 12/2026, không có lễ | Mức chuẩn 216 giờ |
| Lễ trùng Chủ nhật | Chỉ trừ một lần |
| Tổng 200 giờ, mức chuẩn 192 | Vượt mức 8 giờ |
| Thiếu 5 giờ, làm thêm ngoài lịch 3 giờ | Làm thêm còn 0, thống kê thiếu 2 giờ |
| Về sớm 5 phút, có 60 phút làm thêm | Làm thêm còn 55 phút, không đếm lần |
| Về sớm 5 phút, không có làm thêm | Đếm 1 lần, chung với trễ nhẹ |
| Về sớm 3 phút, không có làm thêm | Bỏ qua |
| Còn 8 phút làm thêm, về sớm 3 lần mỗi lần 5 phút | Trừ lần đầu, đếm 2 lần, làm thêm còn 3 phút |
| Thiếu 1 giờ, về sớm 5 phút, có 60 phút làm thêm | Trừ về sớm trước, làm thêm còn 0, thống kê thiếu 5 phút |
| Nghỉ P một buổi 4 giờ | Cộng 4 giờ vào tổng |
| Nghỉ KL một buổi 4 giờ | Không cộng |
| Nghỉ bù sau trực buổi chiều 4 giờ | Cộng 4 giờ; nghỉ bù ngày lễ thì không cộng |
| Tháng 11/2026, vào làm ngày 16/11 | Mức chuẩn 96 giờ (15 ngày, trừ 2 Chủ nhật và lễ 24/11) |
| Trễ nhẹ 4, 5, 6, 10, 11 lần | 0, -2, -3, -3, -7 |
| Trễ trên 5 phút 1, 2, 3 lần | -2, -3, -7 |
| Trễ nhẹ 6 lần và trễ nặng 3 lần | -7, không phải -10 |
| Làm ngày lễ, chọn ghi làm thêm lễ | Không tính lại ở phần vượt mức |

## 7. Đối chiếu với file tháng 10

File `BV-Cham cong ... 2026.10` có cả lượt chấm thật và giờ quy định, nên dùng để kiểm tra cách tính trễ:

- Nạp sheet `GIỜ TT` và `GIỜ QĐ` vào database thử riêng, không đưa tên người thật vào test tự động.
- Tính từ 21/09 đến 22/10 như file gốc, chưa áp ngoại lệ, không tính thứ Sáu.
- Phải ra **345 lượt vào trễ**, gồm 239 lượt từ 1 đến 5 phút và 106 lượt trên 5 phút. Phần tăng thêm chỉ được đến từ các bác sĩ mà file gốc không ghép được tên.
- Trong 239 lượt nhẹ, file gốc bỏ qua 160 lượt 1–3 phút khi chốt.
- Mọi chênh lệch khác phải tìm ra nguyên nhân trước khi sang bước 3.

Bảng công tháng 11 không có lượt chấm, nên chỉ dùng để kiểm tra mức chuẩn, số ca trực (89) và danh sách người.

## 8. Rủi ro

| Rủi ro | Cách xử lý |
|---|---|
| Ghép sai mã nên tính công cho nhầm người | Không tự ghép tên gần giống; đối chiếu vài người trên máy |
| Người đổi mã, hoặc mã cũ cấp cho người khác | Khi gặp trường hợp thật thì thêm ngày hiệu lực cho mã; trước mắt báo khi mã bị sửa |
| Giờ trên máy chấm công bị lệch | Khi đồng bộ, so giờ máy với giờ máy chủ và cảnh báo |
| Người trực chưa quen chấm máy | Tháng chạy song song chỉ cảnh báo, chưa dùng để trừ công |
| Làm thêm giảm so với cách cũ (ước tính tháng 11 từ 834 còn khoảng 636 giờ) | Nhân sự xem kết quả bước 7 trước khi áp dụng |
| Mất dữ liệu | Sao lưu MySQL hằng ngày và thử khôi phục trước bước 7; giữ riêng `APP_KEY` |

## 9. Quy tắc nằm ở bước nào

| Mục trong QT | Bước |
|---|---|
| 1. Kỳ tính và lượt chấm | 1, 2, 3 |
| 2. Đi trễ, về sớm, thứ Sáu | 2, 3 |
| 3. Ngoại lệ | 2 (theo người), 5 (theo buổi) |
| 4. Làm thêm giờ | 3, 5 |
| 5. Buổi nghỉ và ngày lễ | 3, 5 |
| 6. Trực đêm | 2, 5 (nghỉ bù) |
| 7. Duyệt | 4, 5 |
