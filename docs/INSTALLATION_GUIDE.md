# Cài đặt và nâng cấp trên XAMPP

## Cài mới

1. Bật Apache và MySQL trong XAMPP. Giữ MySQL ở cổng 3306.
2. Tạo cơ sở dữ liệu trống với collation utf8mb4_unicode_ci. Nhập lần lượt `database/01_schema.sql` (cấu trúc 35 bảng) rồi `database/02_seed_data.sql` (dữ liệu khởi tạo, gồm đúng năm vai trò). Không nạp `02_seed_data.sql` lần thứ hai trên cùng cơ sở dữ liệu.
3. Thư mục `database/migrations/` chỉ chứa công cụ nâng cấp CSDL cũ. Thư mục sao lưu nằm ngoài dự án (ví dụ `C:\xampp\backups\CNPM\internship-management\<ngày>\`), không đưa lên GitHub.
4. Sao chép `config/database.example.php` thành `config/database.php` và điền thông tin MySQL cục bộ. Không đưa file này vào commit.
5. Đăng nhập bằng tài khoản khởi tạo trong bảng ở cuối tài liệu (mật khẩu `Cnpm@2026`, chỉ lưu dạng băm trong SQL). Đổi mật khẩu trước khi triển khai thật.
6. Mở [trang đăng nhập XAMPP](http://localhost/CNPM/internship-management/public/login). Kiểm tra mod_rewrite và AllowOverride nếu Apache trả 404. Dùng `public` làm gốc web khi cấu hình VirtualHost.

## Nâng cấp dữ liệu hiện có

1. Sao lưu cơ sở dữ liệu và thư mục tệp đính kèm. Dùng mysqldump với --single-transaction hoặc Export trong phpMyAdmin. Xác nhận tên cơ sở dữ liệu trong config/database.php trước khi chạy.
2. Thử trên bản sao trước. Chạy thử không ghi dữ liệu để xem kế hoạch, rồi áp dụng. Công cụ chỉ thêm bảng, cột, chỉ mục còn thiếu, mở rộng ENUM khi dữ liệu còn hợp lệ và gỡ bốn chỉ mục dư thừa đã kiểm chứng; ràng buộc khóa ngoại hoặc kiểu dữ liệu khác chỉ được báo cáo:

       & C:\xampp\php\php.exe database/migrations/upgrade_database.php
       & C:\xampp\php\php.exe database/migrations/upgrade_database.php --apply --confirm-main-db

3. Từ thư mục dự án, chạy lệnh kiểm kê. Mỗi hàng cho biết ID, username và mã vai trò cũ.

       & C:\xampp\php\php.exe database/migrations/standardize_roles.php

4. Xác minh vai trò đích của từng tài khoản. Việc chuyển Phòng Đào tạo sang Quản trị viên làm tăng quyền. Với cán bộ khoa, chọn vai trò đích theo nhiệm vụ thực tế. Giá trị `"disable"` giữ tài khoản và dữ liệu, gỡ vai trò cũ và khóa đăng nhập (không nâng quyền). Ví dụ JSON dùng tên tài khoản giả.

       {
         "training_dept": {"tai_khoan_dao_tao": "admin"},
         "faculty_staff": {"tai_khoan_can_bo": "lecturer"}
       }

5. Lưu JSON ngoài thư mục public. Áp dụng migration rồi chạy lại lệnh kiểm kê để đối chiếu. Migration hợp nhất liên kết trùng trong một giao dịch và dừng nếu còn tài khoản chưa xác nhận.

       & C:\xampp\php\php.exe database/migrations/standardize_roles.php C:\backup\role-mapping.json --confirm-main-db
       & C:\xampp\php\php.exe database/migrations/standardize_roles.php

6. Chạy lại `upgrade_database.php` (không có `--apply`) để xác nhận không còn thay đổi nào. Sao lưu DB ra ngoài thư mục web trước khi nâng cấp.
7. Đăng nhập bằng Quản trị viên để kiểm tra các đợt. Trưởng bộ môn có thể bổ sung phản biện cho phân công nháp hoặc đã công bố; không đổi người phản biện sau khi đã lập phiếu chấm.

## Database kiểm thử, test và demo

Tạo database riêng `internship_roles_local_test`, nhập `database/01_schema.sql`. Không chạy test ghi dữ liệu trên database dùng thật. Các bộ test tự nạp tài khoản kiểm thử bằng `tests/seed_dev.php`; dữ liệu trình bày nhiều đợt nạp bằng `tests/seeds/academic_workflow.php`. Từ PowerShell tại thư mục dự án:

    $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
    & C:\xampp\php\php.exe tests/seed_dev.php

Chạy các kiểm thử chấm điểm Rubric và doanh nghiệp trong cùng cửa sổ PowerShell:

    $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
    & C:\xampp\php\php.exe tests/test_reviewer_evaluation.php
    & C:\xampp\php\php.exe tests/test_rubric_supervisor.php
    & C:\xampp\php\php.exe tests/test_rubric_results.php
    & C:\xampp\php\php.exe tests/test_enterprise_access.php
    & C:\xampp\php\php.exe tests/test_enterprise_positions.php

Để chạy giao diện qua XAMPP, cấu hình `config/database.php` trỏ tới database đã nạp hai tệp SQL, bật Apache/MariaDB rồi mở `http://localhost/CNPM/internship-management/public/login`.

| Vai trò | Tài khoản | Ghi chú |
|---|---|---|
| Quản trị viên | QT01, QT02 | Quản lý tài khoản, đợt, mốc; xem thống kê và tiến độ toàn trường (chỉ xem phân công) |
| Trưởng bộ môn | TBM01 … TBM05 | Duyệt đề tài, chạy phân công tự động, giao phản biện, khóa và công bố điểm |
| Giảng viên | GV0001 … GV0040 | Hướng dẫn, phản biện, chấm theo Rubric (ví dụ GV0009 hướng dẫn, GV0024 phản biện cho SV21001) |
| Sinh viên | SV21001 … SV23xxx (300 tài khoản) | Ví dụ SV22052 có nguyện vọng ở đợt TT2627-HK1C chưa phân công |
| Đại diện doanh nghiệp | DN01A … (20 doanh nghiệp) | Ví dụ DN13A có sinh viên thực tập ở đợt TT2627-HK1B |

Mật khẩu khởi tạo của mọi tài khoản trong `02_seed_data.sql` là `Cnpm@2026`. Trong SQL chỉ lưu mã băm bcrypt. Đổi mật khẩu ngay khi triển khai thật.

Tài khoản của `tests/seed_dev.php` (admin, tbm001, gv001, sv001, dn001...) chỉ dùng cho bộ kiểm thử trên database riêng.

Biến `INTERNSHIP_TEST_DB` áp dụng cho tiến trình PHP chạy từ cửa sổ PowerShell hiện tại. Gỡ biến để quay lại cấu hình thông thường.
