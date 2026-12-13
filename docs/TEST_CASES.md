# Kiểm thử hệ thống

## Kiểm thử chấm điểm Rubric, doanh nghiệp và vị trí thực tập

Tạo database riêng `internship_roles_local_test` và nhập `database/01_schema.sql` theo [hướng dẫn XAMPP](INSTALLATION_GUIDE.md) (tệp đã gồm đủ bảng, không cần migration khi cài mới). Không chạy test ghi dữ liệu trên database dùng thật. Chạy từ PowerShell tại thư mục dự án:

    $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
    & C:\xampp\php\php.exe tests/seed_dev.php
    & C:\xampp\php\php.exe tests/test_reviewer_evaluation.php
    & C:\xampp\php\php.exe tests/test_rubric_supervisor.php
    & C:\xampp\php\php.exe tests/test_rubric_results.php
    & C:\xampp\php\php.exe tests/test_enterprise_access.php
    & C:\xampp\php\php.exe tests/test_enterprise_positions.php

Phần kết quả đánh giá được kiểm tra với điểm tổng hợp 50/50 làm tròn hai chữ số, điều kiện khóa đủ hai phiếu đã nộp, chặn sửa sau khóa, chặn công bố trước khóa và giới hạn kết quả công bố theo đúng sinh viên. Phần doanh nghiệp kiểm tra phân quyền doanh nghiệp, đại diện, vị trí, chỉ tiêu, tiếp nhận và rút sinh viên. Test kết quả đánh giá tạo fixture có tiền tố ngẫu nhiên và dọn dữ liệu sau khi chạy.

Để demo giao diện, cấu hình database riêng theo [hướng dẫn cài đặt](INSTALLATION_GUIDE.md), bật Apache/MySQL rồi mở `http://localhost/CNPM/internship-management/public/login`. Dùng tài khoản seed trong hướng dẫn, không dùng mật khẩu mẫu ngoài môi trường demo cục bộ.

Các phép kiểm tra chạy trên cơ sở dữ liệu thử, sử dụng PHP 8.2.12 và MariaDB 10.4.32 của XAMPP ở cổng 3306. Apache 2.4.58 của XAMPP phục vụ bộ kiểm thử HTTP bằng cấu hình thử trên loopback. Chrome chạy kiểm tra giao diện desktop và sidebar trên màn hình 390 px.

| Kiểm tra | PASS | FAIL |
|---|---:|---:|
| Các bộ kiểm thử PHP trong thư mục tests, gồm migration | 29 | 0 |
| Kiểm tra luồng HTTP và phân quyền | 101 | 0 |
| Truy cập mục sidebar bằng Chrome trên bảy tài khoản | 59 | 0 |
| Mở menu trên màn hình 390 px | 1 | 0 |
| Đối chiếu migration, nằm trong các bộ PHP ở trên | 8 | 0 |
| Kiểm tra cú pháp tệp PHP | 107 | 0 |

## Bằng chứng

- Đã nhập từng tệp SQL tổng hợp vào cơ sở dữ liệu trống riêng. Hai tệp cho cùng SHA-256. Bộ seed nạp đủ năm vai trò, năm tài khoản đại diện và hai tài khoản kiêm nhiệm.
- HTTP trả 403 với tài khoản Quản trị viên thuần vào nghiệp vụ xét duyệt hoặc phân công và với Đại diện doanh nghiệp truy cập báo cáo, nhật ký hoặc tệp thuộc doanh nghiệp khác. URL ngoài danh mục trả 404. Nhật ký PHP của lần chạy cuối không có lỗi nghiêm trọng, cảnh báo PHP hay SQLSTATE.
- Bộ HTTP kiểm tra trực tiếp cấp và thu hồi quyền trong phiên đang mở, khóa và mở khóa, từ chối đề tài có lý do, đối sánh tự động, phân công thủ công, chỉ định phản biện, công bố, gửi nhật ký, nộp và tải báo cáo, đọc nhận xét.
- Migration từ chối tệp ánh xạ thiếu, gộp liên kết Quản trị viên trùng và giữ đa vai trò của tài khoản được chuyển. Chạy lần hai chuyển 0 liên kết. Checksum các bảng tài khoản, đợt, đề tài, nguyện vọng, phân công, mốc, nhật ký, báo cáo, phiên bản và nhận xét giữ nguyên.
- Chrome mở tất cả mục điều hướng của từng vai trò, xác nhận trạng thái mục đang chọn và kiểm tra lỗi JavaScript, lỗi tải tài nguyên.
- Apache báo cấu hình hợp lệ qua httpd -t và đã chạy bộ HTTP trên bản sao cấu hình. Chrome dùng máy chủ PHP để kiểm tra điều hướng, tạo và sửa tài khoản, gán vai trò, khóa và mở khóa, tạo đợt.

## Chạy lại

Chuẩn bị cơ sở dữ liệu theo [hướng dẫn XAMPP](INSTALLATION_GUIDE.md). Khởi động máy chủ PHP bằng PowerShell với tên cơ sở dữ liệu thử tách riêng.

    $env:INTERNSHIP_TEST_DB = 'internship_roles_test'
    & C:\xampp\php\php.exe -S 127.0.0.1:8125 -t public public/index.php

Ở cửa sổ PowerShell khác, đặt cùng biến rồi chạy kiểm thử HTTP.

    $env:INTERNSHIP_TEST_DB = 'internship_roles_test'
    python -X utf8 tests/test_five_roles_http.py

Chạy các tệp test_*.php trên cơ sở dữ liệu thử đã nạp các seed. Riêng bộ migration dùng cơ sở dữ liệu thử đã nạp seed mang tên internship_roles_migration để kiểm tra ánh xạ và bảo toàn dữ liệu.
