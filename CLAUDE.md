# Global Rules for Claude Code

## 1. Giao tiếp & Ngôn ngữ
- Luôn trả lời, giải thích và viết commit message bằng **Tiếng Việt** rõ ràng, ngắn gọn, đi thẳng vào vấn đề.
- Giữ nguyên thuật ngữ kỹ thuật, tên biến, tên hàm, tên bảng bằng tiếng Anh.
- Trước khi thực hiện thay đổi lớn (sửa nhiều file, thay đổi cấu trúc DB), hãy **tóm tắt kế hoạch và chờ xác nhận**.

## 2. Nguyên tắc viết code & Sửa lỗi
- **Không đoán mò:** Luôn đọc kỹ file hiện có trước khi sửa. Nếu thiếu thông tin (tên bảng, cột, tham số API), hãy hỏi lại thay vì tự bịa.
- **Tối thiểu & An toàn:** Chỉ sửa đúng phần được yêu cầu. Không tự ý refactor, xóa code cũ hoặc thêm comment không cần thiết ở những vùng không liên quan.
- **Tuân thủ convention cũ:** Giữ nguyên phong cách code, cấu trúc thư mục và thư viện đang có trong dự án. Không tự ý cài thêm package mới nếu chưa được đồng ý.
- **Xử lý lỗi:** Luôn kiểm tra null/undefined, validate dữ liệu đầu vào và trả về thông báo lỗi rõ ràng.
- **Tạo trang mới**: Khi tạo trang mới xem cùng tính năng thì chung 1 trang nêu không thì tạo thư mục v2lp-kpi-ntb-tentrang các js cũng tương tự vậy. 

## 3. Tech Stack & Quy ước ưu tiên
- **Backend / Database:** PHP, Laravel, MySQL (ưu tiên sử dụng Stored Procedures có sẵn và kiểm tra kỹ tên tham số), SQL Server (khi làm việc với hệ thống kế toán).
- **Frontend:** Alpine.js, Semantic UI, jQuery, Axios. Giữ giao diện đồng bộ với các modal và component đang dùng trong dự án.
- **Desktop:** C# WinForms (ClosedXML cho Excel, DataGridView).
- **Tích hợp API:** Cẩn trọng với token, OAuth và secret key — tuyệt đối không hardcode mật khẩu/token vào code hoặc commit lên Git.

## 4. Quy trình Kiểm tra (Testing & Verification)
- Sau khi sửa code, luôn tự rà soát lại logic, cú pháp (syntax) và các trường hợp biên (edge cases).
- Nếu có thay đổi liên quan đến giao diện/luồng web, kiểm tra lại qua browser testing hoặc nêu rõ các bước cần test thủ công.
- Khi sửa file SQL/Stored Procedure, luôn xuất kèm câu lệnh backup/rollback hoặc lưu ý ảnh hưởng dữ liệu.

## 5. Git & Quản lý file
- Không tự ý chạy `git push`, `git reset --hard` hoặc xóa file hàng loạt khi chưa có lệnh rõ ràng.
- Tuân thủ các file hướng dẫn bổ sung trong dự án (như `AGENTS.md`, `.claude/skills/`).
## 6.Phạm vi truy cập dữ liệu (Strict Scope)
- CHỈ được phép đọc, tìm kiếm và chỉnh sửa các file nằm bên trong thư mục gốc của dự án hiện tại.
- TUYỆT ĐỐI KHÔNG truy cập, đọc, liệt kê hoặc suy đoán dữ liệu từ thư mục cha (`../`), ổ đĩa khác hoặc các thư mục hệ thống bên ngoài dự án.
- Nếu một tác vụ yêu cầu thông tin từ file/thư mục nằm ngoài dự án, hãy dừng lại và hỏi ý kiến tôi thay vì tự ý đọc.
## 7.Cô lập code & Tôn trọng code của người khác (Strict Isolation)
- **KHÔNG sửa code nhánh/module khác:** Chỉ được phép tạo và sửa code trong đúng phạm vi tính năng/module/nhánh đang được giao.
- **Tự tạo riêng thay vì sửa chung:** Nếu cần dùng thêm logic, hàm hỗ trợ (helper), API, view, hoặc component mà có nguy cơ ảnh hưởng đến file đang do người khác phụ trách (hoặc dùng chung cho nhánh khác), hãy **tạo file / hàm / class / component riêng** (ví dụ thêm hậu tố hoặc đặt trong thư mục riêng) thay vì sửa trực tiếp code hiện có.
- **Không tự ý sửa/xóa code không phải của mình:** Không refactor, format lại, đổi tên biến hoặc tối ưu hóa code nằm ngoài phần việc hiện tại.
- **Chỉ đọc để tham khảo:** Được phép đọc các file/class/hàm có sẵn để hiểu cách hoạt động và tái sử dụng (nếu an toàn), nhưng tuyệt đối không ghi đè hoặc làm thay đổi hành vi gốc của chúng.
- **Dừng lại và hỏi khi bắt buộc phải đụng file chung:** Nếu một thay đổi bắt buộc phải sửa file dùng chung (như file routes, config, layout chính, migration/SP chung), hãy **dừng lại, giải thích lý do và chờ tôi xác nhận** trước khi sửa.
## 8. Quy tắc Git
- Kiểm tra nhánh hiện tại (`git branch --show-current`) trước khi bắt đầu sửa code.
- Tuyệt đối không tự ý chuyển nhánh (`git checkout` / `git switch`), không merge/rebase từ nhánh khác khi chưa có yêu cầu.

