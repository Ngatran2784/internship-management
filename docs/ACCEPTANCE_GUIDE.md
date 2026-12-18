# Hướng dẫn kiểm tra và trình bày website — 17/12/2026

## Chuẩn bị

Website XAMPP: `http://localhost/CNPM/internship-management/public/login`. Môi trường đã nghiệm thu trực tiếp: `http://127.0.0.1:8125/login`, CSDL `internship_roles_presentation_audit`. Các thao tác chấm, nhận xét và công bố dưới đây đã thực hiện trên bản sao này; CSDL chính không bị thay điểm.

Để mở lại môi trường thử khi cần, bảo đảm MySQL trong XAMPP đang chạy, rồi mở PowerShell tại thư mục dự án:

```powershell
$env:INTERNSHIP_TEST_DB = 'internship_roles_presentation_audit'
& C:/xampp/php/php.exe -d date.timezone=Asia/Ho_Chi_Minh -S 127.0.0.1:8125 -t public public/index.php
```

Giữ cửa sổ máy chủ trong lúc trình bày. Không nạp seed hoặc khôi phục SQL đè lên CSDL chính. Mã ID dưới đây chỉ dùng cho CSDL thử đã nghiệm thu; khi dùng bản cài khác, tìm theo mã đợt và mã sinh viên trên giao diện.

| Tác nhân | Tài khoản trong môi trường thử | Mật khẩu dữ liệu mẫu | Dùng để |
|---|---|---|---|
| Quản trị viên | admin | Admin@123 | Quản lý đợt, học vụ; xem kết quả ở chế độ chỉ đọc |
| Trưởng bộ môn | tbm001 | Tbm@12345 | Xét điều kiện, phân công, giao phản biện, khóa/công bố |
| GV hướng dẫn | GV0003 | Cnpm@2026 | Hướng dẫn SV22021, đợt TT2627-HK1B |
| GV phản biện | GV0005 | Cnpm@2026 | Được giao phản biện SV22021 trong lần nghiệm thu này |
| Sinh viên | SV22021 | Cnpm@2026 | Nhật ký, báo cáo, kết quả đã công bố |
| Doanh nghiệp | DN03B | Cnpm@2026 | Sinh viên đã tiếp nhận, nhật ký, nhận xét và phiếu DN |

Đây là mật khẩu tài khoản mẫu có sẵn, không phải mật khẩu bắt buộc cho tài khoản thực tế. Dùng menu **Tài khoản → Đăng xuất** giữa các tác nhân, hoặc dùng hồ sơ trình duyệt riêng để tránh nhầm phiên.

## 1. Quản trị viên: điều kiện đầu vào

1. Mở **Đợt thực tập & đồ án → Tạo đợt/Sửa**. Chọn đúng loại, ngày và trạng thái. Điền **Điều kiện tham gia**: ngành, khóa, lớp, tổng tín chỉ chương trình, tín chỉ hoặc tỷ lệ tối thiểu, GPA, học phần và trạng thái học tập. Điền mốc thời gian cần quản lý rồi lưu.
2. Mở **Dữ liệu học vụ → Tải mẫu**. Nhập mã SV và tín chỉ; GPA là thang 4. Không dùng công thức. Tệp `.xlsx` tối đa 5 MB, 2.000 dòng. Một dòng sai sẽ không ghi bất kỳ dòng nào.
3. Nhập tệp, lọc theo mã SV để kiểm tra. Hoặc sửa dòng học vụ và lưu. SV không thể tự sửa các giá trị chính thức này.
4. Tạo mốc tiến độ theo đợt, đặt hạn nộp, kiểm tra danh sách mốc. Quản lý doanh nghiệp, đại diện và tài khoản theo nhu cầu.
5. Khi xem **Quản lý kết quả đánh giá**, QTV không có nút khóa/công bố nếu không kiêm TBM.

Điểm trình bày: bộ xét tự tính từ dữ liệu chính thức, không dùng điểm sinh viên tự khai.

## 2. Giảng viên và Trưởng bộ môn: đề tài

1. GV mở **Đề xuất đề tài**, chọn đợt còn mở, khai nội dung, chỉ tiêu và chuyên môn phù hợp; lưu nháp rồi gửi xét duyệt.
2. TBM mở **Đề tài chờ duyệt**. Thử từ chối thiếu lý do để xem kiểm tra dữ liệu; nhập lý do hợp lệ và từ chối.
3. GV xem lý do và lịch sử, sửa nội dung, gửi lại. TBM duyệt; đề tài xuất hiện trong danh mục của SV.
4. TBM kiêm GV không được tự duyệt đề tài do mình đề xuất. Doanh nghiệp không có quyền tạo/gửi duyệt đề tài, kể cả gọi URL trực tiếp.

## 3. Tự động xét điều kiện và nguyện vọng

1. TBM mở **Xét điều kiện tham gia**, chọn đúng đợt. Đọc các nhóm **Đủ điều kiện**, **Chưa đủ**, **Thiếu dữ liệu** và lý do từng dòng.
2. Trong quy trình thông thường, bấm **Xác nhận tất cả sinh viên đủ điều kiện**. Hệ thống tự chọn người đạt điều kiện; không thêm từng người. Xác nhận ngoại lệ chỉ dùng khi có quyết định nghiệp vụ riêng và bắt buộc ghi lý do.
3. SV mở **Học vụ & điều kiện tham gia** và trang nguyện vọng. Chưa được xác nhận hoặc không đủ điều kiện thì hiển thị lý do và bị chặn lưu.
4. SV đủ điều kiện khai lĩnh vực, kỹ năng, công nghệ và GV mong muốn theo đợt. Chọn tối đa ba đề tài khác nhau, sắp NV1–NV3 rồi lưu; tải lại để kiểm tra.
5. Nếu dữ liệu học vụ thay đổi làm người đã xác nhận không còn đạt, hệ thống chặn nghiệp vụ mới và hiển thị lệch. Nguyện vọng, phân công và tiến độ đã lưu không bị xóa. TBM xử lý ngoại lệ có lý do nếu có căn cứ.

Điểm trình bày: “tự động xét” là hệ thống tính điều kiện; TBM xác nhận danh sách chính thức theo lô, không tự xét tín chỉ từng SV.

## 4. Phân công và gợi ý phản biện

1. TBM mở **Phân công đề tài**, chọn loại và đợt. Kiểm tra **Giảng viên & chỉ tiêu**, GVHD của đề tài và nguyện vọng SV.
2. Với thực tập: xem trước/chạy tự động để tạo bản nháp. Với đồ án: chạy mô phỏng, xem người được xếp/chưa xếp và lý do, duyệt phương án rồi công bố.
3. Phân công thủ công vẫn phải thỏa điều kiện, chỉ tiêu và ràng buộc; không ghi đè hồ sơ đã có lịch sử.
4. Sau **công bố phân công**, tab kết quả có **Phân công phản biện**. Modal hiển thị hạng, điểm phù hợp, chuyên môn, lý do, tải và chỉ tiêu còn lại. Chọn người phù hợp và xác nhận. Không chọn GVHD, người đề xuất đề tài, tài khoản khóa hoặc người đã hết chỉ tiêu.
5. Minh chứng: TT2627-HK1B → SV22021 → chọn Bùi Hoàng Long/GV0005, hạng 1, 44/100, còn 5/5 suất trước khi giao. GVHD Mai Bảo An bị vô hiệu hóa trong danh sách. Có phiếu phản biện rồi thì không đổi người.

Giải thích: MCMF là bộ giải phân công duy nhất. Ưu tiên xếp được nhiều SV nhất, sau đó nguyện vọng, độ phù hợp, lựa chọn của GV và cân bằng tải. Chưa được GV xét là cạnh trung lập; từ chối chính thức mới loại cạnh. Không bảo đảm xếp 100% khi thiếu chỗ hoặc không có cạnh hợp lệ.

## 5. Doanh nghiệp: vị trí và tiếp nhận

1. DN mở **Vị trí thực tập → Tạo vị trí**, chọn đợt, chỉ tiêu và công việc. Vị trí mới chờ nhà trường duyệt; QTV/TBM mở tiếp nhận lần đầu.
2. SV đã có phân công thực tập công bố mở **Ứng tuyển vị trí thực tập**, gửi đơn. DN xét: tiếp nhận hoặc từ chối kèm lý do. Hệ thống không nhận vượt chỉ tiêu, sai đợt hoặc trùng vị trí đang hoạt động.
3. Luồng giới thiệu trực tiếp: **Tiếp nhận sinh viên**, chọn vị trí và SV đã được nhà trường công bố trong cùng đợt. Sau tiếp nhận, kiểm tra **Sinh viên tại doanh nghiệp**.
4. DN03B chọn TT2627-HK1B, tìm **SV22021**. Mở tiến độ, nhật ký và báo cáo. DN khác không xem được hồ sơ này nếu không có tiếp nhận tương ứng.

## 6. Nhật ký và báo cáo

1. SV mở **Nhật ký thực tập**, ghi công việc, khó khăn và kế hoạch; lưu nháp rồi gửi duyệt. GVHD hoặc DN được tiếp nhận xác nhận hoặc yêu cầu viết lại có lý do.
2. SV mở **Báo cáo**, chọn mốc và tải tệp theo định dạng cho phép. Kiểm tra tên tệp, phiên bản và thời hạn.
3. GVHD/DN mở báo cáo, chọn góp ý/duyệt/yêu cầu nộp lại; nhập nhận xét. Nếu yêu cầu nộp lại phải có nội dung chỉnh sửa. SV đọc phản hồi và nộp phiên bản mới; phiên bản cũ vẫn tải được khi tệp tồn tại.
4. Minh chứng: DN03B xác nhận nhật ký **992**, nhận xét báo cáo **563** của SV22021. SV nhận thông báo và đọc được nội dung. Phân công là **358** trên bản sao thử nghiệm.

## 7. Ba loại phiếu, khóa và công bố điểm

1. TBM vào **Bộ tiêu chí đánh giá** theo đợt. Mỗi loại có một bộ đang áp dụng; tổng trọng số đúng 100%. Bộ đã chấm không sửa tiêu chí: **Tạo phiên bản mới**, sửa rồi kích hoạt cho phiếu mới.
2. DN vào **Sinh viên tại doanh nghiệp → Đánh giá**. Nhập một vài tiêu chí và **Lưu nháp**; mở lại kiểm tra điểm/nhận xét. Điền đủ rồi **Hoàn thành phiếu**.
3. GVHD mở **Sinh viên được giao → Phiếu GVHD**; GVPB mở **Hồ sơ phản biện → Phiếu phản biện**. Mỗi người chỉ chấm hồ sơ và loại phiếu mình được giao.
4. TBM vào **Quản lý kết quả đánh giá**, lọc SV. Khi đủ hai phiếu GV và phiếu DN đã lập đều hoàn thành, bấm **Khóa điểm → Xác nhận**, sau đó **Công bố → Xác nhận**.
5. Trước công bố, SV thấy “Kết quả đánh giá chưa được công bố”. Sau công bố mở **Kết quả đánh giá của tôi**, chọn đợt để xem điểm và nhận xét.

Minh chứng đã hoàn tất cho SV22021/TT2627-HK1B:

| Phiếu | Điểm | Cách kiểm tra |
|---|---:|---|
| DN | 8,55 | 8×20% + 9×35% + 8×25% + 9×20% |
| GVHD | 8,00 | Năm tiêu chí đều chấm 8 |
| GVPB | 9,00 | Năm tiêu chí đều chấm 9 |
| Tổng hợp | 8,50 | (8,00 + 9,00) / 2 |

Phiếu DN được công bố cùng và hiển thị riêng, chưa cộng vào tổng 50/50. Chưa tìm thấy quy định xác nhận tỷ trọng khác; cần chốt với giảng viên trước khi đổi công thức. Không có phiếu DN thì hiện cho phép khóa hai phiếu GV. Sau khi đã khóa/công bố không tạo thêm phiếu DN mới.

Hồ sơ 358 trong bản sao đã công bố nên chỉ xem. Muốn trình diễn lại lưu nháp/hoàn thành, chọn hồ sơ chưa chấm hoặc dùng một bản sao mới; không xóa hay mở khóa điểm đã nghiệm thu.

## 8. Thống kê và câu hỏi khi bảo vệ

1. QTV/TBM vào **Thống kê**, chọn đợt, nhóm số liệu và xuất Excel. GV/DN chỉ có dữ liệu trong phạm vi tương ứng; điểm chưa công bố không xuất thành điểm chính thức của SV.
2. **Thông báo** chứa kết quả duyệt, phân công, phản biện, nhận xét và công bố của người nhận. QTV xem **Nhật ký hệ thống** để đối chiếu người và thời gian thao tác.
3. Jaccard đo nhãn trùng trên hợp nhãn; Weighted Scoring tổng hợp các thành phần phù hợp; MCMF tối ưu toàn cục trên cạnh hợp lệ và chỉ tiêu. Không có AI hay bộ giải thứ hai trong chức năng sản phẩm.
4. Hạn chế: chất lượng gợi ý phụ thuộc hồ sơ chuyên môn; ngưỡng học vụ phải được nhà trường cấu hình; điểm DN đang công bố riêng; chưa có kiểm toán bảo mật độc lập hoặc tích hợp hệ thống đào tạo bên ngoài.

Kết quả tự động và phạm vi kiểm tra cuối cùng: [AUDIT_REPORT.md](AUDIT_REPORT.md). Đối chiếu chức năng: [FUNCTION_AUDIT_MATRIX.md](FUNCTION_AUDIT_MATRIX.md).
