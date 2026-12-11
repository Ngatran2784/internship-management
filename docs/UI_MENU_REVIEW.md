# Đối chiếu tên điều hướng trên giao diện XAMPP

Đã đăng nhập riêng từng vai trò và mở 63 liên kết menu qua Apache trên DB cách ly. Các trang đích đều trả HTTP 200 (có theo chuyển hướng sẵn có); nhãn sidebar, tiêu đề trình duyệt và tiêu đề trang đích đã thống nhất. Route, danh sách quyền và chức năng được giữ nguyên.

Bản đăng nhập được khôi phục phần trình bày từ commit `dc0f91d` (trước thiết kế lại); giữ hướng dẫn quên mật khẩu, CSRF và luồng chuyển hướng hiện tại.

| Tên trước chỉnh sửa | Trang / chức năng thực tế | Tên sau chỉnh sửa | Vai trò đang có mục này |
|---|---|---|---|
| Bảng điều khiển | `/dashboard` | Tổng quan hệ thống | Admin |
| Hồ sơ cá nhân | `/profile` | Hồ sơ cá nhân | Admin, Trưởng bộ môn, Giảng viên, Sinh viên, Doanh nghiệp |
| Quản lý người dùng | `/users` | Quản lý người dùng | Admin |
| Đợt thực tập & đồ án | `/periods` | Đợt thực tập & đồ án | Admin |
| Danh sách đề tài | `/topics` | Danh sách đề tài | Admin, Trưởng bộ môn, Giảng viên, Sinh viên, Doanh nghiệp |
| Mốc tiến độ | `/milestones` | Mốc tiến độ | Admin |
| Phân công đề tài | `/assignments` | Phân công đề tài | Admin, Trưởng bộ môn |
| Đồ án tốt nghiệp | `/project-matching` | Đồ án tốt nghiệp | Admin, Trưởng bộ môn, Giảng viên, Sinh viên |
| Quản lý doanh nghiệp | `/enterprises` | Quản lý doanh nghiệp | Admin, Trưởng bộ môn |
| Vị trí thực tập | `/positions` | Vị trí thực tập | Admin, Trưởng bộ môn, Doanh nghiệp |
| Tiếp nhận sinh viên | `/placements` | Tiếp nhận sinh viên | Admin, Trưởng bộ môn, Doanh nghiệp |
| Quản lý kết quả đánh giá | `/rubrics/results` | Quản lý kết quả đánh giá | Admin, Trưởng bộ môn |
| Nhật ký | `/internship-logs` | Nhật ký thực tập | Admin, Giảng viên, Sinh viên, Doanh nghiệp |
| Báo cáo và đánh giá | `/internship-reports` | Báo cáo | Admin, Giảng viên, Sinh viên, Doanh nghiệp |
| Thống kê | `/statistics` | Thống kê | Admin, Trưởng bộ môn, Giảng viên, Doanh nghiệp |
| Nhật ký hệ thống | `/admin/audit-logs` | Nhật ký hệ thống | Admin |
| Cấu hình hệ thống | `/admin/settings` | Cấu hình hệ thống | Admin |
| Bảng điều khiển | `/dashboard` | Bảng điều khiển | Trưởng bộ môn, Giảng viên, Sinh viên, Doanh nghiệp |
| Đề tài chờ duyệt | `/topics/pending` | Đề tài chờ duyệt | Trưởng bộ môn |
| Mốc tiến độ | `/milestones` | Tiến độ sinh viên | Trưởng bộ môn, Giảng viên, Doanh nghiệp |
| Đề xuất đề tài | `/topics/create` | Đề xuất đề tài | Giảng viên, Doanh nghiệp |
| Sinh viên được giao | `/assignments/my-students` | Sinh viên được giao | Giảng viên |
| Hồ sơ phản biện | `/rubrics/reviewer-dossiers` | Hồ sơ phản biện | Giảng viên |
| Nhận xét báo cáo | `/report-reviews` | Báo cáo cần nhận xét | Giảng viên, Doanh nghiệp |
| Kết quả đánh giá | `/rubrics/student-result` | Kết quả đánh giá của tôi | Sinh viên |
| Đăng ký nguyện vọng | `/wishes` | Nguyện vọng của tôi | Sinh viên |
| Kết quả phân công | `/assignments/my-result` | Kết quả phân công | Sinh viên |
| Mốc tiến độ | `/milestones` | Tiến độ của tôi | Sinh viên |
| Sinh viên tại doanh nghiệp | `/assignments/enterprise-students` | Sinh viên tại doanh nghiệp | Doanh nghiệp |

Mục `/assignments` của Trưởng bộ môn tự chuyển sang `/project-matching?mode=department_head` khi đợt được chọn là đồ án; giữ nguyên luồng nghiệp vụ này và đánh dấu mục đích đến.

Trang tạo, sửa và chi tiết giữ tiêu đề riêng theo tác vụ; breadcrumb liên kết về nhóm chức năng bằng cùng nhãn với sidebar. Tiến độ dùng nhãn theo phạm vi dữ liệu của từng vai trò. Admin tiếp tục chỉ đọc phân công, nhật ký thực tập và báo cáo.

## Kiểm tra sidebar

- Vùng menu cuộn riêng, logo / thông tin vai trò / chân sidebar cố định.
- Lưu `scrollTop` vào sessionStorage theo đường dẫn ứng dụng, ID tài khoản, tập vai trò và chế độ vai trò hợp lệ.
- Khôi phục đồng bộ ngay sau sidebar, đồng thời xử lý F5 và sự kiện pageshow cho Back/Forward.
- Nếu chưa lưu vị trí, chỉ dịch menu vừa đủ để thấy mục hiện tại.
- Liên kết, icon và pseudo-element không gạch chân; focus bàn phím vẫn có viền rõ.

Không seed, commit, push hoặc merge. Dữ liệu nghiệp vụ trên DB chính không đổi. So với bản sao đầu phiên, có thêm hai dòng nhật ký đăng xuất/đăng nhập Admin lúc 22:55; giữ nguyên nhật ký này. Các kiểm thử có ghi dữ liệu chạy trên DB cách ly.

## Kết quả kiểm tra

- HTTP và quyền năm vai trò: 146 PASS.
- Sidebar: 63 PASS; chuyển đợt: 7 PASS (một trường hợp đợt nháp được bỏ qua vì dữ liệu clone không có đợt nháp).
- Ẩn/hiện mật khẩu: 25 PASS; kiểm thử xóa nguyện vọng chờ công bố: PASS.
- PHP lint: 25 tệp; JavaScript syntax: PASS; git diff --check: PASS.
- Giao diện thật: đăng nhập, quên mật khẩu, dropdown, modal, menu điện thoại; cuộn/F5 năm vai trò; Back/Forward và chế độ vai trò riêng; focus bàn phím.
- AuthController, TopicWishController, TopicWish, .htaccess và public/index.php giữ nguyên so với dc0f91d.
