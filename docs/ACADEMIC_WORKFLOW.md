# Hồ sơ nghiệp vụ và trình diễn

Bộ dữ liệu hiện hành là `database/02_seed_data.sql`: 373 tài khoản giả lập, đúng 5 vai trò, 20 doanh nghiệp, 13 đợt, 192 đề tài, 758 nguyện vọng, 212 phân công và 998 PDF trong `public/uploads/reports/seed/`. Không chứa tài khoản cũ của database đang vận hành.

Cài mới bằng `database/01_schema.sql` rồi `database/02_seed_data.sql` trên database rỗng, theo [hướng dẫn cài đặt](INSTALLATION_GUIDE.md). Không nạp lại seed vào database đang dùng. Không cần chạy thêm script sinh dữ liệu hoặc migration khi cài mới. Các script `tests/seeds/academic_workflow.php`, `academic_comparison.php`, `core_operational_data.php` phục vụ fixture lịch sử riêng; không trộn chúng vào bộ dữ liệu hiện hành.

## Tài khoản

| Tác nhân | Tài khoản đại diện |
|---|---|
| Quản trị viên | QT01 |
| Trưởng bộ môn | TBM01 |
| Giảng viên | GV0001 |
| Sinh viên | SV22021 |
| Đại diện doanh nghiệp | DN01A |

Mật khẩu mẫu: `Cnpm@2026`. Trong SQL chỉ lưu bcrypt. Đổi mật khẩu khi triển khai thật. Các tài khoản cũ trên database vận hành được giữ nguyên; không mặc định chúng dùng mật khẩu mẫu này.

## Đợt trình diễn

| Mã đợt | Trạng thái đầu | Kết quả đối chứng MCMF / tham lam |
|---|---|---|
| TT2627-HK1C | Active, 50 sinh viên có nguyện vọng, chưa phân công | 41 / 37 |
| TT2627-HK2A | Active, 42 sinh viên có nguyện vọng, chưa phân công | 36 / 30 |
| TT2627-HK1D | Active, 10 sinh viên có nguyện vọng, chưa phân công | 10 / 8 |
| DA2627-HK2A | Active, 46 sinh viên đủ điều kiện (41 có nguyện vọng), chưa phân công | 29; khớp bộ giải độc lập về luồng và chi phí |
| DA2627-HK2B | Active, đề xuất/xét duyệt đề tài; chưa có danh sách sinh viên đủ điều kiện | Chưa có dữ liệu để diễn phân công |
| TT2627-HK2B | Draft, chưa có đề tài/nguyện vọng/phân công | Dùng minh họa đợt mới |

Ngày trong SQL tính theo `CURDATE()` lúc nạp. Database đã nạp không tự dịch ngày: xem `start_date`, `end_date`, `status` trước buổi diễn. Hệ thống mở đăng ký khi đợt active và ngày hiện tại nằm trong khoảng bắt đầu–kết thúc; không có hai cửa sổ đăng ký/phân công độc lập.

Quy trình: QT01 quản lý tài khoản/đợt/mốc → GV0001 đề xuất, TBM01 duyệt → sinh viên đăng ký → TBM01 chạy thử, phân công và công bố → giao phản biện → nhật ký/báo cáo → chấm GVHD/GVPB → khóa/công bố điểm → thống kê/xuất. Quản trị viên chỉ xem phân công; không chạy thuật toán thay trưởng bộ môn.

Ví dụ theo dõi: SV22021 / GV0003, TT2627-HK1B-01, đợt TT2627-HK1B, phân công 358 đã công bố. Ví dụ nhật ký/báo cáo: SV22030 / GV0015, TT2627-HK1B-12. Ví dụ điểm đã khóa: SV21001 / GV0009 (hướng dẫn) / GV0024 (phản biện), DA2627-HK1B-07.

## Kiểm tra trên môi trường cách ly

Đặt `INTERNSHIP_TEST_DB` cho tiến trình PHP kiểm thử, dùng tên `internship_roles_*`; cấu hình `config/database.php` của ứng dụng chính không đổi. Khởi chạy máy chủ loopback riêng với biến môi trường đó, rồi đặt `INTERNSHIP_TEST_URL` trỏ tới đúng máy chủ khi chạy HTTP.

- `php tests/seeds/enrich/audit_data.php <database> --seed`: 39 kiểm tra cho bản cài mới. Bỏ `--seed` khi kiểm tra database vận hành; email người dùng thật hợp lệ không bị coi là lỗi dữ liệu giả lập.
- `php tests/seeds/enrich/algo_analysis.php`: kiểm chứng độc lập luồng và chi phí; chỉ đọc, yêu cầu `INTERNSHIP_TEST_DB`.
- `php tests/seeds/enrich/e2e_web.php <database> <port>`: 43 ca có thao tác ghi; dùng database seed cách ly còn nguyên trạng thái.
- `python tests/test_academic_downloads.py`: tải 998 PDF bằng tài khoản chủ sở hữu và kiểm tra nội dung; dùng database seed cách ly có tên `internship_roles_presentation_*`.
- `python tests/test_pagination_http.py`: 125 ca phân trang, đầu vào, bộ lọc, phân quyền năm vai trò và POST đăng xuất; cần `beautifulsoup4`, database seed cách ly chưa bị thay dữ liệu nghiệp vụ.
- Các bộ kiểm thử dùng `tests/seed_dev.php` cần database fixture riêng chỉ nạp schema rồi seed_dev; không chạy lên bộ seed trình diễn. `test_clean_migration.php` yêu cầu tên riêng `internship_roles_migration`.

Thư viện Python kiểm tra/tạo báo cáo: `pypdf`, `beautifulsoup4`, `reportlab`, `fonttools`. PDF đi kèm đủ dùng khi cài mới; chỉ cần công cụ sinh PDF nếu chỉnh nội dung dữ liệu mẫu.

## Khôi phục

Trước bài diễn có thao tác ghi, sao lưu cả database và uploads ra ngoài repository. Khôi phục vào môi trường cách ly sau bài diễn; không xóa riêng phân công hoặc nhập seed đè lên dữ liệu người dùng. Đăng nhập lại sau khôi phục. Trên database chính, giữ nguyên bốn đợt chưa phân công và chỉ dùng thao tác xem/chạy thử không ghi.

Kết quả nghiệm thu và ngoại lệ được ghi tại [FINAL_ACCEPTANCE.md](FINAL_ACCEPTANCE.md).


## Nghiệm thu đăng ký và dữ liệu 14/12/2026

Xem [REGISTRATION_DATA_REVIEW.md](REGISTRATION_DATA_REVIEW.md) về điều kiện đăng ký và lý do cụ thể, GV mong muốn theo đợt, công thức gợi ý, chuẩn hóa 27 đề tài sai lĩnh vực và 998 PDF mẫu. Tài khoản đăng ký trống trên DB chính: SV22017/DA2627-HK2A; thực tập SV21009/TT2627-HK2A đã có 1 NV. DA2627-HK2B chưa có SV đủ điều kiện. Bộ giải/trọng số không đổi; kết quả tính thử DA2627-HK2A có khác biệt được kiểm chứng độc lập, không ghi lên kết quả đã công bố. Audit DB chính vẫn 38/39 do hai tài liệu lịch sử thiếu; bản nhập sạch39/39.


## Quản lý sinh viên đủ điều kiện — cập nhật 14/12/2026

Luồng hiện hành (17/12/2026): QTV cấu hình điều kiện và nhập học vụ chính thức; hệ thống tự xét, TBM xác nhận danh sách hàng loạt hoặc ngoại lệ có lý do. QTV chỉ đọc danh sách, không thêm tay SV. Dùng chung project_eligible_students, kiểm tra cả membership và điều kiện hiện tại khi đăng ký/phân công mới, không xóa lịch sử. Xem [hướng dẫn](PERIOD_ELIGIBILITY.md) và [nghiệm thu cuối](AUDIT_REPORT.md).
