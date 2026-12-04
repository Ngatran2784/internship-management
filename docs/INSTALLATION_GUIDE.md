# Cài đặt và nâng cấp trên XAMPP

## Cài mới

1. Bật Apache và MySQL trong XAMPP. Giữ MySQL ở cổng 3306.
2. Tạo cơ sở dữ liệu trống với collation utf8mb4_unicode_ci. Nhập database/internship_management_full.sql hoặc database/internship_management.sql vào cơ sở dữ liệu đã chọn. Mỗi tệp chứa toàn bộ cấu trúc và năm vai trò.
3. Sao chép config/database.example.php thành config/database.php và điền thông tin MySQL.
4. Tạo tài khoản quản trị đầu tiên với mật khẩu riêng. Dùng password_hash của PHP để tạo bcrypt, thêm tài khoản vào users, rồi thêm liên kết user_roles bằng SELECT tra ID theo username và roles.name = 'admin'.
5. Mở [trang đăng nhập XAMPP](http://localhost/CNPM/internship-management/public/login). Kiểm tra mod_rewrite và AllowOverride nếu Apache trả 404. Dùng public làm gốc web khi cấu hình VirtualHost.

## Nâng cấp dữ liệu hiện có

1. Sao lưu cơ sở dữ liệu và thư mục tệp đính kèm. Dùng mysqldump với --single-transaction hoặc Export trong phpMyAdmin. Xác nhận tên cơ sở dữ liệu trong config/database.php trước khi chạy.
2. Thử trên bản sao trước. Nhập database/internship_management_full.sql để tạo các bảng còn thiếu. Nếu bảng users cũ chưa có avatar_path, nhập database/migrations/add_avatar_path_to_users.sql.
3. Từ thư mục dự án, chạy lệnh kiểm kê. Mỗi hàng cho biết ID, username và mã vai trò cũ.

       & C:\xampp\php\php.exe database/migrations/standardize_roles.php

4. Xác minh vai trò đích của từng tài khoản. Việc chuyển Phòng Đào tạo sang Quản trị viên làm tăng quyền. Với cán bộ khoa, chọn vai trò đích theo nhiệm vụ thực tế. Ví dụ JSON dùng tên tài khoản giả.

       {
         "training_dept": {"tai_khoan_dao_tao": "admin"},
         "faculty_staff": {"tai_khoan_can_bo": "lecturer"}
       }

5. Lưu JSON ngoài thư mục public. Áp dụng migration rồi chạy lại lệnh kiểm kê để đối chiếu. Migration hợp nhất liên kết trùng trong một giao dịch và dừng nếu còn tài khoản chưa xác nhận.

       & C:\xampp\php\php.exe database/migrations/standardize_roles.php C:\backup\role-mapping.json
       & C:\xampp\php\php.exe database/migrations/standardize_roles.php

6. Đăng nhập bằng Quản trị viên để kiểm tra các đợt. Trưởng bộ môn có thể bổ sung phản biện khi xử lý phân công nháp.

## Dữ liệu thử

Tạo cơ sở dữ liệu riêng mang tên internship_roles_test. Sau khi nhập tệp tổng hợp, chạy từ thư mục dự án.

    $env:INTERNSHIP_TEST_DB = 'internship_roles_test'
    & C:\xampp\php\php.exe tests/seed_dev.php
    & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root internship_roles_test -e 'source database/seeds/topics.sql'
    & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root internship_roles_test -e 'source database/seeds/milestones_and_reports_sample_data.sql'

| Vai trò | Tài khoản | Mật khẩu mẫu |
|---|---|---|
| Quản trị viên | admin | Admin@123 |
| Trưởng bộ môn | tbm001 | Tbm@12345 |
| Giảng viên | gv001 | Gv@12345 |
| Sinh viên | sv001 | Sv@12345 |
| Đại diện doanh nghiệp | dn001 | Dn@12345 |
| Trưởng bộ môn kiêm Giảng viên | tbm_gv | TbmGv@123 |
| Quản trị viên kiêm Sinh viên | admin_sv | AdminSv@123 |

Biến INTERNSHIP_TEST_DB áp dụng cho tiến trình PHP chạy từ cửa sổ PowerShell hiện tại. Gỡ biến để quay lại cấu hình thông thường.
