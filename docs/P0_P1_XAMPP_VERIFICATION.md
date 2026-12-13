# Kiểm tra bản sửa P0/P1 trên XAMPP — 10/12/2026

## 1. Nhánh, hướng dẫn và phạm vi diff

- Nhánh `fix/p0-p1-audit`, HEAD `4e3b7cf11e2fc0d8fe90e34d0533972324cf7c40`; ban đầu không có thay đổi chưa commit.
- Không tìm thấy AGENTS.md trong dự án hoặc các thư mục cha tới C:\.
- Mốc đối chiếu: `origin/feature/project-setup`, theo origin/HEAD và commit cha. Bản sửa có 41 tệp, 916 dòng thêm, 113 dòng xóa.
- Giữ nguyên bản sửa hiện có. Chưa commit, push hoặc merge các thay đổi bổ sung của lượt kiểm tra này.

## 2. Rà soát bảy lỗi

| Phạm vi | Kết quả |
|---|---|
| Lộ .git, tmp, mã nguồn và script nội bộ | Apache trả 403 cho .git/HEAD, .git/config, tmp/, tmp/a.php, tests/seed_dev.php, config/database.php, migration SQL, README.md và tệp ẩn trong public. Báo cáo tải trực tiếp qua uploads/reports cũng bị chặn. |
| Doanh nghiệp tiếp nhận/xem sinh viên ngoài phạm vi | Kiểm tra danh sách và tiếp nhận trực tiếp bằng ID trên vị trí không gắn đề tài; sinh viên thuộc đề tài giảng viên bị loại. Truy cập nhật ký, báo cáo, tệp và tiến độ ngoài doanh nghiệp bị từ chối. |
| Sinh viên đổi nguyện vọng sau công bố | HTTP lưu/xóa không làm thay đổi nguyện vọng. Bổ sung khóa giao dịch khi xóa, kiểm tra bằng hai kết nối cạnh tranh với công bố. |
| Gán phản biện sau công bố | Gán lần đầu thành công; kiểm tra vai trò, trạng thái tài khoản, khác GVHD, đúng đợt và CSRF. Khi đã có phiếu draft/submitted/locked/published, đổi người bị chặn và giữ nguyên dữ liệu. |
| Sinh viên không có nguyện vọng hợp lệ | Luồng đồ án yêu cầu phân công ngoại lệ có lý do 10–255 ký tự, sinh viên đủ điều kiện, GVHD hợp lệ, còn chỉ tiêu và suất đề tài. Lưu người thực hiện, lý do, khóa; không tạo nguyện vọng thay sinh viên. Đã kiểm tra công bố ngoại lệ mà giữ hai kết quả cũ. |
| Doanh nghiệp đề xuất khác GVHD | Duyệt đề tài doanh nghiệp cần GVHD có vai trò lecturer; tài khoản doanh nghiệp bị từ chối làm GVHD. Luồng E2E và HTTP đạt. |
| Trưởng bộ môn tự xét duyệt | Tài khoản kiêm giảng viên không thể duyệt hoặc từ chối đề tài do chính mình đề xuất; đề tài vẫn pending và không thêm lịch sử duyệt. |

## 3. Sao lưu và migration DB chính

- DB: `internship_management`, MariaDB 10.4.32, cổng 3306.
- Bản sao trước migration: `C:\Users\hoang\.codex\backups\internship-management\20261210_213831\internship_management.sql`.
- SHA-256: `28b852711f3b5273561bdb231b9acb4cb74a4421453ef1c51f4395e3a8b596ea`.
- Trước kiểm tra chưa có bảng `assignment_exceptions`. Đã áp dụng `database/migrations/create_assignment_exceptions.sql` và chạy lại thành công; bảng mới rỗng. (Tệp migration SQL này đã được thay bằng `database/migrations/upgrade_database.php` từ 13/12/2026.)
- Khóa ngoại: assignment → topic_assignments, ON DELETE CASCADE; created_by → users, ON DELETE SET NULL.
- Dump sau migration, bỏ bảng mới và thời điểm kết thúc dump, trùng bản sao trước migration. Không đổi dữ liệu/schema khác.
- Không nạp seed, phân công thêm, đổi mật khẩu, khóa/xóa tài khoản hay xóa tmp trên DB/dự án chính.

## 4. Apache, đăng nhập và tài nguyên

- URL chính: http://localhost/CNPM/internship-management/public/login
- `httpd -t`: Syntax OK. URL đăng nhập, CSS, JS, logo và favicon trả 200 với MIME phù hợp.
- Đã sửa chuyển hướng thư mục gốc: trước đó Apache tạo URL chứa `C:/xampp/htdocs/...`; nay đi tới public/login và trả 200.
- Máy chủ Apache thử dùng cổng loopback 8126, cấu hình và pid riêng, cùng mã nguồn và .htaccess, DB riêng. Đăng nhập và các thao tác nghiệp vụ được kiểm tra ở đây để tránh ghi audit/login vào DB chính.
- Log Apache thử không có PHP Fatal/Warning/SQLSTATE; có cảnh báo SSLSessionCache từ cấu hình XAMPP thử không dùng HTTPS.

## 5. Giao diện và quyền năm vai trò

- Đã đăng nhập, quan sát dashboard và menu của admin, department_head, lecturer, student, enterprise bằng Chrome trên DB thử. Menu màn hình hẹp mở được bằng bàn phím; không thấy lỗi console trên dashboard đã quan sát.
- Kiểm tra GET các liên kết nội bộ từ dashboard/menu: admin 26, trưởng bộ môn 20, giảng viên 21, sinh viên 18, doanh nghiệp 21; tất cả trả 200 hoặc chuyển hướng hợp lệ.
- Admin đọc phân công, nhật ký và báo cáo; không chạy đối sánh, hủy phân công, xét duyệt đề tài hoặc nhận xét báo cáo. Quản trị tài khoản, đợt, mốc, doanh nghiệp, vị trí, kết quả đánh giá, audit và cấu hình giữ quyền hiện có.
- Kiểm tra cấp/thu hồi quyền và khóa tài khoản trong phiên chỉ thực hiện trên DB thử.

## 6. Kiểm thử cách ly và lỗi có sẵn

- DB bản sao: `internship_roles_verify_1210`.
- DB mới theo SQL và migration chuẩn: `internship_roles_mcmf_verify1210`.
- Chạy 22 bộ PHP hiện có liên quan và thêm `test_wish_publication_lock.php`. Bản sao có 3 FAIL ở `test_roles_standardization.php` do tên hiển thị admin/enterprise cũ; các bộ khác đạt. Trên DB mới, kiểm tra vai trò đạt 20/20.
- Đối chiếu bộ vai trò với toàn bộ mã nguồn mốc trước bản sửa trên DB cách ly: 4 FAIL (thừa vai trò cũ và 3 kiểm tra tên hiển thị). Bản sửa hiện tại loại vai trò cũ khỏi ứng dụng, còn 3 lỗi dữ liệu tên hiển thị đã có từ trước.
- PHP phân công: 83 PASS; E2E: 50; nguyện vọng: 54; vòng đời xét duyệt: 36; duyệt đề tài: 65; doanh nghiệp/vị trí sau bổ sung: 58; báo cáo tiến độ: 47; nhật ký/báo cáo: 33; thống kê: 56.
- HTTP năm vai trò sau bổ sung: 146 PASS. HTTP đồ án: 26 dòng xác nhận PASS cùng các kiểm tra HTTP của từng thao tác. HTTP quản trị: 90 PASS. HTTP thống kê/xuất Excel: 49 PASS.
- PHP lint: 162 tệp khi chạy toàn bộ app/public/tests, không lỗi. Tệp regression mới cũng được chạy thành công.
- Lần thử chạy HTTP đồ án trên tên DB bản sao không phù hợp quy tắc riêng của bộ test đã dừng trước khi chạy; sau đó chạy đúng DB tên internship_roles_mcmf_* và đạt.
- Log, cấu hình Apache thử, kết quả GET và bằng chứng dump nằm trong cùng thư mục với bản sao DB.

DB chính vẫn có dòng `training_dept` và tài khoản `pdt001` chỉ mang vai trò đó. Đây là dữ liệu cũ: ứng dụng không hiển thị/cấp vai trò này và từ chối đăng nhập khi không có vai trò hợp lệ. Không tự chuyển quyền hoặc xóa dữ liệu cũ. Tên hiển thị vai trò cũ vẫn giữ nguyên trong DB chính. (Cập nhật 13/12/2026: đã chuẩn hóa DB chính, còn đúng 5 vai trò và `pdt001` bị vô hiệu hóa, không còn liên kết vai trò.)

Không có đợt `DA-TUYEN-CNTT` trong DB chính được cấu hình ở lần kiểm tra này; không tạo hoặc tự phân công để dựng trạng thái 25/30. Nếu bản trình bày nằm ở DB khác, giữ nguyên DB đó.

## 7. Thay đổi bổ sung và thứ tự tự kiểm tra

Thay đổi bổ sung: sửa URL chuyển hướng gốc trong .htaccess; đồng bộ khóa giao dịch khi xóa nguyện vọng; bổ sung test cho tiếp nhận ngoài phạm vi, khóa nguyện vọng, tự duyệt, phản biện sau công bố và phân công ngoại lệ. Bổ sung hướng dẫn migration khi nâng cấp.

1. Bật Apache/MySQL trong XAMPP, mở URL chính ở trên. Nếu trình duyệt còn nhớ chuyển hướng 301 sai trước đây, nhập trực tiếp URL public/login hoặc dùng cửa sổ riêng tư.
2. Dùng tài khoản Admin hiện có: xem menu tài khoản/đợt/mốc; mở phân công, nhật ký và báo cáo. Phân công phải hiện chế độ chỉ đọc, nhật ký/báo cáo không có nút xử lý nghiệp vụ của GV/DN.
3. Dùng Trưởng bộ môn: mở đề tài chờ duyệt, đối chiếu đề tài doanh nghiệp có lựa chọn GVHD; đề tài tự đề xuất không có quyền tự xét duyệt. Chọn đúng đợt trước khi xem phân công/đồ án.
4. Dùng giảng viên: kiểm tra đề tài, sinh viên hướng dẫn/phản biện và hồ sơ phản biện đúng nhiệm vụ.
5. Dùng sinh viên: kiểm tra nguyện vọng và kết quả của mình. Sau công bố phải có thông báo khóa nguyện vọng.
6. Dùng doanh nghiệp: kiểm tra đề tài, vị trí, tiếp nhận và sinh viên của mình; không thấy dữ liệu ngoài phạm vi.
7. Mở thử .git/HEAD, tmp/ và config/database.php qua HTTP: phải 403. Đối chiếu CSS/JS/logo vẫn tải bình thường.
8. Các thao tác thay đổi phân công, công bố, tiếp nhận, nộp hoặc chấm chỉ nên tự thử trên DB cách ly. Không bấm đối sánh/phân công bổ sung trên dữ liệu trình bày cần giữ 25/30.
