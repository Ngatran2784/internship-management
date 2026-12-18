# Báo cáo rà soát, chuẩn hóa nghiệp vụ và nghiệm thu (17/12/2026)

Nhánh làm việc `feature/business-rules-audit` (tách từ `feature/project-setup`, chưa commit). Tiếp tục trên toàn bộ mã và thay đổi chưa commit của Claude; không reset, đổi nhánh, ghi đè hay nạp lại dữ liệu chính. Sao lưu trước đó: `tmp/backup/internship_management_20261216_2143.sql`, `tmp/backup/internship_management_20261216_2228_before_upgrade.sql`, `tmp/backup/internship_management_20261216_2344_before_upgrade2.sql`. Bản sao bổ sung khi tiếp nhận: `tmp/handover-20261217/main-before.sql`. Mục 1–7 giữ kết quả rà soát và so sánh trước/sau của Claude; phần nghiệm thu tiếp nối cập nhật ở cuối báo cáo. Không commit, merge hoặc push.

Tài liệu đối chiếu: danh sách 20 nhóm trong yêu cầu bàn giao (`tmp/original_request.txt`, mục 9), tài liệu nghiệp vụ trong `docs/`, và toàn bộ văn bản trích từ `C:/xampp/htdocs/CNPM/word/Mau-do-an-CNPM.docx` (`tmp/handover-20261217/teacher-template.txt`). Nội dung cũ cho DN đề xuất đề tài/sáu vai trò được thay theo yêu cầu hiện tại: năm vai trò, QTV gồm Phòng Đào tạo, DN không đề xuất đề tài. Ma trận chi tiết: [FUNCTION_AUDIT_MATRIX.md](FUNCTION_AUDIT_MATRIX.md). Hướng dẫn trình bày: [ACCEPTANCE_GUIDE.md](ACCEPTANCE_GUIDE.md).

## 1. Hiện trạng trước khi sửa (các điểm lệch nghiệp vụ tìm thấy)

| Vấn đề | Vị trí | Hậu quả |
|---|---|---|
| Doanh nghiệp vẫn đề xuất/tạo/gửi duyệt đề tài (menu, route, model) | `TopicController`, `Topic::canView/canEdit`, sidebar | Trái quy trình: đề tài do giảng viên đề xuất |
| Quyền xem sinh viên của doanh nghiệp dựa trên `topics.proposer_id` | `EnterpriseAccess`, `InternshipLog`, `InternshipReport`, `TopicAssignment`, `StatisticsService`, 3 controller | Doanh nghiệp thấy sinh viên không được tiếp nhận vào vị trí của mình |
| Danh sách đủ điều kiện thêm tay từng người, không có dữ liệu học vụ, không có lý do | `PeriodEligibility`, form TBM trong Phân công | Không tự động, không minh bạch |
| MCMF loại nguyện vọng **chưa được GV xét** khỏi đồ thị | `ProjectMatchingService::inputs` | Sinh viên mất cạnh hợp lệ, "chưa đánh giá" bị xử như "từ chối" |
| Độ phù hợp chỉ tính cho phương án dự phòng | như trên | NV1–NV3 không được phân xử theo mức phù hợp |
| Không mô hình hóa tải hướng dẫn | `MinCostMaxFlow` | Phương án có thể dồn sinh viên vào một giảng viên |
| Thời điểm đăng ký là tiêu chí phân xử | `ProjectMatchingService`, `TopicMatchingService` | Ai đăng ký sớm được ưu tiên tuyệt đối khi đồng hạng |
| Giao phản biện chỉ chọn tay, không gợi ý, không chỉ tiêu, không chặn xung đột lợi ích | `TopicAssignmentController::assignReviewer` | Dễ giao trùng/quá tải, người đề xuất đề tài có thể phản biện |

## 2. Thay đổi chính

1. **Doanh nghiệp**: thu hồi quyền đề xuất/tạo/sửa/gửi duyệt/xem đề tài — chặn cả GET trực tiếp và POST (`requireRole('lecturer')` cho create/store/edit/update; `/topics` trả 403; `Topic::canView/canEdit` loại doanh nghiệp). Quyền theo **doanh nghiệp → vị trí → sinh viên được tiếp nhận** (`EnterpriseAccess::placementCondition/canAccessAssignment`), áp cho danh sách sinh viên, nhật ký, báo cáo, nhận xét, thống kê. Dữ liệu đề tài cũ giữ nguyên. Dashboard doanh nghiệp chuyển sang vị trí/tiếp nhận.
2. **Tự động xét điều kiện** (xem `PERIOD_ELIGIBILITY.md`): quy tắc + mốc thời gian theo đợt, bảng dữ liệu học vụ chính thức + nhập Excel nguyên tử, bộ xét thuần có lý do, trang TBM xác nhận hàng loạt/ngoại lệ có lý do/xuất Excel, sinh viên thấy lý do và chỉ đăng ký khi đã được xác nhận; xét lại không xóa, chỉ cảnh báo lệch.
3. **MCMF**: chưa đánh giá = cạnh trung lập; độ phù hợp cho mọi cạnh; tải hướng dẫn lồi trên cạnh GV → đích; bỏ thời điểm đăng ký, đồng hạng bằng băm tất định; chi tiết kết quả lưu điểm, lý do, đã/ chưa được xét.
4. **Gợi ý phản biện**: `ReviewerSuggestionService` (Jaccard + trọng số), bảng `reviewer_quotas`, API gợi ý + lưu chỉ tiêu, modal xếp hạng có lý do/tải/chỉ tiêu còn lại; chặn GVHD, người đề xuất đề tài (xung đột lợi ích), chính TBM đang thao tác, tài khoản khóa, hết chỉ tiêu (khóa dòng khi ghi), đã có phiếu chấm.
5. **CSDL hiện hành**: thêm 4 bảng (`student_academic_records`, `reviewer_quotas`, `position_applications`, `notifications`), 6 cột (3 cột đợt: `eligibility_rules`, `schedule`, `reviewer_default_quota`; 3 cột danh sách: `confirmed_by`, `confirmed_at`, `exception_reason`) và mở rộng hai ENUM loại phiếu để nhận `enterprise`. Vẫn đúng hai tệp SQL chính `01_schema.sql`, `02_seed_data.sql`; cài mới và nâng cấp đã được kiểm tra trên CSDL cách ly.
6. **Ứng tuyển, Rubric và thông báo**: DN đăng vị trí chờ nhà trường duyệt mở lần đầu; SV ứng tuyển sau công bố phân công, DN xét đơn và tạo tiếp nhận nguyên tử. Thêm phiếu DN vào hệ thống Rubric dùng chung, quản lý bộ tiêu chí/phiên bản, lưu nháp và hoàn thành cho ba loại phiếu; chỉ TBM khóa/công bố, QTV đọc. Có thông báo trong hệ thống cho các sự kiện duyệt, phân công, phản biện, nhận xét, tiếp nhận và công bố điểm.
7. **Chặn lệch điều kiện**: kiểm tra dữ liệu học vụ hiện tại trên đường lưu NV, ứng tuyển, phân công tự động/thủ công và ngoại lệ phân công. Danh sách đã xác nhận không còn đạt sẽ bị chặn nghiệp vụ mới; TBM có thể xác nhận ngoại lệ có lý do. Không xóa lịch sử đã có.

## 3. Ma trận quyền 5 tác nhân (các chức năng đã sửa/kiểm thử)

| Chức năng | Quản trị viên (gồm Phòng Đào tạo) | Trưởng bộ môn | Giảng viên | Sinh viên | Doanh nghiệp |
|---|---|---|---|---|---|
| Đề xuất/tạo/sửa/gửi duyệt đề tài | — | — (trừ khi kiêm GV) | ✔ đề tài của mình | — | **— (403, kể cả URL/POST trực tiếp)** |
| Xem danh mục/chi tiết đề tài | ✔ | ✔ | ✔ | ✔ đã duyệt | **— (403)** |
| Duyệt đề tài | — | ✔ (không tự duyệt đề tài của mình) | — | — | — |
| Quy tắc đợt, mốc thời gian | ✔ | — (403) | — | — | — |
| Nhập/sửa dữ liệu học vụ | ✔ | — (403) | — | — (403, chỉ xem trạng thái) | — |
| Xem kết quả xét điều kiện | ✔ chỉ đọc | ✔ | — (403) | Trạng thái + lý do của mình | — (403) |
| Xác nhận danh sách / ngoại lệ | — (403) | ✔ | — | — (403) | — |
| Chạy/duyệt/công bố phân công | Chỉ xem | ✔ | — | — | — |
| Giao phản biện, đặt chỉ tiêu phản biện | — | ✔ | — | — | — |
| Vị trí thực tập, tiếp nhận sinh viên | ✔ | ✔ | — | — | ✔ doanh nghiệp mình |
| Nhật ký/báo cáo/nhận xét sinh viên thực tập | ✔ | — | ✔ SV mình hướng dẫn | ✔ của mình | ✔ chỉ SV được tiếp nhận vào vị trí của mình |
| Thống kê | ✔ toàn bộ | ✔ | ✔ phạm vi mình | — | ✔ chỉ SV/vị trí của mình |

Đa vai trò (TBM kiêm GV, QTV kiêm SV) được kiểm tra trong `test_five_roles_http.py`, `test_assignment_hub_multirole_http.py`, `test_sidebar.php`.

## 4. Thuật toán đang dùng

| Thuật toán | Tệp | Dùng cho |
|---|---|---|
| Min-Cost Max-Flow (SPFA, chi phí véc-tơ 8 chiều, cạnh tải lồi) | `app/Services/MinCostMaxFlow.php` | Bộ giải phân công **duy nhất** cho đồ án (`ProjectMatchingService`) và thực tập (`TopicMatchingService`) |
| Jaccard | `ProjectMatchingService::jaccardParts/jaccard` | Độ tương đồng nhãn sinh viên–đề tài–giảng viên, gợi ý phản biện |
| Weighted Scoring | `ProjectMatchingService::similarity`, `ReviewerSuggestionService` | Điểm phù hợp (chi phí MCMF chiều 4), gợi ý đề tài, gợi ý phản biện |

Phần đã bỏ: tiêu chí thời điểm đăng ký và tùy chọn `student_scores` trong `TopicMatchingService`; nhãn/thứ tự `pending` không còn đạt tới trong `AssignmentDiagnostics`; thao tác thêm tay `eligible` trong `ProjectMatchingController` và form tương ứng; route `/periods/eligible*` của luồng roster thủ công cũ. Không tìm thấy Gale–Shapley, Hungarian hay Serial Dictatorship trong `app/`. `tests/support/LegacyGreedyMatching.php` là bộ giải đối chứng chỉ dùng trong kiểm thử, được giữ lại.

## 5. MCMF và điểm phù hợp

Đồ thị: Nguồn → Sinh viên (1) → Đề tài (chỉ tiêu còn lại) → Giảng viên (chỉ tiêu, tách cạnh đơn vị) → Đích. Thứ tự mục tiêu (so sánh từ điển): tối đa số sinh viên được xếp (luồng cực đại) → ít dự phòng → NV1 → NV2 → NV3 → độ phù hợp → nguyện vọng của giảng viên → cân bằng tải → đồng hạng `crc32(đợt:sv:đề tài) mod 1000`. Ràng buộc cứng (loại cạnh): ngoài danh sách đủ điều kiện, đề tài chưa duyệt/không có GVHD/không có chỉ tiêu, thiếu kỹ năng bắt buộc, giảng viên **từ chối** chính thức. Ràng buộc mềm (chi phí): thứ tự NV, độ phù hợp, hạng của GV (chưa xét = trung lập, ưu tiên thấp bị đẩy sau), tải.

Điểm phù hợp 0–100: Jaccard lĩnh vực ×30, kỹ năng ×25, công nghệ ×20, từ khóa/hướng nghiên cứu ×15, chuyên môn ×5, +5 nếu trùng giảng viên mong muốn.

## 6. Gợi ý phản biện

Điểm = 40 × Jaccard(lĩnh vực đề tài, chuyên môn GV) + 25 × Jaccard(hướng nghiên cứu) + 20 × Jaccard(công nghệ/kỹ năng) + 15 × (1 − tải/chỉ tiêu). Đề tài thực tập chưa khai nhãn: suy nhãn bằng cách dò nhãn chuyên môn của giảng viên trong tên/mô tả đề tài. Chỉ tiêu mặc định 5, TBM đặt riêng trong modal. Đối chiếu trên 107 phân công đồ án đã công bố: danh sách luôn sắp giảm dần, không chứa GVHD, điểm trong 0–100, ứng viên đứng đầu có ít nhất một tiêu chí chuyên môn trùng ở 107/107 trường hợp. TBM vẫn là người chọn.

## 7. So sánh phân công trước/sau (cùng ảnh chụp dữ liệu seed, mã HEAD so với mã mới)

Chỉ đợt DA2627-HK2A còn nhóm chưa công bố (các đợt khác đã công bố/khóa nên cả hai phiên bản đều 0 cạnh mở).

| Chỉ số (DA2627-HK2A) | Trước | Sau |
|---|---:|---:|
| Sinh viên có lựa chọn hợp lệ | 39 | 39 |
| Được xếp | 29 | 29 |
| Trúng NV1 / NV2 / NV3 / dự phòng | 19 / 7 / 2 / 1 | **21** / 6 / 2 / **0** |
| Độ phù hợp trung bình | 13,9 | **15,3** |
| Cặp được GV chấp nhận | 26 | 24 |
| Thời gian giải | 8,4 ms | 4,3 ms |

Số cặp GV chấp nhận giảm 2 vì thứ tự nguyện vọng của sinh viên đứng trước nguyện vọng của giảng viên trong mục tiêu. Độ lệch tải (σ tỷ lệ sử dụng chỉ tiêu) không đổi (0,317) ở dữ liệu này; hiệu quả cân bằng tải được chứng minh trên tình huống dựng sẵn trong `test_min_cost_max_flow.php` (chia 2–2, chia tỷ lệ 4–2).

## 8. Tiếp nhận và lỗi sửa thêm ngày 17/12

Đã kiểm tra nhánh, status, diff và các tệp mới; không thay đổi nền công việc của Claude. Báo cáo cũ chưa phản ánh phần triển khai cuối: ứng tuyển, phiếu DN, thông báo, chặn lệch điều kiện và 20 tình huống MCMF đều đã có mã nguồn/kiểm thử. Không triển khai lại các phần đó.

| Lỗi còn lại | Sửa tiếp nối | Kiểm chứng |
|---|---|---|
| Danh sách DN không có enterprise_eval_status; truy vấn này đặt nhầm ở danh sách GV | Chuyển dữ liệu trạng thái sang TopicAssignment::getByEnterprise | test_rubric_workflow; UI nút đổi thành Đã hoàn thành |
| Tạo thêm phiếu DN sau khi hai phiếu GV đã khóa/công bố làm hồ sơ có phiếu phát sinh sau chốt | Dùng cùng khóa dòng phân công, chặn sửa/tạo phiếu DN khi đã chốt | Thêm kiểm tra sau khóa, sau công bố, giữ nguyên hai phiếu cũ; workflow 37 PASS |
| Liên kết Xét và xác nhận danh sách trong tab đồ án lấy sai cấu trúc snapshot và bỏ baseUrl | Lấy s.period[0].id và dùng baseUrl | Thêm kiểm tra HTTP giữ đúng đợt được chọn |
| Hướng dẫn nhập học vụ nói 5.000 dòng, bộ đọc thực tế giới hạn 2.000 | Đồng bộ model, mẫu Excel và tài liệu về 2.000 dòng/5 MB | Hồi quy học vụ và XLSX; giữ nguyên giới hạn bảo vệ của bộ đọc |
| Hai biến reviewerCandidates cũ không còn được modal sử dụng | Bỏ hai biến sau khi tìm toàn bộ phụ thuộc | Lint, sidebar và HTTP phản biện |
| Tài liệu còn DN đề xuất đề tài, phản biện trước công bố, QTV thêm tay danh sách | Cập nhật REQUIREMENTS, USER_GUIDE, ACADEMIC_WORKFLOW, RUBRIC_EVALUATION, chỉ mục tài liệu; bổ sung hướng dẫn và ma trận | Đối chiếu controller/route và luồng UI |

Giữ `periods/eligible.php` vì `periods/show.php` vẫn include. Giữ các bộ giải độc lập/vét cạn và LegacyGreedyMatching trong tests để đối chứng; chúng không được gọi từ app/public. Các hàm dư đã được Claude loại: InternshipLog::getByAssignment, ReportReview::getByReport, TopicApproval::latest, TopicAssignment::countByTopic/countByLecturer. Đã tìm lại phụ thuộc và sửa tài liệu API còn tham chiếu wrapper cũ.

## 9. Nghiệm thu trực tiếp theo năm tác nhân

Môi trường: loopback 8125, CSDL `internship_roles_presentation_audit`, tách CSDL chính. Tiếp nhận từ điểm dừng doanh nghiệp, không chạy lại quy trình chuẩn bị của Claude. Fixture HTTP sv001 ở đợt HTTP-0d4fb0fa có phiếu phản biện thử không có tiêu chí và thiếu bộ DN; giao diện báo đúng chưa có bộ áp dụng. Giữ nguyên fixture, chuyển sang hồ sơ seed có bộ tiêu chí hợp lệ để nghiệm thu chấm điểm, không sửa điểm/tiêu chí lịch sử để ép đạt.

| Tác nhân | Thao tác trực tiếp đã xác minh | Kết quả quan sát |
|---|---|---|
| DN (DN03B) | Mở SV22021/TT2627-HK1B, phiếu DN; nhập một tiêu chí, lưu nháp, mở lại; nhập đủ và hoàn thành | Nháp giữ điểm/nhận xét; tổng cuối 8,55; danh sách đổi nút Đã hoàn thành |
| DN | Xác nhận nhật ký 992 và nhận xét báo cáo 563 | Nhật ký Đã xác nhận; nhận xét xuất hiện dưới đúng phiên bản báo cáo |
| TBM (tbm001) | Mở gợi ý phản biện hồ sơ 358, chọn hạng 1 Bùi Hoàng Long/GV0005 | Điểm 44/100, lý do chuyên môn/tải; GVHD không chọn được; lưu phản biện thành công |
| GVHD (GV0003) | Mở đúng phiếu hướng dẫn 358, nhập đủ và hoàn thành | 8,00, trạng thái hoàn thành chờ khóa |
| GVPB (GV0005) | Mở đúng hồ sơ vừa giao, nhập đủ và hoàn thành | 9,00, trạng thái hoàn thành chờ khóa |
| TBM | Lọc SV22021 trong tổng hợp, Khóa điểm → Xác nhận; Công bố → Xác nhận | GVHD 8,00; GVPB 9,00; DN 8,55; tổng 8,50; Đã công bố, Chỉ xem |
| SV (SV22021) | Mở kết quả trước/sau công bố; xem thông báo | Trước: chưa công bố; sau: 8,00/9,00/8,50 và DN 8,55, đủ nhận xét; nhận ba thông báo nhật ký/báo cáo/điểm |
| QTV (admin) | Mở học vụ lọc SV22021 và kết quả đã công bố | Có trang dữ liệu học vụ; tổng hợp đúng 8,50, không có nút khóa/công bố |

Các luồng tạo/sửa đợt, đề tài/duyệt/NV/phân công/ứng tuyển và kiểm tra quyền được bao phủ bởi các bộ PHP/HTTP hiện có; minh chứng UI trước đó của Claude được giữ trong tmp. Bảng trên ghi đúng thao tác tiếp nối đã bấm trực tiếp, không coi toàn bộ tổ hợp CRUD của 20 nhóm đã được bấm lại. Kịch bản cho người dùng tự nghiệm thu đầy đủ: [ACCEPTANCE_GUIDE.md](ACCEPTANCE_GUIDE.md).

## 10. Kiểm thử hồi quy và thuật toán

Nguồn log cuối: `tmp/handover-20261217/regression.json`, `retry.json` và log theo tên test; script chạy tại `regression.py`, `retry.py` trong cùng thư mục. Đã nạp hai SQL vào các CSDL mới, không tái tạo hoặc xóa CSDL làm việc cũ.

- Danh mục hiện có: **67 tệp, gồm 53 PHP và 14 Python HTTP** (không phải 49/18 như bàn giao).
- Lần chạy toàn bộ: 53 PHP đạt; 10 HTTP đạt. Bốn HTTP chạy lại: ba bị guard từ chối do tên DB không đúng tiền tố riêng; kiểm tra liên kết mới dùng nhầm Accept JSON và được sửa dùng helper HTML. Không sửa quy tắc sản phẩm để vượt kiểm tra.
- `test_clean_migration.php` được chạy đúng CSDL riêng `internship_roles_migration`, đạt **10 PASS**. Log cũ chạy trên DB khác chỉ thoát mã 0 vì guard; không coi guard đó là đã kiểm tra migration.
- `test_rubric_workflow.php`: **37 PASS**, gồm nháp/hoàn thành, quyền ba phiếu, snapshot, khóa/công bố và chặn thêm phiếu DN sau chốt.
- `test_min_cost_max_flow.php`: **15 PASS**, 100 đối chiếu vét cạn ban đầu + 100 có tải, cân bằng 2–2 và 4–2; **600/600** sinh viên trong **8,79 giây**, không vượt chỉ tiêu.
- `test_mcmf_scenarios.php`: **78 PASS**, gồm đủ 20 tình huống biên, 60 bộ nhỏ so tối ưu từ điển độc lập, quy mô 20/50/100/200/500 SV, thiếu suất/cạnh tranh/phân công cố định/chưa xét/từ chối/đồng hạng/phương án lỗi thời.
- `test_academic_downloads.py` chạy lại đúng CSDL: **998 PDF**, **176 chủ sở hữu**, tải có xác thực, đối chiếu byte và đọc được tiếng Việt.
- `test_reviewer_suggestion.php`, `test_reviewer_concurrency.php`, `test_report_concurrency.php` đạt; kiểm tra chỉ tiêu, phạm vi và tranh chấp theo các tình huống của bộ kiểm thử.
- Lint **239 tệp PHP: 0 lỗi**; JavaScript assignment-hub kiểm tra cú pháp đạt; git diff --check đạt.

**Kết quả cuối: 67/67 bộ đạt (53 PHP + 14 Python HTTP), 0 bộ còn lỗi.** Bốn lượt chạy lại đều thoát mã 0; log `test_project_matching_http-retry.log` có kiểm tra mới giữ đúng đợt ở liên kết xét điều kiện. Tổng hợp tại `tmp/handover-20261217/regression-final.json`. Chi tiết thất bại ban đầu vẫn giữ nguyên để truy vết; không cộng lượt chạy lặp thành số ca duy nhất.

So sánh trước/sau ở mục 7 dùng snapshot do Claude lưu, không đo lại để thay số. Các kịch bản dựng sẵn của test_mcmf_scenarios so **chi phí cũ và mới trên cùng cạnh hợp lệ**, khác với chạy nguyên mã HEAD cũ; không trộn hai loại so sánh. Jaccard và Weighted Scoring chỉ phục vụ độ phù hợp/gợi ý, không phải bộ giải phân công thứ hai.

## 11. CSDL chính, hai SQL và bảo toàn

- CSDL chính `internship_management` và bản nhập sạch có cùng danh mục cột/kiểu dữ liệu được đối chiếu: **39 bảng**, **82 khóa ngoại**, không thiếu PK hoặc chỉ mục đầu cho FK. Không thấy bản ghi mồ côi theo FK hoặc vi phạm các kiểm tra trùng phân công/NV, GVHD trùng GVPB, vượt chỉ tiêu đề tài/vị trí, tổng trọng số và vai trò.
- `upgrade_database.php` chạy thử trên chính: **0 thay đổi**. Không áp dụng migration, seed hay quyết định chấm điểm lên chính trong lần tiếp nối này.
- Chính hiện có **382 tài khoản, 214 phân công, 235 phiếu**, đúng năm vai trò; 0 học vụ và 0 đơn ứng tuyển. Không đưa dữ liệu học vụ giả vào dữ liệu thực tế.
- Sao lưu hiện trạng ở `tmp/handover-20261217/main-before.sql`; fingerprint toàn bộ dòng ở `main-fingerprint.json` và `main-fingerprint-after.json` **khớp hoàn toàn**; kết quả `preservation.log`. Log cấu trúc: `database-audit.log`, `main-schema-dryrun.log`.
- Chỉ có hai SQL chính trong database; bản dump kiểm thử/sao lưu để trong tmp đã ignore, không đưa vào Git. Cài mới đã được thực hiện lại khi chuẩn bị CSDL hồi quy.
- SHA-256: `01_schema.sql` = `4FFDE95A4AD1E84B18A151E4D736C33E0D5E230A52E1B0C8A1BF959CFC8E58EC`; `02_seed_data.sql` = `A9DCA2330CB045A088E4AB5687A82B709C847DC3143B4E315778210353244865`.

## 12. Giới hạn và quyết định nghiệp vụ còn cần

1. **Điểm DN** hiện công bố riêng. Công thức tổng vẫn là **50% GVHD + 50% GVPB**, làm tròn hai chữ số. Chưa tìm thấy quy định xác định tỷ trọng DN hoặc bắt buộc phiếu DN. Giữ nguyên công thức, không tự đặt tỷ lệ. Nếu phiếu DN đã lập thì phải hoàn thành trước khóa; nếu chưa lập thì hai phiếu GV vẫn khóa được.
2. **Dữ liệu học vụ chính chưa có**: QTV cần cấu hình và nhập dữ liệu chính thức. Đợt chưa đặt ngưỡng xét học vụ vẫn áp dụng mặc định được mô tả trong PERIOD_ELIGIBILITY; không thể khẳng định đang xét tín chỉ/GPA thật khi dữ liệu còn trống. TBM xác nhận danh sách theo lô là bước phê duyệt, không phải thêm từng người hay tính điều kiện thủ công.
3. Gợi ý phụ thuộc nhãn đã khai; Jaccard có mẫu số lớn khi GV khai nhiều nhãn. Mốc phân công/đánh giá/công bố hiện là cấu hình kế hoạch, không phải lịch tác vụ tự chạy.
4. Bảo mật và hiệu năng được kiểm tra theo phạm vi sửa và bộ hồi quy; chưa phải kiểm toán bảo mật độc lập hay benchmark tải đồng thời toàn hệ thống. Các danh sách học vụ/ứng tuyển còn một số truy vấn theo đợt/vị trí; không tuyên bố đã loại mọi N+1 hoặc phân trang SQL toàn hệ thống.
5. Tài liệu PDF lịch sử thiếu trong lần kiểm tra trước không được tạo giả để lấp chỗ trống. Hai đường dẫn được ghi trong REGISTRATION_DATA_REVIEW cần bản gốc từ chủ sở hữu; chức năng báo tệp thiếu đã có kiểm thử.
6. Toàn bộ công việc còn trong working tree. Không stage, commit, merge hoặc push; không tự hoàn tác thay đổi của Claude.

## 13. Hồ sơ bàn giao

- [Ma trận 20 nhóm và phân loại đáp ứng](FUNCTION_AUDIT_MATRIX.md).
- [Hướng dẫn thao tác theo năm tác nhân, tài khoản mẫu và kịch bản bảo vệ](ACCEPTANCE_GUIDE.md).
- [Quyền và nghiệp vụ hiện hành](REQUIREMENTS.md), [Rubric và công thức](RUBRIC_EVALUATION.md), [học vụ và xét điều kiện](PERIOD_ELIGIBILITY.md).
- Danh sách đầy đủ tệp đang thay đổi/tệp mới và mục đích theo nhóm: `docs/AUDIT_CHANGED_FILES.md`; status, diff và log kiểm tra giữ trong `tmp/handover-20261217/`.
