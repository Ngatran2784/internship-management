# Doanh nghiệp, vị trí thực tập và thống kê

Tài liệu kỹ thuật cho phần dữ liệu doanh nghiệp/vị trí thực tập, thống kê và xuất Excel: cấu trúc dữ liệu, quy tắc nghiệp vụ, API cho tầng giao diện và các ca kiểm thử tích hợp.

## 1. Cài đặt cơ sở dữ liệu

Thứ tự nhập khi cài mới: `database/01_schema.sql` rồi `database/02_seed_data.sql` (đã gồm Rubric, doanh nghiệp, vị trí thực tập và tiếp nhận). Trên CSDL đang dùng, sao lưu ra ngoài dự án rồi chạy `database/migrations/upgrade_database.php --apply --confirm-main-db`; công cụ chỉ thêm bảng, cột, chỉ mục còn thiếu, giữ nguyên ID, dữ liệu và quan hệ hiện có.

```powershell
& C:/xampp/mysql/bin/mysqldump.exe -u root --single-transaction internship_management > C:/xampp/backups/CNPM/internship-management/<ngày>/internship_management.sql
& C:/xampp/php/php.exe database/migrations/upgrade_database.php
```

Sao lưu nằm ngoài dự án nên không bị đưa lên GitHub. `database/backup*` đã có trong `.gitignore`. Migration chỉ phụ thuộc `users`, `internship_periods`, `topics`, `topic_assignments`.

## 2. Mô hình dữ liệu

Đề tài và vị trí là hai khái niệm khác nhau:

- **Đề tài** (`topics`): nội dung học thuật, đi qua luồng đề xuất → duyệt → nguyện vọng → phân công (`topic_assignments`).
- **Vị trí thực tập** (`internship_positions`): chỗ tiếp nhận do doanh nghiệp đưa ra trong một đợt, có yêu cầu và chỉ tiêu. Một vị trí gắn tối đa một đề tài thực tập cùng đợt (`topic_id`, tùy chọn, duy nhất).
- **Tiếp nhận** (`position_placements`): gắn một phân công đã có với một vị trí. Phân công vẫn là nguồn sự thật về sinh viên, đề tài và GVHD; tiếp nhận chỉ thêm "đang thực tập ở đâu".

| Bảng | Trường chính | Ràng buộc |
| --- | --- | --- |
| `enterprises` | `code`, `name`, `tax_code`, `industry`, `address`, `website`, `contact_email`, `contact_phone`, `description`, `status` (`active`/`inactive`), `created_by` | UNIQUE `code`, UNIQUE `tax_code` (cho phép NULL) |
| `enterprise_representatives` | `enterprise_id`, `user_id`, `job_title`, `is_primary`, `status`, `started_at`, `ended_at` | UNIQUE (`enterprise_id`,`user_id`); cột sinh `active_user_key` + UNIQUE: một tài khoản chỉ đại diện **một** doanh nghiệp đang hoạt động |
| `internship_positions` | `enterprise_id`, `period_id`, `topic_id`, `code`, `title`, `description`, `requirements`, `work_location`, `work_mode` (`onsite`/`remote`/`hybrid`), `capacity`, `mentor_user_id`, `status`, `opened_at`, `closed_at` | UNIQUE (`period_id`,`code`), UNIQUE `topic_id`, CHECK `capacity` 1..500 |
| `position_placements` | `position_id`, `assignment_id`, `status` (`active`/`completed`/`withdrawn`/`cancelled`), `note`, `end_reason`, `started_at`, `ended_at`, `created_by`, `ended_by` | Cột sinh `active_assignment_key` + UNIQUE: mỗi phân công tối đa **một** tiếp nhận `active`; CHECK `ended_at >= started_at` |

Mọi khóa ngoại tới dữ liệu nghiệp vụ là `ON DELETE RESTRICT`: không xóa cứng doanh nghiệp, vị trí hoặc phân công đã có lịch sử. Cột gốc của cột sinh dùng `ON UPDATE RESTRICT` để tương thích MySQL 8.

### Quy tắc nghiệp vụ

- Vị trí chỉ thuộc đợt loại `internship`; không tạo vị trí mới trong đợt `closed`.
- Người hướng dẫn tại doanh nghiệp (`mentor_user_id`) phải là đại diện đang hoạt động của chính doanh nghiệp đó.
- Đại diện phải là tài khoản đang hoạt động có vai trò `enterprise`.
- Trạng thái vị trí:

  | Từ | Được chuyển sang |
  | --- | --- |
  | `draft` | `open`, `inactive` |
  | `open` | `closed`, `inactive` |
  | `closed` | `open`, `inactive` |
  | `inactive` | (trạng thái cuối, chỉ đọc) |

  Mở (`open`) yêu cầu doanh nghiệp `active` và đợt chưa `closed`.
- Chỉ tiêu: `occupied = active + completed`. `remaining = capacity - occupied`. Không cho giảm `capacity` dưới `occupied`. `withdrawn`/`cancelled` giải phóng chỉ tiêu.
- Tiếp nhận hợp lệ khi: vị trí `open`, doanh nghiệp `active`, còn chỉ tiêu, phân công cùng đợt và không `cancelled`, và nếu vị trí gắn đề tài thì phân công phải thuộc đề tài đó. Dòng vị trí được khóa `FOR UPDATE` trong giao dịch để hai yêu cầu đồng thời không vượt chỉ tiêu.
- Ngừng hợp tác (`enterprises.status = inactive`) hoặc vị trí `inactive` không xóa tiếp nhận đang có; chỉ chặn mở vị trí và tiếp nhận mới.

## 3. Model dùng chung

Các Model nhận `PDO` qua hàm dựng: `new Enterprise(Database::getConnection())`. Lỗi nghiệp vụ ném `DomainException` với thông điệp tiếng Việt hiển thị được; lỗi CSDL khác ném `PDOException`.

### `App\Models\Enterprise`

| Phương thức | Tham số | Trả về |
| --- | --- | --- |
| `validate(array $input, ?int $currentId)` | dữ liệu form | `[array $data, array $errors]` (lỗi theo trường) |
| `create(array $input, ?int $actorId)` | | `int` ID mới |
| `update(int $id, array $input)` | | `void` |
| `setStatus(int $id, string $status)` | `active`/`inactive` | `void` |
| `find(int $id)` | | `?array` |
| `list(array $filters)` | `status`, `keyword`, `ids` (int[] giới hạn phạm vi) | danh sách kèm `position_count`, `active_representative_count` |
| `addRepresentative(int $enterpriseId, int $userId, ?string $jobTitle, bool $isPrimary)` | | `void`; kích hoạt lại liên kết cũ nếu có |
| `endRepresentative(int $enterpriseId, int $userId)` | | `void`; giữ bản ghi lịch sử |
| `representatives(int $enterpriseId, bool $includeInactive = false)` | | danh sách kèm `username`, `full_name`, `email`, `phone` |
| `enterpriseIdsForUser(int $userId)` | | `int[]` doanh nghiệp đang đại diện |
| `isRepresentative(int $enterpriseId, int $userId)` | | `bool` |

### `App\Models\InternshipPosition`

| Phương thức | Ghi chú |
| --- | --- |
| `validate(array $input, ?array $current)` | Khi cập nhật, `enterprise_id`/`period_id` lấy từ bản ghi cũ (không đổi chủ/đợt) |
| `create(array $input, ?int $actorId): int` | Tạo ở trạng thái `draft` |
| `update(int $id, array $input): void` | Từ chối vị trí `inactive` và chỉ tiêu nhỏ hơn số đã nhận |
| `transition(int $id, string $to): void` | Theo bảng chuyển trạng thái; ghi `opened_at`/`closed_at` |
| `canTransition(string $from, string $to): bool` | Dùng để ẩn/hiện nút trên giao diện |
| `find(int $id): ?array`, `list(array $filters): array` | Bộ lọc `id`, `period_id`, `enterprise_id`, `status`, `keyword`, `enterprise_ids`, `only_open_with_slots`. Mỗi dòng có `enterprise_name`, `period_code`, `topic_name`, `mentor_name`, `capacity`, `occupied`, `remaining`, `active_count`, `completed_count` |
| `occupiedCount(int $positionId): int` | |

Hằng số: `STATUSES`, `TRANSITIONS`, `WORK_MODES`, `MAX_CAPACITY`, `OCCUPYING_PLACEMENT_STATUSES`.

### `App\Models\PositionPlacement`

| Phương thức | Ghi chú |
| --- | --- |
| `place(int $positionId, int $assignmentId, ?int $actorId, ?string $note): int` | Kiểm tra đầy đủ quy tắc tiếp nhận trong giao dịch |
| `end(int $placementId, string $status, ?int $actorId, ?string $reason): void` | `status` ∈ `completed`, `withdrawn`, `cancelled` |
| `move(int $assignmentId, int $newPositionId, ?int $actorId, ?string $reason): int` | Bản ghi cũ thành `withdrawn` và tạo tiếp nhận mới trong cùng giao dịch |
| `currentForAssignment(int $assignmentId): ?array` | Tiếp nhận `active` hiện tại |
| `history(array $filters): array` | Bộ lọc `assignment_id`, `student_id`, `position_id`, `enterprise_id`, `period_id`, `status`, `enterprise_ids` |
| `assignableForPosition(int $positionId): array` | Phân công trong đợt chưa có vị trí đang hoạt động (đúng đề tài nếu vị trí gắn đề tài) |

## 4. Phân quyền và phạm vi

| Vai trò | Doanh nghiệp/vị trí | Thống kê |
| --- | --- | --- |
| Quản trị viên, Trưởng bộ môn | Toàn bộ | Toàn bộ các báo cáo |
| Giảng viên | (chưa có màn hình) | Phân công mình hướng dẫn, đề tài mình đề xuất. Không xem báo cáo vị trí |
| Đại diện doanh nghiệp | Doanh nghiệp trả về từ `Enterprise::enterpriseIdsForUser()` | Phân công có tiếp nhận tại doanh nghiệp mình, đề tài thực tập do mình đề xuất, đề tài gắn vị trí của mình. Không xem điểm |
| Sinh viên | Không | Không (403) |

Người có nhiều vai trò nhận hợp các phạm vi. Phạm vi luôn dựng từ phiên đăng nhập, không lấy từ tham số gửi lên.

Các màn hình theo dõi của Đại diện doanh nghiệp (danh sách sinh viên, tiến độ, nhật ký, báo cáo và nhận xét) dùng `App\Models\EnterpriseAccess`. Một phân công thuộc phạm vi khi đã công bố, đề tài và đợt là loại thực tập, và sinh viên có tiếp nhận `active` hoặc `completed` tại vị trí của doanh nghiệp đang hợp tác, mà tài khoản là đại diện `active` (quan hệ doanh nghiệp → vị trí → sinh viên được tiếp nhận). Người đề xuất đề tài (`topics.proposer_id`) không còn cấp quyền: doanh nghiệp không đề xuất/tạo/sửa/gửi duyệt đề tài; dữ liệu đề tài cũ do doanh nghiệp đề xuất vẫn được giữ nguyên làm lịch sử.

Tiếp nhận `withdrawn`/`cancelled`, đại diện đã kết thúc hoặc doanh nghiệp ngừng hợp tác đều mất quyền xem. Danh sách dùng `EnterpriseAccess::placementCondition()`; trang chi tiết dùng `EnterpriseAccess::canAccessAssignment()`.

Màn hình quản lý doanh nghiệp/vị trí/tiếp nhận cần:

- `AuthController::requireRole(...)` ở đầu mỗi action và `AuthController::verifyCsrf()` cho **mọi** POST (403 nếu sai).
- Với vai trò `enterprise`: luôn kiểm tra `enterprise_id` của bản ghi thuộc `enterpriseIdsForUser(AuthController::id())` (404 nếu ngoài phạm vi).
- Bắt `DomainException` → 422 kèm thông điệp; thành công → chuyển hướng về GET kèm flash.
- Escape mọi đầu ra bằng `$escape`/`htmlspecialchars`.

## 5. Thống kê và xuất Excel

### Route

| Route | Mô tả |
| --- | --- |
| `GET /statistics?report=&period_id=&enterprise_id=` | Trang xem (Tabler tối thiểu, `app/Views/statistics/index.php`) |
| `GET /statistics/data?…` | JSON cho Dashboard |
| `GET /statistics/export?…` | Tệp `.xlsx` |

Ba route dùng chung `StatisticsService::normalizeFilters()` và `run()`, nên dữ liệu xem và dữ liệu xuất luôn cùng bộ lọc và phạm vi. Chỉ đọc, không có POST.

Mã trạng thái: 302 về `/login` khi chưa đăng nhập; 403 sai vai trò, báo cáo không được phép hoặc doanh nghiệp ngoài phạm vi; 404 `report` không tồn tại; 422 bộ lọc sai định dạng (không phải số nguyên dương, có số 0 đầu, dạng mảng), đợt/doanh nghiệp không tồn tại, hoặc lọc doanh nghiệp trên CSDL chưa có migration.

### Báo cáo

`report` ∈ `students`, `topics`, `positions`, `submissions`, `results`. Bộ lọc của mọi báo cáo: `period_id`, `enterprise_id` (tùy chọn).

JSON trả về:

```json
{
  "ok": true,
  "report": "students",
  "title": "Sinh viên theo đợt và tình trạng phân công",
  "state": "ready | empty | pending_dependency",
  "filters": {"period_id": 6, "period": {"id": 6, "code": "...", "name": "..."}, "enterprise_id": null, "enterprise": null},
  "columns": [{"key": "participants", "label": "Sinh viên tham gia", "type": "int"}],
  "rows": [{"period_code": "...", "participants": 7, "unassigned": null}],
  "summary": {"participants": 7},
  "notes": ["..."],
  "definitions": {"participants": "..."},
  "generated_at": "2026-12-09 12:00:00"
}
```

Lỗi: `{"ok": false, "error": "..."}`. Kiểu cột: `text`, `int`, `decimal`, `datetime`. `null` nghĩa là chưa có dữ liệu hoặc chỉ số không áp dụng, khác `0`. `state = pending_dependency` khi bảng phụ thuộc chưa được cài.

### Định nghĩa chỉ số

Nguồn chuẩn là hằng `StatisticsService::DEFINITIONS` (cũng được ghi vào sheet "Định nghĩa" của tệp Excel và làm `title` của tiêu đề cột trên trang xem).

| Báo cáo | Đơn vị đếm | Chỉ số |
| --- | --- | --- |
| `students` | Sinh viên khác nhau theo đợt | `participants` (có nguyện vọng hoặc phân công trong đợt; giảng viên/doanh nghiệp/lọc doanh nghiệp: chỉ sinh viên có phân công trong phạm vi), `published`, `draft`, `cancelled`, `unassigned` (chỉ khi xem toàn bộ, ngược lại `null`), `placed` (tiếp nhận `active`). Bốn nhóm trạng thái loại trừ nhau và cộng bằng `participants` |
| `topics` | Đề tài theo đợt | `topics_total`, `approved`, `pending`, `draft`, `rejected`, `approved_capacity` (tổng `max_students` đề tài đã duyệt), `assigned` (phân công chưa hủy trên đề tài đã duyệt), `remaining` (không âm) |
| `positions` | Vị trí theo đợt × doanh nghiệp | `positions_total`, `open`, `closed`, `draft_inactive`, `capacity` (open + closed), `occupied` (active + completed, kể cả vị trí đã ngừng), `active_students`, `remaining_open` |
| `submissions` | Lượt nộp = phân công `published` × mốc không `cancelled` | `required`, `submitted` (báo cáo khác `draft` có phiên bản nộp), `on_time` (MIN(`is_late`) = 0), `late`, `missing_overdue`, `missing_not_due`, `approved`. Phiên bản nộp được gộp theo `report_id` trước khi JOIN nên không đếm trùng |
| `results` | Phân công `published` | `supervisor_score`, `reviewer_score` chỉ hiện khi phiếu `published`; `*_status` = Chưa chấm / Chưa công bố / Đã công bố; `final_score` = 50% GVHD + 50% GVPB (làm tròn nửa lên, hai chữ số), chỉ có khi cả hai phiếu `published`. Mỗi phân công có tối đa một phiếu mỗi loại nên JOIN không nhân dòng |

### Quy tắc xuất Excel

- `App\Services\XlsxWriter` ghi Office Open XML bằng `ext-zip` có sẵn trong PHP của XAMPP; không cần Composer hay thư viện ngoài.
- Sheet "Báo cáo": tiêu đề, bộ lọc đang dùng, thời điểm xuất, tình trạng, bảng dữ liệu, dòng "Tổng", ghi chú. Báo cáo rỗng có dòng "Không có dữ liệu phù hợp bộ lọc." (hoặc "Chưa có dữ liệu do chức năng phụ thuộc chưa sẵn sàng."). Sheet "Định nghĩa": định nghĩa chỉ số.
- Chuỗi ghi dạng `inlineStr`, không bao giờ là công thức. Chuỗi bắt đầu bằng `=`, `+`, `-`, `@`, `|` hoặc ký tự điều khiển được gắn style `quotePrefix` để Excel giữ là văn bản kể cả khi sửa ô.
- Số nguyên/thập phân ghi dạng số (điểm định dạng `0.00`); `null` là ô trống, khác `0`.
- Ngày giờ ghi dạng số sê-ri Excel với định dạng `dd/mm/yyyy hh:mm`.
- Tên tệp `thong-ke-<report>[-<mã đợt>]-<YYYYmmdd-HHMMSS>.xlsx`, header `Cache-Control: no-store`.

### Dữ liệu cho giao diện

- Danh sách báo cáo được xem: `StatisticsService::reportsFor($roles)`.
- Ô chọn bộ lọc: `StatisticsService::filterOptions($scope)` → `periods`, `enterprises` (đã theo phạm vi).
- Dashboard đọc `/statistics/data`; hiển thị `null` là "—"/"Chưa có", hiển thị `state` và `notes`; nút xuất giữ nguyên query string đang lọc.
- Màn hình vị trí đọc `InternshipPosition::list()` (đã có `capacity`, `occupied`, `remaining`) và `canTransition()` để chọn nút trạng thái.

## 6. Phụ thuộc còn chờ

- Báo cáo `results` cần luồng chấm phản biện và khóa/công bố phiếu (`rubric_evaluations.status = published`). Trước khi có, báo cáo hiển thị "Chưa công bố" và có ghi chú tương ứng.
- Điểm tổng kết dùng chung `RubricEvaluation::finalScore()` (50/50) với trang quản lý kết quả và trang sinh viên.
- Phạm vi doanh nghiệp chỉ theo tiếp nhận vị trí (mục 4). Sinh viên từng thuộc đề tài do doanh nghiệp đề xuất nhưng chưa có bản ghi tiếp nhận sẽ không còn hiển thị với doanh nghiệp cho tới khi được tiếp nhận vào vị trí.

## 7. Kiểm thử

```powershell
$env:INTERNSHIP_TEST_DB = 'internship_roles_enterprise_qa'
$env:INTERNSHIP_TEST_LEGACY_DB = 'internship_roles_enterprise_legacy'   # CSDL chỉ nạp full SQL, để kiểm tra trạng thái chờ
& C:/xampp/php/php.exe tests/seed_dev.php
& C:/xampp/php/php.exe tests/test_enterprise_positions.php
& C:/xampp/php/php.exe tests/test_enterprise_access.php
& C:/xampp/php/php.exe tests/test_statistics.php
& C:/xampp/php/php.exe -S 127.0.0.1:8157 -t public public/index.php   # cửa sổ khác, cùng biến môi trường
$env:INTERNSHIP_TEST_URL = 'http://127.0.0.1:8157'; python tests/test_statistics_http.py
```

| Tệp | Nội dung |
| --- | --- |
| `tests/test_enterprise_positions.php` | Hồ sơ, đại diện, vị trí, chuyển trạng thái, chỉ tiêu, tiếp nhận, lịch sử, FK/UNIQUE/CHECK, khóa dòng khi đồng thời |
| `tests/test_enterprise_access.php` | Phạm vi Đại diện doanh nghiệp theo đề tài đề xuất và tiếp nhận vị trí: doanh nghiệp khác, đại diện kết thúc, doanh nghiệp ngừng hợp tác, tiếp nhận hoàn thành/rút, phân công chưa công bố. Tự tạo và xóa dữ liệu riêng |
| `tests/test_statistics.php` | Bộ dữ liệu đối chứng tính tay, đối chiếu truy vấn độc lập, phạm vi vai trò, bộ lọc sai, báo cáo rỗng, xuất và mở lại tệp Excel, CSDL chưa có migration |
| `tests/test_statistics_http.py` | Đăng nhập theo vai trò, 302/403/404/422, escape HTML, so khớp tệp tải về với JSON cùng bộ lọc |

### Ca tích hợp còn chờ

| Mã | Ca kiểm thử | Phụ thuộc | Điều kiện chạy lại |
| --- | --- | --- | --- |
| IT-ENT-01 | Quản trị tạo/sửa/ngừng doanh nghiệp, gắn đại diện qua giao diện | Màn hình CRUD doanh nghiệp | Có route POST với CSRF; kiểm tra 403 thiếu CSRF, 422 dữ liệu sai, dữ liệu lưu đúng bảng |
| IT-ENT-02 | Đại diện tạo vị trí, mở/đóng, tiếp nhận và chuyển sinh viên; không thao tác được doanh nghiệp khác | Màn hình vị trí và tiếp nhận | Như trên, thêm truy cập ID ngoài phạm vi trả 404 |
| IT-ENT-03 | Hai yêu cầu tiếp nhận đồng thời vào chỗ cuối cùng | Route tiếp nhận | Gửi song song hai POST; đúng một thành công |
| IT-DSH-01 | Dashboard dùng `/statistics/data`, bộ lọc đợt/doanh nghiệp, nút xuất giữ bộ lọc | Giao diện Dashboard thống kê | So số trên Dashboard với JSON và tệp Excel cùng bộ lọc |
| IT-DSH-02 | Hiển thị `null`/`pending_dependency` khác 0 | Như trên | Dùng CSDL chưa có migration |
| IT-RUB-01 | GVHD chấm → GVPB chấm → khóa → công bố → sinh viên xem kết quả | Chấm phản biện, khóa/công bố, màn hình kết quả | Có trạng thái `locked`/`published` qua giao diện |
| IT-RUB-02 | Thống kê và xuất kết quả sau công bố; phiếu đã khóa chưa công bố không lộ điểm | IT-RUB-01 | Báo cáo `results` hiện điểm đúng sau công bố, phạm vi giảng viên chỉ thấy sinh viên mình |
