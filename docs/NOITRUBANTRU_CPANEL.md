# noitrubantru.com — triển khai sạch
Không deploy nhánh này lên hosting Xín Mần. Dùng tài khoản cPanel riêng, database rỗng riêng, SSH deploy key chỉ đọc riêng. Không sao chép data, uploads, instance.json, binding, Drive, AI, cron hay SQL dump của trường cũ.
1. Tạo domain noitrubantru.com và SSL; xác định document root thực tế. Clone nhánh deploy/noitrubantru-clean vào thư mục ngoài web root.
2. Từ checkout chạy PHP 8.3 (chọn binary thực tế trên hosting): php tools/build_school_release.php --output="$HOME/cds-release.zip". Giải nén vào document root mới, rỗng. Không mở website trước khi setup.
3. Từ document root chạy lệnh sau, thay tên trường thực tế:
```sh
php tools/setup_school.php --config="$HOME/cds_private/noitrubantru/instance.json" --code=NOITRUBANTRU --name='Tên trường mới' --short='Tên ngắn' --year=2026-2027 --website=https://noitrubantru.com
```
Lưu mật khẩu ngẫu nhiên riêng. Cấu hình MySQL mới và logo thực tế, bật module cần dùng tại instance_settings.php, chạy migration và nhập dữ liệu riêng tại initial_setup.php. Không bật Drive/AI/iOffice/cron trước khi cấu hình tài khoản riêng.
4. Kiểm tra HTTPS, đăng nhập, quyền, dữ liệu rỗng, HTTP 403/404 với file giả trong data và chuyenmon/data, các biểu mẫu và nghiệp vụ. Không nhập dữ liệu thực trước khi đạt.
5. Cập nhật từ checkout riêng bằng lệnh:
```sh
CDS_INSTANCE_CONFIG="$HOME/cds_private/noitrubantru/instance.json" php tools/deploy_cds.php --dry-run
CDS_INSTANCE_CONFIG="$HOME/cds_private/noitrubantru/instance.json" php tools/deploy_cds.php
```
Kiểm tra đích dry-run đúng document root mới. Không dùng nút Deploy HEAD mặc định nếu chưa xác minh binary PHP và đích; .cpanel.yml hiện dùng binary PHP riêng của hosting cũ. Không dùng chmod 777.
