# Website quản lý và theo dõi tiến độ thực tập và đồ án sinh viên

Ứng dụng của Trường Đại học Vinh sử dụng PHP MVC, PDO, MySQL hoặc MariaDB trên cổng 3306, Tabler UI và Bootstrap. Điểm vào HTTP là thư mục public.

## Tác nhân và quy trình

| Tác nhân | Mã | Quyền nghiệp vụ |
|---|---|---|
| Quản trị viên | admin | Quản lý tài khoản, vai trò, đợt và mốc. Xem thống kê tổng hợp. |
| Trưởng bộ môn | department_head | Xét duyệt đề tài, theo dõi nguyện vọng, đối sánh hoặc phân công thủ công, chỉ định phản biện, công bố và theo dõi tiến độ theo đợt. |
| Giảng viên | lecturer | Đề xuất, sửa và gửi đề tài; theo dõi và đánh giá sinh viên theo nhiệm vụ được phân công. |
| Sinh viên | student | Tra cứu đợt và đề tài, gửi tối đa ba nguyện vọng, xem phân công, cập nhật nhật ký, nộp báo cáo và xem đánh giá của mình. |
| Đại diện doanh nghiệp | enterprise | Đề xuất đề tài thực tập, theo dõi, nhận xét và đánh giá sinh viên thực tập tại doanh nghiệp mình. |

Người dùng là tác nhân tổng quát có thể đăng nhập, đăng xuất, đổi mật khẩu và quản lý hồ sơ cá nhân. Bảng user_roles lưu quan hệ nhiều–nhiều giữa tài khoản và năm vai trò. Hướng dẫn và phản biện là nhiệm vụ của giảng viên trên từng phân công.

Quản trị viên tạo đợt → Giảng viên hoặc Đại diện doanh nghiệp đề xuất đề tài → Trưởng bộ môn xét duyệt → Sinh viên gửi nguyện vọng → Trưởng bộ môn phân công và công bố → Sinh viên cập nhật tiến độ → Người được giao đánh giá → Sinh viên xem kết quả.

- [Cài mới, nâng cấp và kiểm thử trên XAMPP](docs/INSTALLATION_GUIDE.md)
- [Yêu cầu và ma trận quyền](docs/REQUIREMENTS.md)
- [Hướng dẫn sử dụng](docs/USER_GUIDE.md)
- [Thiết kế dữ liệu](docs/DATABASE_DESIGN.md)
- [Kiến trúc ứng dụng](docs/SYSTEM_ARCHITECTURE.md)
- [Kiểm thử và kết quả](docs/TEST_CASES.md)
- [Đăng ký và phân công đồ án tốt nghiệp](docs/PROJECT_MATCHING.md)
- [Cài đặt hồ sơ nghiệp vụ và kịch bản trình bày](docs/ACADEMIC_WORKFLOW.md)
