# Đăng ký và phân công đồ án tốt nghiệp

## Cập nhật cơ sở dữ liệu

Bản cài mới nạp `database/01_schema.sql` rồi `database/02_seed_data.sql`. Trên bản sao của cơ sở dữ liệu hiện có, chạy `database/migrations/upgrade_database.php` sau khi chuẩn hóa vai trò. Dữ liệu nguyện vọng và phân công hiện có được giữ nguyên.

Dữ liệu minh họa đối sánh đã có sẵn trong `02_seed_data.sql`: đợt DA-TUYEN-CNTT (30 sinh viên đủ điều kiện, cạnh tranh cùng nguyện vọng 1, chưa phân công) và DA-TOIUU-CNTT (36 sinh viên, 19 đề tài, chưa lưu phân công) để chạy thuật toán Min-Cost Max-Flow.

## Thao tác

Mở **Đồ án tốt nghiệp** và chọn đợt. Danh sách sinh viên đủ điều kiện do hệ thống tự xét và Trưởng bộ môn xác nhận tại **Xét điều kiện tham gia** (xem `PERIOD_ELIGIBILITY.md`). Trưởng bộ môn gán giảng viên hướng dẫn chính cho đề tài và xác nhận tổng chỉ tiêu theo giảng viên. Giảng viên bổ sung hồ sơ chuyên môn, thông tin đề tài, đề xuất chỉ tiêu theo đợt, rồi xử lý các lựa chọn thuộc đề tài mình hướng dẫn. Quản trị viên xem số liệu tổng hợp trừ khi có thêm quyền nghiệp vụ. Đại diện doanh nghiệp tiếp tục dùng luồng thực tập.

Sinh viên có thể khai báo kỹ năng, lĩnh vực, công nghệ, từ khóa và giảng viên mong muốn. Tìm theo lĩnh vực và giảng viên, chọn tối đa ba nguyện vọng và xác nhận riêng từng đề tài dự phòng. Lưu lựa chọn khi đợt còn mở. Đảo thứ tự hoặc lưu lại một đề tài đang giữ nguyên thời điểm của đề tài đó. Lựa chọn mới hoặc được thêm lại sau khi bỏ nhận thời điểm mới. Việc xem gợi ý không đăng ký hoặc xác nhận dự phòng.

Giảng viên có thể chấp nhận, chấp nhận với ưu tiên thấp, xếp hạng, từ chối kèm lý do hoặc đặt lại chưa đánh giá. Hạng 1 cao nhất; 0 là chưa xếp hạng. **Chưa đánh giá không phải từ chối**: nguyện vọng giảng viên chưa xét vẫn là cạnh hợp lệ với hạng trung lập; chỉ từ chối chính thức mới loại cạnh. Trưởng bộ môn vẫn có thể xác nhận trung lập kèm lý do; xác nhận này không ghi đè từ chối. Đăng ký phải nằm trong danh sách đủ điều kiện đã xác nhận.

Trưởng bộ môn chạy mô phỏng rồi xem các suất giữ lại, nguyện vọng trúng, dự phòng và danh sách cần bố trí. Có thể gán thủ công một cặp hợp lệ trong chỉ tiêu và khóa bản nháp để giữ qua lần chạy tiếp theo. Duyệt lưu bản nháp. Công bố làm kết quả xuất hiện cho sinh viên. Nếu khóa, chỉnh dữ liệu hoặc thay đổi phương án sau mô phỏng, tạo phiên bản mới trước khi duyệt hoặc công bố. Phân công đã công bố, có phản biện hoặc có nhật ký/báo cáo được giữ lại. Cần rà soát nếu dữ liệu cũ chưa có chỉ tiêu hiện hành hoặc xung đột với chỉ tiêu.

## Cách tính

Độ phù hợp dùng Jaccard trên lĩnh vực (30), kỹ năng (25), công nghệ (20), từ khóa và hướng nghiên cứu (15), lĩnh vực chuyên môn đã khai (5), cùng 5 điểm nếu trùng giảng viên mong muốn (Weighted Scoring, thang 0–100). Đề tài phải được duyệt trong đợt, có người hướng dẫn hợp lệ và đáp ứng kỹ năng bắt buộc đã khai (ràng buộc cứng). Điểm được tính cho **mọi** lựa chọn hợp lệ (NV1–NV3 và dự phòng) và đi vào chi phí luồng; điểm và lý do được lưu trong kết quả mô phỏng. Không dùng GPA hay dịch vụ bên ngoài.

Mạng luồng theo thứ tự nguồn → sinh viên → đề tài → giảng viên → đích. Trừ kết quả cố định khỏi chỉ tiêu trước khi tạo mạng. Chạy đường tăng luồng ngắn nhất trên đồ thị dư có cạnh ngược cho đến hết đường tăng. Số sinh viên đã xếp là mục tiêu cao nhất. Chi phí là véc-tơ nguyên 8 chiều so sánh từ điển: (0) số suất dự phòng, (1–3) số không đạt NV1, NV2, NV3, (4) 100 − độ phù hợp, (5) hạng mong muốn của giảng viên (chưa đánh giá = trung lập, ưu tiên thấp bị đẩy sau), (6) tải hướng dẫn, (7) đồng hạng. Tải hướng dẫn được mô hình hóa ngay trong đồ thị: cạnh giảng viên → đích tách thành các cạnh đơn vị có chi phí lồi `⌊100·(đang hướng dẫn + k)/chỉ tiêu⌋`, nên suất thứ k của người đã nhiều sinh viên đắt hơn — phương án cân bằng tải khi các tiêu chí trước như nhau. Đồng hạng dùng băm tất định `crc32(đợt:sinh viên:đề tài) mod 1000`: minh bạch, tái lập được và **không** dựa vào thời điểm đăng ký. Kiểm tra giá trị mỗi thành phần theo số đỉnh trước khi tính để tránh tràn số.

Ảnh chụp dữ liệu được băm SHA-256 và lưu cùng kết quả mô phỏng. Duyệt và công bố đọc lại dữ liệu trong giao dịch và khóa dòng đợt. Chỉ phương án mới nhất khớp dữ liệu mới được chuyển trạng thái.

## Kiểm thử

- Unit, cân bằng tải, so sánh với vét cạn 100 tình huống nhỏ (có chi phí tải) và quy mô 600 sinh viên/120 đề tài/40 giảng viên bằng tests/test_min_cost_max_flow.php.
- HTTP với đủ bảy tài khoản mẫu, luồng đề xuất nguyện vọng đến công bố bằng tests/test_project_matching_http.py. Chạy trên localhost và đặt INTERNSHIP_TEST_DB là internship_roles_mcmf hoặc tên cơ sở dữ liệu thử cùng tiền tố. Máy chủ thử mặc định ở cổng HTTP 8141, MySQL vẫn ở 3306.
- Hồi quy thực tập qua tests/test_assignment_matching.php, tests/test_topic_wishes.php và tests/test_five_roles_http.py.
