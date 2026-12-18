# Danh sách thay đổi bàn giao — 17/12/2026

Bao gồm thay đổi kế thừa của Claude và phần tiếp nối; chưa stage/commit. Danh sách lấy từ git diff --name-only và git ls-files --others --exclude-standard. Mục đích chi tiết, quyền và kết quả: [AUDIT_REPORT.md](AUDIT_REPORT.md), [FUNCTION_AUDIT_MATRIX.md](FUNCTION_AUDIT_MATRIX.md).

| Tệp | Trạng thái | Mục đích |
|---|---|---|
| `README.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `app/Controllers/AcademicRecordController.php` | Mới | Học vụ chính thức và quyền nhập/sửa/xem |
| `app/Controllers/DashboardController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/InternshipLogController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/InternshipPeriodController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/InternshipPositionController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/InternshipReportController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/NotificationController.php` | Mới | Thông báo sự kiện và phạm vi người nhận |
| `app/Controllers/PeriodEligibilityController.php` | Mới | Tự động xét điều kiện, xác nhận và chặn dữ liệu lệch |
| `app/Controllers/PositionApplicationController.php` | Mới | Ứng tuyển, xét đơn và tiếp nhận nguyên tử |
| `app/Controllers/PositionPlacementController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/ProjectMatchingController.php` | Sửa | Cạnh trung lập, độ phù hợp, điều kiện và kết quả đồ án |
| `app/Controllers/ReportReviewController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/RubricController.php` | Mới | Ba loại phiếu, nháp/hoàn thành, khóa/công bố, bảo toàn điểm |
| `app/Controllers/RubricEvaluationController.php` | Sửa | Ba loại phiếu, nháp/hoàn thành, khóa/công bố, bảo toàn điểm |
| `app/Controllers/TopicApprovalController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/TopicAssignmentController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/TopicController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Controllers/TopicWishController.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/AcademicRecord.php` | Mới | Học vụ chính thức và quyền nhập/sửa/xem |
| `app/Models/AuditLog.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/EnterpriseAccess.php` | Sửa | Quyền doanh nghiệp theo vị trí và tiếp nhận |
| `app/Models/InternshipLog.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/InternshipPeriod.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/InternshipPosition.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/InternshipReport.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/Notification.php` | Mới | Thông báo sự kiện và phạm vi người nhận |
| `app/Models/PeriodEligibility.php` | Mới | Tự động xét điều kiện, xác nhận và chặn dữ liệu lệch |
| `app/Models/PositionApplication.php` | Mới | Ứng tuyển, xét đơn và tiếp nhận nguyên tử |
| `app/Models/PositionPlacement.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/ReportReview.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/Rubric.php` | Mới | Ba loại phiếu, nháp/hoàn thành, khóa/công bố, bảo toàn điểm |
| `app/Models/RubricEvaluation.php` | Sửa | Ba loại phiếu, nháp/hoàn thành, khóa/công bố, bảo toàn điểm |
| `app/Models/SystemSetting.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/Topic.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/TopicApproval.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/TopicAssignment.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Models/TopicWish.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Services/AssignmentDiagnostics.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Services/EligibilityEvaluator.php` | Mới | Tự động xét điều kiện, xác nhận và chặn dữ liệu lệch |
| `app/Services/MinCostMaxFlow.php` | Sửa | Bộ giải duy nhất, chi phí tải hướng dẫn và kiểm chứng |
| `app/Services/ProjectMatchingService.php` | Sửa | Cạnh trung lập, độ phù hợp, điều kiện và kết quả đồ án |
| `app/Services/ReviewerSuggestionService.php` | Mới | Gợi ý phản biện theo chuyên môn và chỉ tiêu |
| `app/Services/StatisticsService.php` | Sửa | Chuẩn hóa quyền, bảo toàn dữ liệu và loại mã không còn phụ thuộc |
| `app/Services/TopicMatchingService.php` | Sửa | MCMF thực tập, điều kiện và cân bằng tải |
| `app/Services/XlsxReader.php` | Mới | Đọc Excel giới hạn kích thước, không thực thi công thức |
| `app/Views/academic/index.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/academic/mine.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/admin/settings.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/applications/index.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/assignments/enterprise_students.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/assignments/hub/_reviewer_modal.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/assignments/hub/internship_results.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/assignments/hub/project_results.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/assignments/hub/project_wishes.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/dashboard/index.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/layouts/admin_sidebar.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/layouts/admin_topbar.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/layouts/navigation_labels.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/layouts/sidebar.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/notifications/index.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/periods/_rules_fields.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/periods/create.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/periods/edit.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/periods/eligibility.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/periods/eligible.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/periods/show.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/positions/index.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/positions/show.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/rubrics/_evaluation_form.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/rubrics/enterprise.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/rubrics/manage.php` | Mới | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/rubrics/results.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/rubrics/student_result.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/topics/create.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `app/Views/topics/index.php` | Sửa | Giao diện, menu, quyền hiển thị và luồng thao tác tương ứng |
| `database/01_schema.sql` | Sửa | Đồng bộ cấu trúc hoặc dữ liệu cài mới |
| `database/02_seed_data.sql` | Sửa | Đồng bộ cấu trúc hoặc dữ liệu cài mới |
| `docs/ACADEMIC_WORKFLOW.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/ACCEPTANCE_GUIDE.md` | Mới | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/AUDIT_CHANGED_FILES.md` | Mới | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/AUDIT_REPORT.md` | Mới | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/DATABASE_DESIGN.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/ENTERPRISE_STATISTICS.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/FUNCTION_AUDIT_MATRIX.md` | Mới | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/INTEGRATION_GUIDE.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/PERIOD_ELIGIBILITY.md` | Mới | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/PROJECT_MATCHING.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/README.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/REGISTRATION_DATA_REVIEW.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/REQUIREMENTS.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/RUBRIC_EVALUATION.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `docs/USER_GUIDE.md` | Sửa | Tài liệu nghiệp vụ, nghiệm thu và hướng dẫn hiện hành |
| `public/assets/js/assignment-hub.js` | Sửa | Modal gợi ý phản biện và thao tác chỉ tiêu |
| `public/index.php` | Sửa | Đăng ký route học vụ, xét điều kiện, phản biện, Rubric, ứng tuyển và thông báo |
| `tests/seeds/enrich/academic_data.php` | Mới | Dữ liệu khởi tạo bổ sung, đồng bộ SQL |
| `tests/seeds/enrich/build.php` | Sửa | Dữ liệu khởi tạo bổ sung, đồng bộ SQL |
| `tests/seeds/enrich/eligibility_data.php` | Mới | Dữ liệu khởi tạo bổ sung, đồng bộ SQL |
| `tests/seeds/enrich/enterprise_rubric_data.php` | Mới | Dữ liệu khởi tạo bổ sung, đồng bộ SQL |
| `tests/seeds/enrich/position_application_data.php` | Mới | Dữ liệu khởi tạo bổ sung, đồng bộ SQL |
| `tests/test_admin_system_http.py` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_assignment_matching.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_core_features_acceptance.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_eligibility_auto.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_eligibility_blocking.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_eligibility_xlsx.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_end_to_end_integration.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_enterprise_access.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_enterprise_positions.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_five_roles_http.py` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_mcmf_scenarios.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_min_cost_max_flow.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_notifications.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_p2_p3_http.py` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_pagination_http.py` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_period_eligibility_http.py` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_position_applications.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_project_matching_http.py` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_reviewer_concurrency.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_reviewer_suggestion.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_rubric_workflow.php` | Mới | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_sidebar.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_statistics.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_statistics_http.py` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_topic_access.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_topic_period_type.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_topic_wishes.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_vietnamese_encoding.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_wish_publication_lock.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |
| `tests/test_wish_redirect_and_db.php` | Sửa | Kiểm thử nghiệp vụ, quyền, thuật toán hoặc cập nhật fixture theo quy tắc mới |

Tổng: 130 tệp. Các log và bản sao trong tmp được ignore, không nằm trong danh sách Git.
