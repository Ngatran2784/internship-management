# Hồ sơ nghiệp vụ để trình bày

Tài liệu nội bộ. Tên người dùng, đợt, đề tài, nhật ký và báo cáo được giả lập để bảo vệ đồ án. Không sử dụng như hồ sơ chính thức của Nhà trường.

## Nhập dữ liệu trên cơ sở dữ liệu riêng

Tạo một cơ sở dữ liệu có tên bắt đầu bằng internship_roles_, chẳng hạn internship_roles_presentation. Dùng MariaDB hoặc MySQL của XAMPP ở cổng 3306. Đối với cơ sở dữ liệu thử đã có dữ liệu, sao lưu trước và xác nhận đã có đúng năm vai trò cùng migration phân công đồ án. Bộ hồ sơ chạy độc lập trên bản cài mới, không cần chạy các bộ dữ liệu phục vụ bài kiểm thử cũ.

Từ thư mục dự án, chạy các lệnh PowerShell sau trên máy Windows. Trên cơ sở dữ liệu đã có dữ liệu, bỏ qua lệnh tạo DB và dùng tên bản sao đã xác minh.

    $db = 'internship_roles_presentation'
    & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root -e "CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -u root $db -e 'source database/internship_management_full.sql'
    python -m pip install reportlab
    $env:INTERNSHIP_TEST_DB = $db
    & C:\xampp\php\php.exe database/seeds/academic_workflow.php
    & C:\xampp\php\php.exe tests/test_academic_workflow.php

Dùng tùy chọn xác thực MySQL phù hợp với cấu hình máy. Nếu Python chưa có trong PATH, đặt INTERNSHIP_PYTHON thành đường dẫn python.exe có cài reportlab. Trình sinh báo cáo sử dụng phông Arial của Windows để hiển thị tiếng Việt. Hai tệp SQL tổng hợp đều dùng được và dẫn đến cùng bước nạp nghiệp vụ. PHP nạp dữ liệu riêng để có thể chọn ngày tương đối, băm mật khẩu và ghi tệp PDF thật.

Chạy lại seed trên cùng cơ sở dữ liệu sẽ giữ nguyên bộ hồ sơ đã nạp. Cửa sổ đăng ký được tính từ ngày chạy lần đầu. Nếu cần trình bày vào một thời điểm khác khi đợt đã kết thúc, tạo một cơ sở dữ liệu trình bày riêng mới. Để chuyển nguyên một bản đã nạp sang máy khác, chuyển cả bản SQL và thư mục tệp báo cáo. Với thành viên cài mới, chạy seed tại máy đó để tạo đủ tệp.

Có thể chạy ứng dụng trên máy chủ PHP riêng:

    & C:\xampp\php\php.exe -S 127.0.0.1:8144 -t public public/index.php

Truy cập http://127.0.0.1:8144/login. Tài khoản hiện có được giữ nguyên. Danh sách tài khoản và mật khẩu ngẫu nhiên của bộ hồ sơ mới lưu riêng trong thư mục LOCALAPPDATA/InternshipManagement/Presentation. Tệp không nằm trong ứng dụng web.

## Tài khoản đại diện

| Tác nhân | Mã | Nội dung trình bày |
|---|---|---|
| Quản trị viên | QT24001 | Tài khoản, vai trò, số liệu toàn trường, đợt và mốc |
| Trưởng bộ môn kiêm Giảng viên | BM24001 | Xét duyệt, danh sách đủ điều kiện, mô phỏng và công bố |
| Giảng viên | GV24001 | Chuyên môn, sinh viên đăng ký và tiến độ của sinh viên được giao |
| Sinh viên | SV24001 | Lĩnh vực thuật toán, gợi ý, ba nguyện vọng và lựa chọn dự phòng |
| Sinh viên | SV24031 | Kết quả đã công bố, nhật ký, báo cáo và tệp PDF |
| Đại diện doanh nghiệp | DN24001 | Sinh viên thuộc đề tài thực tập do tài khoản đề xuất |

## Kịch bản theo đợt

| Mã đợt | Trạng thái nghiệp vụ để trình bày |
|---|---|
| DA-TUYEN-CNTT | Đang mở. Có 30 sinh viên đủ điều kiện, cạnh tranh cùng NV1, hồ sơ phù hợp và các lựa chọn dự phòng. Chưa có phân công. |
| DA-TOIUU-CNTT | Đợt chuyên đề đối chứng có 36 sinh viên, 19 đề tài, 19 giảng viên có chỉ tiêu chính thức và chưa lưu phân công. |
| DA-PHANCONG-CNTT | Có hai bản nháp, một bản đã khóa và đã chỉ định phản biện. |
| DA-THUCHIEN-CNTT | Kết quả đồ án đã công bố, có nhật ký, báo cáo và phản biện. |
| TT-CHUYENMON-CNTT | Đợt thực tập đang thực hiện, có danh sách doanh nghiệp theo đề tài tiếp nhận và tiến độ sinh viên. |
| TT-LUUTRU-CNTT | Đợt thực tập đã đóng với lịch sử phân công, nhật ký và báo cáo. |
| DA-CHUANBI-CNTT | Đợt nháp, có đề tài và kế hoạch mốc tương lai. |

Đăng nhập bằng SV24001 và mở **Đồ án tốt nghiệp**, chọn DA-TUYEN-CNTT, lọc lĩnh vực Thuật toán và chọn **Chọn nguyện vọng**. Có thể chọn dự phòng rồi tích xác nhận trước khi lưu. Dùng BM24001 để mở cùng đợt và bấm **Chạy mô phỏng**. Kết quả được tính tại chỗ. Trong đợt này, hai sinh viên bị từ chối mọi lựa chọn và ba sinh viên chưa đăng ký. Chuyển sang DA-TOIUU-CNTT và chạy mô phỏng lần nữa để đối chiếu phương án bố trí đủ 36 sinh viên. Chuyển sang DA-PHANCONG-CNTT để xem tác dụng của khóa phân công.

Dùng SV24031 để mở **Kết quả phân công**, chọn DA-THUCHIEN-CNTT, rồi mở **Nhật ký** và xem chi tiết một tuần. Trong **Báo cáo và đánh giá**, chọn một báo cáo đã nộp, xem nhận xét và bấm **Tải tệp** để mở PDF. Dùng GV24001 để xem cùng luồng ở phía giảng viên. Dùng DN24001 và chọn TT-CHUYENMON-CNTT để trình bày phạm vi tiếp nhận thực tập.

## Số lượng trên bản cài mới

Bảng ghi số lượng ngay sau khi nạp, trước khi thao tác trong trình duyệt.

| Bảng | Trước | Sau |
|---|---:|---:|
| assignment_reviewers | 0 | 56 |
| internship_logs | 0 | 680 |
| internship_periods | 0 | 7 |
| internship_reports | 0 | 242 |
| milestones | 0 | 36 |
| project_assignment_locks | 0 | 1 |
| project_eligible_students | 0 | 129 |
| project_fallbacks | 0 | 7 |
| project_matching_runs | 0 | 0 |
| project_preferences | 0 | 268 |
| project_profiles | 0 | 175 |
| project_quota_requests | 0 | 0 |
| project_supervisor_quotas | 0 | 71 |
| project_topic_details | 0 | 83 |
| report_reviews | 0 | 241 |
| report_submissions | 0 | 263 |
| roles | 5 | 5 |
| topic_approvals | 0 | 107 |
| topic_assignments | 0 | 122 |
| topic_wishes | 0 | 458 |
| topics | 0 | 119 |
| user_roles | 0 | 193 |
| users | 0 | 192 |

Các báo cáo gồm trạng thái chờ nhận xét, đang nhận xét, đã duyệt, cần bổ sung và lịch sử nộp lại. Kỹ năng và lĩnh vực được lưu để bộ gợi ý tự tính điểm. Schema hiện tại liên kết tiếp nhận doanh nghiệp qua đề tài do tài khoản Đại diện doanh nghiệp đề xuất. Bộ hồ sơ sử dụng quan hệ sẵn có thay vì thêm bảng tổ chức hoặc bảng chấm điểm.


## Đối chiếu hai đợt phân công

### DA-TUYEN-CNTT

| Mã sinh viên | Nguyên nhân quan sát được |
|---|---|
| SV24016 | CNTT-016, CNTT-017 và CNTT-019 đều bị từ chối. Sinh viên chưa xác nhận dự phòng. |
| SV24027 | CNTT-008 là nguyện vọng duy nhất và bị từ chối. Sinh viên chưa xác nhận dự phòng. |
| SV24028, SV24029, SV24030 | Thuộc danh sách đủ điều kiện nhưng chưa đăng ký nguyện vọng hoặc xác nhận dự phòng. |

Bộ giải xếp được 25 trong 30 sinh viên. Các đề tài bị từ chối vẫn còn suất. Tăng một suất cho mỗi đề tài, hoặc tăng một suất cho mỗi giảng viên, đều giữ kết quả 25. Khi chỉ đổi trạng thái từ chối của hai sinh viên trong bản sao dữ liệu trong bộ nhớ, bộ giải xếp được 27. Phép đối chứng không ghi thay đổi vào cơ sở dữ liệu.

### DA-TOIUU-CNTT

SV24051 đăng ký sớm, chọn CD-CNTT-01 là NV1 và CD-CNTT-02 là NV2. SV24052 chỉ chọn CD-CNTT-01. Mỗi đề tài này có một suất, hai giảng viên khác nhau. 34 sinh viên còn lại có lựa chọn riêng trong 17 đề tài, mỗi đề tài hai suất. Hai thuật toán được chạy ở chế độ đối chứng, không ghi phân công. Các giới hạn đề tài và giảng viên tạo cùng số suất khả dụng thực tế cho trường hợp này.

- Thuật toán cũ giữ CD-CNTT-01 cho người đăng ký sớm nên xếp được 35/36.
- Min-Cost Max-Flow chuyển SV24051 sang CD-CNTT-02, xếp SV24052 vào CD-CNTT-01 và đạt 36/36.

Chạy lại bằng tests/test_academic_comparison.php trên cơ sở dữ liệu trình bày đã nạp. Số liệu phía trên lấy từ kết quả chạy, không được lưu sẵn trong seed.

## Đo hiệu năng

Chạy tests/benchmark_project_matching.php. Dùng đồ thị giả lập có một đề tài cho mỗi sinh viên, mỗi giảng viên có tối đa năm đề tài, ba cạnh lựa chọn mỗi sinh viên. Số liệu là trung vị của ba lần đo bộ giải PHP tại máy này, tính bằng mili giây và không gồm SQL hay HTTP.

| Sinh viên | Trung vị (ms) | Chậm nhất (ms) |
|---:|---:|---:|
| 10 | 1,013 | 1,157 |
| 50 | 17,044 | 20,690 |
| 100 | 67,101 | 72,392 |
| 500 | 4.441,524 | 6.133,035 |
| 1.000 | 36.036,452 | 37.832,502 |

Đây là số đo của bộ giải trên đồ thị thử, không phải cam kết thời gian phản hồi khi triển khai. Dùng tests/test_academic_downloads.py cùng đường dẫn danh sách tài khoản trong biến INTERNSHIP_PRESENTATION_ACCOUNTS để xác minh tải PDF theo phiên đăng nhập chủ sở hữu.
