# Yêu cầu nghiệp vụ và quyền hạn

| Nghiệp vụ | Quản trị viên | Trưởng bộ môn | Giảng viên | Sinh viên | Đại diện doanh nghiệp |
|---|---|---|---|---|---|
| Hồ sơ cá nhân và mật khẩu | Có | Có | Có | Có | Có |
| Tạo, sửa, khóa, mở khóa và gán vai trò | Có | | | | |
| Quản lý đợt và mốc | Có | | | | |
| Thống kê tiến độ | Toàn trường | Theo đợt | | | |
| Đề xuất, sửa và gửi đề tài | | | Đề tài mình | | Đề tài thực tập của mình |
| Xét duyệt và từ chối kèm lý do | | Theo đợt | | | |
| Xem và gửi nguyện vọng | | Xem theo đợt | | Gửi trong cửa sổ đăng ký | |
| Đối sánh, phân công, chỉ định phản biện và công bố | | Theo đợt | | | |
| Theo dõi tiến độ | Tổng hợp | Theo đợt | Theo nhiệm vụ | Dữ liệu của mình | Thực tập tại doanh nghiệp mình |
| Gửi nhật ký và báo cáo | | | | Dữ liệu của mình | |
| Xác nhận và đánh giá | | | Theo nhiệm vụ | Xem kết quả của mình | Thực tập tại doanh nghiệp mình |

Quản trị viên muốn xét duyệt hoặc phân công cần được gán thêm vai trò Trưởng bộ môn.

Sinh viên chọn tối đa ba đề tài khác nhau theo thứ tự ưu tiên. Sau công bố, sinh viên xem kết quả, Đại diện doanh nghiệp xem danh sách tiếp nhận. Giảng viên hướng dẫn và Đại diện doanh nghiệp xử lý nhật ký và nhận xét báo cáo thuộc phạm vi được giao. Phân công phản biện phục vụ tra cứu kết quả và tiến độ.

Tài khoản đa vai trò có các mục điều hướng tương ứng. Mỗi yêu cầu có xác thực phiên và kiểm tra phạm vi nghiệp vụ ở controller. Các thao tác thay đổi dữ liệu có kiểm tra CSRF.
