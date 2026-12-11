# Cài đặt và nâng cấp trên XAMPP

## Cài mới

1. Bật Apache và MySQL trong XAMPP. Giữ MySQL ở cổng 3306.
2. Tạo cơ sở dữ liệu trống với collation utf8mb4_unicode_ci. Nhập `database/internship_management_full.sql` hoặc `database/internship_management.sql` vào cơ sở dữ liệu đã chọn. Hai tệp chứa schema nền tảng và năm vai trò.
3. Để bật rubric, khóa/công bố điểm và quản lý doanh nghiệp/vị trí, áp dụng các migration đã có theo thứ tự (thay `internship_local` bằng tên database cục bộ):

       & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root internship_local -e 'source database/migrations/create_assignment_reviewers.sql'
       & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root internship_local -e 'source database/migrations/create_rubric_tables.sql'
       & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root internship_local -e 'source database/migrations/create_enterprise_positions.sql'

   Các migration này đã có trong repository và dùng `CREATE TABLE IF NOT EXISTS`; nếu các bảng đã có, không cần chạy lại. Không sửa schema thủ công.
4. Sao chép `config/database.example.php` thành `config/database.php` và điền thông tin MySQL cục bộ. Không đưa file này vào commit.
5. Tạo tài khoản quản trị đầu tiên với mật khẩu riêng. Dùng `password_hash` của PHP để tạo bcrypt, thêm tài khoản vào `users`, rồi thêm liên kết `user_roles` bằng SELECT tra ID theo username và `roles.name = 'admin'`.
6. Mở [trang đăng nhập XAMPP](http://localhost/CNPM/internship-management/public/login). Kiểm tra mod_rewrite và AllowOverride nếu Apache trả 404. Dùng `public` làm gốc web khi cấu hình VirtualHost.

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

6. Với bản sửa phân công ngoại lệ, sau khi đã có các bảng của `create_project_matching.sql`, chạy `database/migrations/create_assignment_exceptions.sql`. Sao lưu DB ra ngoài thư mục web trước khi nâng cấp; không nạp lại seed trên DB đang sử dụng. Migration dùng `CREATE TABLE IF NOT EXISTS`, có thể chạy lại.
7. Đăng nhập bằng Quản trị viên để kiểm tra các đợt. Trưởng bộ môn có thể bổ sung phản biện cho phân công nháp hoặc đã công bố; không đổi người phản biện sau khi đã lập phiếu chấm.

## Database kiểm thử, test và demo

Tạo database riêng `internship_roles_local_test`, import SQL nền tảng và áp dụng ba migration ở phần cài mới. Không chạy test ghi dữ liệu trên database dùng thật. Từ PowerShell tại thư mục dự án:

    $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
    & C:\xampp\php\php.exe tests/seed_dev.php
    & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root internship_roles_local_test -e 'source database/seeds/topics.sql'
    & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root internship_roles_local_test -e 'source database/seeds/milestones_and_reports_sample_data.sql'

Chạy các kiểm thử chấm điểm Rubric và doanh nghiệp trong cùng cửa sổ PowerShell:

    $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
    & C:\xampp\php\php.exe tests/test_reviewer_evaluation.php
    & C:\xampp\php\php.exe tests/test_rubric_supervisor.php
    & C:\xampp\php\php.exe tests/test_rubric_results.php
    & C:\xampp\php\php.exe tests/test_enterprise_access.php
    & C:\xampp\php\php.exe tests/test_enterprise_positions.php

Để demo giao diện qua XAMPP, cấu hình `config/database.php` trỏ tới database demo riêng, bật Apache/MySQL rồi mở `http://localhost/CNPM/internship-management/public/login`. Dùng một tài khoản mẫu bên dưới; không dùng mật khẩu mẫu khi triển khai thật.

| Vai trò | Tài khoản | Mật khẩu mẫu |
|---|---|---|
| Quản trị viên | admin | Admin@123 |
| Trưởng bộ môn | tbm001 | Tbm@12345 |
| Giảng viên | gv001 | Gv@12345 |
| Sinh viên | sv001 | Sv@12345 |
| Đại diện doanh nghiệp | dn001 | Dn@12345 |
| Trưởng bộ môn kiêm Giảng viên | tbm_gv | TbmGv@123 |
| Quản trị viên kiêm Sinh viên | admin_sv | AdminSv@123 |

Biến `INTERNSHIP_TEST_DB` áp dụng cho tiến trình PHP chạy từ cửa sổ PowerShell hiện tại. Gỡ biến để quay lại cấu hình thông thường.
