# Chấm điểm theo Rubric

Chức năng dùng chung bốn bảng cho ba loại phiếu: giảng viên hướng dẫn (GVHD), giảng viên phản biện (GVPB) và doanh nghiệp tiếp nhận (`enterprise`, chỉ thực tập). Trưởng bộ môn quản lý bộ tiêu chí, khóa và công bố; Quản trị viên chỉ xem. Người chấm được xác định theo phân công hoặc quan hệ tiếp nhận, không theo người đề xuất đề tài. Hướng dẫn thao tác: [ACCEPTANCE_GUIDE.md](ACCEPTANCE_GUIDE.md).

## Cài đặt

Cấu trúc bốn bảng Rubric nằm trong `database/01_schema.sql`; bộ tiêu chí và phiếu chấm mẫu nằm trong `database/02_seed_data.sql`. Nâng cấp CSDL cũ dùng `database/migrations/upgrade_database.php` (xem trước kế hoạch, sao lưu và kiểm tra trên bản sao trước khi áp dụng).

Chạy kiểm thử trên CSDL riêng có tên bắt đầu bằng `internship_roles_`, đã nạp `database/01_schema.sql`:

```powershell
$env:INTERNSHIP_TEST_DB = 'internship_roles_rubric_qa'
& C:/xampp/php/php.exe tests/seed_dev.php
& C:/xampp/php/php.exe tests/test_rubric_supervisor.php
& C:/xampp/php/php.exe -S 127.0.0.1:8156 -t public public/index.php
```

Bộ kiểm thử tự tạo đợt, đề tài, sinh viên, GVHD, GVPB và phân công. Dòng cuối in ID phân công. Đăng nhập bằng `gv001` của seed, mở `/rubrics/supervisor?assignment_id=<ID>`, sửa điểm rồi lưu để xem tổng được tính lại.

Bộ tiêu chí đề xuất cho các đợt hiện tại nằm ở `tests/seeds/rubric_proposal.php`, dùng làm nguồn của dữ liệu khởi tạo.

## Dữ liệu

| Bảng | Quy ước |
| --- | --- |
| `rubrics` | `period_id` trỏ đến đợt. `form_type` là `supervisor`, `reviewer` hoặc `enterprise`. Mỗi cặp đợt và loại phiếu cần đúng một bản `active` khi bắt đầu chấm. Phiếu đã tạo tiếp tục dùng `rubric_id` đã lưu. |
| `rubric_criteria` | Thuộc một bộ Rubric, gồm mã, tên, mô tả, thứ tự, trọng số và thang điểm. Tổng trọng số phải đúng 100,00%. Khi đổi tên, mô tả, trọng số hay thang điểm của bộ đã được dùng, tạo phiên bản Rubric mới thay vì sửa bộ cũ. |
| `rubric_evaluations` | Một phiếu cho mỗi cặp `assignment_id`, `form_type`. Lưu `evaluator_id`, nhận xét chung, tổng điểm và trạng thái `draft`, `submitted`, `locked`, `published`. `locked_at`, `locked_by`, `published_at` ghi nhận chuyển trạng thái. |
| `rubric_evaluation_scores` | Một dòng cho mỗi cặp phiếu và tiêu chí, gồm điểm, nhận xét riêng, `weight_snapshot` và `max_score_snapshot`. Snapshot giữ nguyên khi sửa điểm. |

Tổng điểm bằng Σ(điểm × trọng số) / 100, tính ở backend và làm tròn một lần đến hai chữ số thập phân. FK `fk_rubric_eval_assignment` chặn xóa cứng phân công đã có phiếu.

## Route phiếu GVHD

- GET `/rubrics/supervisor?assignment_id=<ID>`. View nhận `assignment` (ID, đợt, sinh viên, giảng viên, tên đề tài), `rubric`, `criteria` (ID, mã, tên, mô tả, trọng số, thang điểm, điểm và nhận xét đã lưu), `evaluation` (có thể rỗng), `editable`, `csrf`, `error`, `success`.
- POST `/rubrics/supervisor` (tương tự `/rubrics/reviewer`, `/rubrics/enterprise`). Gửi `_csrf`, `assignment_id`, `rubric_id`, `scores[criterion_id]`, tùy chọn `criterion_comments[criterion_id]` và `general_comment`. `action=draft` cho phép thiếu điểm; `action=complete` yêu cầu đủ mọi tiêu chí. Điểm 0 hợp lệ. Lưu nháp vẫn kiểm tra thang điểm và tiêu chí lạ.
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
- **Khóa và công bố:** TBM chuyển `submitted → locked → published`, ghi `locked_at`, `locked_by`, `published_at`. Trong cùng giao dịch, khóa dòng phân công trước dòng phiếu để đồng bộ với giao dịch lưu điểm. Phiếu DN không bắt buộc theo cơ chế hiện tại; nếu đã lập thì phải hoàn thành và được khóa/công bố cùng hai phiếu GV. Không thêm phiếu DN sau khi đã khóa/công bố kết quả.
- **Kết quả của sinh viên:** chỉ đọc phiếu `published` của chính sinh viên. Báo cáo thống kê `results` chỉ hiển thị điểm sau công bố.
- **Thay hoặc hủy phân công đã có phiếu:** giữ lịch sử; không xóa cứng phân công.

## Kiểm thử

`tests/test_rubric_supervisor.php`, `test_reviewer_evaluation.php`, `test_rubric_results.php` và `test_rubric_workflow.php` kiểm tra trọng số 100%, điểm 0/tối đa/sai, làm tròn, phạm vi, phiên bản, ba loại phiếu, nháp/hoàn thành/khóa/công bố và SV chỉ xem sau công bố. Bộ workflow hiện có 37 kiểm tra đạt. Luồng này cũng đã nghiệm thu trực tiếp trên bản sao với hồ sơ SV22021/TT2627-HK1B.

Điểm tổng hợp hiện dùng `RubricEvaluation::finalScore`: 50% GVHD + 50% GVPB, làm tròn nửa lên đến hai chữ số. Điểm DN công bố và hiển thị riêng, chưa cộng vào tổng. Không có căn cứ trong tài liệu đã đối chiếu để tự đặt tỷ trọng khác. Thay công thức hoặc bắt buộc phiếu DN cần quyết định nghiệp vụ trước.
