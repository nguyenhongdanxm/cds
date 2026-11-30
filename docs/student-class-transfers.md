# Chuyển lớp theo ngày hiệu lực

CSDL → Học sinh → Sửa học sinh: chọn lớp đến tại ô **Lớp**, nhập **Ngày hiệu lực đổi lớp**, lý do rồi Lưu. Quyền sửa học sinh và phạm vi cả lớp nguồn/lớp đến được kiểm tra tại máy chủ. Có CSRF và kiểm tra phiên bản lớp để yêu cầu mở lại nếu hồ sơ đã thay đổi.

Giữ nguyên ID học sinh, ngày nhập trường, trạng thái nội trú, ảnh và dữ liệu ăn/nghỉ theo ID. Lịch sử lưu trong `class_history` của hồ sơ (JSON và raw_json MySQL hiện có), không cần đổi schema. Các lần chuyển phải theo thứ tự ngày tăng dần; không nhận ngày giả, lớp ngừng hoạt động, trước ngày nhập hoặc sau ngày rời trường. Ngày chuyển bao gồm ngày đầu ở lớp mới. Lịch tương lai tự có hiệu lực theo giờ Việt Nam khi đọc hồ sơ, không cần cron.

Danh sách mặc định đọc lớp tại hôm nay; `csdl_students_all($date)` đọc lớp lịch sử. Báo ăn theo ngày, lưu báo nhiều ngày, nghỉ cả lớp, tổng hợp và Excel tháng dùng lớp tại ngày tương ứng. Trong tháng chuyển, học sinh có thể có tên ở hai trang lớp nhưng chỉ tích suất trong đúng khoảng ngày; tổng trường không đếm trùng. Phiếu đã có snapshot giữ nguyên bản lưu, khi tính hiệu lực sẽ đối chiếu lớp theo ngày. Trạng thái ăn/nghỉ không bị viết lại bởi chuyển lớp; cần có phiếu báo của lớp/bữa mới được tính suất.

Hồ sơ chưa có lịch sử giữ nguyên hành vi cũ, không tự suy đoán ngày chuyển đã xảy ra trước khi triển khai. Các thay đổi lớp qua hàm lưu chung không truyền ngày hiệu lực sẽ ghi nhận từ hôm nay. Việc chỉnh sửa lịch sử hoặc hủy lần chuyển đã đặt chưa nằm trong giao diện này; chuyển tiếp phải sau ngày cuối đã ghi.
