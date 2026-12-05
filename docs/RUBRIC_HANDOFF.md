# Bàn giao chấm Rubric hướng dẫn

Phạm vi phần này gồm cấu trúc lưu phiếu Rubric theo đợt, backend chấm của giảng viên hướng dẫn và kiểm thử liên quan. Căn cứ là các mục S6-01, S6-02 và S6-07 trong kế hoạch User Story, Product Backlog và Sprint Backlog của dự án. Luồng phản biện, khóa, công bố và sinh viên xem điểm do phần tích hợp tiếp theo cung cấp.

## Cài đặt trên cơ sở dữ liệu kiểm thử

1. Tạo CSDL riêng có tên bắt đầu bằng `internship_roles_`.
2. Nhập `database/internship_management_full.sql` rồi nhập `database/migrations/create_rubric_tables.sql` vào CSDL riêng. Nếu dùng bản sao đã có bảng Rubric, đối chiếu `SHOW CREATE TABLE` trước. `CREATE TABLE IF NOT EXISTS` giữ nguyên định nghĩa bảng đang tồn tại.
3. Đặt `INTERNSHIP_TEST_DB` trong PowerShell, sau đó chạy từ thư mục dự án.

   ```powershell
   $env:INTERNSHIP_TEST_DB = 'internship_roles_rubric_qa'
   & C:/xampp/php/php.exe tests/seed_dev.php
   & C:/xampp/php/php.exe tests/test_rubric_supervisor.php
   & C:/xampp/php/php.exe -S 127.0.0.1:8156 -t public public/index.php
   ```

Kiểm thử tạo hồ sơ liên kết với đề tài, đợt, sinh viên, GVHD và GVPB. Dòng cuối in ID phân công. Đăng nhập bằng tài khoản `gv001` của seed và mở `/rubrics/supervisor?assignment_id=<ID>`. Sửa điểm từng tiêu chí rồi lưu để xem tổng được tính lại từ điểm thực nhập.

## Dữ liệu bàn giao cho Trúc

| Bảng | Liên kết và quy ước |
| --- | --- |
| `rubrics` | `period_id` trỏ đến đợt. `form_type` là `supervisor` hoặc `reviewer`. Cần đúng một bản `active` theo cặp đợt và loại phiếu khi bắt đầu chấm. Phiếu cũ tiếp tục dùng `rubric_id` đã lưu. |
| `rubric_criteria` | Gắn với bộ Rubric, có tên, mô tả, thứ tự, trọng số và thang điểm. Tổng trọng số phải đúng 100,00%. Thang điểm lưu với hai chữ số thập phân. Giữ nguyên bộ đã dùng và tạo phiên bản mới khi thay tên, mô tả, trọng số hay thang điểm. |
| `rubric_evaluations` | Một phiếu cho mỗi cặp `assignment_id`, `form_type`. Lưu `evaluator_id`, nhận xét chung, tổng điểm và trạng thái. Dùng `locked_at`, `locked_by` và `published_at` khi thực hiện chuyển trạng thái. |
| `rubric_evaluation_scores` | Một dòng cho mỗi cặp phiếu và tiêu chí. Lưu điểm, nhận xét riêng, `weight_snapshot` và `max_score_snapshot`. Giữ nguyên snapshot khi sửa điểm. |

GVHD phải là `topic_assignments.lecturer_id` và phân công phải ở trạng thái `published`. Quyền GVPB xác định qua `assignment_reviewers`. Khi triển khai khóa/công bố, khóa dòng phân công trước dòng phiếu trong cùng giao dịch để đồng bộ với giao dịch lưu điểm. Sinh viên chỉ đọc phiếu `published` của chính mình. Trước khi thiết kế thay hoặc hủy phân công đã có phiếu, lưu ý FK `fk_rubric_eval_assignment` bảo vệ lịch sử và chặn xóa cứng.

## Hợp đồng View cho Quỳnh

- GET `/rubrics/supervisor?assignment_id=<ID>`. Các biến gồm `assignment` (ID, đợt, sinh viên, giảng viên, tên đề tài), `rubric`, `criteria` (ID, mã, tên, mô tả, trọng số, thang điểm, điểm và nhận xét đã lưu), `evaluation` (có thể rỗng), `editable`, `csrf`, `error` và `success`.
- POST `/rubrics/supervisor`. Gửi `_csrf`, `assignment_id`, `rubric_id`, `scores[criterion_id]`, tùy chọn `criterion_comments[criterion_id]` và `general_comment`. Điểm 0 hợp lệ. Tổng được tính ở backend và chỉ làm tròn một lần đến hai chữ số thập phân.
- POST thành công chuyển hướng về GET. Phiên không có vai trò giảng viên hoặc sai CSRF nhận 403. Phân công ngoài phạm vi nhận 404. Dữ liệu sai hoặc phiếu đã khóa/công bố nhận 422. Có View Tabler tối thiểu cho kiểm tra trực tiếp.

## Phân quyền và nghiệm thu

| Tác nhân | Phiếu hướng dẫn trong phần bàn giao |
| --- | --- |
| Quản trị viên | Không truy cập bằng vai trò quản trị. |
| Trưởng bộ môn | Không truy cập bằng vai trò trưởng bộ môn. Nếu kiêm giảng viên, chỉ chấm phân công do mình hướng dẫn. |
| Giảng viên | Đọc phiếu thuộc phân công hướng dẫn đã công bố. Lưu khi trạng thái cho phép. |
| Sinh viên | Kết quả sau công bố chờ tích hợp. |
| Đại diện doanh nghiệp | Không truy cập phiếu hướng dẫn. |

`tests/test_rubric_supervisor.php` kiểm tra tổng trọng số 99,99% và 100%, điểm 0 và tối đa, dữ liệu trống/sai, tổng và làm tròn, phân công, phiên bản Rubric, hai loại phiếu và từ chối sửa khi đã khóa/công bố. Luồng GVHD → GVPB → khóa → công bố → sinh viên xem kết quả đang chờ các phần phụ thuộc.
