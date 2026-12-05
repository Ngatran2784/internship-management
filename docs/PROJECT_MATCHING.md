# Đăng ký và phân công đồ án tốt nghiệp

## Cập nhật cơ sở dữ liệu

Bản cài mới dùng một trong hai tệp SQL tổng hợp. Trên bản sao của cơ sở dữ liệu hiện có, chạy database/migrations/create_project_matching.sql sau các migration nền và chuẩn hóa vai trò. Tệp này dùng CREATE TABLE IF NOT EXISTS. Dữ liệu nguyện vọng và phân công sẵn có tiếp tục được đọc từ các bảng cũ.

Để tạo dữ liệu minh họa, chạy tests/seed_dev.php trên cơ sở dữ liệu thử rồi nhập database/seeds/project_matching.sql. Seed chỉ thêm danh sách đủ điều kiện, chỉ tiêu và hồ sơ minh họa. Đề tài, nguyện vọng, xác nhận và phân công thử được tạo bằng bài kiểm thử HTTP hoặc thao tác qua giao diện.

## Thao tác

Mở **Đồ án tốt nghiệp** và chọn đợt. Trưởng bộ môn lập danh sách sinh viên đủ điều kiện, gán giảng viên hướng dẫn chính cho đề tài và xác nhận tổng chỉ tiêu theo giảng viên. Giảng viên bổ sung hồ sơ chuyên môn, thông tin đề tài, đề xuất chỉ tiêu theo đợt, rồi xử lý các lựa chọn thuộc đề tài mình hướng dẫn. Quản trị viên xem số liệu tổng hợp trừ khi có thêm quyền nghiệp vụ. Đại diện doanh nghiệp tiếp tục dùng luồng thực tập.

Sinh viên có thể khai báo kỹ năng, lĩnh vực, công nghệ, từ khóa và giảng viên mong muốn. Tìm theo lĩnh vực và giảng viên, chọn tối đa ba nguyện vọng và xác nhận riêng từng đề tài dự phòng. Lưu lựa chọn khi đợt còn mở. Đảo thứ tự hoặc lưu lại một đề tài đang giữ nguyên thời điểm của đề tài đó. Lựa chọn mới hoặc được thêm lại sau khi bỏ nhận thời điểm mới. Việc xem gợi ý không đăng ký hoặc xác nhận dự phòng.

Giảng viên có thể chấp nhận, chấp nhận với ưu tiên thấp, xếp hạng, từ chối kèm lý do hoặc đặt lại chưa đánh giá. Hạng 1 cao nhất; 0 là chưa xếp hạng. Trưởng bộ môn có thể xác nhận trung lập, kèm lý do, khi chưa có đánh giá. Xác nhận trung lập được ghi riêng với chấp nhận của giảng viên và không ghi đè từ chối. Đăng ký cũ vẫn đọc được nhưng phải nằm trong danh sách đủ điều kiện và có xác nhận hợp lệ.

Trưởng bộ môn chạy mô phỏng rồi xem các suất giữ lại, nguyện vọng trúng, dự phòng và danh sách cần bố trí. Có thể gán thủ công một cặp hợp lệ trong chỉ tiêu và khóa bản nháp để giữ qua lần chạy tiếp theo. Duyệt lưu bản nháp. Công bố làm kết quả xuất hiện cho sinh viên. Nếu khóa, chỉnh dữ liệu hoặc thay đổi phương án sau mô phỏng, tạo phiên bản mới trước khi duyệt hoặc công bố. Phân công đã công bố, có phản biện hoặc có nhật ký/báo cáo được giữ lại. Cần rà soát nếu dữ liệu cũ chưa có chỉ tiêu hiện hành hoặc xung đột với chỉ tiêu.

## Cách tính

Gợi ý dùng Jaccard trên lĩnh vực (30), kỹ năng (25), công nghệ (20), từ khóa và hướng nghiên cứu (15), lĩnh vực chuyên môn đã khai (5), cùng 5 điểm nếu trùng giảng viên mong muốn. Đề tài phải được duyệt trong đợt, có người hướng dẫn hợp lệ và đáp ứng kỹ năng bắt buộc đã khai. Điểm gợi ý dựa trên dữ liệu tự khai và chỉ dùng để hỗ trợ chọn hoặc phân xử phương án dự phòng. Không dùng GPA hay dịch vụ bên ngoài.

Mạng luồng theo thứ tự nguồn → sinh viên → đề tài → giảng viên → đích. Trừ kết quả cố định khỏi chỉ tiêu trước khi tạo mạng. Chạy đường tăng luồng ngắn nhất trên đồ thị dư có cạnh ngược cho đến hết đường tăng. Số sinh viên đã xếp là mục tiêu cao nhất. Chi phí nguyên được so sánh lần lượt theo số suất dự phòng, số không đạt NV1, NV2, NV3, độ phù hợp dự phòng, hạng của giảng viên, thời điểm nộp và thứ tự ổn định. Kiểm tra giá trị mỗi thành phần theo số đỉnh trước khi tính để tránh tràn số.

Ảnh chụp dữ liệu được băm SHA-256 và lưu cùng kết quả mô phỏng. Duyệt và công bố đọc lại dữ liệu trong giao dịch và khóa dòng đợt. Chỉ phương án mới nhất khớp dữ liệu mới được chuyển trạng thái.

## Kiểm thử

- Unit và so sánh với vét cạn 100 tình huống nhỏ bằng tests/test_min_cost_max_flow.php.
- HTTP với đủ bảy tài khoản mẫu, luồng đề xuất nguyện vọng đến công bố bằng tests/test_project_matching_http.py. Chạy trên localhost và đặt INTERNSHIP_TEST_DB là internship_roles_mcmf hoặc tên cơ sở dữ liệu thử cùng tiền tố. Máy chủ thử mặc định ở cổng HTTP 8141, MySQL vẫn ở 3306.
- Hồi quy thực tập qua tests/test_assignment_matching.php, tests/test_topic_wishes.php và tests/test_five_roles_http.py.
