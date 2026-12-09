# Bàn giao Frontend Sprint 6–7

## Phạm vi và kết luận

- Nhánh hiện tại: `quynh-sprint6-7`. Nhánh `origin/feature/enterprise-statistics` chỉ được đọc để đối chiếu; chưa checkout, merge hoặc chạy migration.
- Không sửa database, tạo dữ liệu kiểm thử, đổi mật khẩu, commit hoặc push.
- Các View đã có thể bàn giao để review/tích hợp có điều kiện. Chưa đủ căn cứ nghiệm thu chức năng vì phần lớn route chưa được tích hợp và chưa có kiểm thử trình duyệt.
- Không dùng dữ liệu hardcode để kết luận chức năng đã chạy. Danh sách rỗng trong View là trạng thái dự phòng, không phải dữ liệu mẫu.

## Trạng thái theo nhiệm vụ

| Mã | Phần đã có | Trạng thái thực tế | Còn thiếu |
|---|---|---|---|
| S6-05 | Phiếu GVHD dùng rubric; hiển thị tiêu chí, trọng số, giới hạn điểm, nhận xét, tổng điểm từ Backend, trạng thái chỉ đọc; có CSRF và giữ dữ liệu/lỗi trả về. Link đi từ danh sách sinh viên được giao. | 🟢 Có code và route Backend GVHD trên nhánh hiện tại; chưa kiểm thử chức năng thực tế. | Database hiện tại thiếu các bảng rubric và phân công phản biện; không có CSDL test riêng đã xác nhận an toàn. Cần tích hợp migration và chạy test/browser trên CSDL riêng. |
| S6-06 | Có View danh sách/chi tiết hồ sơ phản biện, phiếu GVPB, quản lý kết quả, kết quả sinh viên. Các nút khóa/công bố/điều hướng được điều kiện hóa theo quyền và route Backend truyền vào. Điểm `0` được phân biệt với chưa có điểm. | 🟠 Frontend mới có; đang chờ Backend của Trúc. | Chưa có route/controller/model cho các trang và hành động này trong nhánh hiện tại; chưa xác nhận công thức điểm tổng hợp và quy trình khóa/công bố. |
| S7-04 | Có View CRUD doanh nghiệp, vị trí và tiếp nhận; có CSRF field, hiển thị validation/old input, trạng thái, chỉ tiêu/đã nhận/còn trống. Các trường và trạng thái phù hợp với Model/migration ở nhánh remote. | 🟠 Frontend mới có; đang chờ Backend của Nga. | Cả nhánh hiện tại và `origin/feature/enterprise-statistics` chưa có Controller/route giao diện doanh nghiệp, vị trí, tiếp nhận. Chưa thể nối hoặc kiểm thử luồng giao diện. |
| S7-05 | Dashboard có bộ lọc, bảng/biểu đồ, tải lại dữ liệu, trạng thái rỗng/lỗi/chờ phụ thuộc và link xuất Excel giữ bộ lọc. View khớp contract `StatisticsController`/`StatisticsService` trên nhánh remote. | 🟢 View và Backend tham chiếu đã có, nhưng Backend chưa tích hợp vào nhánh hiện tại; chưa kiểm thử thực tế. | Cần Nga bàn giao/tích hợp route và service; sau đó kiểm tra quyền, JSON, Excel và các trạng thái trên CSDL phù hợp. |

`🟢` chỉ xác nhận có code, không có nghĩa đã nghiệm thu. Không có nhiệm vụ nào trong bảng được đánh dấu “hoàn thành và đã kiểm thử”.

## Route và hợp đồng dữ liệu

### Đang có trên `quynh-sprint6-7`

- `GET /assignments/my-students`: danh sách sinh viên GVHD.
- `GET /rubrics/supervisor?assignment_id=<id>` và `POST /rubrics/supervisor`: do `RubricEvaluationController` xử lý; yêu cầu vai trò `lecturer`, kiểm tra quyền phân công và CSRF.
- POST dùng `_csrf`, `assignment_id`, `rubric_id`, `scores[<criterion_id>]`, `criterion_comments[<criterion_id>]`, `general_comment`.
- View `rubrics/supervisor` nhận `assignment`, `rubric`, `criteria`, `evaluation`, `editable`, `error`, `success`, `csrf`. Model không cho chấm phân công chưa công bố, sai rubric, thiếu/thừa tiêu chí, điểm ngoài thang hoặc phiếu đã khóa/công bố; tổng điểm được tính ở Backend.
- Danh sách sinh viên đã có action chấm GVHD cho phân công đã công bố. `/rubrics/supervisor` được ánh xạ về mục menu “Sinh viên được giao” để menu active đúng mà không tạo mục trùng.

### S6-06 đang chờ Backend của Trúc

Các tên route bên dưới **chưa được đăng ký**; không coi đây là route đã triển khai:

- Danh sách hồ sơ cần Controller cung cấp `dossiers`, `periods`, `filters`, `pagination`, `listPath`, `detailPath`, `evaluatePath`, `error`, `success`.
- Chi tiết hồ sơ cần `dossier`, `reports`, `evaluation`, `canEvaluate`, `evaluateUrl`, `backPath`, lỗi/thành công. URL xem/tải báo cáo chỉ truyền khi có route hợp lệ.
- Phiếu GVPB dùng chung `_evaluation_form.php`; cần Backend truyền rubric loại `reviewer`, assignment/criteria/evaluation, trạng thái khóa, quyền sửa, CSRF và `actionPath` POST hợp lệ. View hiện khóa thao tác nếu thiếu `actionPath`.
- Quản lý kết quả cần `results`, `periods`, `filters`, các route sửa phiếu/khóa/công bố; chỉ hiện hành động khi Backend truyền route và quyền tương ứng.
- Kết quả sinh viên cần `periods`, `selectedPeriodId`, `assignment`, `isPublished`, `publishedResult`, `filterPath`. Khi chưa công bố, View không render điểm hoặc nhận xét.
- Backend cần chốt quyền từng action, các chuyển trạng thái hợp lệ, CSRF cho mọi POST, điểm tổng hợp và dữ liệu được phép công bố. Nhánh hiện tại chưa có route cho các luồng này.

### S7-04 đang chờ Backend của Nga

Nhánh `origin/feature/enterprise-statistics` có `Enterprise`, `InternshipPosition`, `PositionPlacement`, migration và tài liệu nghiệp vụ, nhưng chỉ có `StatisticsController` trong nhóm Controller liên quan. Không tìm thấy route/Controller giao diện doanh nghiệp, vị trí hoặc tiếp nhận trên nhánh đó hay nhánh hiện tại.

Các hợp đồng View đang chờ Controller ánh xạ:

- Doanh nghiệp: danh sách nhận `enterprises`, `filters`, CSRF/quyền và các path `listPath`, `createPath`, `detailPath`, `editPath`, `statusAction`. Form nhận `enterprise`, `old`, `errors`, `actionPath`, `canSubmit`, `csrf`. Chi tiết nhận `enterprise`, `representatives`, `positions`, `availableUsers` và path/quyền quản lý đại diện.
- Vị trí: danh sách nhận `positions`, `periods`, `enterprises`, `filters`, quyền và path tạo/xem/sửa/chuyển trạng thái/tiếp nhận. Model remote trả các trường `capacity`, `occupied`, `remaining`, `enterprise_status`, `period_status`, cùng thông tin doanh nghiệp/đợt/đề tài/mentor.
- Form vị trí nhận `position`, `old`, `errors`, `enterprises`, `periods`, `csrf`, `actionPath`, `canSubmit`. View ngăn gửi form nếu thiếu action hoặc vị trí đã `inactive`.
- Tiếp nhận nhận `positions`, `selectedPosition`, `assignableStudents`, `history`, `moveTargets`, CSRF/quyền và `selectPath`, `placeAction`, `endAction`, `moveAction`. Model remote cung cấp lịch sử có `student_code`, `student_name`, trạng thái và thông tin vị trí/phân công.
- Backend phải dựng scope từ phiên đăng nhập; theo tài liệu remote, admin/trưởng bộ môn xem toàn bộ, đại diện doanh nghiệp chỉ thao tác doanh nghiệp mình đại diện; giảng viên hiện chưa có màn hình quản lý, sinh viên không có quyền. Mọi POST phải kiểm tra CSRF và phạm vi doanh nghiệp.

Các trạng thái nghiệp vụ trong tài liệu/Model remote:

- Doanh nghiệp: `active`, `inactive`.
- Vị trí: `draft → open/inactive`, `open → closed/inactive`, `closed → open/inactive`, `inactive` chỉ đọc. Mở vị trí cần doanh nghiệp active và đợt chưa đóng.
- Tiếp nhận: `active`, `completed`, `withdrawn`, `cancelled`; chỉ `active` và `completed` chiếm chỉ tiêu. Không được giảm chỉ tiêu dưới số đã chiếm.

### S7-05 đối chiếu với `origin/feature/enterprise-statistics`

Backend remote đăng ký:

- `GET /statistics?report=&period_id=&enterprise_id=`: render View với `reports`, `report`, `data`, `error`, `options` (`periods`, `enterprises`) và `query` (`period_id`, `enterprise_id`).
- `GET /statistics/data?report=&period_id=&enterprise_id=`: JSON thành công là `ok`, `report`, `title`, `state`, `filters`, `columns`, `rows`, `summary`, `notes`, `definitions`, `generated_at`; lỗi là `ok:false,error`.
- `GET /statistics/export?...`: `.xlsx`, dùng cùng tham số lọc/phạm vi với API dữ liệu.
- `report` hỗ trợ `students`, `topics`, `positions`, `submissions`, `results`. `state` gồm `ready`, `empty`, `pending_dependency`; `null` khác `0`.
- Quyền remote: admin/trưởng bộ môn xem toàn bộ; giảng viên và doanh nghiệp theo phạm vi của mình; sinh viên bị từ chối. Quyền luôn do Backend dựng từ phiên đăng nhập.

`statistics/index.php` khớp các biến, query, trạng thái và trường JSON kể trên. Tuy nhiên các route này chưa có trong `public/index.php` của nhánh hiện tại; chưa thể xác nhận khi tích hợp. Báo cáo `positions` phụ thuộc migration doanh nghiệp/vị trí; `results` phụ thuộc bảng rubric và phiếu đã công bố.

Migration liên quan:

- S6: `database/migrations/create_assignment_reviewers.sql` và `database/migrations/create_rubric_tables.sql` có trong nhánh hiện tại; chưa chạy trên database đang dùng.
- S7: `database/migrations/create_enterprise_positions.sql` có trên nhánh remote `origin/feature/enterprise-statistics`, chưa tích hợp/chạy.
- Không chạy migration trong công việc này.

## Kiểm thử và minh chứng

- Đã đọc `tests/test_rubric_supervisor.php`. Test ghi dữ liệu vào users/đợt/đề tài/phân công/reviewer/rubric/phiếu, cập nhật trạng thái và không cleanup toàn bộ dữ liệu; do đó không chạy trên database đang dùng.
- Truy vấn chỉ đọc trước đó cho thấy cấu hình local dùng database `internship_management_preview`; có dữ liệu phân công của `gv001` nhưng thiếu các bảng `assignment_reviewers`, `rubrics`, `rubric_criteria`, `rubric_evaluations`, `rubric_evaluation_scores`. Kiểm thử GVHD thực tế: **BLOCKED**; chưa xác nhận rubric hay điểm phân công có thể dùng.
- Chưa kiểm thử điểm hợp lệ/âm/vượt thang/bỏ trống, tổng điểm, khóa phiếu hoặc quyền trên browser. Chưa chạy test S7 hay test HTTP; không merge Backend remote và không có database test riêng được xác nhận an toàn.
- Đã chạy PHP lint trên toàn bộ `app/Views/**/*.php`: không có lỗi cú pháp. `git diff --check` không phát hiện whitespace error; còn cảnh báo line ending LF/CRLF tại `rubrics/supervisor.php`. Lint chỉ xác nhận cú pháp, không xác nhận nghiệp vụ hoặc responsive.
- Không có ảnh Q1–Q13 được tìm thấy trong repository; Q1–Q13 hiện đều thiếu bằng chứng lưu trong repo. Không thể xác nhận ảnh nằm ngoài repo.
- Không có nội dung Trello hoặc lịch sử cập nhật Trello trong repository; cần thành viên cập nhật Trello sau review/tích hợp.
- Các View dùng layout/classes Tabler Bootstrap 5 và nhận diện VinhUni sẵn có. Responsive, màu sắc và hành vi thực tế chưa được xác nhận bằng browser.

## Danh sách file

### View mới (18 file)

- `app/Views/enterprises/_form.php`
- `app/Views/enterprises/create.php`
- `app/Views/enterprises/edit.php`
- `app/Views/enterprises/index.php`
- `app/Views/enterprises/show.php`
- `app/Views/positions/_form.php`
- `app/Views/positions/create.php`
- `app/Views/positions/edit.php`
- `app/Views/positions/index.php`
- `app/Views/positions/show.php`
- `app/Views/placements/index.php`
- `app/Views/rubrics/_evaluation_form.php`
- `app/Views/rubrics/reviewer.php`
- `app/Views/rubrics/reviewer_dossiers.php`
- `app/Views/rubrics/reviewer_dossier_detail.php`
- `app/Views/rubrics/results.php`
- `app/Views/rubrics/student_result.php`
- `app/Views/statistics/index.php`

### View tracked đã chỉnh sửa (3 file)

- `app/Views/assignments/supervisor_students.php`: thêm action mở phiếu GVHD cho phân công đã công bố và trạng thái chờ phản biện.
- `app/Views/rubrics/supervisor.php`: chuyển sang biểu mẫu dùng chung GVHD.
- `app/Views/layouts/sidebar.php`: ánh xạ `/rubrics/supervisor` vào mục “Sinh viên được giao” để giữ active state, không thêm link tới route chưa tồn tại.

### Điều chỉnh bổ sung trong lượt này trên View mới

- `app/Views/rubrics/reviewer.php` và `app/Views/rubrics/_evaluation_form.php`: vô hiệu hóa chỉnh sửa/Gửi phiếu GVPB nếu Backend chưa truyền `actionPath`; tránh form dẫn tới route chưa có.
- `app/Views/enterprises/index.php`: chỉ hiển thị số đại diện hoạt động mà `Enterprise::list()` thực sự trả về; không phụ thuộc trường tên đại diện chính không có trong contract Model.

### Tài liệu và file ngoài phạm vi

- `docs/QUYNH_S6_S7_HANDOFF.md`: tài liệu bàn giao này.
- `internship_management (1).sql` đang là file untracked trong worktree, không được tạo hoặc chỉnh sửa trong lượt này; chứa dump database và không nên đưa vào commit khi chưa rà soát/làm sạch.

## Checklist cập nhật Trello

- [ ] **S6-05:** Ghi nhận UI GVHD; chưa nghiệm thu. Chỉ cập nhật hoàn thành sau khi có schema test an toàn, test controller/model và test browser cho validation, điểm 0, tổng điểm, khóa và quyền.
- [ ] **S6-06:** Chuyển phần UI thành “Frontend có sẵn / chờ Backend Trúc”; ghi rõ routes, biến View, quyền, trạng thái và công thức tổng hợp cần bàn giao.
- [ ] **S7-04:** Chuyển phần UI thành “Frontend có sẵn / chờ Backend Nga”; bổ sung Controller/routes, CSRF, scope, thao tác CRUD/chuyển trạng thái/tiếp nhận và kết quả kiểm thử tích hợp.
- [ ] **S7-05:** Ghi nhận View khớp contract backend remote nhưng chưa tích hợp vào nhánh; cần review/mời tích hợp, chạy kiểm thử JSON, filter, empty/pending/error và Excel.
- [ ] Đính kèm ảnh minh chứng Q1–Q13 sau khi kiểm thử thực tế; không dùng ảnh mock hoặc ảnh giao diện chưa có dữ liệu Backend để đánh dấu hoàn thành.
