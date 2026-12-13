# Kiểm tra sau PR #16 và sửa P2/P3 — 10/12/2026

## Mã local sau merge

- Đã fetch và xác nhận `origin/feature/project-setup` ở merge commit `67741ce317e30d7f3f8c70a3111ec8459ec66677`.
- Nhánh local `feature/project-setup` đã được fast-forward đến cùng commit.
- Công việc tiếp theo nằm trên nhánh mới `codex/p2-p3-postmerge`, HEAD là merge commit trên. Không commit/push/merge thêm.
- Khi bắt đầu, local còn ở `4e3b7cf` và có sửa chưa commit từ lần kiểm tra trước. Đã sao lưu patch và các tệp chưa được theo dõi, rồi mang nguyên thay đổi sang nhánh mới.
- Hai sửa bổ sung **chưa có trong merge commit**: chuyển hướng XAMPP bằng REQUEST_URI và khóa transaction khi xóa nguyện vọng. Chúng hiện có trong working tree của nhánh mới; cần đưa vào commit/PR tiếp theo.

## Chuyển hướng XAMPP và khóa xóa nguyện vọng

- http://localhost/CNPM/internship-management/ chuyển đúng tới public/login và trả 200; không còn URL chứa đường dẫn ổ đĩa.
- .git/HEAD, tmp/, config/database.php, tests/seed_dev.php trả 403; CSS và JS mới trả 200.
- `TopicWish::deleteByStudentAndPeriod` khóa dòng đợt trong transaction và kiểm tra lại trạng thái trước khi xóa.
- Regression hai kết nối: xóa phải chờ công bố, sau đó bị từ chối; nguyện vọng vẫn nguyên vẹn.

## Nguyện vọng liên tiếp, xác nhận bỏ và dồn thứ tự

- Server từ chối NV2 khi thiếu NV1, NV1+NV3 khi thiếu NV2, kể cả POST dạng mảng bỏ qua HTML.
- Dữ liệu cũ thiếu thứ tự chỉ hiện cảnh báo trong danh sách/form thực tập và form đồ án; không sửa DB khi mở trang.
- Khi bỏ một lựa chọn đã có trên form, hộp xác nhận cho phép **Giữ nguyên** hoặc **Bỏ và dồn thứ tự**. Xác nhận dồn các đề tài và ghi chú còn lại về NV1 → NV2 → NV3; chỉ ghi khi bấm Lưu.
- Dùng chung script `public/assets/js/wish-order.js` cho form thực tập và đồ án.
- Đã kiểm tra bằng trình duyệt: hủy bỏ NV2 giữ đủ ba lựa chọn; xác nhận bỏ NV2 chuyển NV3 và ghi chú về NV2; tiếp tục bỏ NV1 chuyển lựa chọn còn lại cùng ghi chú về NV1. Lưu và kiểm tra DB thử cho đúng kết quả.
- Sau công bố vẫn khóa mọi thao tác thay đổi; server kiểm tra lại kể cả form được mở từ trước.

## Đợt mặc định cho giảng viên

- Ưu tiên đợt đang trong thời gian thực hiện có phân công hướng dẫn/phản biện đã công bố; tiếp theo là đợt có đề tài giảng viên đề xuất hoặc được chỉ định hướng dẫn.
- Nếu không có công việc đang diễn ra, xét công việc liên quan ở các đợt khác rồi mới dùng đợt mặc định chung. Trong cùng mức ưu tiên giữ thứ tự start_date/id mới nhất.
- Một đợt được đánh dấu active nhưng chưa tới ngày bắt đầu không lấn át công việc đang thực hiện.
- Áp dụng thống nhất cho dashboard, danh sách sinh viên được giao và trang đồ án. Chọn đợt hợp lệ bằng tay vẫn được tôn trọng.

## Ẩn đợt nháp

- Admin và Trưởng bộ môn tiếp tục thấy đợt nháp; giảng viên, sinh viên, doanh nghiệp không thấy trong các danh sách chọn đợt nghiệp vụ.
- Dashboard không chọn được đợt nháp bằng ID đối với người không có quyền; danh sách/chi tiết đề tài không lộ đề tài trong đợt nháp.
- Trang đồ án và danh sách sinh viên giảng viên/doanh nghiệp từ chối ID đợt ngoài danh sách được thấy. Thống kê/Excel loại đợt nháp và từ chối lọc trực tiếp đợt nháp ngoài quyền.
- Không xóa, chuyển trạng thái hoặc thay đổi dữ liệu đợt nào.

## Bảng trên màn hình nhỏ

- Cho phép các phần tử flex/grid thu nhỏ; bảng rộng cuộn trong `.table-responsive`; card chứa bảng không kéo rộng trang.
- Bố cục vùng tiêu đề card được xuống dòng khi cần; tăng phiên bản CSS để tránh cache bản cũ.
- Đã kiểm tra ở 390 × 844: nguyện vọng, phân công Admin, đề tài chờ duyệt, sinh viên giảng viên và sinh viên doanh nghiệp. Vùng cuộn rộng khoảng 358 px, nội dung bảng rộng 725–1468 px; chiều rộng trang không vượt viewport.
- Admin vẫn thấy chế độ chỉ đọc ở phân công. Các trang năm vai trò đăng nhập và dựng giao diện thành công trên DB cách ly.

## Bỏ ô Ghi nhớ đăng nhập

- Trước khi sửa, HTML gửi trường `remember` nhưng AuthController không đọc trường này. Cookie phiên có lifetime 0; không có token đăng nhập dài hạn hoặc luồng khôi phục phiên từ token.
- Đã kiểm tra đăng nhập có/không gửi remember: cả hai chỉ có cookie phiên, không có cookie xác thực bền vững.
- Sau khi người dùng đồng ý, đã bỏ checkbox khỏi trang đăng nhập. Giữ nguyên cơ chế xác thực và thời hạn phiên.
- Đã tải lại trang đăng nhập XAMPP: HTTP 200, không còn checkbox, bố cục bình thường, không có lỗi console. PHP lint và git diff --check đều đạt.
- Nếu cần chức năng thật, nên triển khai token ngẫu nhiên lưu bản băm ở DB, cookie HttpOnly/SameSite/Secure khi chạy HTTPS, hạn dùng rõ ràng, xoay token và thu hồi khi đăng xuất/đổi mật khẩu. Không chỉ kéo dài PHPSESSID hoặc lưu mật khẩu trên trình duyệt.

Test P2/P3 mới đọc mật khẩu qua các biến môi trường `INTERNSHIP_TEST_PASSWORD_ADMIN`, `INTERNSHIP_TEST_PASSWORD_HEAD`, `INTERNSHIP_TEST_PASSWORD_LECTURER`, `INTERNSHIP_TEST_PASSWORD_STUDENT`, `INTERNSHIP_TEST_PASSWORD_ENTERPRISE`; không chứa mật khẩu trong mã nguồn.

Rà soát các dòng thêm mới và toàn bộ tệp chưa được theo dõi không phát hiện mật khẩu/khóa bí mật hay tệp tạm. `config/database.php`, `tmp/` và tệp upload vẫn được Git ignore; chưa stage hoặc commit tệp nào.

## Kiểm thử và bảo toàn dữ liệu

- DB cách ly: `internship_roles_mcmf_postmerge_220540`, tạo từ bản sao DB chính; **không chạy seed**.
- Bản sao trước kiểm tra: `C:\Users\hoang\.codex\backups\internship-management\postmerge_20261210_220224\main-before.sql`.
- Trong cùng thư mục có patch ban đầu, log test, cấu hình Apache thử ở loopback 8126, kết quả kiểm tra tài khoản chỉ đọc và bằng chứng dump.
- Bộ HTTP năm vai trò trước và sau sửa: **146 PASS** mỗi lần. HTTP đồ án: **26 dòng PASS** kèm assert trạng thái các thao tác. HTTP thống kê: **49 PASS**. Bộ HTTP P2/P3 mới: **32 PASS**.
- Các bộ PHP nguyện vọng, chuyển đợt, quyền đề tài, xét duyệt, mốc tiến độ, thống kê và khóa công bố đều đạt. Kiểm tra cú pháp 162 tệp PHP không lỗi; các script Python được kiểm tra cú pháp.
- Một lần thử P2 ban đầu phát hiện đợt active tương lai lấn át đợt đang thực hiện; đã sửa cách xếp ưu tiên ngày. Khi chạy lại với fixture hồi quy khác cùng DB, đã làm fixture kiểm tra độc lập với thứ tự công việc có sẵn; bản cuối đạt.
- Đã so sánh dump DB chính với bản sao trước lượt này, chỉ bỏ thời điểm kết thúc dump: trùng nhau. Không chạy migration mới, không sửa DB chính.
- Không đổi mật khẩu, khóa/xóa tài khoản, gán/thu hồi quyền, xóa tmp hoặc phân công bổ sung trên dữ liệu chính.

## Báo cáo riêng về dữ liệu tài khoản

- DB chính còn một dòng `training_dept`, một liên kết vai trò ở tài khoản `pdt001`. Vai trò này bị loại khỏi danh sách quyền hợp lệ của ứng dụng; tài khoản chỉ có vai trò này không đăng nhập được. Chưa tự ánh xạ sang Admin hoặc vai trò khác. (Cập nhật 13/12/2026: đã xử lý, DB chính không còn `training_dept`; `pdt001` ở trạng thái vô hiệu hóa.)
- Kiểm tra hash chỉ đọc phát hiện chín tài khoản còn khớp mật khẩu mẫu hoặc mật khẩu phổ biến. Chi tiết không chứa hash/mật khẩu được lưu ngoài web trong `accounts-readonly.json` cùng thư mục bản sao. Danh sách được báo riêng trong chat; chưa thay đổi tài khoản nào.
- DB chính được cấu hình hiện không có đợt `DA-TUYEN-CNTT`; không tạo dữ liệu để dựng lại trạng thái 25/30.
