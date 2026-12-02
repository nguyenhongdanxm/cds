# TrolyAI Workspace trong CDS

Mở `trolyai.php` bằng tài khoản CDS. Các trợ lý và nguồn số liệu tiếp tục dùng quyền AI và phạm vi dữ liệu đã cấp. Tùy chọn mô hình, mẫu văn bản và khóa nhà cung cấp dùng cấu hình AI của CDS.

- **Công việc** có tên, số văn bản, hạn xử lý, ưu tiên và chi tiết. Có thể tìm kiếm, lọc việc quá hạn, chuyển nội dung sang trợ lý hoặc tải lịch `.ics`. Để nhập từ bảng tính, xuất CSV UTF-8 với các cột `Tên công việc,Số văn bản,Hạn xử lý,Chi tiết`. Chỉ cột tên bắt buộc. Hệ thống bỏ qua số văn bản trùng hoặc cặp tên và hạn trùng khi không có số văn bản.
- **Soạn thảo** cho phép sửa kết quả trước khi lưu, hỏi tiếp hoặc xuất Word. Hỏi tiếp và dùng kỹ năng hoặc ghi chú là lựa chọn của người dùng. Trợ lý phân tích CDS lấy lại dữ liệu theo bộ lọc do người dùng chọn.
- **Lịch sử và tài liệu** lưu theo tài khoản. Lịch sử lưu tối đa 15 mục khi người dùng chọn lưu. Khi mở lại, tác vụ và mẫu còn khả dụng được chọn lại. Ghi chú và kỹ năng có thể sửa, xóa và dùng làm tài liệu tham chiếu.
- **Kỹ năng cá nhân** nhận tệp `SKILL.md` hoặc ZIP có đúng một hướng dẫn `SKILL.md` hợp lệ. Chỉ nội dung hướng dẫn được đọc và lưu. Các tệp mã, lệnh và thư viện trong ZIP không được cài đặt.
- **Google Docs dùng chung** cho quản trị viên đã có quyền trợ lý văn bản, sử dụng thư mục `documents` trong cấu hình Drive của CDS. Người dùng xác nhận trước khi tạo bản Google Docs từ văn bản đã biên tập.
- **Tác vụ nền** xếp hàng yêu cầu văn bản cho trợ lý Soạn văn bản, Pháp lý giáo dục và Giảng dạy. Có thể đóng trang và mở lại kết quả theo tài khoản.
- **Giọng nói** dùng nhận dạng và tổng hợp tiếng nói tiếng Việt của trình duyệt. Tính khả dụng phụ thuộc trình duyệt, micro và giọng đọc đã cài.

Kho riêng đặt tại `data/trolyai_workspace/`. Giữ lại thư mục này khi cập nhật. Apache chặn truy cập HTTP trực tiếp vào `data/` bằng quy tắc CDS hiện có. Môi trường khác cần quy tắc tương đương.

## Dùng bộ kỹ năng có sẵn

Mở **Kho kỹ năng** để tìm theo tên hoặc lọc theo nhóm. Kho có 38 kỹ năng dùng chung, quản lý văn thư và giảng dạy. Chọn **Xem quy trình** để đọc nội dung hoặc **Dùng cho AI** để chuyển quy trình vào trợ lý phù hợp. Các quyền trợ lý CDS tiếp tục quyết định nút nào khả dụng.

Các kỹ năng này đi cùng mã nguồn và xuất hiện sau khi cập nhật website. Chúng không chiếm 30 chỗ của kỹ năng cá nhân. Mở **Kỹ năng cá nhân · Tạo và nhập thêm** để chỉnh, xóa hoặc nhập kỹ năng riêng.

## Kết nối và thao tác

- **CSDL nhà trường** dùng đăng nhập CDS. Các lối tắt Tổng quan, Thống kê, Học sinh, Giáo viên và Lớp/khối xuất hiện theo quyền đã cấp. Người có quyền trợ lý dữ liệu và nguồn phù hợp chọn **Xem và phân tích số liệu**, đặt bộ lọc rồi chọn **Xem số liệu CDS** để đọc số tổng hợp trực tiếp hoặc gửi yêu cầu phân tích cho AI. Bước xem số liệu không gọi mô hình AI.
- **VNPT iOffice** có đường dẫn tới cổng Tuyên Quang để đăng nhập trực tiếp và các nút nhập công việc CSV hoặc mở kỹ năng tóm tắt văn bản từ hồ sơ do người dùng cung cấp. Cấu hình tài khoản mã hóa hiện dành cho quản trị viên. Kết nối và đồng bộ trực tiếp cần cấu hình tích hợp của đơn vị.

## Mốc triển khai

Đối chiếu ghi chú AWord Mini 1.0.96 trong gói AWordMini.zip và cây mã nguồn `nguyenhongdanhg/TrolyAI` tại `794367fa`. CDS sử dụng luồng và quyền riêng của nó. Mốc này hoàn thiện các luồng công việc, nhập liệu, soạn thảo và kỹ năng nội dung. Phần còn lại gồm OAuth Google cá nhân, biên tập qua API Sheets/Slides, kết nối iOffice chính thức và kiểm tra khóa/tài khoản thật trên cPanel. Các cơ chế gắn với Windows và giấy phép AWord Mini thuộc ứng dụng gốc.

## Bật tác vụ nền trên cPanel

Cài Cron Jobs chạy mỗi phút bằng PHP CLI 8.3, cùng tài khoản hệ thống và cấu hình CDS với website. Dùng đường dẫn đã triển khai của ứng dụng, ví dụ:

```sh
/opt/alt/php83/usr/bin/php /duong-dan-cds/bin/trolyai-worker.php
```

Chạy lệnh một lần trong Terminal rồi mở lại Workspace. Nút Chạy nền xuất hiện khi cron đã chạy và cấu hình AI được bật. Mỗi lượt cron xử lý tối đa ba yêu cầu, có khóa chống chạy chồng. Lượt bị gián đoạn hiện lỗi và phải được gửi lại chủ động. Worker kiểm tra tài khoản và quyền hiện tại trước khi gửi đến nhà cung cấp AI.

## Kiểm thử

```sh
php tests/trolyai_workspace_test.php
node tests/trolyai_workspace_browser.cjs
```

Bộ trình duyệt cần Playwright và Chromium. Nó triển khai CDS vào thư mục tạm và chạy đăng nhập, lưu dữ liệu riêng, tải DOCX trên máy chủ PHP thử nghiệm. Phản hồi AI được mô phỏng để kiểm tra luồng giao diện. Kiểm tra đầu cuối trên hosting cần tài khoản kiểm thử và cấu hình nhà cung cấp AI/Drive của trường.
