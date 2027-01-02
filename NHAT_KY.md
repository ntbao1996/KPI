# Nhật ký làm việc

Việc mới ghi lên trên. Không ghi tên nhân viên, mật khẩu hay tiền lương vào file này. Mã trong ngoặc là commit.

## 02/01/2027

**Bảng công: nút Tính công và tab Kết quả tính công**

- Nút Tính công tính cả tháng đang xem rồi chuyển sang tab Kết quả tính công. Mỗi người một dòng, mỗi ngày một ô ký hiệu, cuối dòng là các cột tổng.
- Dữ liệu dùng để tính: lịch cố định, lịch làm việc đã chốt tuần, lịch trực, đơn đã duyệt và lượt chấm. Đầu trang ghi rõ đã dùng bao nhiêu dữ liệu, còn thiếu gì.
- Ký hiệu: X làm cả ngày, ? thiếu lượt chấm, V vắng chưa có đơn, … chưa hết giờ, * có trễ hoặc sớm bị tính lỗi; còn lại theo Quy tắc ghi. Web không tự điền buổi thiếu lượt.
- Công thức không đổi, số liệu khớp với tab Theo tháng. Không lưu kết quả; muốn giữ số liệu thì chốt tháng. Tháng đã chốt thì hiện số liệu đã chốt.
- Có In (A4 ngang) và Xuất Excel theo những người đang lọc. Excel cần quyền xuất bảng công.
- API: `GET /timesheets/result`, `GET /timesheets/result/export`. Không đổi database.

**Lịch làm việc: xem tháng, in, xuất Excel**

- Tab Thực tế có hai nút Lịch tuần, Lịch tháng. Lịch tháng chỉ để xem: X là làm cả ngày, LĐ là trực lãnh đạo; bấm vào một ngày thì mở tuần đó để sửa.
- Nút In và Xuất Excel làm theo tuần hoặc tháng đang xem, gồm đủ mọi người đang lọc, không chỉ trang đang hiện. Khổ A4 ngang, tên cột lặp lại ở mỗi trang in.
- Tuần chưa chốt thì bản in và Excel ghi rõ là lịch dự kiến.
- API: `GET /actual-schedules?month=2027-01` và `GET /actual-schedules/export`, dùng quyền xem lịch làm việc. Không đổi database, không đổi cách tính công.
- Chữ trong lịch tháng, bản in và Excel lấy từ `XuatLichLamViecService`; đổi cách ghi ô của lịch tuần thì sửa cả ở đó.

**Làm đẹp các ô chọn ngày, tháng, giờ**

- Mọi ô ngày, tháng, giờ trên web dùng chung một bảng chọn tiếng Việt, tuần bắt đầu từ thứ Hai. Code ở `KPIWeb/js/chon_ngay.js` và `KPIWeb/css/chon_ngay.css`, tự áp dụng cho ô mới, không cần gọi thêm.
- Vẫn gõ tay được. Giới hạn ngày và ô bắt buộc giữ như cũ. Dùng được bằng bàn phím: F4 hoặc phím cách để mở, mũi tên để di chuyển, Esc để đóng.
- Lịch tuần tô cả tuần đang xem. Ngày sinh để trống thì mở bảng chọn năm trước.
- Điện thoại và trình duyệt cũ vẫn dùng bảng chọn có sẵn của máy.
- Không đổi API, không đổi database.

**Menu có nhóm đóng mở**
- Bốn menu cha Chấm công, Nhân sự, Danh mục, Hệ thống có icon và mũi tên, bấm để mở hoặc đóng; trình duyệt nhớ nhóm đang mở, nhóm của trang đang xem tự mở.
- Menu thu nhỏ hoặc màn hình hẹp: chỉ hiện menu cha, bấm thì danh sách con bung ra bên cạnh. Số thông báo hiện ở menu cha khi nhóm đang đóng.

**Mã hóa tham số trên địa chỉ trang**
- Hàm dùng chung maHoa, giaiMa và pageUrl, có ở KPIWeb/app/ma_hoa.php và KPIWeb/js/ma_hoa.js, cùng thuật toán ChaCha20-Poly1305. Mọi link trang có dạng ?d=...; link cũ ?page=... vẫn mở được và tự đổi sang dạng mới. Chuỗi bị sửa thì báo link không hợp lệ.
- Trang mới tạo link bằng pageUrl, không viết ?page=... trực tiếp. Tham số gọi API vẫn dùng query, không mã hóa.
- Khóa nằm ở KPIWeb/app/khoa_url.php, web tự tạo ở lần chạy đầu, không đưa lên Git. Đổi máy hoặc xóa file này thì link đã lưu hết dùng được. Có thể đặt khóa qua biến môi trường CHAMCONG_URL_KEY.
- Giới hạn: trình duyệt phải có khóa để tạo link, nên cách này chỉ che và chống sửa tay. Quyền xem dữ liệu vẫn do KPIApi kiểm tra.

**Nhập lịch cố định từ Excel**
- Trang Lịch làm việc, tab Cố định có nút File mẫu và Nhập Excel. File mẫu có sẵn nhân viên đang làm và lịch của đợt đang chọn.
- Chỉ cần đúng tên cột: Mã chấm công, Mã nhân viên hoặc Họ và tên, và các buổi như T2 sáng, CN chiều, T6 không mổ sáng. Thứ tự cột, dòng tiêu đề, cột thừa tùy ý; đọc được tên cột hai tầng, một cột cho cả ngày, cột giờ vào và giờ ra riêng.
- Có bước xem lại trước khi lưu. Ô để trống là không làm; cột và người không có trong file giữ nguyên. Dòng trống hết mọi buổi thì không tự đánh dấu lưu.
- Cần quyền schedules.edit. Code: DocLichCoDinh, NhapLichCoDinhService, NhapLichCoDinhController.
- Cả ba phần không đổi cấu trúc MySQL. Kiểm tra: 243 test đạt, gồm 5 test mới, thử trên trình duyệt ở máy tính và khổ điện thoại.

**Quy tắc ghi: thêm các ký hiệu buổi làm**
- Bảng có thêm bốn dòng đầu: Cả ngày, S (chỉ làm sáng), Chiều (chỉ làm chiều), Nghỉ. Đổi được chữ, tên, ghi chú và màu, được để không màu; không xóa được.
- Lịch tuần, hộp chọn ngày và chú thích lấy chữ từ bảng này. Lịch sử sửa đã lưu giữ nguyên chữ cũ.
- Ngày chỉ có lịch buổi sáng nay ghi S thay cho Sáng.
- Không đổi cấu trúc MySQL. Kiểm tra: 238 test đạt, thử trên trình duyệt.

**Lịch tuần: chọn đủ ký hiệu ngay trên ô ngày**
- Nhấn vào một ô nay chọn được cả P, KL, CD và loại nghỉ tự thêm trong Quy tắc ghi, cho cả ngày, buổi sáng hoặc buổi chiều; hai buổi có thể nghỉ hai loại khác nhau.
- Lưu là ghi nhận nghỉ luôn: web tạo đơn đã duyệt ở trang Đơn từ, ghi tên người xếp. Đổi sang ký hiệu khác thì đơn đó chuyển thành đã hủy, không xóa.
- Người xếp phải có quyền duyệt đơn, tài khoản phải gắn với nhân viên, không tự xếp cho mình. Thiếu điều kiện thì hộp chọn ghi rõ lý do.
- T, TK và ra trực lấy từ Lịch trực, chỉ hiện trong hộp chọn. Đơn đang chờ duyệt, đơn nhiều ngày, nghỉ bù vẫn đổi ở trang Đơn từ.
- Tuần đã chốt hoặc đã bắt đầu vẫn phải ghi lý do; bảng Đã sửa ghi cả ký hiệu nghỉ.
- Không đổi cấu trúc MySQL. Code: NghiTrenLichService. Kiểm tra: 237 test đạt, gồm 3 test mới, thử trên trình duyệt ở máy tính và khổ điện thoại.

**Quy tắc ghi dùng chung cho lịch làm việc và chấm công**
- Nút Quy tắc ghi ở trang Lịch làm việc và Bảng công, mở cùng một bảng: P, KL, NL, CD, T, TK, RT. Đổi được ký hiệu, tên, ghi chú, màu; thêm được loại nghỉ mới và chọn loại đó khi làm đơn nghỉ.
- Nghỉ một buổi web tự ghi thêm /2. Lịch tuần, bảng công, trang Thông báo và Excel dùng cùng ký hiệu; Excel có thêm sheet "Quy tắc ghi". LỄ nay ghi là NL.
- TK: loại trực mới "Trực khoa" trong Lịch trực, 17:00–07:00, 14 giờ, nghỉ chiều hôm sau. Tháng không xếp trực khoa thì web không nhắc thiếu.
- RT: ngày ra trực làm cả buổi chiều, tính đủ giờ. NL không cộng giờ vì mức chuẩn đã trừ ngày lễ.
- Đổi hưởng lương phải chọn ngày áp dụng; tháng đã chốt giữ nguyên. Loại nghỉ đã có đơn thì không bỏ được.
- Quyền mới "timesheets.marks" để sửa, mặc định chỉ quản trị; người khác chỉ xem.
- Không đổi cấu trúc MySQL, cài đặt nằm ở bảng settings, dòng mark_rules. Quay lại mặc định: xóa dòng này, chỉ khi chưa thêm loại nghỉ mới. Sao lưu trước khi đổi: chamcong_2027-01-02_154222.sql.gz.
- Kiểm tra: 234 test đạt, gồm 7 test mới; bảng công tháng 12/2026 và 01/2027 giống hệt trước khi đổi; thử trên trình duyệt ở máy tính và khổ điện thoại.

**Sửa giao diện trang Lịch làm việc**
- Tab Thực tế: bảng dài không còn đè lên phân trang và chữ bên dưới; ngày ở đầu cột thẳng hàng với ô; thanh công cụ nằm một hàng trên màn hình rộng.
- Tab Cố định: bỏ thanh cuộn lồng nhau trên màn hình rộng, ô chọn đợt lịch nằm liền trên bảng. Màn hình hẹp thì cột tên đứng yên khi kéo ngang.

**Gộp hai hồ sơ của cùng một nhân viên**
- Chuyển mã chấm công 231 và 15 buổi lịch cố định sang hồ sơ có chức danh, khoa và tài khoản, rồi xóa hồ sơ trùng. Còn 70 nhân viên.
- Bảng công tháng 12/2026 của người này giống hệt trước khi gộp. Khôi phục: bản sao lưu `chamcong_2027-01-02_133514.sql.gz`.

**Lịch thực tế: đổi theo ca trực sau khi chốt tuần**
- Lỗi cũ: tuần đã chốt mà đổi ca trực thì ngày hôm sau không đổi theo, người bớt ca mất công buổi chiều, người thêm ca bị tính vắng. Nay web tự đổi: người bớt ca về Cả ngày, người thêm ca thành S, và ghi vào bảng Đã sửa sau khi khóa tuần.
- Áp dụng cho thêm, xóa ca, tạo lịch tháng và nạp từ file. Ngày đã sửa tay hoặc thuộc tháng đã chốt thì giữ nguyên, web báo tên để xem lại.
- Người có quyền sửa lịch trực đổi ca là lịch tuần đổi theo, không cần quyền Sửa tuần đã chốt.
- Ngày chỉ có một buổi, nghỉ bù lễ nay hiện LỄ/2 thay vì LỄ.
- Không đổi cấu trúc dữ liệu. Code: `DoiTheoCaTrucService`.

**Trang Thông báo: công của tôi**

- Thẻ "Của tôi" có thêm thông tin chấm công của người đang đăng nhập, xem được từng tháng. Không ai xem được của người khác ở đây.
- Ô Hôm nay: lịch làm, ca trực, các lượt đã chấm và giờ lấy dữ liệu từ máy gần nhất.
- Các ô số liệu: giờ công so với mức chuẩn, lần trễ, sớm bị tính lỗi, buổi thiếu lượt hoặc vắng, ca trực; làm thêm và nghỉ chỉ hiện khi có.
- Lịch tháng nằm trên bảng trễ, sớm, tô màu từng ngày, gồm cả lịch sắp tới. Bấm vào ngày để xem giờ vào, ra, các lượt chấm; có nút Phản hồi và Gửi đơn khi cần.
- Số liệu lấy từ cách tính của Bảng công tháng; tháng đã chốt thì đọc bản đã lưu. Không đổi MySQL. Đường dẫn mới: `/timesheets/mine`.
- Kiểm tra: 222 test đạt, gồm 1 test mới, thử trên trình duyệt ở máy tính và khổ điện thoại.

**Thông báo và phản hồi đi trễ, về sớm**

- Trang mới "Thông báo" dưới Trễ, sớm, có số trên menu: lần bị tính lỗi chưa xem, kết quả xử lý mới và phản hồi chờ mình xử lý.
- Nhân viên thấy các lần bị tính lỗi từ 01/01/2027, bấm Phản hồi và ghi lý do; chưa ai xử lý thì sửa hoặc rút được. Không giới hạn số ngày, đến khi chốt tháng.
- Trưởng khoa phòng, nhân sự, quản trị xử lý, một người là đủ: Không ghi nhận hoặc Vẫn ghi nhận, đều phải ghi lý do. Ở trang Trễ, sớm không ghi nhận được ngay, không cần chờ phản hồi. Hủy kết quả thì tính lại như cũ.
- Không ghi nhận: không tính lỗi, không trừ điểm; giờ chấm, số phút và tên mức giữ nguyên. Lần về sớm không ghi nhận cũng không trừ vào làm thêm.
- Trưởng khoa phòng chọn ở trang Khoa phòng, mỗi khoa một người. Người này xem được bảng công và xử lý người trong khoa mình. Không ai xử lý cho mình; tài khoản chưa gắn nhân viên thì không xử lý được.
- Quyền mới "Xử lý phản hồi, không ghi nhận trễ sớm", nhân sự và quản trị có sẵn.
- Khi kiểm tra trước lúc chốt tháng, web nhắc số phản hồi chưa xử lý nhưng không chặn chốt.
- MySQL: thêm bảng `fault_feedbacks` và cột `departments.head_id`. Quay lại: `php artisan migrate:rollback --step=1`, sẽ mất phản hồi và trưởng khoa đã chọn.
- Ngày bắt đầu thông báo là `notice_from` trong `config/cham_cong.php`.
- Kiểm tra: 221 test đạt, gồm 5 test mới, thử đủ luồng trên trình duyệt với dữ liệu giả.

**Quy tắc về sớm**

- Trang Đi trễ, về sớm có hai nút: Quy tắc trễ và Quy tắc sớm. Mỗi loại cài riêng tên mức, từ phút, đến phút, màu, cách tính điểm và ngày áp dụng.
- Chưa cài thì giữ như cũ: Về sớm nhẹ 4–5 phút, Về sớm nặng từ 6 phút.
- Giữ cách tính công tháng: lần về sớm bị bỏ qua, không tính điểm hoặc tính như lỗi nhẹ được trừ vào làm thêm trước, đã trừ thì không tính lỗi. Mức tính như lỗi nặng không được trừ.
- Bảng công hiện tên mức về sớm đã cài. Dùng chung quyền, nay tên là "Sửa các mức đi trễ, về sớm".
- Lưu trong bảng `settings`, tên `early_rules`; không đổi cấu trúc MySQL. Muốn về mức ban đầu: `DELETE FROM settings WHERE name = "early_rules";`.
- Kiểm tra: 216 test đạt, gồm 1 test mới, thử trên trình duyệt không lỗi.

**Cài các mức đi trễ: từ phút, đến phút, tên, màu**

- Nút Quy tắc ở trang Đi trễ, về sớm: tối đa 10 mức, mỗi mức có tên, từ phút, đến phút, màu nhãn và cách tính điểm trừ: như lỗi nhẹ, như lỗi nặng hoặc không tính.
- Chọn màu: bấm một trong 8 ô màu có sẵn, hoặc bấm ô dài bên cạnh để chọn màu bất kỳ. Cột Xem trước đổi ngay; màu tự chọn thì chữ tự lấy đen hoặc trắng cho dễ đọc. Trước đó màu nằm trong danh sách chữ, khó nhận ra.
- Các mức nối liền nhau: ô Từ phút của mức sau tự lấy theo mức trước, mức cuối tính trở lên. Trễ ít hơn mức đầu thì bỏ qua.
- Chưa cài thì giữ như cũ: Trễ nhẹ 4–5 phút, Trễ nặng từ 6 phút. Ngày trước ngày áp dụng vẫn theo mức cũ, lần lưu sau cùng được ưu tiên, không chọn được ngày thuộc tháng đã chốt.
- Trang Đi trễ, về sớm hiện nhãn màu, đếm và lọc theo từng mức. Bảng công hiện tên mức; số lỗi nhẹ, lỗi nặng, điểm trừ gợi ý và file Excel tính theo cột Tính điểm trừ. Về sớm và bảng điểm trừ không đổi.
- Chữ "trên 5 phút" ở các trang và cột Excel đổi thành "nặng".
- Quyền mới "Sửa các mức đi trễ", chỉ quản trị có sẵn. Mỗi lần đổi đều lưu ai đổi, lúc nào.
- Lưu trong bảng `settings`, tên `late_rules`; không đổi cấu trúc MySQL. Muốn về mức ban đầu: `DELETE FROM settings WHERE name = "late_rules";`.
- Kiểm tra: 215 test đạt, gồm 3 test mới, thử trên trình duyệt không lỗi. Khi chưa cài, số lần trễ, sớm tháng 12/2026 giữ nguyên 306.

**Trang Đi trễ, về sớm**

- Mục "Trễ, sớm" dưới Bảng công. Chọn nhanh Hôm qua, Hôm nay, Tuần này, Tháng này, Tháng trước hoặc tự chọn tối đa 31 ngày.
- Theo người: số lần, số phút trễ và sớm, số lần trên 5 phút, nhiều nhất lên đầu. Từng lần: giờ lịch, giờ chấm, số phút, mức; có liên kết sang lượt chấm để chấm bù hoặc chỉnh giờ.
- Mặc định chỉ đếm lần bị tính lỗi. Lọc được lần bỏ qua, được miễn, chưa kết luận. Không gồm ca trực.
- Chỉ thêm giao diện, dùng lại API bảng công nên quyền xem giống Bảng công. Sửa hai file chung: `index.php` và `bieu_tuong.php`. Không đổi MySQL.
- Kiểm tra: cách đếm khớp bảng công tháng 12/2026, 306 lần, không ai lệch. 212 test đạt, thử trên trình duyệt không lỗi.
- Cột Chức danh đang trống vì nhân viên chưa được gán chức danh trong danh mục.

**Dữ liệu chấm: nút Chấm bù, Chỉnh giờ và Tải dữ liệu**

Đã làm:

- Chấm bù: thêm một lượt cho người chấm thiếu. Chỉnh giờ: đổi giờ một lượt trong cùng ngày. Cả hai bắt buộc có lý do và có hiệu lực ngay, không qua duyệt. Đơn Bổ sung giờ của nhân viên vẫn duyệt như cũ.
- Lượt máy ghi trong `punches` không bị sửa. Phần chấm bù nằm ở bảng mới `punch_corrections`: giờ gốc, giờ mới, lý do, ai làm, ai hủy và lúc nào.
- Hủy thì trở về giờ gốc, dòng cũ vẫn còn. Ô Hiện có thêm hai lựa chọn: Chấm bù, chỉnh giờ và Chấm bù đã hủy.
- Bảng công tính theo giờ mới, ghi "Bổ sung" hoặc "Chỉnh giờ: giờ cũ → giờ mới". File CSV thêm 5 cột: Chấm bù, Giờ máy ghi, Lý do, Người chấm bù, Người hủy.
- Tải dữ liệu: tải từ mọi máy đang bật, báo số lượt mới. Một máy lỗi thì máy khác vẫn tải.
- Chỉ ghi lượt chưa có, áp dụng cho cả lịch tự tải 15 phút và nạp từ file. Vẫn phải đọc hết lượt trên máy rồi lọc, vì cách đọc "chỉ lượt mới" có thể đánh dấu lượt đã đọc và làm phần mềm khác bị sót.

Web không cho:

- Thiếu lý do, giờ chưa tới, trùng phút với lượt đã có hoặc đơn bổ sung giờ, tháng đã chốt.
- Tự chấm bù, chỉnh giờ hoặc hủy chấm bù của chính mình, kể cả quản trị.
- Người chưa có mã, chưa vào làm hoặc đã nghỉ vào ngày đó. Lượt có mã chưa ghép thì phải ghép trước.
- Xóa nhân viên đã có chấm bù.

Quyền: thêm "Chấm bù, chỉnh giờ" và "Tải dữ liệu từ máy" trong nhóm Dữ liệu chấm. Quản trị và Nhân sự có sẵn; tài khoản đã tick quyền riêng thì phải tick thêm. File `thao_tac` ghi mỗi lần chấm bù, chỉnh giờ, hủy kèm mã số và giờ cũ, giờ mới.

Kiểm tra:

- 212 test đạt, gồm 7 test mới. Thử đủ các nút trên trình duyệt với dữ liệu giả.
- Trên MySQL: thử chấm bù rồi hoàn lại, không để lại dòng nào; 25 đường dẫn API chạy được; xem 48.663 lượt của một năm mất khoảng 0,6 giây.
- Tải thật một lần từ máy chấm công: đọc 134.425 lượt trong 12 giây, không có lượt mới, không trùng.

MySQL: đã sao lưu `chamcong_2027-01-02_073212.sql.gz` rồi mới thêm bảng. Muốn bỏ thì trả code về bản trước rồi chạy `DROP TABLE punch_corrections; DELETE FROM migrations WHERE migration = "2027_01_11_000000_tao_bang_cham_bu";`. Làm vậy mất các lần chấm bù, lượt chấm gốc không ảnh hưởng.

Cần kiểm tra tay:

1. Trang Dữ liệu chấm, nhấn Ctrl+F5. Bấm Tải dữ liệu, xem câu báo số lượt mới.
2. Chấm bù cho một người chấm thiếu, xem dòng mới và bảng công ngày đó.
3. Chỉnh giờ một lượt, xem giờ máy ghi vẫn hiện, rồi bấm Hủy.
4. Chọn Chấm bù đã hủy, xem có tên người hủy.

**Đã push phần Lịch trực** (`3a50bc9`): nạp, xem, in, xuất lịch trực và nhóm trực điều dưỡng.

## 01/01/2027

**Lịch trực: người nghỉ việc không còn trong danh sách chọn**

- Nhóm trực: ẩn mọi người đã ghi ngày làm cuối cùng, API cũng chặn. Ai nghỉ khi đang ở trong nhóm thì hiện kèm chữ "nghỉ việc" để bỏ ra.
- Thêm người trực từng ngày và nạp từ file: chỉ hiện người có ngày làm cuối cùng sau đêm trực đó.

**Nhóm trực điều dưỡng: đúng chức danh, mỗi người một nhóm**

- Chỉ nhận người có chức danh điều dưỡng (mọi bậc) hoặc y sĩ. Người đã vào một nhóm thì không còn hiện ở nhóm khác.
- API cũng chặn và báo tên người sai. Bác sĩ, bảo vệ vẫn được ở nhiều nhóm vì trực theo thứ.

**Làm gọn trang Lịch trực**

- Mở trang là thấy Bảng tháng. Bấm vào một ngày để sửa ngày lễ, mổ, ghi chú và người trực trong một hộp thoại, có nút Hôm trước, Hôm sau.
- Có nút lùi, tới tháng; đổi tháng là tải luôn, bỏ nút Xem. Nhóm trực và Lịch mổ tách thành phần Thiết lập; nút Tạo lịch tháng đổi tên thành Chọn nhóm.
- Dòng nhắc số đêm chưa có người trực và số ngày chưa ghi mổ; ô còn trống tô đỏ nhạt.
- Từng ngày: mỗi loại trực một cột. Bảng số ca trực thêm cột Tổng.
- Sửa lỗi in dư một trang trắng.

**Lịch trực: nạp từ Excel hoặc ảnh, bảng tháng, in, xuất Excel**

- Nút Nạp lịch nhận file .xlsx hoặc ảnh PNG, JPG. Web đọc và dò tên, chỗ không chắc tô vàng để chọn lại, bấm Nạp mới lưu.
- Ảnh được đọc trên máy chủ bằng bộ đọc chữ có sẵn của Windows, không gửi ra ngoài, không cài thêm gói. Ảnh phải thẳng và rõ đường kẻ.
- Dò tên theo tên ngắn, chữ lót viết tắt hoặc họ tên; trùng tên thì ưu tiên người trong nhóm trực của loại đó.
- Mặc định giữ ô đã có người trực; muốn thay thì phải có quyền xóa lịch trực.
- Bảng tháng ngày nằm ngang như mẫu của bệnh viện, in A4 ngang một trang. File xuất ra nạp lại được. File mẫu có kèm trang tên nhân viên.
- Không đổi cấu trúc MySQL. Code ở `app/LichTruc`.

**Lịch mổ trong tuần, tự đánh dấu khi tạo lịch**

- Trang Lịch trực có nút Lịch mổ để chọn các thứ có mổ. Mặc định thứ Hai, Tư, Năm, Bảy.
- Tạo lịch tháng, bằng cách nào cũng vậy, thì các ngày này tự ghi Có mổ, ngày khác tự ghi Không mổ. Ngày đã chọn Có mổ hoặc Không mổ được giữ.
- Thứ Sáu không mổ chỉ tính trễ, sớm khi nhân viên có lịch thứ Sáu không mổ; chưa có thì bảng công nhắc.
- Lưu ở bảng `settings`, tên `surgery_weekdays`; không đổi cấu trúc MySQL.

**Tạo lịch trực tự động theo vòng của từng nhóm**

- Trang Lịch trực có nút Tạo tự động: xếp cả tháng cho mọi loại trực đã có nhóm, mỗi loại nối tiếp vòng của mình.
- Nhóm trực có cho cả 4 loại. Một người được ở nhiều nhóm. Đủ 7 nhóm thì nhóm 1 là thứ Hai, dùng cho bác sĩ và bảo vệ trực theo thứ.
- Tìm chỗ nối vòng bằng cách so cả chuỗi ngày đã trực, nên đổi ca vài đêm không làm lệch vòng.
- Ca đã có được giữ. Xếp lại từ đầu chỉ xóa ca từ hôm nay của những loại được xếp.
- Bảng `duty_group_members` thêm cột `role`; nhóm đã lưu chuyển thành nhóm điều dưỡng. Quay lại: `php artisan migrate:rollback --step=1`, nhóm của 3 loại kia sẽ mất.

**Nhóm trực điều dưỡng, tạo lịch nối tiếp tháng trước**
- Trang Lịch trực có nút Nhóm trực: lưu các nhóm điều dưỡng xoay vòng, mỗi người một nhóm. Tạo lịch tháng chỉ cần chọn nhóm trực ngày 1.
- Nút Nối tiếp tháng trước tạo cả tháng một lần: bác sĩ, bảo vệ theo thứ như tháng trước, điều dưỡng tiếp nhóm kế sau.
- Thêm bảng `duty_group_members`. Rollback: `php artisan migrate:rollback --step=1`, chỉ mất các nhóm đã lưu.

**Lịch tuần theo ký hiệu, chốt tuần, loại trực**
- Tab Thực tế đổi từ sửa giờ sang chọn ký hiệu như bảng lịch tuần đang dùng: Cả ngày, S (chỉ làm sáng), Nghỉ, LỄ, LỄ/2. Giờ lấy từ lịch cố định. Ngày không có lịch cố định thì nhập giờ riêng.
- Ca trực lấy từ trang Lịch trực, hôm ra trực tự điền S. Nghỉ phép, nghỉ dài ngày lấy từ đơn.
- Chốt tuần thì bảng công mới tính theo lịch tuần, và lưu kèm lịch cố định lúc chốt. Chưa chốt thì tạm tính theo lịch cố định. Từ tuần 04/01/2027, còn tuần chưa chốt thì chưa chốt được tháng (`weekly_from` trong `config/cham_cong.php`).
- Tuần đã chốt hoặc đã bắt đầu: sửa phải có quyền `schedules.override` và ghi lý do, lưu ở `actual_schedule_changes`. Mặc định chỉ quản trị có quyền này.
- Quy tắc đổi: nghỉ bù sau ca trực không còn được cộng giờ, kể cả nghỉ bằng đơn. LỄ chỉ bù trong tháng của ngày lễ, mỗi ngày lễ hai buổi.
- Lịch trực có bốn loại: BS lãnh đạo (trực từ xa, chỉ đếm số ca), BS chuyên môn, điều dưỡng, bảo vệ. Có bảng số ca trong tháng. Nút Tạo lịch tháng xếp cả tháng: bác sĩ và bảo vệ theo thứ, điều dưỡng theo vòng; mẫu điền sẵn từ bốn tuần trước nên tháng sau nối tiếp được. Mặc định chỉ điền chỗ trống; xếp lại từ đầu thì chỉ xóa ca từ hôm nay trở đi và cần quyền xóa lịch trực.
- Migration `2027_01_08_000000` tạo lại `actual_schedules`, thêm `actual_weeks`, `actual_schedule_changes`, cột `duties.role`. Rollback: `php artisan migrate:rollback --step=1`, chỉ chạy được khi `actual_schedules` còn trống.

**Lịch thực tế và lịch cố định**
- Trang Lịch làm việc có hai tab. Cố định là lịch tuần theo đợt như trước. Thực tế lấy từ lịch cố định, bấm vào ngày để sửa giờ hoặc cho nghỉ buổi, có nút trả về lịch cố định.
- Bảng công và đơn từ nay tính theo lịch thực tế. Ngày đã sửa giữ nguyên khi đổi lịch cố định; tháng đã chốt thì không sửa được.
- Không xóa được buổi đã có đơn nghỉ, để người đó không mất giờ công của buổi nghỉ.
- Thêm bảng `actual_schedules`. Rollback: `php artisan migrate:rollback --step=1`, mất các ngày đã sửa.
- Đã nạp lịch cố định từ bảng Giờ QĐ áp dụng từ 16/11/2026: 63 người, 767 buổi, tổng giờ tuần khớp file. 16 người trong file không thấy tên trên web nên chưa nạp.
- Lịch giấy tờ làm sau: nhập riêng để in, không dùng tính công, bản in ghi rõ là lịch dự kiến.

**Sắp lại giao diện tab Tạo mã**
- Chia hai phần Chưa có mã và Trên máy; mở Trên máy thì tự đọc máy. Xem lại đủ danh sách trong hộp thoại rồi mới gửi, kết quả hiện ngay ở đó.
- Mã chưa biết của ai có nút Ghép, mở thẳng mã đó ở tab Ghép mã. Chỉ đổi giao diện.

**Tạo mã chấm công mới và gửi lên máy**
- Trang Nhân viên có tab Tạo mã: chọn người chưa có mã, web gửi mã và tên (chữ hoa không dấu) lên máy FP_CLOCK. Máy nhận rồi web mới gắn mã cho nhân viên. Vân tay phải lấy tại máy.
- Mã đề xuất là số lớn nhất đang có cộng một, không dùng lại số trống. Mã từ 9000 trở lên dành để thử. Mã đã có trên máy, trên web hoặc từng có lượt chấm thì không gửi.
- Xem được danh sách mã đọc trực tiếp từ máy: dùng được, chờ lấy vân tay, chưa biết của ai, không có trên máy.
- Lần đầu web ghi lên máy thật: mã thử 9999, tên THU WEB. Máy nhận, 59 người cũ giữ nguyên. Ghi bằng hàm `SetUserName`; mã chỉ vào danh sách của máy sau khi có vân tay. Chưa thử lấy vân tay cho 9999.
- Quyền mới Tạo mã trên máy chấm công, mặc định chỉ quản trị có. ZKTeco chưa hỗ trợ. Không đổi MySQL. Thêm `TaoMaTest`.

**Sửa giao diện form nhân viên**
- Khoa phòng tên dài làm ô chọn rộng hơn cột, đè lên ô Chức danh. Ô chọn trong form dạng lưới giờ luôn vừa cột; form Kết nối API cũng dùng chung quy tắc này.
- Liên kết có icon (Quay lại, Thêm mới, Sửa trong danh sách nhân viên) giờ có khung như nút.

**Nhân viên còn làm hay nghỉ việc, nghỉ thì khóa tài khoản**
- Dùng cột `employees.left_on` (ngày làm cuối cùng) có sẵn, không đổi MySQL. Hết ngày đó thì tài khoản tự khóa, phiên đang mở cũng bị thoát. Chọn lại Còn làm thì tự mở, trừ khi quản trị đã khóa riêng.
- Không tự chuyển mình thành nghỉ việc được; chỉ quản trị đổi được trạng thái của người có tài khoản quản trị. Tài khoản của người đã nghỉ thì không cấp mật khẩu được.
- Người chấm ABC đã nghỉ thì đơn chờ cấp 1 chuyển cho Nhân sự duyệt.
- Trang Nhân viên: hiện email, tìm theo email, lọc Còn làm, Nghỉ việc, Chưa có email. Chưa có chức năng gửi email.
- Mỗi lần đổi trạng thái được ghi vào nhật ký thao tác. Thêm `NghiViecTest`.

**Sắp lại giao diện trang Tài khoản**

- Danh sách: thêm ô tìm, lọc vai trò, lọc trạng thái. Form thêm, sửa mở ngay trên bảng, không còn nằm cuối trang.
- Chỉnh quyền mở trong hộp thoại riêng, bằng nút Quyền cạnh Sửa và Cấp mật khẩu. Form thêm, sửa không còn bảng quyền: thêm mới hoặc đổi vai trò thì quyền theo mẫu của vai trò, còn lại giữ như cũ.
- Nút Quyền bấm được ở mọi tài khoản, trừ tài khoản quản trị (luôn đủ quyền, không có nút). Tài khoản còn dùng mật khẩu chung: lưu quyền thì cấp luôn mật khẩu tạm riêng, vì nhiều người biết mật khẩu chung.
- Chờ duyệt: thêm ô tìm, lọc khoa phòng, tick cả trang. Người bị lọc ra thì tự bỏ chọn. Mật khẩu chung đã đặt thì ẩn form, bấm Đổi mới hiện.
- Chỉ đổi giao diện, không đổi API và MySQL.

**Nút Xem mật khẩu**
- Mọi ô mật khẩu có nút Xem / Ẩn để xem mật khẩu đang gõ; bấm gửi form thì tự ẩn lại. Mật khẩu đã lưu vẫn không xem lại được.

**Đề xuất tài khoản cho nhân viên, quản trị duyệt mới tạo**
- Nhân viên đang làm mà chưa có tài khoản thì hiện ở trang Tài khoản, phần Chờ duyệt, kèm tên đăng nhập đề xuất. Thêm nhân viên (từng người, API, file, Ghép mã) chỉ đề xuất, không tự tạo. Quản trị chọn rồi bấm Duyệt.
- Tên đăng nhập: họ và tên đệm viết tắt rồi đến tên, ví dụ `nvan`; trùng thì `nvan2`. Vai trò Nhân viên.
- Dùng mật khẩu chung do quản trị đặt, chỉ lưu bản băm. Phải đổi ở lần đăng nhập đầu, không đặt lại mật khẩu chung được. Quá 7 ngày chưa đăng nhập thì hết hạn, quản trị bấm Cấp mật khẩu. Chưa đặt mật khẩu chung thì chưa duyệt được.
- Đổi mật khẩu chung thì tài khoản chưa đăng nhập lần đầu chuyển sang mật khẩu mới, hạn tính lại.
- Tài khoản còn dùng mật khẩu chung thì không thêm quyền được. Xóa nhân viên thì xóa luôn tài khoản chưa dùng; tài khoản đã dùng vẫn chặn xóa.
- CSDL: bảng `settings`, cột `users.password_expires_at`. Quay lại: `php artisan migrate:rollback --step=1`. Sao lưu trước khi chạy: `chamcong_2027-01-01_180109.sql.gz`.

**Tick quyền trên từng tài khoản**
- Trang Tài khoản có bảng tick 33 quyền theo 10 phần. Vai trò là mẫu để tick sẵn; quản trị luôn đủ quyền. Tài khoản và Kết nối API chỉ quản trị dùng, không cho tick vì ai sửa được tài khoản thì tự cấp được mọi quyền.
- Tick quyền khác thì tự có quyền Xem; bỏ Xem thì bỏ cả dòng. Ai cũng xem được bảng công và gửi đơn của mình mà không cần tick.
- CSDL: thêm cột `users.permissions` (trống là theo vai trò). Quay lại: `php artisan migrate:rollback --step=1`, mất các quyền đã tick riêng. Sao lưu trước khi chạy: `chamcong_2027-01-01_173713.sql.gz`.
- API: mỗi đường dẫn cần đúng một quyền, khai ở `DanhMucQuyen` và `routes/api.php`. Xem chi tiết một nhân viên cần quyền Thêm, sửa. Ở trang Ghép mã, thêm nhân viên mới và cập nhật thông tin cũng cần quyền đó.
- Đổi quyền có hiệu lực ngay và được ghi vào nhật ký thao tác: ai đổi, của ai, thêm bớt quyền nào.
- Chưa làm: giới hạn theo khoa phòng.

**Đổi tên Đơn vị thành Chức danh**
- Danh mục 21 nhóm trong bảng giờ làm việc nay gọi là Chức danh, địa chỉ trang `?page=chuc_danh`. Chỉ đổi tên hiển thị; bảng `work_groups`, đường dẫn `/units` và `DonViController` giữ nguyên.
- Ô Chức danh cũ ở trang sửa nhân viên (cột `job_title`, lấy từ file nhân sự) đổi thành Chức danh nghề nghiệp để khỏi trùng tên.
- Cột Nhóm trong file Excel bảng công đổi thành Chức danh.
- Rà lại phần khoa phòng: 41 khoa phòng, không trùng tên, đã ghép đủ với hệ thống kia, 70 nhân viên đều có khoa phòng.

**Nút có icon và chữ ngắn**
- Mọi nút chức năng có icon kèm chữ ngắn; rê chuột hiện câu đầy đủ. Tên đổi đáng chú ý: Nạp dữ liệu, Ghép mã, Tải về, File mẫu, Cấp mật khẩu (trước là Đặt lại mật khẩu), Bỏ qua (trước là Không chấm công), Hủy.
- Dùng lại: gắn `data-icon="ten"` vào nút, icon khai ở `KPIWeb/css/bieu_tuong_nut.css`.

**Phân trang**
- Mọi bảng danh sách hiện 20 dòng mỗi trang, chọn được 10 đến 500; trình duyệt nhớ lựa chọn và dùng chung cho mọi trang. Danh sách không quá 10 dòng thì ẩn thanh phân trang. Lịch trực tháng và lịch tuần của một người không chia trang.
- Ô đánh dấu đầu bảng chỉ chọn trang đang xem; dòng đã chọn ở trang khác được giữ.
- Dùng lại: `phan_trang()` ở `KPIWeb/app/phan_trang.php`, `cut()` ở `js/ham_chung.js`. `/punches` nhận `per_page`, tối đa 500.
- Sửa lỗi cũ: bảng cảnh báo lúc chốt tháng bị trống khi có hai người trùng tên và cùng cảnh báo.

**Nạp dữ liệu từ HIS và chỉnh giao diện Nhân viên, Khoa phòng**
- Đã nạp 41 khoa phòng và 70 nhân viên từ API. Sao lưu trước khi nạp: `chamcong_2027-01-01_170147.sql.gz`. Nhân viên mới chưa có mã chấm công, lịch làm việc, đơn vị.
- Danh sách tìm và lọc ngay khi gõ, không cần dấu. Nhân viên lọc được theo khoa phòng, có cột Lịch làm việc. Dòng bị lọc ra thì tự bỏ chọn.
- Trang Khoa phòng tách hai tab: Danh sách, Nạp từ API, file. Form nhân viên chia ba phần: cá nhân, công việc, chấm công.

**Thêm nhân viên và khoa phòng từ API**
- Nhân viên: sau khi tải hoặc nạp file, nút "Thêm mới tất cả" chọn mọi người không trùng tên ai trên web. Vẫn phải bấm Lưu mới ghi.
- Khoa phòng: chọn khoa phòng bên kia rồi thêm vào danh sách trên web, thêm xong ghép luôn. Trùng tên khoa phòng đang có thì bỏ qua để ghép.
- API khoa phòng của HIS có lúc trả danh sách nhân viên (70 dòng, 11 khoa phòng), sau đó trả đúng danh mục 41 khoa phòng. Web gộp các dòng trùng cả mã lẫn tên; trùng mã mà khác thông tin thì báo lỗi.
- Nạp khoa phòng trước, nhân viên sau, để nhân viên mới có khoa phòng. Không đổi cấu trúc CSDL.

**Menu Danh mục: Khoa phòng và Đơn vị**
- Hai trang mới thay trang "Khoa/phòng và nhóm". Đơn vị là nhóm trong bảng giờ làm việc (bảng `work_groups`). Nhân sự và quản trị thêm, sửa, xóa được; phần ghép với hệ thống khác nằm ở trang Khoa phòng.
- Không cho trùng tên. Khoa phòng hoặc đơn vị đang có nhân viên, khoa phòng đang ghép với hệ thống khác thì không xóa được.
- API: `/departments` mới; `/units` chỉ còn đơn vị. Không đổi cấu trúc CSDL.

**Thêm, sửa nhân viên**
- Trang Nhân viên có nút Thêm nhân viên và Sửa thông tin, cạnh nút Xóa. Thêm và sửa dùng chung một form.
- Trùng họ tên thì hỏi lại trước khi thêm. Trùng mã nhân viên hoặc mã chấm công của người khác thì không lưu. Mã chấm công chưa biết của ai thì gắn luôn cho người vừa thêm.

**Xóa một hoặc nhiều nhân viên**
- Trang Nhân viên có ô đánh dấu từng người, ô chọn tất cả và nút xóa. Nhân sự và quản trị dùng được.
- Lịch làm việc hằng tuần bị xóa cùng nhân viên, hộp xác nhận có nêu số người có lịch. Lượt chấm trên máy được giữ.
- Không xóa người có đơn từ, lịch trực, ngoại lệ, công đã chốt, tài khoản đăng nhập, hoặc đang chấm ABC cho người khác. Có một người như vậy thì không xóa ai và báo tên kèm lý do.
- Nhật ký thao tác ghi ai xóa và số id của người bị xóa. Không đổi cấu trúc CSDL.

**API nội bộ hay online**
- Mỗi API có loại địa chỉ. Online bắt buộc https; nội bộ dùng được http, có cảnh báo. Không tra được tên máy chủ thì thông báo chỉ cách sửa theo từng loại. Đã cân nhắc ô IP máy chủ, người dùng không cần nên bỏ.
- API trả mã 200 nhưng để token trống thì hiện lời báo của API. Đã lấy được token từ HIS thật; chưa tải danh mục thật.
- Thêm cột `network` vào `api_endpoints`; API đã khai thành nội bộ.
- Nội dung trang rộng kín màn hình.
- Menu hiện ngay khi chuyển trang: trình duyệt nhớ tên và quyền trong tab đang mở, xong vẫn hỏi lại máy chủ. Đăng xuất hoặc hết phiên thì xóa.
- Lùi lại: `php artisan migrate:rollback --step=1`, chỉ mất loại địa chỉ.

**Đặt lại mật khẩu quản trị, chỉ dùng một bản**
- Thêm `dat_lai_mat_khau.bat` cho quản trị quên mật khẩu. Lệnh `account:create-admin` dùng kiểu gõ ẩn, người dùng chạy mà chưa tạo được tài khoản.
- Dữ liệu trên MySQL hiện là demo nên chỉ chạy bản cổng 8080. Đã chép từ `demo.sqlite` sang: 2 máy, 2 API, 133.858 lượt chấm tải từ máy thật; bỏ 391 lượt giả.

**Danh sách API, xóa máy chấm công, menu thu nhỏ**
- Trang Kết nối API thành danh sách, mỗi API một dòng có tên, chia 2 loại: lấy token và lấy thông tin. Bảng `api_endpoints` thay `api_connections`; kết nối đã khai được tách thành các dòng tương ứng. Chỉ quản trị dùng trang này.
- Có nhiều API cùng dữ liệu thì chọn theo tên khi tải. Gửi token sang máy chủ khác nơi cấp thì phải nhập đúng mật khẩu của API lấy token.
- Xóa được máy chấm công. Máy đã có lượt chấm thì chỉ ẩn và ngừng tải, lượt chấm giữ nguyên; thêm lại đúng IP và cổng thì nối lại máy cũ.
- Menu có icon và nút thu nhỏ, mở rộng; khi thu nhỏ thì rê chuột hiện tên. Icon khai ở `KPIWeb/app/bieu_tuong.php`.
- Lùi lại: `php artisan migrate:rollback --step=1`. Máy đã ẩn sẽ hiện lại, đang tắt tự tải; API lấy token chưa có API nhân viên đi kèm thì mất.

**Khoa phòng và nhân viên lấy từ API**
- Trang Kết nối API có hai địa chỉ riêng: khoa phòng và nhân viên, dùng chung một lần đăng nhập. Thử kết nối thử cả hai.
- Trang Khoa/phòng có danh mục khoa phòng của hệ thống khác (bảng `external_departments`), nạp từ API hoặc từ file, rồi ghép với khoa/phòng trên web. Trùng tên thì gợi ý, người dùng xác nhận.
- Tải nhân viên từ API chuyển sang phần Nạp file nhân sự, cũng xem trước rồi mới lưu. Danh sách tài khoản ở Ánh xạ tài khoản chỉ còn nạp bằng file.
- Khoa đã ghép thì không báo khác chỉ vì viết tên khác; nhân viên thêm mới được điền khoa đã ghép; khoa của người đang có không đổi.
- File mẫu thật: đọc được 41 khoa phòng, gợi ý 4; 70 nhân viên đều có mã khoa nằm trong danh mục. Mới thử bằng API giả.
- Lùi lại: `php artisan migrate:rollback --step=1`, chỉ mất danh mục bên kia, các cặp khoa đã ghép và địa chỉ khoa phòng.

**Kết nối API**
- Thêm trang Kết nối API cho quản trị: địa chỉ, tài khoản, cách lấy token, địa chỉ danh sách, nút Thử kết nối. Bảng mới `api_connections`, chỉ một kết nối.
- Trang Nhân viên, phần Ánh xạ tài khoản có nút Tải từ API; cách ghép giống nạp từ file.
- Mật khẩu được mã hóa và không hiện lại; đổi máy chủ thì phải nhập lại; token không lưu. API chia trang thì báo lỗi, không lưu thiếu.
- Mới thử bằng API giả, chưa có địa chỉ API thật.
- Lùi lại: `php artisan migrate:rollback --step=1`, chỉ mất cấu hình kết nối.

**Gộp còn hai bảng: tài khoản và thông tin nhân viên**
- `users` là bảng tài khoản: đăng nhập, mã chấm công, tên trên máy, người tương ứng ở hệ thống khác. `employees` chỉ còn thông tin nhân viên, thêm mã nhân viên, giới tính, ngày sinh, điện thoại, email, chức danh. Bỏ `external_people`, `employee_links`.
- Nhân viên nào cũng có một dòng tài khoản giữ mã, nhưng chỉ đăng nhập được khi quản trị cấp tên và mật khẩu.
- Trang Nhân viên thêm Nạp file nhân sự: xem trước, trùng tên thì phải xác nhận, lần sau nhận theo mã nhân viên. Khoa/phòng giữ theo web. Không lưu CCCD, địa chỉ, ngân hàng, bảo hiểm, sức khỏe.
- Nạp tài khoản hệ thống khác: trùng mã nhân viên thì tự ghép, còn lại vẫn phải xác nhận. Mã trên máy cũng được gợi ý theo tên.
- Hai chỗ nạp file có nút Tải file mẫu (Excel, kèm trang hướng dẫn cách ghi).
- Thêm nút xóa nhân viên thêm nhầm, chỉ khi chưa có lịch, đơn hay tài khoản đăng nhập.
- So trước và sau trên bản sao MySQL có 134.249 lượt thật: danh sách, bảng công tháng 10, 11, 12 và dữ liệu chấm giống hệt.
- Lùi lại: chỉ bằng cách khôi phục bản sao lưu làm trước khi nâng cấp, cùng với code trước commit này.

**Quy tắc tính công vào dự án**
- Thêm `Quy_tac_tinh_cong.html` ở thư mục gốc, chép từ `Dữ liệu phân tích`, chỉ bỏ tên nhân viên. Từ nay sửa quy tắc ở bản này.
- Bản gốc còn tên 7 người ngoại lệ và 5 hộ lý làm chiều Chủ nhật; khai đủ trên web rồi mới xóa.

## 29/12/2026

**File chạy web**
- Thêm `chay_web.bat`: chờ MySQL, chạy API, web và tự tải máy chấm công, tự mở lại khi có phần bị tắt.
- Đã thử bằng cổng MySQL giả và bản sao dữ liệu demo, có tải máy thật. Chưa thử với MySQL thật.

## 28/12/2026

**Rà soát vận hành và bảo mật**

Đã sửa:
- Vượt được giới hạn đăng nhập sai: MySQL coi "admín" và "admin" là một nhưng bộ đếm coi là hai. Tên đăng nhập có ký tự lạ giờ bị từ chối ngay.
- Bản thật chạy `APP_ENV=local`, `APP_DEBUG=true`: lộ chi tiết lỗi và chọn được máy giả. Đổi thành `production`, `false`; nhật ký lỗi tách theo ngày.
- `league/commonmark` 2.11.4 và `nesbot/carbon` 3.16.1 có cảnh báo bảo mật. Nâng lên 2.12.0 và 3.17.0.
- Mọi tài khoản Windows đọc được `.env`, `storage` (có bản sao lưu) và `demo.sqlite`. Giới hạn lại; `dung_mysql.bat` tự làm việc này. Hoàn tác: `icacls <đường dẫn> /reset`.
- Trang web thiếu các header chặn mã lạ và chặn nhúng khung; API cho trình duyệt lưu lại dữ liệu. Đã thêm.
- Không có dấu vết ai sửa gì. Thêm `storage/logs/thao_tac-*.log`, không ghi nội dung gửi lên.

Còn lại, chưa sửa:
- Nhân sự nhập đơn hộ rồi tự duyệt được, nếu nhân viên đó không có người chấm ABC. Đã hỏi, quyết định giữ nguyên, không chặn.
- Chưa đặt lịch sao lưu; chưa thử khôi phục; bản sao cùng ổ với dự án.
- MySQL phải bật tay. Web và tự tải máy: đã có `chay_web.bat` (29/12).
- `Dữ liệu phân tích`, `Nguồn tài liệu` vẫn cho mọi tài khoản Windows đọc. Quyết định giữ nguyên, vì hai thư mục này sẽ bị xóa khi chốt dự án.

**Nạp file Excel và xóa người đã nạp**
- Phần Ánh xạ nhận thêm file `.xlsx`, đọc bằng `DocBangExcel`, không thêm package. File `.xls` đời cũ phải lưu lại dạng `.xlsx`.
- Xóa được người đã nạp mà chưa ghép; người đã ghép phải bỏ ghép trước.

**Đọc tên từ máy FP_CLOCK**
- Cầu nối đọc thêm tên nhân viên, chỉ đọc. Tên trên máy không dấu, chỉ điền khi trên web còn trống.
- `GetUserName` phải gọi qua `IDispatch.Invoke`, vì .NET truyền sai kiểu tham số tên.
- Tìm tên trong phần Ánh xạ không phân biệt dấu; ghép mã với người cùng tên thì lấy tên có dấu.

**Ánh xạ nhân viên với hệ thống khác, giai đoạn 1**
- Thêm bảng `external_people`, `employee_links`; phần Ánh xạ trong trang Nhân viên; nạp danh sách từ file JSON hoặc bảng.
- Nhân viên thêm từ hệ thống kia không có `hr_id`; chỗ nào cần danh sách nhân viên thì dùng `NhanVien::identified()`.
- API kia trả cả mật khẩu đã mã hóa: đã báo cần bỏ khỏi API, phần mềm không lưu.

**MySQL và sao lưu**
- Dựng MySQL bằng `dung_mysql.bat`; web đã chạy trên MySQL. Thêm `sao_luu_mysql.bat`.

## 26/12/2026

**Bước 6: chốt tháng và xuất Excel**
- Thêm bảng `month_closings`, `month_results`, cột `requests.ends_on`; kiểm tra, chốt, mở lại và xuất Excel nằm trong Bảng công theo tháng.
- Tháng đã chốt đọc bản đã lưu, không nhận đơn, ca trực, ngày lễ, ngày mổ. Đơn P, CD, KL gửi được nhiều ngày.
- Đối chiếu lại file tháng 10: vẫn khớp 345/345 lượt trễ, điểm trừ không lệch. Đã thử trên trình duyệt với dữ liệu giả.
- Lùi migration sẽ mất các bản đã chốt, phải sao lưu trước. Chưa chạy trên MySQL.

**Giao diện và máy chấm công thật**
- Làm lại giao diện: menu bên trái, bảng gọn hơn.
- Lần đầu đọc được máy thật, loại FP_CLOCK. Có lượt ghi từ năm 2005, chưa tìm hiểu.

**Bước 5: đăng ký và duyệt**
- Thêm bảng `requests`, `approvals`; trang Đơn từ với 6 loại đơn, duyệt hai cấp; bảng công chỉ tính đơn đã duyệt đủ cấp.
- Đối chiếu lại file tháng 10: vẫn khớp 345/345 lượt trễ và 55/55 người.
- Lỗi gặp khi thử trên trình duyệt: ô Nhân viên ẩn nhưng bắt buộc nhập làm nút Gửi đơn không chạy với nhân viên thường. Đã sửa.
- Chưa chạy trên MySQL.

**Bước 4: đăng nhập và phân quyền**
- Thêm cột đăng nhập, vai trò vào `users`; trang Đăng nhập, Tài khoản; lệnh `account:create-admin`; lọc bảng công theo người được xem.
- Test quét mọi đường dẫn API theo từng vai trò. Đã thử 4 loại người dùng trên trình duyệt với dữ liệu giả.
- Giữ `ChiMayChu` đến khi có HTTPS. Chưa chạy trên MySQL.
- Trang mở đầu đổi từ Dữ liệu sang Bảng công, vì nhân viên không xem được trang Dữ liệu.

**Bước 3: tính công tháng**
- Viết `TinhThang`, `TinhDiemTru`, `GhepLamThem`; trang Bảng công có thêm phần xem theo tháng và cách ra từng con số.
- Đối chiếu file tháng 10: điểm trừ khớp 55/55 người (10 người bị trừ), lượt trễ vẫn khớp 345/345.
- Chưa chạy trên MySQL.

**Bước 2: tính công từng ngày**
- Viết `app/TinhCong/`, 3 bảng `calendar_days`, `duties`, `exemptions`, và 3 trang: bảng công, lịch trực, ngoại lệ.
- Đối chiếu file tháng 10: khớp 345/345 lượt trễ (239 lượt 1–5 phút, 106 lượt trên 5 phút).
- `KTRA 1` có 3 người dùng giờ quy định gõ tay khác sheet `GIỜ QĐ`; tính theo `GIỜ QĐ` thì có 29 ô khác.
- Thư mục dự án chuyển lên `G:\KPI`: nối lại Git, chặn hai thư mục tài liệu khỏi Git, sửa đường dẫn của `hr:import`.
- Chưa chạy trên MySQL.

**Đổi tên file**
- Đổi tên file code tự viết (và class cùng tên) sang tiếng Việt không dấu: PHP dùng `NhanVien`, trang web dùng `nhan_vien`. Tên bảng, cột, đường dẫn API, lệnh artisan và file chuẩn của Laravel giữ nguyên.
- Tham số `?page=` trên web đổi theo tên trang mới.
- 22 test đạt, cầu nối build được, 7 trang mở được (chưa thử với dữ liệu vì MySQL đang tắt).

## 25/12/2026

### Đã làm

**Tìm hiểu và phân tích**
- Xem phần mềm MitaPro đang dùng, đọc tài liệu PDF và Excel mẫu đi kèm.
- Đọc file kiểm tra giờ vào tháng 10 và bảng chấm công thực tế tháng 11/2026.
- Kết quả lưu ở `E:\KPI\Dữ liệu phân tích` và `E:\KPI\Nguồn tài liệu\MitaPro`, không nằm trong Git.

**Chốt quy tắc**
- Chốt Q1–Q21 và K1–K8, ghi ở `E:\KPI\Dữ liệu phân tích\Quy_tac_tinh_cong.html`.
- Lập kế hoạch viết code trong `KE_HOACH.md`; K1–K8 đã ghi vào đó (`446413e`).

**Viết phần mềm**
- Web tải lượt chấm từ máy về MySQL, nhập file `attlog.dat`, xem và xuất CSV. Ban đầu viết bằng .NET, sau chuyển sang Laravel (`d82d0f6`, `d3514a9`).
- Bước 1 của kế hoạch: lệnh `hr:import`, màn hình nhân viên, lịch làm việc, số lượt chấm (`bc19ef4`).
- Tách thành phần API và phần Web theo cấu trúc Leopard (`3aadf55`).
- Xóa bản .NET cũ (`a6fa810`). Lấy lại bằng `git checkout 3aadf55 -- src`.
- Đổi tên thư mục thành `KPIApi`, `KPIWeb`, `KPIDeviceBridge`; các trang nằm trong `v2lp-kpi-ntb` (`585e3ff`, `7858574`).

### Lỗi đã gặp và sửa
- Ngày bị lùi một ngày khi chuyển sang API (16/11 hiện thành 15/11), do đổi sang giờ UTC. Đã sửa và có test.

### Kết quả kiểm tra
- 22 test tự động đạt.
- Nhập thử dữ liệu thật vào database tạm: 84 nhân viên, 944 buổi của 78 người, tổng giờ tuần khớp file gốc, 53 người có mã chấm công. Database tạm đã xóa.
- 7 trang web mở được với database tạm.

### Chưa làm, chưa kiểm tra
- Chưa nhập dữ liệu vào MySQL chính.
- Chưa thử với máy chấm công thật, chưa thử trên MySQL 8 (mới thử MariaDB 10.11).
- Chưa tính công (bước 2 trở đi). Chưa có đăng nhập, nên API chỉ nhận yêu cầu từ chính máy chủ.

### Đang chờ
- Mã chấm công của 30 người và xác nhận mã 180.
- Đối chiếu vài người để chắc mã trên MitaPro đúng là mã trên máy.
- IP, cổng, loại máy chấm công.
- Lịch thứ Sáu không mổ của từng người, danh sách ngày lễ, ngày mổ và lịch trực.
- Xem lại 4 chỗ tự hiểu ở mục 8 của file quy tắc.
- Sửa phiếu ABC cho khớp quy tắc; báo cho nhân viên về cách chấm mới.

### Việc tiếp theo
- Nhập dữ liệu vào MySQL chính, rồi làm bước 2: tính từng ngày và đối chiếu với file tháng 10.
