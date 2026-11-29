# TÀI LIỆU BÀN GIAO: NHẬT KÝ THỰC TẬP, NỘP BÁO CÁO VÀ NHẬN XÉT

Dùng 5 bảng trong `database/migrations/create_milestones_and_reports_tables.sql`. Đăng nhập, CSRF và flash message dùng lại `AuthController`.

Mã nguồn: `InternshipLogController`, `InternshipReportController`; Model `InternshipLog`, `InternshipReport`, `ReportReview`; `ReportUploadService`; route trong `public/index.php`; kiểm thử `tests/test_internship_reports.php`.

## 1. Quyền

| Vai trò | Nhật ký | Báo cáo |
| :--- | :--- | :--- |
| Sinh viên | Xem, thêm, sửa nhật ký của mình (phân công đã công bố) | Nộp, nộp lại, xem lịch sử của mình |
| Giảng viên | Xem nhật ký của sinh viên mình hướng dẫn | Xem, nhận xét, duyệt, từ chối, yêu cầu nộp lại báo cáo của sinh viên mình hướng dẫn |
| `admin`, `training_dept`, `department_head` | Xem nhật ký cả đợt | Xem và nhận xét báo cáo cả đợt |
| Vai trò khác | Không có quyền | Không có quyền |

Mọi POST phải có `_csrf`. Nếu client gửi `Accept: application/json` hoặc `X-Requested-With: XMLHttpRequest` thì trả JSON `{ "ok": true|false, ... }` kèm mã HTTP (400, 403, 404, 405, 413, 422, 500); ngược lại đặt flash và chuyển hướng. View chưa có thì trả JSON của đúng mảng dữ liệu bên dưới.

## 2. Nhật ký thực tập

| Phương thức | Đường dẫn | Action | Tham số |
| :--- | :--- | :--- | :--- |
| GET | `/logs` | `index` | `?period_id=&status=` |
| GET | `/logs/detail` | `show` | `?id=` |
| GET | `/logs/create` | `create` | `?period_id=` |
| POST | `/logs/create` hoặc `/logs` | `store` | `_csrf`, `assignment_id`, `week_number`, `log_date` (YYYY-MM-DD), `work_done`, `difficulties`, `plan_next_week`, `status` (`draft` hoặc `submitted`) |
| GET | `/logs/edit` | `edit` | `?id=` |
| POST | `/logs/update` hoặc `/logs/edit` | `update` | `_csrf`, `id`, `log_date`, `work_done`, `difficulties`, `plan_next_week`, `status` |

Quy tắc: phân công phải là của chính sinh viên và đã công bố; đợt chưa kết thúc; tuần 1 đến 52, mỗi tuần một nhật ký; ngày nằm trong thời gian của đợt; nội dung công việc 10 đến 5000 ký tự; sinh viên chỉ chọn `draft` hoặc `submitted`. Chỉ sửa được nhật ký `draft` hoặc `rejected`.

### Dữ liệu cho View
- `logs/index`: `mode` (`student`, `lecturer`, `manager`), `logs`, `periods`, `currentPeriod`, `assignment`, `statusFilter`, `canCreate`, `statusLabels`, `statusBadges`, `success`, `error`, `csrfToken`.
- `logs/show`: `log`, `canEdit`, `statusLabels`, `statusBadges`, `success`, `error`, `csrfToken`.
- `logs/create`, `logs/edit`: `assignment`, `log` (null khi thêm mới), `old`, `errors` (mảng chuỗi), `maxWeekNumber`, `saveStatuses`, `statusLabels`, `csrfToken`.

## 3. Báo cáo

| Phương thức | Đường dẫn | Action | Tham số |
| :--- | :--- | :--- | :--- |
| GET | `/reports` | `index` | `?period_id=&status=` |
| GET | `/reports/detail` hoặc `/reports/history` | `show` | `?id=` |
| GET | `/reports/submit` | `submitForm` | `?milestone_id=` |
| POST | `/reports/submit` | `submit` | `multipart/form-data`: `_csrf`, `milestone_id`, `title`, `student_note` (tùy chọn), `report_file` |
| POST | `/reports/review` | `review` | `_csrf`, `report_id`, `decision`, `comments`, `edit_requirements`, `score` (tùy chọn) |

Form nộp báo cáo phải có `enctype="multipart/form-data"`.

Quy tắc nộp: phân công được suy ra từ mốc tiến độ (phân công đã công bố của sinh viên trong đợt của mốc); mốc chưa bị hủy và đợt chưa kết thúc; tệp `pdf`, `doc`, `docx`, `zip`, tối đa 20MB. Nộp sau hạn vẫn được chấp nhận và gắn cờ `is_late`. Mỗi lần nộp tạo phiên bản mới, phiên bản và tệp cũ luôn được giữ. Chỉ nộp lại được khi báo cáo ở trạng thái `draft`, `rejected` hoặc `resubmit_required`.

Quy tắc nhận xét: chỉ nhận xét khi báo cáo ở trạng thái `submitted` hoặc `reviewing`; nhận xét gắn với phiên bản mới nhất. `decision`: `approved`, `rejected`, `resubmit_required` (bắt buộc `edit_requirements`), `comment_only`. `comments` bắt buộc, tối đa 3000 ký tự; `score` từ 0 đến 10.

| `decision` | Trạng thái báo cáo sau đó |
| :--- | :--- |
| `approved` | `approved` |
| `rejected` | `rejected` |
| `resubmit_required` | `resubmit_required` |
| `comment_only` | `reviewing` |

### Dữ liệu cho View
- `reports/index`: `mode`, `milestones` (sinh viên), `reports` (giảng viên, quản lý), `progressStats`, `periods`, `currentPeriod`, `assignment`, `statusFilter`, `statusLabels`, `statusBadges`, `success`, `error`, `csrfToken`.
- `reports/show`: `report`, `submissions` (mới nhất trước), `reviews` (mới nhất trước), `canReview`, `canResubmit`, `statusLabels`, `statusBadges`, `decisionLabels`, `decisionBadges`, `success`, `error`, `csrfToken`.
- `reports/submit`: `milestone`, `assignment`, `existingReport`, `blockedMessage` (chuỗi nếu không được nộp, ngược lại null), `isLate`, `nextVersion`, `maxFileSize`, `allowedExts`, `old`, `errors`, `csrfToken`.

## 4. Thông báo chính

| Tình huống | Thông báo |
| :--- | :--- |
| Trùng tuần nhật ký | Nhật ký tuần thứ N đã tồn tại ... |
| Nộp lại khi đang chờ | Báo cáo đang chờ giảng viên xem xét, chưa thể nộp lại. |
| Nộp lại khi đã duyệt | Báo cáo đã được duyệt, không thể nộp lại. |
| Nộp báo cáo thành công | Đã nộp báo cáo phiên bản vN. (kèm "Lưu ý: bài nộp sau hạn chót." nếu trễ) |
| Nhận xét khi không còn chờ | Báo cáo không ở trạng thái chờ xem xét ... |
| Sai quyền / CSRF | HTTP 403 |

## 5. Điểm cần lưu ý
- Tệp báo cáo hiện lưu trong `public/uploads/reports`, nên ai biết đường dẫn đều tải được; nên chuyển sang thư mục không công khai kèm action tải xuống có kiểm tra quyền.
- Doanh nghiệp hướng dẫn chưa được cấp quyền xem hay nhận xét nhật ký và báo cáo vì chưa có quy tắc liên kết thống nhất.
- Chưa có action xóa nhật ký trong phạm vi này.
