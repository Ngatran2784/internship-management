# Nghiệm thu cuối dự án CNPM — 13/12/2026

Phạm vi: checkout CNPM hiện tại, MariaDB XAMPP `127.0.0.1:3306`, database vận hành `internship_management`; kiểm thử có thao tác ghi chạy trên database cách ly. Nhánh giữ nguyên `claude/code-audit-optimization`, commit lúc tiếp nhận `5205b27`, HEAD quan sát trước lần cập nhật báo cáo này `bb0fd7d`. Codex không stage, commit, push, merge, chuyển nhánh hoặc tạo PR. Trong lúc làm việc, bên ngoài phiên công cụ đã có commit `2b9500d` (22:57:58) và `bb0fd7d` (23:04:25) ngày 13/12/2026; không hoàn tác hay sửa các commit này. Metadata Git dưới đây là ảnh chụp tại thời điểm ghi, có thể tiếp tục thay đổi bởi tiến trình bên ngoài. Không tác động dự án TTCN, MySQL80 cổng 3307 hay database khác.

## 1. Kết quả database chính

**38 PASS / 1 FAIL trên 39 kiểm tra. Chưa nghiệm thu toàn bộ dữ liệu cũ.** Lỗi duy nhất là hai PDF cũ bị thiếu; không sửa audit để bỏ qua. 71 khóa ngoại không có bản ghi mồ côi. Chi tiết tại `audit-main.log` trong thư mục bằng chứng ngoài repository.

## 2. Database dựng mới

**39 PASS / 0 FAIL**, thực sự tạo database rỗng và nạp hai tệp SQL cuối cùng vào `internship_roles_codex_install_final`. Bộ kiểm tra dữ liệu mở rộng `tests/seeds/enrich/verify.php`: **67 PASS / 0 FAIL**, gồm 86 cặp phiếu tổng kết đã công bố. Tên database kiểm thử trong báo cáo là bằng chứng lần chạy; chúng đã được sao lưu rồi dọn sau nghiệm thu.

## 3. Kiểm thử PHP

**42 / 42 tệp PASS** trên các fixture phù hợp; không sử dụng kết quả Claude đã báo trước. **201 tệp PHP lint, 0 lỗi**. Lần đầu `test_auth_pages.php` chạy trước máy chủ HTTP nên lỗi kết nối; lần chạy cuối đủ máy chủ đã PASS. Không sửa assertion để che lỗi đó.

- `test_academic_comparison.php`: PASS (fixture `internship_roles_presentation_codex_final`).
- `test_academic_workflow.php`: PASS (fixture `internship_roles_presentation_codex_final`).
- `test_assignment_matching.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_audit_all_roles.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_auth.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_auth_pages.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_avatar.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_clean_migration.php`: PASS (fixture `internship_roles_migration`).
- `test_core.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_core_features_acceptance.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_end_to_end_integration.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_enterprise_access.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_enterprise_positions.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_internship_periods.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_milestone_management.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_min_cost_max_flow.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_period_switching.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_progress_and_reports.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_progress_report_workflow.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_report_concurrency.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_reviewer_evaluation.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_role_cleanup.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_roles_standardization.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_rubric_results.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_rubric_supervisor.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_show_hide_password.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_sidebar.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_statistics.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_student_my_result.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topic_access.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topic_approval.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topic_approval_modal.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topic_period_type.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topic_review_lifecycle.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topic_validation.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topic_wishes.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_topics.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_user_management.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_user_role_validation.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_vietnamese_encoding.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_wish_publication_lock.php`: PASS (fixture `internship_roles_mcmf_codex_final`).
- `test_wish_redirect_and_db.php`: PASS (fixture `internship_roles_mcmf_codex_final`).

## 4. Kiểm thử Python HTTP

**11 / 11 tệp PASS**, có 998 PDF tải bằng phiên của chủ sở hữu và phân tích nội dung tiếng Việt. Lần đầu P2/P3 thiếu biến mật khẩu fixture; chạy cuối cung cấp đúng biến môi trường, không sửa bộ kiểm tra để bỏ đăng nhập.

- `test_academic_downloads.py`: PASS.
- `test_admin_system_http.py`: PASS.
- `test_assignment_hub_multirole_http.py`: PASS.
- `test_five_roles_http.py`: PASS.
- `test_lecturer_reports_http.py`: PASS.
- `test_missing_report_file_http.py`: PASS.
- `test_p2_p3_http.py`: PASS.
- `test_pagination_http.py`: PASS.
- `test_project_matching_http.py`: PASS.
- `test_reviewer_assignment_http.py`: PASS.
- `test_statistics_http.py`: PASS.

## 5. Năm tác nhân và nghiệp vụ

`e2e_web.php`: **43/43**, trên fixture seed sạch sau khi nạp lại SQL cuối. Bộ phân trang đăng nhập đúng QT01, TBM01, GV0001, SV22021, DN01A và thực hiện POST đăng xuất kèm CSRF, kiểm tra phiên bị hủy. Bộ kiểm thử kết hợp bao phủ quản trị tài khoản/đa vai trò, đợt, đề xuất/duyệt đề tài, nguyện vọng, gợi ý/hồ sơ đồ án, phân công tự động/thủ công/công bố, phản biện, tiếp nhận/rút vị trí, phạm vi doanh nghiệp, mốc/nhật ký, nộp lại/nhận xét/tải báo cáo, GVHD/GVPB, khóa/công bố điểm, dashboard/thống kê/xuất, hồ sơ, nhật ký hệ thống và cấu hình. Có ca dữ liệu sai, sai trạng thái, sai người và URL trực tiếp trong các bộ tương ứng; không tuyên bố đã thử mọi tổ hợp đầu vào.

Không có vai trò thứ sáu hoạt động; tài khoản cũ mang tên gần vai trò cũ vẫn được giữ nếu đang có vai trò hợp lệ.

## 6. Phân trang

`test_pagination_http.py`: **125 PASS / 0 FAIL** cho năm trang yêu cầu. Có trang đầu/giữa/cuối; âm/0/chữ/vượt giới hạn; 20/50/100 và kích thước sai; tham số dạng mảng; tổng số, bộ lọc, giữ tham số trong liên kết; tìm rỗng/SQL injection/XSS ở trang có hỗ trợ tìm kiếm; ma trận quyền và đăng xuất. Các bài PHP/HTTP nghiệp vụ khác kiểm tra tạo/sửa/khóa tài khoản, thêm/sửa vị trí/doanh nghiệp, tiếp nhận/rút và quyền xóa theo điều kiện nghiệp vụ. Không thêm khả năng xóa đối với thực thể chỉ có thao tác khóa/trạng thái.

`/users` dùng COUNT/LIMIT/OFFSET và tải vai trò theo lô. Bốn danh sách còn lại lọc và cắt mảng phía server như phần công việc nhận bàn giao; không đổi kiến trúc sang truy vấn phân trang mới khi chưa có lỗi. N+1 thực tế ở kiểm tra quyền báo cáo đại diện qua vị trí đã được bỏ: truy vấn `reviewTasks` kiểm soát phạm vi trước khi trả dòng, không gọi lại `EnterpriseAccess` trên từng dòng cần nhận xét. Model Rubric/tiếp nhận/doanh nghiệp dùng JOIN/subquery trong truy vấn, không gọi SQL riêng theo mỗi dòng view. Không bật general query log toàn máy chủ. Thống kê/xuất dùng tập dữ liệu riêng theo bộ lọc, không dùng mảng đã cắt trang; bộ xuất HTTP đã chạy.

## 7. Phân quyền và bảo mật

Đã chạy kiểm tra CSRF, sai vai trò, sai chủ sở hữu, vượt phạm vi doanh nghiệp, URL trực tiếp, khóa đăng nhập, trùng tài khoản, upload sai định dạng, tải trực tiếp tệp và truy cập ID khác, SQL injection và phản chiếu XSS trong phạm vi các bộ kiểm thử. Không phát hiện lỗi mới ngoài N+1 nêu trên. Không coi đây là kiểm toán xâm nhập toàn diện; chưa thực hiện thử tải nhiều người dùng hoặc kiểm tra trực quan bằng trình duyệt đồ họa.

## 8. Thuật toán và dữ liệu bảo vệ

| Đợt | Sinh viên xét | Kết quả MCMF | Tham lam cũ | Bộ giải độc lập |
|---|---:|---:|---:|---|
| TT2627-HK1C | 50 | 41 | 37 | Khớp luồng và chi phí |
| TT2627-HK2A | 42 | 36 | 30 | Khớp luồng và chi phí |
| TT2627-HK1D | 10 | 10 | 8 | Khớp luồng và chi phí |
| DA2627-HK2A | 46 (41 có NV) | 29 | Không dùng làm đối chứng tham lam | Khớp luồng và chi phí |
| DA2627-HK2B | 0 đủ điều kiện | 0 | Không áp dụng | Trường hợp rỗng; không tính là minh chứng thuật toán có dữ liệu |
| TT2627-HK2B | 0 | 0 | 0 | Đợt nháp; không tính là minh chứng thuật toán có dữ liệu |

Không sửa thuật toán. Cả sáu đợt trên database chính vẫn có **0 phân công**. So sánh bản sao trước làm việc xác nhận nguyên trạng đợt, phân công, nguyện vọng, danh sách đủ điều kiện, chỉ tiêu và quyết định nguyện vọng. Ngày hiện tại vẫn trong thời gian bốn đợt có thể diễn phân công; TT2627-HK2B bắt đầu 18/01/2027 và còn nháp. Hệ thống dùng trạng thái/ngày bắt đầu–kết thúc, không có hai cột cửa sổ đăng ký/phân công riêng. Xem hướng dẫn nội bộ để chọn sinh viên, GV và đề tài cụ thể.

## 9. PDF

- 998 PDF seed được sinh lại từ hồ sơ giả lập sau khi sửa thuật ngữ kiểm thử phần mềm; cập nhật `file_size` trong SQL seed và database chính. Đã kiểm tra chữ ký, dung lượng, khả năng đọc và tải qua tài khoản chủ sở hữu. Không dùng PDF giả để lấp lịch sử cũ.
- Database chính có 1001 lượt nộp: 998 seed và 3 cũ; 999 tệp được tham chiếu tồn tại, 2 thiếu. Tệp cũ còn tồn tại được kiểm tra chữ ký và kích thước bằng audit, chưa đăng nhập tài khoản cũ để tải HTTP.
- Thiếu: submission 1 (`De_cuong_thuc_tap_v1.pdf`, kích thước khai báo 1048576) → `uploads/reports/2026/period_11/sv001_ms1_v1.pdf`; submission 2 (`De_cuong_thuc_tap_v2_kem_dau_moc.pdf`, khai báo 1572864) → `uploads/reports/2026/period_11/sv001_ms1_v2.pdf`. Cùng report 1 của `sv001`.
- Không có tệp gốc trong cây backup XAMPP đã tìm và lịch sử Git của hai đường dẫn; các kho `.gz` tìm được là SQL, không chứa tệp PDF. Giữ nguyên lịch sử/nhận xét/điểm, giao diện thông báo thiếu tệp. Không thể xác minh nội dung/quyền tải thành công của hai tệp không tồn tại.
- Có 69 PDF ngoài seed không được database chính tham chiếu; giữ nguyên vì có thể thuộc dữ liệu cũ/test khác, đang bị Git bỏ qua. **0 PDF seed mồ côi**.

## 10. Hai SQL và đối chiếu

35 bảng; import cuối thành công; audit 39/39. `upgrade_database.php --apply` trên bản dựng mới trả **0 thay đổi**, không lỗi. Không import seed lên database chính. So sánh theo khóa chính cho mọi bảng, không chỉ so số dòng; không có khóa của seed bị thiếu ở database chính. Toàn bộ đường dẫn/dung lượng 998 lượt nộp seed và các điểm/phiếu Rubric khớp. 15 JSON đề tài trong SQL còn từ khóa “định” do lần thay thuật ngữ trước đã được đồng bộ lại với bản chính, giữ đúng từ khóa phần mềm ban đầu.

Khác biệt các hàng cùng khóa (đếm cột; không liệt kê thông tin cá nhân):

- `enterprises`: updated_at: 1.
- `internship_logs`: updated_at: 159.
- `internship_periods`: updated_at: 2.
- `internship_positions`: updated_at: 7.
- `internship_reports`: updated_at: 912.
- `project_matching_runs`: snapshot_hash: 4.
- `rubric_criteria`: created_at: 130, updated_at: 130.
- `rubric_evaluation_scores`: created_at: 1175, updated_at: 1175.
- `topic_assignments`: updated_at: 3.
- `topic_wishes`: updated_at: 459.
- `topics`: updated_at: 25.
- `users`: password: 373.

Mật khẩu của 373 tài khoản giả lập có bcrypt khác salt giữa bản chính và seed nhưng đều xác minh được bằng mật khẩu mẫu. Mốc thời gian tạo/cập nhật khác do ngày nạp/ON UPDATE và lần chỉnh câu chữ; hash các lần đối sánh đã lưu là lịch sử của snapshot cũ. Không viết lại hash lịch sử để giả khớp, và bốn đợt dùng chạy mới đều chưa có phân công. Các trường nghiệp vụ/điểm/role của dữ liệu seed không bị thiếu. Bằng chứng đối chiếu từng khóa/cột ở `comparison-final.json` ngoài repository.

## 11. Số lượng cuối cùng

| Bảng | Database chính | Cài mới | Khóa chỉ có ở chính | Khóa seed bị thiếu ở chính |
|---|---:|---:|---:|---:|
| assignment_exceptions | 5 | 5 | 0 | 0 |
| assignment_reviewers | 126 | 126 | 0 | 0 |
| audit_logs | 1112 | 1000 | 112 | 0 |
| enterprise_representatives | 27 | 26 | 1 | 0 |
| enterprises | 21 | 20 | 1 | 0 |
| internship_logs | 1556 | 1553 | 3 | 0 |
| internship_periods | 17 | 13 | 4 | 0 |
| internship_positions | 55 | 54 | 1 | 0 |
| internship_reports | 914 | 912 | 2 | 0 |
| login_attempts | 2 | 0 | 2 | 0 |
| milestones | 82 | 74 | 8 | 0 |
| position_placements | 75 | 74 | 1 | 0 |
| project_assignment_locks | 5 | 5 | 0 | 0 |
| project_eligible_students | 156 | 154 | 2 | 0 |
| project_fallbacks | 9 | 9 | 0 | 0 |
| project_matching_runs | 5 | 4 | 1 | 0 |
| project_preferences | 320 | 320 | 0 | 0 |
| project_profiles | 342 | 340 | 2 | 0 |
| project_quota_requests | 16 | 14 | 2 | 0 |
| project_supervisor_quotas | 135 | 133 | 2 | 0 |
| project_topic_details | 192 | 189 | 3 | 0 |
| report_reviews | 962 | 959 | 3 | 0 |
| report_submissions | 1001 | 998 | 3 | 0 |
| roles | 5 | 5 | 0 | 0 |
| rubric_criteria | 130 | 130 | 0 | 0 |
| rubric_evaluation_scores | 1175 | 1175 | 0 | 0 |
| rubric_evaluations | 235 | 235 | 0 | 0 |
| rubrics | 26 | 26 | 0 | 0 |
| system_settings | 0 | 0 | 0 | 0 |
| topic_approvals | 175 | 170 | 5 | 0 |
| topic_assignments | 214 | 212 | 2 | 0 |
| topic_wishes | 762 | 758 | 4 | 0 |
| topics | 203 | 192 | 11 | 0 |
| user_roles | 383 | 373 | 10 | 0 |
| users | 382 | 373 | 9 | 0 |

`audit_logs` và `login_attempts` là ảnh chụp khi nghiệm thu; chúng có thể thay đổi khi người dùng tiếp tục đăng nhập. Chín tài khoản cũ, bốn đợt cũ và dữ liệu phát sinh là dữ liệu vận hành được giữ, không ép giống seed.

## 12. Lỗi đã sửa

1. Phản biện #1000152 gán cho phân công nháp 153 từ lịch sử cũ: kiểm tra không có phiếu/báo cáo, khóa dòng và gỡ đúng liên kết trong giao dịch; giữ bản nháp, không công bố; thêm audit `repair_reviewer`. Không xóa lịch sử gán ban đầu.
2. Audit nhầm email thật hợp lệ với lỗi dữ liệu mẫu: tách kiểm tra định dạng email vận hành và chế độ `--seed` kiểm tra dữ liệu cài mới. Không sửa email/mật khẩu cũ. Thuật ngữ “kiểm thử” được phép trong nội dung chuyên ngành, vẫn kiểm tra các tên mẫu qua loa.
3. Khôi phục đúng thuật ngữ kiểm thử phần mềm trong ngân hàng nội dung, database, SQL, JSON và PDF; đồng bộ kích thước PDF. Không thay các thuật ngữ kiểm định ở ngữ cảnh thống kê/chất lượng khác.
4. Bỏ truy vấn quyền N+1 trên danh sách báo cáo doanh nghiệp.
5. Bỏ `|| true` trong kiểm tra điểm tổng kết; kiểm chứng 86 cặp phiếu thật với half-up. Kiểm tra tài khoản khóa và đăng xuất dựa trên trạng thái phiên/trang đăng nhập, không chỉ mã HTTP 200.
6. Công cụ render PDF trên Windows đặt stdout UTF-8 để không lỗi khi in tiếng Việt sau khi đã tạo tệp.
7. Hợp nhất hai Markdown hướng dẫn sau sao lưu, sửa số đề tài từ chối (13) và đề tài nháp DA2627-HK2B (3), bổ sung ca/khôi phục; sửa tài liệu cài đặt hồ sơ hiện hành, tách khỏi fixture lịch sử; thêm ignore tệp khóa Office/tạm PDF.

Đối chiếu snapshot trước làm việc xác nhận **382 hàng users (kể cả mật khẩu), mọi liên kết vai trò, đợt, nguyện vọng/phân công, phiếu/điểm Rubric và nhận xét báo cáo nguyên vẹn**. Việc sửa câu chữ/kích thước chỉ chạm những trường liên quan.

## 13. Vấn đề chưa xử lý và giới hạn

- Hai PDF cũ không có bản gốc để khôi phục; database chính còn 1 audit FAIL. Cần bản gốc hoặc sinh viên nộp lại theo quy trình, không sửa lịch sử để biến mất lỗi.
- `Hướng dẫn báo cáo/huong-dan-hoc-du-an.docx` vẫn bị Word khóa và có tên cá nhân trong nội dung. Không sửa/tắt Word, không làm mất nội dung chưa lưu; tệp nằm trong thư mục bị Git bỏ qua. Chưa hoàn tất việc làm sạch tài liệu DOCX này.
- Chưa kiểm tra giao diện bằng trình duyệt đồ họa, tải đồng thời quy mô lớn hoặc mọi tổ hợp phân quyền. Các kết quả PASS chỉ thuộc bộ kiểm tra đã chạy ở trên.
- `internship_defense_full` có cấu trúc CNPM nhưng có thể là bản bảo vệ độc lập, chưa đủ căn cứ coi là tạm: giữ nguyên. Không đụng database khác.

## 14. Database đã dọn

Đã xác minh schema 35 bảng CNPM, cổng 3306, cấu hình ứng dụng chính không trỏ vào các tên này. Sao lưu tất cả trước khi xóa từng tên cố định; không dùng mẫu tên để DROP. Mỗi dump có kích thước, SHA-256 và dấu kết thúc thành công trong `cleanup-manifest.json`.

- `internship_roles_enrich`.
- `internship_roles_enrich_base`.
- `internship_roles_fresh`.
- `internship_roles_local_test`.
- `internship_roles_mcmf`.
- `internship_roles_mcmf_dev`.
- `internship_roles_presentation`.
- `internship_roles_seedcheck`.
- `internship_roles_codex_e2e_final`.
- `internship_roles_codex_rebuild_final`.
- `internship_roles_codex_before_final`.
- `internship_roles_codex_install_final`.
- `internship_roles_mcmf_codex_final`.
- `internship_roles_migration`.
- `internship_roles_presentation_codex_final`.

Giữ `internship_management`, `internship_defense_full`, database TTCN, database hệ thống và mọi database dự án khác. Các tiến trình PHP loopback 8195/8196/8197 do lần nghiệm thu này tạo đã dừng; không dừng Apache/MariaDB hay ứng dụng khác.

## 15. Bản sao lưu và bằng chứng

- Bản Claude trước enrich giữ nguyên: `C:/xampp/backups/CNPM/internship-management/20261213-pre-enrich/`.
- Bản trước Codex: `C:/xampp/backups/CNPM/internship-management/20261213-codex-current-223619/workspace/` (bao gồm tệp mới/ignored) và `internship_management.sql`.
- Bản database sau sửa: `C:/xampp/backups/CNPM/internship-management/20261213-codex-current-223619/internship_management-final.sql`.
- Database tạm trước dọn: `C:/xampp/backups/CNPM/internship-management/20261213-codex-current-223619/test-databases/`.
- Cùng thư mục có log từng bài test, audit, `comparison-final.json`, `preservation-final.json`, `privacy-final.json`, manifest PDF, danh sách Git và patch trước/sau. Bản trước đã được phục hồi vào database cách ly để đối chiếu; bản cuối SQL cài đặt cũng đã dựng lại thực tế. Không đưa thư mục backup lên GitHub.

## 16. Tệp mới, sửa, xóa

Danh sách toàn bộ thay đổi so với commit tiếp nhận `5205b27` (kể cả 998 PDF đã được commit bởi tiến trình bên ngoài) tại `C:/xampp/backups/CNPM/internship-management/20261213-codex-current-223619/git-files-since-handoff.json`. Ảnh chụp working tree trước lần cập nhật báo cáo: sạch trước khi cập nhật báo cáo này; bản ghi cuối ở `git-files-final.json` và `git-status-final.txt`. Sửa schema sau commit bên ngoài chỉ bỏ dòng trắng thừa cuối tệp được phát hiện bởi diff --check, không đổi câu SQL; thay đổi này đã có trong commit bên ngoài `bb0fd7d`. Các xóa SQL/migration/seed cũ đã tồn tại khi nhận bàn giao; không phục hồi đè công việc trước và không xóa thêm công cụ/migration. Công cụ migration hợp nhất và fixture lịch sử còn trong repository. **998 tệp `public/uploads/reports/seed/**/*.pdf` hiện đã được Git theo dõi**, không nằm trong các mục bị bỏ qua.

Các đường dẫn ngoài nhóm PDF:

- `M` `.gitignore`
- `M` `README.md`
- `M` `app/Controllers/AdminSystemController.php`
- `M` `app/Controllers/AuthController.php`
- `M` `app/Controllers/DashboardController.php`
- `M` `app/Controllers/EnterpriseController.php`
- `M` `app/Controllers/InternshipReportController.php`
- `M` `app/Controllers/PositionPlacementController.php`
- `M` `app/Controllers/RubricEvaluationController.php`
- `M` `app/Controllers/TopicAssignmentController.php`
- `M` `app/Controllers/UserController.php`
- `M` `app/Core/Database.php`
- `A` `app/Core/Pager.php`
- `M` `app/Models/InternshipPeriod.php`
- `M` `app/Models/Role.php`
- `M` `app/Models/Topic.php`
- `M` `app/Models/TopicApproval.php`
- `M` `app/Models/TopicAssignment.php`
- `M` `app/Models/TopicWish.php`
- `M` `app/Models/User.php`
- `M` `app/Services/ProjectMatchingService.php`
- `M` `app/Services/ReportUploadService.php`
- `M` `app/Services/StatisticsService.php`
- `M` `app/Views/admin/settings.php`
- `M` `app/Views/assignments/hub/internship_results.php`
- `M` `app/Views/assignments/hub/project_results.php`
- `M` `app/Views/assignments/progress.php`
- `M` `app/Views/dashboard/admin.php`
- `M` `app/Views/dashboard/index.php`
- `M` `app/Views/enterprises/_form.php`
- `M` `app/Views/enterprises/index.php`
- `M` `app/Views/internship_reports/index.php`
- `M` `app/Views/layouts/admin_sidebar.php`
- `M` `app/Views/layouts/footer.php`
- `M` `app/Views/layouts/header.php`
- `M` `app/Views/placements/index.php`
- `M` `app/Views/rubrics/results.php`
- `M` `app/Views/users/index.php`
- `M` `app/Views/users/profile.php`
- `M` `config/database.example.php`
- `A` `database/01_schema.sql`
- `A` `database/02_seed_data.sql`
- `D` `database/internship_management.sql`
- `D` `database/internship_management_full.sql`
- `D` `database/migrations/add_avatar_path_to_users.sql`
- `D` `database/migrations/align_internship_reports_status.sql`
- `D` `database/migrations/create_admin_system_tables.sql`
- `D` `database/migrations/create_assignment_exceptions.sql`
- `D` `database/migrations/create_assignment_reviewers.sql`
- `D` `database/migrations/create_enterprise_positions.sql`
- `D` `database/migrations/create_internship_periods.sql`
- `D` `database/migrations/create_milestones_and_reports_tables.sql`
- `D` `database/migrations/create_project_matching.sql`
- `D` `database/migrations/create_project_topic_slot_requests.sql`
- `D` `database/migrations/create_rubric_tables.sql`
- `D` `database/migrations/create_topic_approvals_table.sql`
- `D` `database/migrations/create_topic_assignments_table.sql`
- `D` `database/migrations/create_topic_wishes_table.sql`
- `D` `database/migrations/create_topics_table.sql`
- `M` `database/migrations/standardize_roles.php`
- `D` `database/migrations/upgrade_admin_audit_security.sql`
- `A` `database/migrations/upgrade_database.php`
- `D` `database/schema.sql`
- `D` `database/seeds/academic_comparison.php`
- `D` `database/seeds/academic_workflow.php`
- `D` `database/seeds/core_operational_data.php`
- `D` `database/seeds/core_operational_flows.py`
- `D` `database/seeds/milestones_and_reports_sample_data.sql`
- `D` `database/seeds/project_matching.sql`
- `D` `database/seeds/render_academic_reports.py`
- `D` `database/seeds/rubric_proposal.php`
- `D` `database/seeds/topics.sql`
- `M` `docs/ACADEMIC_WORKFLOW.md`
- `M` `docs/ENTERPRISE_STATISTICS.md`
- `A` `docs/FINAL_ACCEPTANCE.md`
- `M` `docs/INSTALLATION_GUIDE.md`
- `M` `docs/P0_P1_XAMPP_VERIFICATION.md`
- `M` `docs/P2_P3_POSTMERGE_VERIFICATION.md`
- `M` `docs/PROJECT_MATCHING.md`
- `M` `docs/RUBRIC_EVALUATION.md`
- `M` `docs/SYSTEM_ARCHITECTURE.md`
- `M` `docs/TEST_CASES.md`
- `M` `public/assets/js/page-nav.js`
- `M` `tests/seed_dev.php`
- `A` `tests/seeds/academic_comparison.php`
- `A` `tests/seeds/academic_workflow.php`
- `A` `tests/seeds/build_seed_extras.php`
- `A` `tests/seeds/core_operational_data.php`
- `A` `tests/seeds/core_operational_flows.py`
- `A` `tests/seeds/enrich/algo_analysis.php`
- `A` `tests/seeds/enrich/audit_data.php`
- `A` `tests/seeds/enrich/bank_people.php`
- `A` `tests/seeds/enrich/bank_topics.php`
- `A` `tests/seeds/enrich/build.php`
- `A` `tests/seeds/enrich/e2e_web.php`
- `A` `tests/seeds/enrich/export_seed.php`
- `A` `tests/seeds/enrich/finalize_reports.php`
- `A` `tests/seeds/enrich/text.php`
- `A` `tests/seeds/enrich/verify.php`
- `A` `tests/seeds/export_report_manifest.php`
- `A` `tests/seeds/render_academic_reports.py`
- `A` `tests/seeds/render_seed_reports.py`
- `A` `tests/seeds/rubric_proposal.php`
- `M` `tests/test_academic_comparison.php`
- `M` `tests/test_academic_downloads.py`
- `M` `tests/test_academic_workflow.php`
- `M` `tests/test_admin_system_http.py`
- `A` `tests/test_assignment_hub_multirole_http.py`
- `M` `tests/test_auth.php`
- `M` `tests/test_clean_migration.php`
- `M` `tests/test_core.php`
- `M` `tests/test_core_features_acceptance.php`
- `A` `tests/test_missing_report_file_http.py`
- `A` `tests/test_pagination_http.py`
- `M` `tests/test_progress_and_reports.php`
- `M` `tests/test_project_matching_http.py`
- `M` `tests/test_reviewer_assignment_http.py`
- `A` `tests/test_role_cleanup.php`
- `M` `tests/test_statistics.php`
- `M` `tests/test_statistics_http.py`
- `M` `tests/test_topic_approval.php`
- `A` `tests/test_topic_period_type.php`
- `M` `tests/test_topics.php`
- `M` `tests/test_user_management.php`
- `M` `tests/test_wish_redirect_and_db.php`

Hai hướng dẫn nội bộ `.md` đã sửa nhưng bị Git bỏ qua theo chủ ý. Git diff --check cuối trả 0. Cảnh báo LF/CRLF là quy tắc working copy Windows; không có lỗi khoảng trắng. Codex chưa chạy bất kỳ thao tác ghi Git nào; commit/push quan sát được đến từ ngoài phiên công cụ này.

## 17. Không đưa lên GitHub

`config/database.php`; toàn bộ backup/dump chính/dump test/log/bằng chứng ngoài repository; `tmp/`, `temp/`, `scratch/`, `*.log`, `__pycache__/`, `*.pyc`; tệp khóa Office `~$*`, `*.pdf.hidden`; toàn bộ `Hướng dẫn báo cáo/` (đặc biệt DOCX bị khóa); PDF tải lên cũ ngoài `seed/` và avatar người dùng. Giữ hai SQL chính, công cụ migration, công cụ kiểm thử và đủ 998 PDF seed.

Quét giá trị liên hệ chín tài khoản cũ và thông tin tài khoản cá nhân đã xác định trên tệp hiện tại, nội dung DOCX và 998 PDF seed: không thấy trong mã nguồn/seed/PDF mẫu; chỉ còn tên trong DOCX bị khóa đã nêu. Không thấy mẫu private key/token phổ biến trong phạm vi nguồn đã quét; mật khẩu xuất hiện trong test/README là mật khẩu mẫu được công bố, không phải mật khẩu người dùng thật. Không có nội dung phân việc nhóm/Sprint trong app hoặc README. Không thay đổi lịch sử Git vốn có.

## 18. Kiểm tra trực tiếp trước buổi bảo vệ

1. Bật Apache/MariaDB XAMPP cổng 3306. Mở `http://localhost/CNPM/internship-management/public/login`.
2. Đăng nhập lần lượt QT01, TBM01, GV0001, SV22021, DN01A với mật khẩu mẫu. Xem menu đúng vai trò, hồ sơ và dùng nút Đăng xuất; không dùng GET `/logout` để kiểm tra đăng xuất.
3. QT01 kiểm tra Users: tổng 382 trên database chính; thử bộ lọc và trang đầu/cuối. Mở năm danh sách theo quyền, chuyển trang và kiểm tra bộ lọc còn nguyên.
4. SV22021 xem phân công 358, đợt TT2627-HK1B, đề tài TT2627-HK1B-01, GV0003; mở báo cáo của mình và tải PDF. SV22030/GV0015 dùng khi cần trình diễn nhật ký/nhận xét; không dùng hai lượt nộp cũ của `sv001` để diễn tải thành công.
5. TBM01 mở TT2627-HK1C, HK1D, HK2A và DA2627-HK2A: chưa phân công; chỉ chạy thử trên database chính. Muốn diễn thao tác phân công/công bố thật, dùng bản trình diễn cách ly được khôi phục từ backup và môi trường máy chủ riêng. Kỳ vọng lần lượt 41, 10, 36 và 29 sinh viên.
6. GV0009/GV0024 và SV21001 dùng DA2627-HK1B-07 để diễn điểm khóa/công bố trên bản cách ly. DN01A chỉ xem vị trí/sinh viên trong phạm vi; DN13A có dữ liệu theo dõi TT2627-HK1B.
7. Theo `Hướng dẫn báo cáo/huong-dan-trinh-dien-nghiep-vu.md` (đã hợp nhất) để diễn từng nghiệp vụ: tài khoản/menu/đợt/SV/GV/đề tài/trạng thái/thao tác/kết quả/source/bảng/ca/khôi phục. Sao lưu và khôi phục cả database lẫn uploads sau mọi bài diễn có thao tác ghi.
