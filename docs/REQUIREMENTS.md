# Yêu cầu nghiệp vụ và quyền hạn

| Nghiệp vụ | Quản trị viên | Trưởng bộ môn | Giảng viên | Sinh viên | Đại diện doanh nghiệp |
|---|---|---|---|---|---|
| Hồ sơ cá nhân và mật khẩu | Có | Có | Có | Có | Có |
| Tạo, sửa, khóa, mở khóa và gán vai trò | Có | | | | |
| Quản lý đợt và mốc | Có | | | | |
| Thống kê tiến độ | Toàn trường | Theo đợt | | | |
| Đề xuất, sửa và gửi đề tài | | | Đề tài mình | | Không có quyền |
| Xét duyệt và từ chối kèm lý do | | Theo đợt | | | |
| Xem và gửi nguyện vọng | | Xem theo đợt | | Gửi trong cửa sổ đăng ký | |
| Đối sánh, phân công, chỉ định phản biện và công bố | | Theo đợt | | | |
| Theo dõi tiến độ | Tổng hợp | Theo đợt | Theo nhiệm vụ | Dữ liệu của mình | Thực tập tại doanh nghiệp mình |
| Gửi nhật ký và báo cáo | | | | Dữ liệu của mình | |
| Xác nhận và đánh giá | | | Theo nhiệm vụ | Xem kết quả của mình | Thực tập tại doanh nghiệp mình |

Quản trị viên muốn xét duyệt hoặc phân công cần được gán thêm vai trò Trưởng bộ môn.

Sinh viên chọn tối đa ba đề tài khác nhau theo thứ tự ưu tiên sau khi hệ thống tự xét điều kiện và Trưởng bộ môn xác nhận danh sách hàng loạt hoặc ngoại lệ có lý do. Sau công bố phân công, sinh viên xem kết quả và ứng tuyển vị trí thực tập; doanh nghiệp xét đơn hoặc tiếp nhận sinh viên được giới thiệu trong đợt. Đại diện doanh nghiệp chỉ xem, nhận xét và đánh giá sinh viên đã tiếp nhận vào vị trí của doanh nghiệp mình. Giảng viên hướng dẫn và phản biện chấm hai loại phiếu theo nhiệm vụ; Trưởng bộ môn khóa và công bố điểm, Quản trị viên chỉ xem. Điểm doanh nghiệp công bố riêng; tỷ lệ tổng hợp hiện hành là 50% GVHD + 50% GVPB, chưa có căn cứ thay tỷ lệ này.

Tài khoản đa vai trò có các mục điều hướng tương ứng. Mỗi yêu cầu có xác thực phiên và kiểm tra phạm vi nghiệp vụ ở controller. Các thao tác thay đổi dữ liệu có kiểm tra CSRF.
