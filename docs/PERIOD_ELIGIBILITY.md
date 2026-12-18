# Tự động xét điều kiện tham gia đợt thực tập / đồ án

## Mục tiêu

Thay việc thêm tay từng sinh viên bằng quy trình: **Quản trị viên (Phòng Đào tạo) cấu hình quy tắc đợt và nhập dữ liệu học vụ chính thức → hệ thống tự xét → Trưởng bộ môn xác nhận danh sách hoặc xử lý ngoại lệ có lý do → sinh viên đủ điều kiện mới được đăng ký**. Áp dụng cho cả `internship` và `graduation_project`.

## Dữ liệu

| Thành phần | Nơi lưu | Ai được ghi |
|---|---|---|
| Quy tắc của đợt (ngành, khóa, lớp, tổng tín chỉ chương trình, tín chỉ tối thiểu, tỷ lệ tín chỉ tối thiểu, GPA tối thiểu, học phần tiên quyết, học phần không được đã hoàn thành, trạng thái học tập được phép) | `internship_periods.eligibility_rules` (JSON) | Quản trị viên, trong form tạo/sửa đợt |
| Mốc thời gian (đăng ký, phân công, nộp báo cáo, đánh giá, công bố) | `internship_periods.schedule` (JSON) | Quản trị viên; mốc đăng ký thu hẹp thời gian đăng ký nguyện vọng |
| Dữ liệu học vụ chính thức (ngành, khóa, lớp, tín chỉ tích lũy, GPA thang 4, trạng thái học tập, học phần đã hoàn thành) | `student_academic_records` | Chỉ Quản trị viên (nhập Excel `.xlsx` hoặc sửa từng dòng). Sinh viên chỉ xem, không tự sửa tín chỉ/GPA |
| Danh sách chính thức | `project_eligible_students` (+ `confirmed_by`, `confirmed_at`, `exception_reason`) | Chỉ Trưởng bộ môn |

Kết quả xét **không lưu**: `PeriodEligibility::evaluate()` tính trực tiếp từ quy tắc hiện hành và dữ liệu học vụ, nên luôn đồng bộ. Mọi truy vấn nghiệp vụ sẵn có (đăng ký, phân công, thống kê) vẫn dùng bảng danh sách chính thức nên không phải đổi.

## Kết quả xét

`App\Services\EligibilityEvaluator::evaluate()` (hàm thuần, có kiểm thử đơn vị) trả về:

- **Đủ điều kiện** — đáp ứng mọi quy tắc.
- **Chưa đủ điều kiện** — kèm lý do cụ thể, ví dụ "Chưa đạt số tín chỉ yêu cầu (60/110 tín chỉ)", "GPA chưa đạt mức tối thiểu (1.80 < 2.00)", "Trạng thái học tập "Bảo lưu / tạm dừng" không được tham gia đợt", "Tài khoản sinh viên đang bị khóa".
- **Thiếu dữ liệu để xét** — đợt cần tín chỉ/GPA/học phần nhưng sinh viên chưa có dữ liệu học vụ chính thức (không kết luận "trượt" khi thiếu dữ liệu).
- **Ngoài phạm vi đợt** — sai ngành/khóa/lớp theo quy tắc; mặc định ẩn khỏi danh sách.

Ngành/khóa/lớp ưu tiên dữ liệu học vụ chính thức, nếu trống mới dùng hồ sơ sinh viên.

## Thao tác

1. **Quản trị viên → Đợt thực tập & đồ án → Sửa**: phần *Điều kiện tham gia* và *Mốc thời gian*. Giá trị sai (GPA > 4, tỷ lệ tín chỉ thiếu tổng tín chỉ chương trình, tín chỉ tối thiểu lớn hơn tổng chương trình, mốc kết thúc trước mốc bắt đầu) bị từ chối.
2. **Quản trị viên → Dữ liệu học vụ**: tải mẫu Excel, nhập `.xlsx` (bắt buộc cột *Mã sinh viên* và *Số tín chỉ tích lũy*; tùy chọn GPA, Trạng thái học tập, Ngành, Khóa, Lớp, Học phần đã hoàn thành). Một dòng sai thì **không ghi dòng nào**; tối đa 2000 dòng, 5 MB, không dùng công thức.
3. **Trưởng bộ môn → Xét điều kiện tham gia**: chọn đợt, xem 8 chỉ số (đủ/chưa đủ/thiếu dữ liệu/chờ xác nhận/đã xác nhận/đã đăng ký/chưa đăng ký/đã phân công), lọc theo mã-tên, ngành, khóa, lớp và trạng thái (kể cả *Đã xác nhận nhưng nay không còn đạt*).
   - **Xác nhận tất cả sinh viên đủ điều kiện** hoặc **Xác nhận các dòng đã chọn**: chỉ thêm sinh viên hệ thống xét đủ điều kiện, trong phạm vi đợt.
   - **Xác nhận ngoại lệ**: cho một sinh viên chưa đạt/thiếu dữ liệu, bắt buộc lý do 10–255 ký tự; lưu người và thời điểm xác nhận. Tài khoản khóa không được ngoại lệ.
   - **Loại khỏi danh sách**: bị chặn với sinh viên đã có nguyện vọng, phân công, nhật ký, báo cáo hoặc xét duyệt.
   - **Xuất Excel** danh sách theo bộ lọc.
   Quản trị viên xem được trang này ở chế độ chỉ đọc. Mọi thao tác có CSRF và ghi nhật ký `confirm_eligibility`.
4. **Sinh viên**: chỉ đăng ký khi đã có trong danh sách chính thức. Nếu chưa, trang nguyện vọng/đề tài hiển thị đúng lý do (ví dụ thiếu tín chỉ) hoặc "đang chờ Trưởng bộ môn xác nhận". POST giả mạo cũng bị từ chối trong giao dịch lưu nguyện vọng.

## Xét lại không làm hỏng dữ liệu

Khi quy tắc hoặc dữ liệu học vụ thay đổi, danh sách chính thức **không bị xóa tự động**; sinh viên đã xác nhận mà nay không còn đạt được đánh dấu *lệch* để Trưởng bộ môn quyết định. Phân công đã công bố không bị đụng tới. Ngoại lệ có lý do không bị coi là lệch.

## Dữ liệu mẫu

`02_seed_data.sql` có 296 hồ sơ học vụ (4 sinh viên chưa có dữ liệu, 2 bảo lưu, 4 GPA dưới 2.0), quy tắc cho cả 13 đợt (đồ án: ≥ 110/150 tín chỉ, GPA ≥ 2.0; thực tập: ≥ 70/150 tín chỉ), mốc thời gian theo ngày của từng đợt, người xác nhận cho mọi dòng danh sách và 13 chỉ tiêu phản biện riêng. Mọi sinh viên đã có trong danh sách đều đạt quy tắc đợt (0 dòng lệch). Sinh bằng `tests/seeds/enrich/academic_data.php` (tất định).

Cơ sở dữ liệu đang chạy được nâng cấp bằng `database/migrations/upgrade_database.php` (chỉ thêm 2 bảng, 5 cột; không xóa dữ liệu). Sau nâng cấp, các đợt chưa đặt quy tắc học vụ xét mọi sinh viên đang học là đủ điều kiện cho tới khi Quản trị viên cấu hình quy tắc và nhập dữ liệu.

## Kiểm thử

- `tests/test_eligibility_auto.php` — bộ xét thuần, nhập Excel nguyên tử, xác nhận/ngoại lệ, xét lại và cảnh báo lệch (32 PASS).
- `tests/test_period_eligibility_http.py` — HTTP với 5 vai trò: quyền, CSRF, quy tắc đợt, nhập Excel, lý do hiển thị cho sinh viên, POST giả mạo, xác nhận/ngoại lệ, xét lại, xuất Excel (32 PASS).
