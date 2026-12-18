# Nghiệm thu đăng ký nguyện vọng và chất lượng dữ liệu — 14/12/2026

> Báo cáo lịch sử ngày 14/12. Luồng hiện hành: QTV nhập học vụ/cấu hình, hệ thống tự xét, TBM xác nhận danh sách hàng loạt hoặc ngoại lệ có lý do; QTV không thêm tay danh sách. Các số liệu và thuật toán dưới đây thuộc snapshot cũ. Xem [PERIOD_ELIGIBILITY.md](PERIOD_ELIGIBILITY.md) và [AUDIT_REPORT.md](AUDIT_REPORT.md).

Phạm vi: `C:\xampp\htdocs\CNPM\internship-management`, MariaDB XAMPP `127.0.0.1:3306`, database `internship_management`. Không thao tác TTCN hoặc MySQL80:3307; không add, commit, push, merge, tạo/chuyển nhánh. Kết quả dưới đây là kiểm tra đã thực hiện; phân biệt database chính, bản seed và fixture kiểm thử.

## 1. Kết luận nghiệp vụ

`DA2627-HK2B` (id 33) đang active, từ 08/12/2026 đến 16/04/2027, có 3 đề tài đã duyệt nhưng **0 sinh viên đủ điều kiện** trong `project_eligible_students`. Vì vậy sinh viên chỉ được xem, chưa được đăng ký. Đây là trạng thái chuẩn bị đề xuất/xét duyệt; không tự thêm sinh viên để làm xuất hiện nút. Thông báo đã được thay bằng đúng nguyên nhân thực tế. TBM quản lý danh sách đủ điều kiện qua chức năng hiện có khi đợt sẵn sàng.

Đồ án đăng ký tại **Đồ án tốt nghiệp → chọn đợt → Nguyện vọng** (`/project-matching`). Thực tập đăng ký tại **Nguyện vọng của tôi → đăng ký**, dùng `/wishes/create` và luồng lưu hiện có. Chi tiết đề tài liên kết về đúng biểu mẫu tương ứng, không tạo endpoint đăng ký thứ hai. Danh sách đề tài chỉ là danh mục; hồ sơ tài khoản và kết quả phân công không phải biểu mẫu đăng ký.

Đồ án cho phép xem các đợt được phép xem, nhưng mặc định chọn đợt có quan hệ với chính sinh viên (đủ điều kiện/nguyện vọng/phân công). Sinh viên không có quan hệ đợt nào thấy trạng thái chưa chọn, không tự bị gán đợt khác. Việc xem đợt không cấp quyền đăng ký.

## 2. Lỗi, nguyên nhân và sửa đổi

| Phát hiện | Nguyên nhân | Sửa và kiểm chứng |
|---|---|---|
| Thông báo chung khi không được đăng ký | Gộp điều kiện danh sách, thời gian và phân công | Dùng lý do cụ thể ở giao diện và backend: ngoài danh sách, chưa mở, hết hạn, đã kết thúc, phân công đã công bố/lịch sử cần bảo vệ |
| Thao tác thêm nguyện vọng khó nhận biết | Nhãn cũ và trạng thái nút không phản ánh biểu mẫu | `Thêm nguyện vọng`, `Đã đăng ký · NVn`; đủ 3 chỉ chặn thêm, vẫn cho xóa/đổi thứ tự/lưu |
| Trang chi tiết không dẫn rõ tới đăng ký | Thiếu liên kết tới biểu mẫu hiện có | Liên kết theo loại đợt, kèm lý do thực khi không được đăng ký |
| Trang không có đợt có thể lỗi kiểu dữ liệu | Danh mục gợi ý rỗng truyền null | Khởi tạo đủ các mảng gợi ý; đã thử sinh viên không có đợt |
| Danh sách GV mong muốn lẫn người ngoài đợt | Lấy danh sách người dùng và nhóm giảng viên khác | Lọc đề tài đồ án đã duyệt đúng đợt, tài khoản lecturer hoạt động, chỉ tiêu đề tài và chỉ tiêu GV cấu hình >0; khử trùng, sắp tên |
| Lưu GV có thể giả mạo ID, mang lựa chọn giữa các đợt | Chỉ có trường chung, thiếu xác thực theo đợt | Transaction khóa đợt/hồ sơ; kiểm tra quyền, thời gian, trạng thái và ID trước ghi; lưu lựa chọn theo đợt |
| Lựa chọn chung cũ không hợp lệ vẫn ảnh hưởng tính điểm | Dùng trực tiếp JSON cũ | Chỉ dùng lựa chọn hợp lệ cho đợt; giữ nguyên giá trị gốc, hiển thị nhắc chọn lại |
| Điều kiện kỹ năng bắt buộc không nhất quán | UI xét skills + technology, backend/gợi ý chẩn đoán chỉ xét skills | Dùng cùng tập skills + technology cho cạnh phân công và gợi ý chẩn đoán; không đổi trọng số |
| Đề xuất/gửi duyệt/xét duyệt sau ngày kết thúc | Có trạng thái nhưng thiếu kiểm tra ngày ở một số đường ghi | Kiểm tra model/controller trước tạo, gửi và duyệt; vẫn cho chuẩn bị trước ngày đăng ký |
| Tên đề tài lệch lĩnh vực, kỹ năng, GV | Generator hết hàng đợi một lĩnh vực rồi mượn tên lĩnh vực khác | Hết hàng đợi thì nạp lại chính lĩnh vực; chuẩn hóa theo ngân hàng tên và dữ liệu seed xác định |
| Một số công nghệ và mô tả không khớp tên | Chọn công nghệ chung, lặp từ công nghệ | Nhận diện VPN, Wi-Fi/IPv6, Cypress, API, RFID, MCMF; sửa mô tả/metadata liên quan |
| Nhật ký/vị trí/PDF giữ nội dung cũ | Sinh từ metadata sai | Đồng bộ nội dung giả lập, PDF và kích thước file; không đổi kết quả đánh giá |
| Một đợt rỗng đã hết hạn còn active | Bản ghi cũ `700164` kết thúc 20/11/2026 | Chỉ đóng đúng đợt id19 sau kiểm tra không có dữ liệu nghiệp vụ; không kéo giãn ngày 17 đợt |

Giảng viên đủ điều kiện chọn không đồng nghĩa còn suất trống: giữ lựa chọn/nguyện vọng chờ xét khi sức chứa hiện tại đã dùng hết. Chạy phân công mới xét sức chứa còn lại. Đăng ký không đảm bảo được phân công; đồ án còn cần quyết định của GV trên nguyện vọng.

## 3. Phạm vi dữ liệu và số lượng

Đã đối chiếu 204 đề tài trên DB chính: 192 seed và 12 bản ghi ngoài seed. Trong 192 seed có 189 hồ sơ đề tài có cấu trúc; 3 bản nháp chưa có GV nên không tự gán metadata cần supervisor. 12 đề tài ngoài seed được đọc/đánh giá theo nội dung, giữ nguyên: 9 chưa có metadata cấu trúc, 3 đã có metadata phù hợp. Số 0 sai lệch sau sửa nói về bộ seed có thể đối chiếu, không khẳng định mọi bản ghi thiếu dữ liệu đã đầy đủ.

| Bảng / dữ liệu | Số bản ghi cập nhật | Nội dung |
|---|---:|---|
| `project_topic_details` | 31 | 27 lệch lĩnh vực và 4 chỉnh công nghệ/metadata; lĩnh vực sai 27 → 0 |
| `topics` | 63 | Mô tả mẫu khớp nội dung/công nghệ; không đổi tên, mã, trạng thái, chỉ tiêu |
| `project_profiles` (lecturer) | 17 | Bổ sung lĩnh vực/kỹ năng/công nghệ cho GV giả lập theo đề tài thực phụ trách; giữ nghiên cứu/chuyên môn cũ |
| `internship_logs` | 111 | Chỉ nội dung công việc/khó khăn/kế hoạch giả lập; giữ xác nhận, trạng thái, nhận xét |
| `internship_positions` | 9 | Mô tả/yêu cầu theo đề tài; giữ doanh nghiệp, sức chứa và tiếp nhận |
| Tổng chuẩn hóa nội dung | **231** | Không gồm kích thước file và trạng thái đợt |
| `report_submissions` / PDF seed | **998** | Tạo lại đúng các tài liệu mẫu sẵn có, đồng bộ `file_size`, 14.334.458 byte |
| `internship_periods` | 1 | Đóng đợt rỗng cũ `700164`; không sửa các đợt trình diễn |

Ba đề tài DA2627-HK2B-01/-02/-03 đã được nhận diện đúng **Mạng máy tính** cùng kỹ năng/công nghệ theo chủ đề VPN, dự phòng đường truyền và Wi-Fi. Kế hoạch từng bản ghi trước/sau nằm trong backup `normalization-plan-before.json`, `normalization-applied-main.json`, `normalization-plan-after.json`. Chạy lại normalizer ở chế độ chỉ đọc: 0 lệch lĩnh vực, 0 cập nhật cần làm.

Đã rà 40 GV seed và các hồ sơ liên quan ngoài seed; chỉ sửa 17 hồ sơ giả lập xác định được. Đã giữ nguyên cả 301 hồ sơ sinh viên hiện có: không làm điểm phù hợp thành 100%, không đổi kỹ năng/giảng viên mong muốn để ép ghép. Đã đối chiếu 21 doanh nghiệp, 55 vị trí, 75 lượt tiếp nhận. Ngành chính doanh nghiệp không bắt buộc trùng mọi dự án CNTT nội bộ; 9 mô tả/yêu cầu sai đã sửa. Phân quyền doanh nghiệp theo chủ sở hữu/tiếp nhận được kiểm thử bằng HTTP, không mở rộng phạm vi truy cập.

Đối chiếu từng hàng xác nhận 21/22 tập dữ liệu bảo vệ giữ nguyên tuyệt đối; tập `internship_periods` chỉ khác đúng status/updated_at của đợt rỗng nêu trên. Bao gồm bảo toàn users/mật khẩu/vai trò, wishes, assignments, đủ điều kiện, quotas, phản biện, matching runs/locks, phiếu Rubric và điểm, nhận xét báo cáo, mốc, doanh nghiệp/tiếp nhận, hồ sơ SV, danh tính/trạng thái/chỉ tiêu đề tài và trạng thái nhật ký. Các cột đã chuẩn hóa của bản nhập sạch từ 02 SQL so với DB chính: **0 chênh lệch**. Nhật ký đăng nhập/audit mới phát sinh tự nhiên do nghiệm thu.

## 4. Giảng viên mong muốn: hồ sơ chung và theo đợt

Giá trị cũ `project_profiles.fields.preferred_lecturer` là hồ sơ chung, không xóa/chuyển hàng loạt. Lựa chọn mới tại đợt lưu `preferred_lecturers_by_period[period_id]`; 0 là chủ động chưa chọn và không quay về lựa chọn chung. Nếu chưa có override, chỉ dùng lựa chọn chung khi GV hợp lệ trong đợt hiện tại. Có 105 hồ sơ có lựa chọn chung; 24 cặp sinh viên–đợt mở có lựa chọn chung không hợp lệ đã được nhận diện nhưng giữ nguyên dữ liệu gốc. Hiện DB chính chưa có override mới vì không đăng ký thay sinh viên khi nghiệm thu.

Trường optional, nhãn `Giảng viên mong muốn hướng dẫn`, mặc định `Chưa chọn`, tìm kiếm được, không còn nhóm giảng viên ngoài đợt. Backend bác ID ngoài đợt, tài khoản khóa/sai vai trò, đề tài chưa duyệt, thiếu chỉ tiêu, trái quyền/hết hạn. Lưu thất bại không ghi dở dang phần hồ sơ khác. Ưu tiên này mềm: không ngăn ghép với GV khác.

## 5. Công thức gợi ý thực tế

Nguồn: `ProjectMatchingService::similarity`, `inputs`, `diagnose`; `ProjectMatchingController` dựng dữ liệu danh mục; view hiển thị điểm/lý do. Với J(A,B) = số nhãn chung / số nhãn trong hợp, tập rỗng cho 0, nhãn chuẩn NFC/chữ hoa-thường/khoảng trắng:

```
S = floor(30*J(lĩnh vực SV, lĩnh vực đề tài))
  + floor(25*J(kỹ năng SV, kỹ năng đề tài))
  + floor(20*J(công nghệ SV, công nghệ đề tài))
  + floor(15*J(từ khóa+hướng nghiên cứu SV, từ khóa đề tài+từ tách từ mô tả))
  + floor(5*J(lĩnh vực SV, lĩnh vực GV))
  + (5 nếu GV mong muốn hợp lệ là GV hướng dẫn, ngược lại 0)
```

Không có trọng số GPA/năng lực dạng số riêng trong code. `difficulty` là metadata, không tự sinh thêm điểm năng lực. 12% có thể là `floor(30*2/5)`; 5% có thể chỉ từ lựa chọn GV. Hai trường hợp này đã có kiểm thử chính xác, không tăng điểm hay chuẩn hóa lại để làm đẹp. S luôn trong 0..100; 2.294 cặp đủ điều kiện thực tế sau chuẩn hóa có điểm **0..47**, giữ độ đa dạng. Hồ sơ có bằng chứng nhưng không khớp được hiển thị 0%; thiếu toàn bộ thông tin đánh giá thì dấu gạch kèm nhắc bổ sung hồ sơ, không tạo tỷ lệ thiếu căn cứ. Lý do là các nhãn chung thực tìm được, không diễn giải thành xác suất trúng tuyển.

Gợi ý chẩn đoán tối đa 3 đề tài: còn suất đề tài/GV, đạt yêu cầu bắt buộc, GV chưa từ chối; sắp giảm theo điểm, hòa theo ID tăng. Danh mục đang xem và danh sách chẩn đoán không có cùng mục đích. Yêu cầu bắt buộc được kiểm tra bằng tập kỹ năng + công nghệ đã khai báo, không phải một khoản thưởng điểm.

## 6. Phân công và bộ giải độc lập

`TopicMatchingService` (thực tập) và `MinCostMaxFlow` không thay đổi. Thực tập không sử dụng lựa chọn GV/điểm semantic của đồ án. Đồ án dùng `ProjectMatchingService::inputs`: lọc đúng đợt, tài khoản, đề tài duyệt, chỉ tiêu, quyết định GV và yêu cầu bắt buộc. Cạnh chi phí 8 thành phần theo thứ tự từ điển:

`[ngoài NV, không NV1, không NV2, không NV3, ngoài NV ? 100-S : 0, hạng GV, hạng thời gian, thứ tự SV+hạng đề tài]`.

Quyết định `low` cộng 10002 vào hạng GV; thiếu hạng dùng 10001. Điểm semantic và +5 GV chỉ ảnh hưởng cạnh ngoài NV; không ghi đè ưu tiên NV1..3. Gán thủ công thông thường vẫn kiểm tra điều kiện/sức chứa; ngoại lệ sử dụng chức năng và lý do hiện có, không tự bổ sung ngoại lệ cho bản ghi lịch sử thiếu căn cứ. Không thay đổi solver hoặc trọng số.

Các kết quả sau là **tính toán chỉ đọc** trên bản cách ly trước/sau; không ghi phân công vào DB chính. Sáu đợt đều khớp bộ giải độc lập cả luồng cực đại và chi phí tối thiểu.

| Đợt | Số ghép trước → sau | Tổng vector trước | Tổng vector sau |
|---|---:|---|---|
| TT2627-HK1C | 41 → 41 | `[0, 12, 31, 39, 0, 0, 945, 1374]` | `[0, 12, 31, 39, 0, 0, 945, 1374]` |
| TT2627-HK2A | 36 → 36 | `[0, 15, 26, 31, 0, 0, 696, 960]` | `[0, 15, 26, 31, 0, 0, 696, 960]` |
| TT2627-HK1D | 10 → 10 | `[0, 2, 8, 10, 0, 0, 10, 78]` | `[0, 2, 8, 10, 0, 0, 10, 78]` |
| DA2627-HK2A | 29 → 29 | `[1, 10, 22, 27, 80, 30085, 667, 996]` | `[1, 10, 22, 27, 80, 30089, 654, 967]` |
| DA2627-HK2B | 0 → 0 | `[0, 0, 0, 0, 0, 0, 0, 0]` | `[0, 0, 0, 0, 0, 0, 0, 0]` |
| TT2627-HK2B | 0 → 0 | `[0, 0, 0, 0, 0, 0, 0, 0]` | `[0, 0, 0, 0, 0, 0, 0, 0]` |

Chi phí vô hướng dùng cơ số 1.000.000 để trình bày; đây là biểu diễn cùng vector, không phải tiền. DA2627-HK2A: `1000010000022000027000080030085000667000996` → `1000010000022000027000080030089000654000967`. Ba đợt thực tập không đổi vector/mapping; hai đợt rỗng đều 0. DA2627-HK2A có 2 sinh viên thay đổi trạng thái trong nghiệm tính thử: SV22095 trước được ghép DA2627-HK2A-02, sau không được ghép; SV22031 trước chưa được ghép, sau được ghép chính đề tài này. Nguyên nhân xác định: đề tài phân tích dữ liệu trước bị gán Kiểm thử phần mềm, yêu cầu `thiết kế ca kiểm thử`; sau chuẩn hóa về Khoa học dữ liệu, yêu cầu đúng là `trực quan hóa dữ liệu`. Hồ sơ SV22095 có thiết kế ca kiểm thử nhưng thiếu trực quan hóa dữ liệu, SV22031 có kỹ năng đó; cả hai đều NV1 và GV accepted nhưng hạng lần lượt 1 và 5. Vì vậy cạnh của SV22095 bị loại hợp lệ, cạnh SV22031 được dùng; hạng GV tổng tăng đúng 4. Số ghép 29 và bốn thành phần NV giữ nguyên, hạng GV 30085 → 30089, hạng thời gian 667 → 654, thứ tự 996 → 967. Không sửa hồ sơ SV hoặc quyết định GV để giữ nghiệm cũ; bộ giải độc lập xác nhận nghiệm tối ưu với đầu vào mới. Xem `algorithm-diff.json` và `normalization-algo-before.log`, `normalization-algo-after-final.log` trong backup.

## 7. Rà thời gian và 17 đợt

Schema không có cửa sổ riêng cho đề xuất/đăng ký/chạy thuật toán: dùng status, start_date, end_date và mốc tiến độ. Không thêm cột hoặc kéo mọi ngày về hiện tại. Đề xuất/duyệt được chuẩn bị trước start_date nhưng chặn khi đã closed/hết end_date; đăng ký yêu cầu active và đang trong start..end. Đã test đúng mốc tương lai/hết hạn/closed ở UI, backend và model. Ngày SQL seed dùng CURDATE khi nhập; DB đang chạy không tự dịch ngày hàng ngày.

| Đợt | Status cuối | Bắt đầu | Kết thúc | Đủ điều kiện đồ án | Nguyện vọng | Phân công | Báo cáo |
|---|---|---|---|---:|---:|---:|---:|
| HK1-2026-TT | active | 2026-09-01 | 2026-12-31 | 0 | 4 | 1 | 2 |
| HK2-2026-DA | active | 2027-01-15 | 2027-05-30 | 2 | 0 | 1 | 0 |
| 700164 | closed | 2026-11-06 | 2026-11-20 | 0 | 0 | 0 | 0 |
| TT2026-02 | active | 2026-12-14 | 2027-01-24 | 0 | 0 | 0 | 0 |
| TT2526-HK2 | closed | 2026-01-05 | 2026-05-29 | 0 | 70 | 32 | 152 |
| DA2526-HK2 | closed | 2026-02-02 | 2026-07-03 | 22 | 42 | 22 | 105 |
| TT2627-HK1A | active | 2026-09-07 | 2026-12-24 | 0 | 72 | 32 | 185 |
| TT2627-HK1B | active | 2026-10-05 | 2027-02-12 | 0 | 80 | 40 | 131 |
| TT2627-HK1C | active | 2026-11-30 | 2027-03-26 | 0 | 111 | 0 | 0 |
| TT2627-HK2A | active | 2026-12-07 | 2027-04-02 | 0 | 90 | 0 | 0 |
| TT2627-HK2B | draft | 2027-01-18 | 2027-05-28 | 0 | 0 | 0 | 0 |
| TT2627-HK1D | active | 2026-12-01 | 2027-03-05 | 0 | 18 | 0 | 0 |
| DA2627-HK1A | active | 2026-09-14 | 2027-01-22 | 28 | 60 | 28 | 157 |
| DA2627-HK1B | active | 2026-08-31 | 2027-01-08 | 28 | 64 | 28 | 153 |
| DA2627-HK1C | active | 2026-11-16 | 2027-04-23 | 30 | 64 | 30 | 29 |
| DA2627-HK2A | active | 2026-12-01 | 2027-03-31 | 46 | 87 | 0 | 0 |
| DA2627-HK2B | active | 2026-12-08 | 2027-04-16 | 0 | 0 | 0 | 0 |

Đủ các giai đoạn: TT2627-HK2A mở đăng ký và chạy thuật toán; DA2627-HK2A mở đăng ký và chạy thuật toán; TT2627-HK1C/HK1D phản ví dụ thuật toán; TT2627-HK1B theo dõi nhật ký/nộp/nhận xét; DA2627-HK1B chấm/khóa Rubric; TT2627-HK1A và TT2526-HK2/DA2526-HK2 kết quả hoàn thành. DA2627-HK2B chuẩn bị đề xuất/duyệt, TT2627-HK2B draft. Tất cả 6 đợt kiểm chứng thuật toán vẫn chưa có phân công đã ghi, giữ nguyên trạng thái trước bảo vệ.

## 8. Cài mới, PDF và kiểm thử

01_schema.sql không cần sửa vì không đổi schema. 02_seed_data.sql được đồng bộ chỉ cột/bản ghi seed có kế hoạch, không xuất nguyên DB chính chứa dữ liệu thật vào seed. Nhập sạch 01 + 02 đã thực hiện và kiểm tra FK. Generator đã được chạy lại riêng trên database cách ly: không còn mượn tên khác lĩnh vực. Tên ứng với mã có thể khác bản seed lịch sử sau khi sửa generator; test bản tái sinh kiểm tra nội dung theo tên và chạy chế độ `--generated-fixture`, không ép ba mã cũ luôn mang đúng tên cũ.

Đã tạo lại 998 PDF mẫu từ đúng ID submission seed, đồng bộ DB chính + SQL + kích thước, tải bằng 176 chủ sở hữu và kiểm tra text tiếng Việt/bytes. 3 submission lịch sử ngoài seed không bị thay tài liệu. Không tạo PDF giả thay 2 tệp lịch sử còn thiếu.

| Kiểm tra thực chạy | Kết quả cuối |
|---|---|
| PHP nghiệp vụ | 43 file exit 0: 42 file kiểm thử có assertion và 1 inventory menu `test_audit_all_roles.php` chỉ quan sát, không tính là test PASS độc lập |
| HTTP | 13 file exit 0; gồm các vai trò, phân quyền, report, thống kê, đăng ký và preference |
| Preference model | 14 PASS; mềm/per-period/legacy/12%/5%/skills+technology/diagnostic/deadline |
| Preference HTTP | 28 PASS, gồm ID giả mạo và bảo toàn JSON khi bác ghi |
| Đăng ký HTTP bổ sung | 20 PASS, đúng lý do, chi tiết/form, 3 NV, reorder, trùng/gap/sai đợt/chưa duyệt, xóa/xóa hết/công bố |
| Semantic seed hiện hành | 12 PASS; 189 chủ đề có metadata, các ví dụ mạng, GV/công nghệ và 2.294 cặp điểm |
| Semantic generator đã tái sinh | 9 PASS ở chế độ generated-fixture |
| verify.php trên bản nhập sạch | 67 PASS, 0 FAIL |
| audit_data.php trên bản nhập sạch | 39/39; 71 FK không mồ côi |
| audit_data.php trên DB chính | **38/39**, lỗi tồn tại trước: 2 PDF lịch sử bị thiếu |
| E2E năm vai trò trên bản cách ly | 43/43 |
| Phân trang/năm vai trò | 125 PASS |
| Apache chính, kiểm tra read-only | 23 PASS; đăng nhập 5 vai trò, quyền/menu/403, PDF chủ sở hữu, chặn upload trực tiếp; SV22017 và lý do DA2627-HK2B |
| Trình duyệt thật | Thêm A1/A2/A3, chặn thứ tư, xóa NV2 qua xác nhận và dồn NV3→NV2, lưu, đối chiếu DB; dropdown chỉ GV hợp lệ + Chưa chọn |

Đã lint 206 file PHP không lỗi; JavaScript được kiểm tra cú pháp. Không chạy test migration phá fixture vì schema không đổi. Một số test cũ được sửa fixture thật: `test_topics.php` dùng ngày tương đối thay mốc tháng 11 đã hết; `test_statistics.php` tách SQL cả CRLF/LF để tái hiện đúng schema cũ; test HTTP đổi kỳ vọng nhãn theo nút mới; inventory role dùng autoloader đúng. Không bỏ assertion để che lỗi. PHP CLI được truyền `-d date.timezone=Asia/Ho_Chi_Minh` để cùng ngày với web; không sửa timezone hệ thống/XAMPP. Những lần chưa sẵn sàng server/fixture sai được chạy lại đúng môi trường, log cuối là căn cứ.

## 9. Tài khoản và thao tác trình diễn

Đăng nhập tại `http://localhost/CNPM/internship-management/public/login`. Các tài khoản seed dùng mật khẩu `Cnpm@2026`.

1. **SV22017 → Đồ án tốt nghiệp → DA2627-HK2A**: hiện đủ điều kiện, 0 nguyện vọng, chưa phân công. Mở hồ sơ năng lực, xem GV mong muốn đúng đợt, chọn Chưa chọn hoặc GV hợp lệ, lưu. Bấm Thêm nguyện vọng ở tối đa 3 đề tài đã duyệt; đổi NV1/NV2, xóa NV2 và xác nhận dồn; bấm Lưu nguyện vọng, tải lại kiểm tra. Muốn có cạnh chạy phân công, GV phải xét lựa chọn theo nghiệp vụ hiện có. Các thao tác ghi trình diễn nên dùng bản sao cách ly.
2. **SV21009 → Nguyện vọng của tôi → đợt TT2627-HK2A**: hiện có 1 nguyện vọng, chưa phân công; mở đăng ký hiện có, thêm/đổi/xóa/lưu và kiểm tra. Không dùng form đồ án cho thực tập.
3. **SV22001** hiện đã có **3** nguyện vọng DA2627-HK2A: dùng để thử giới hạn và reorder, không mô tả là tài khoản trống.
4. Đổi sang **DA2627-HK2B**: xem 3 đề tài mạng đã sửa; thông báo ngoài danh sách đủ điều kiện là chính xác. Không tự nhập sinh viên để vượt bước chuẩn bị.
5. **SV22021 → TT2627-HK1B**, GV0003, đề tài TT2627-HK1B-01, assignment358 đã công bố: dùng tiến độ/báo cáo, không dùng đăng ký mới. Ví dụ Rubric: SV21001/GV0009/GV0024, DA2627-HK1B-07.
6. **TBM01** xem/chạy thử các đợt thuật toán; **QT01** quản trị; **GV0001** đề xuất/xét sinh viên; **DN01A** chỉ xem phạm vi doanh nghiệp của mình. Chạy/duyệt/công bố thật trên bản sao đã sao lưu, tránh làm mất trạng thái ban đầu bốn đợt demo.

Các bước ghi đã được thực hiện trên DB cách ly, không ghi nguyện vọng hoặc phân công thay SV22017/SV21009 trên DB chính. Sao lưu cả DB và uploads trước buổi diễn; khôi phục toàn bộ bản sao, không xóa lẻ phân công hoặc nạp seed đè dữ liệu thật.

## 10. Tồn tại và giới hạn được giữ minh bạch

- Hai tệp PDF lịch sử ngoài seed thiếu từ trước: submission1 `uploads/reports/2026/period_11/sv001_ms1_v1.pdf`, submission2 `uploads/reports/2026/period_11/sv001_ms1_v2.pdf`. Audit chính còn 38/39; chức năng tải trả thông báo thiếu file đã kiểm thử. Cần chủ sở hữu cung cấp lại tài liệu gốc nếu muốn khôi phục.
- Draft lịch sử assignment153 không có nguyện vọng/ngoại lệ tương ứng: chưa công bố; không tự bịa lý do ngoại lệ để hợp thức hóa. Cần TBM rà soát bản ghi thật khi xử lý đợt cũ.
- 9 đề tài ngoài seed thiếu metadata và 3 draft seed thiếu GV không được điền tùy tiện. Dữ liệu mẫu chuẩn hóa không đại diện thẩm định chuyên môn của dữ liệu thật.
- Ngày đóng/mở đã đúng theo schema chung; muốn cửa sổ riêng cho đề xuất/đăng ký/phân công là thay đổi nghiệp vụ/schema khác, không tự mở rộng trong đợt sửa này.

## 11. File thay đổi và bằng chứng

Mã nghiệp vụ: `app/Controllers/{ProjectMatchingController,TopicController,TopicWishController}.php`; `app/Models/{Topic,TopicApproval,TopicWish}.php`; `app/Services/ProjectMatchingService.php`; `app/Views/project_matching/index.php`; `app/Views/topics/show.php`; `public/assets/js/wish-order.js`.

Dữ liệu/công cụ: `database/02_seed_data.sql`; `tests/seeds/enrich/{build,text,algo_analysis,normalize_data,sync_seed_columns}.php`; 998 PDF trong `public/uploads/reports/seed/`. Không đổi `01_schema.sql`, `MinCostMaxFlow.php`, `TopicMatchingService.php`.

Kiểm thử mới: `tests/audit_preferred_lecturers.php`, `tests/test_preferred_lecturer.php`, `tests/test_preferred_lecturer_http.py`, `tests/test_wish_registration_http.py`, `tests/test_semantic_seed.php`. Fixture/test cập nhật: `test_topics.php`, `test_statistics.php`, `test_project_matching_http.py`, `test_audit_all_roles.php`. Tài liệu cập nhật: báo cáo này, `docs/ACADEMIC_WORKFLOW.md`, `docs/README.md` và `Hướng dẫn báo cáo/huong-dan-trinh-dien-nghiep-vu.md`. Bản đầy đủ gốc đang mở trong Word và bị khóa ghi; bản cập nhật đầy đủ được lưu riêng tại [huong-dan-trinh-dien-nghiep-vu-day-du-20261214.md](../Hướng%20dẫn%20báo%20cáo/huong-dan-trinh-dien-nghiep-vu-day-du-20261214.md), không đóng Word hoặc ghi đè tài liệu đang mở. Thư mục hướng dẫn đang bị ignore theo cấu hình repo; file vẫn có trên máy.

Backup ngoài repo: `C:/xampp/backups/CNPM/internship-management/20261214-preferred-lecturer-051944/`. Có main-before.sql, main-pre-normalization.sql, seed trước sửa, nguồn trước sửa, PDF trước sửa, guides-before, kế hoạch từng bản ghi, log PHP/HTTP/Apache/audit/verify/E2E/thuật toán và đối chiếu bảo toàn. `main-final.sql` là snapshot sau nghiệm thu. Không tạo SQL dư trong repo.

Sáu database cách ly của lần làm này được dump vào `test-databases/` ngoài repo trước dọn, kèm hash và kết quả dọn trong `cleanup-results.json`: preferred_seed, mcmf_preferred, preferred_fresh, presentation_review, review_before, review_generator (đều có tiền tố internship_roles_ và hậu tố _20261214). Chỉ dừng hai server test loopback 8198/8199 của lần làm này; Apache/MariaDB chính giữ hoạt động. Danh sách file Git trước khi bàn giao nằm `changed-files.txt`; chưa stage/commit/push.
