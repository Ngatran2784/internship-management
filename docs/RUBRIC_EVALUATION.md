# Chấm điểm theo Rubric

Chức năng lưu bộ tiêu chí Rubric theo đợt và loại phiếu, cho giảng viên hướng dẫn (GVHD) chấm phiếu của sinh viên mình hướng dẫn, đồng thời giữ lịch sử điểm khi bộ tiêu chí thay đổi. Phiếu của giảng viên phản biện (GVPB), khóa phiếu, công bố điểm và màn hình kết quả của sinh viên dùng chung cấu trúc dữ liệu này và được mô tả ở mục Điều kiện tích hợp.

## Cài đặt

Cấu trúc nằm trong `database/migrations/create_rubric_tables.sql`. Migration chỉ dùng `CREATE TABLE IF NOT EXISTS`, không xóa hay sửa bảng đang có. Nếu CSDL đã có bảng Rubric, đối chiếu `SHOW CREATE TABLE` trước khi nhập.

Chạy kiểm thử trên CSDL riêng có tên bắt đầu bằng `internship_roles_`, đã nạp `database/internship_management_full.sql` và migration Rubric:

```powershell
$env:INTERNSHIP_TEST_DB = 'internship_roles_rubric_qa'
& C:/xampp/php/php.exe tests/seed_dev.php
& C:/xampp/php/php.exe tests/test_rubric_supervisor.php
& C:/xampp/php/php.exe -S 127.0.0.1:8156 -t public public/index.php
```

Bộ kiểm thử tự tạo đợt, đề tài, sinh viên, GVHD, GVPB và phân công. Dòng cuối in ID phân công. Đăng nhập bằng `gv001` của seed, mở `/rubrics/supervisor?assignment_id=<ID>`, sửa điểm rồi lưu để xem tổng được tính lại.

Bộ tiêu chí đề xuất cho các đợt hiện tại nằm ở `database/seeds/rubric_proposal.php`. Chỉ nạp sau khi Bộ môn chốt, bằng `database/seeds/core_operational_data.php --with-rubric`.

## Dữ liệu

| Bảng | Quy ước |
| --- | --- |
| `rubrics` | `period_id` trỏ đến đợt. `form_type` là `supervisor` (GVHD) hoặc `reviewer` (GVPB). Mỗi cặp đợt và loại phiếu cần đúng một bản `active` khi bắt đầu chấm. Phiếu đã tạo tiếp tục dùng `rubric_id` đã lưu. |
| `rubric_criteria` | Thuộc một bộ Rubric, gồm mã, tên, mô tả, thứ tự, trọng số và thang điểm. Tổng trọng số phải đúng 100,00%. Khi đổi tên, mô tả, trọng số hay thang điểm của bộ đã được dùng, tạo phiên bản Rubric mới thay vì sửa bộ cũ. |
| `rubric_evaluations` | Một phiếu cho mỗi cặp `assignment_id`, `form_type`. Lưu `evaluator_id`, nhận xét chung, tổng điểm và trạng thái `draft`, `submitted`, `locked`, `published`. `locked_at`, `locked_by`, `published_at` ghi nhận chuyển trạng thái. |
| `rubric_evaluation_scores` | Một dòng cho mỗi cặp phiếu và tiêu chí, gồm điểm, nhận xét riêng, `weight_snapshot` và `max_score_snapshot`. Snapshot giữ nguyên khi sửa điểm. |

Tổng điểm bằng Σ(điểm × trọng số) / 100, tính ở backend và làm tròn một lần đến hai chữ số thập phân. FK `fk_rubric_eval_assignment` chặn xóa cứng phân công đã có phiếu.

## Route phiếu GVHD

- GET `/rubrics/supervisor?assignment_id=<ID>`. View nhận `assignment` (ID, đợt, sinh viên, giảng viên, tên đề tài), `rubric`, `criteria` (ID, mã, tên, mô tả, trọng số, thang điểm, điểm và nhận xét đã lưu), `evaluation` (có thể rỗng), `editable`, `csrf`, `error`, `success`.
- POST `/rubrics/supervisor`. Gửi `_csrf`, `assignment_id`, `rubric_id`, `scores[criterion_id]`, tùy chọn `criterion_comments[criterion_id]` và `general_comment`. Điểm 0 hợp lệ; phiếu phải có đủ điểm cho mọi tiêu chí của bộ đang áp dụng.
- Lưu thành công chuyển hướng về GET. Thiếu vai trò giảng viên hoặc sai CSRF trả 403. Phân công ngoài phạm vi trả 404. Dữ liệu sai, chưa có Rubric đang áp dụng, hoặc phiếu đã khóa/công bố trả 422.

## Phân quyền

| Vai trò | Phiếu GVHD |
| --- | --- |
| Quản trị viên | Không truy cập bằng vai trò quản trị. |
| Trưởng bộ môn | Không truy cập bằng vai trò trưởng bộ môn. Nếu kiêm giảng viên, chỉ chấm phân công do mình hướng dẫn. |
| Giảng viên | Đọc và lưu phiếu của phân công đã công bố mà mình là `topic_assignments.lecturer_id`, khi phiếu ở `draft` hoặc `submitted`. |
| Sinh viên | Chỉ đọc phiếu `published` của chính mình (thuộc phần công bố kết quả). |
| Đại diện doanh nghiệp | Không truy cập. |

## Điều kiện tích hợp

- **Phiếu GVPB:** quyền chấm xác định qua `assignment_reviewers` (gán tại `/assignments/reviewer`). Dùng bộ Rubric `reviewer` đang áp dụng của đợt và cùng quy tắc tính tổng, snapshot như phiếu GVHD.
- **Khóa và công bố:** chuyển `submitted → locked → published`, ghi `locked_at`, `locked_by`, `published_at`. Trong cùng giao dịch, khóa dòng phân công trước dòng phiếu để đồng bộ với giao dịch lưu điểm.
- **Kết quả của sinh viên:** chỉ đọc phiếu `published` của chính sinh viên. Báo cáo thống kê `results` chỉ hiển thị điểm sau công bố.
- **Thay hoặc hủy phân công đã có phiếu:** giữ lịch sử; không xóa cứng phân công.

## Kiểm thử

`tests/test_rubric_supervisor.php` kiểm tra tổng trọng số 99,99% và 100%, điểm 0 và tối đa, dữ liệu trống hoặc sai, tổng và làm tròn, phạm vi phân công, phiên bản Rubric, tách hai loại phiếu và từ chối sửa khi đã khóa hoặc công bố. Luồng GVHD → GVPB → khóa → công bố → sinh viên xem kết quả được kiểm thử khi các bước tích hợp ở trên hoàn tất.
