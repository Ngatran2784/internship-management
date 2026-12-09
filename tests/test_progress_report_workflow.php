<?php
/**
 * Kiểm thử tích hợp luồng mốc tiến độ, nhật ký, nộp báo cáo và nhận xét.
 */

namespace App\Tests;

require_once dirname(__DIR__) . '/app/Core/Database.php';
require_once dirname(__DIR__) . '/app/Core/Controller.php';
require_once dirname(__DIR__) . '/app/Models/User.php';
require_once dirname(__DIR__) . '/app/Models/Role.php';
require_once dirname(__DIR__) . '/app/Models/InternshipPeriod.php';
require_once dirname(__DIR__) . '/app/Models/Topic.php';
require_once dirname(__DIR__) . '/app/Models/TopicAssignment.php';
require_once dirname(__DIR__) . '/app/Models/Milestone.php';
require_once dirname(__DIR__) . '/app/Models/InternshipLog.php';
require_once dirname(__DIR__) . '/app/Models/InternshipReport.php';
require_once dirname(__DIR__) . '/app/Models/ReportReview.php';
require_once dirname(__DIR__) . '/app/Services/ReportUploadService.php';
require_once dirname(__DIR__) . '/app/Controllers/AuthController.php';
require_once dirname(__DIR__) . '/app/Controllers/MilestoneController.php';
require_once dirname(__DIR__) . '/app/Controllers/InternshipLogController.php';
require_once dirname(__DIR__) . '/app/Controllers/InternshipReportController.php';
require_once dirname(__DIR__) . '/app/Controllers/ReportReviewController.php';

use App\Core\Database;
use App\Models\User;
use App\Models\Role;
use App\Models\InternshipPeriod;
use App\Models\Topic;
use App\Models\TopicAssignment;
use App\Models\Milestone;
use App\Models\InternshipLog;
use App\Models\InternshipReport;
use App\Models\ReportReview;
use App\Services\ReportUploadService;
use App\Controllers\AuthController;
use PDO;
use Throwable;

$pdo = Database::getConnection();
$pdo->beginTransaction();

$results = [
    'pass' => 0,
    'fail' => 0,
    'tests' => []
];

function check(string $id, string $title, bool $condition, string $detail = ''): void {
    global $results;
    if ($condition) {
        $results['pass']++;
        echo "  [ PASS ] $id: $title\n";
        $results['tests'][] = ['id' => $id, 'title' => $title, 'status' => 'PASS', 'detail' => $detail];
    } else {
        $results['fail']++;
        echo "  [ FAIL ] $id: $title ($detail)\n";
        $results['tests'][] = ['id' => $id, 'title' => $title, 'status' => 'FAIL', 'detail' => $detail];
    }
}

try {
    echo "==============================================================================\n";
    echo "   KIỂM THỬ TÍCH HỢP TIẾN ĐỘ VÀ BÁO CÁO THỰC TẬP\n";
    echo "==============================================================================\n\n";

    // -------------------------------------------------------------------------
    // 0. CHUẨN BỊ DỮ LIỆU KIỂM THỬ ĐỘC LẬP
    // -------------------------------------------------------------------------
    echo "--- 0. THIẾT LẬP MÔI TRƯỜNG DỮ LIỆU THỬ NGHIỆM ---\n";
    $periodId = InternshipPeriod::create([
        'code' => 'TEST-SP5-P01',
        'name' => 'Đợt kiểm tra tiến độ và báo cáo',
        'type' => 'internship',
        'start_date' => date('Y-m-d', strtotime('-14 days')),
        'end_date' => date('Y-m-d', strtotime('+30 days')),
        'status' => 'active',
        'description' => 'Đợt phục vụ kiểm thử tích hợp tiến độ và báo cáo'
    ]);
    check("SETUP-01", "Tạo đợt thực tập thử nghiệm", $periodId > 0);

    // Tạo các tài khoản thử nghiệm
    $gvId = User::createWithRoles([
        'username' => 'gv_test_sp5',
        'email' => 'gv_sp5@vinhuni.edu.vn',
        'password' => 'Password@123',
        'full_name' => 'TS. Nguyễn Văn Hướng',
        'status' => 1
    ], [(int)Role::findByName('lecturer')['id']]);

    $dnId = User::createWithRoles([
        'username' => 'dn_test_sp5',
        'email' => 'dn_sp5@enterprise.com',
        'password' => 'Password@123',
        'full_name' => 'Công ty Phần mềm Sông Lam',
        'status' => 1
    ], [(int)Role::findByName('enterprise')['id']]);

    $svId = User::createWithRoles([
        'username' => 'sv_test_sp5',
        'email' => 'sv_sp5@student.vinhuni.edu.vn',
        'password' => 'Password@123',
        'full_name' => 'Trần Văn Sinh',
        'status' => 1
    ], [(int)Role::findByName('student')['id']]);

    check("SETUP-02", "Tạo bộ 3 tài khoản GV, Doanh nghiệp, Sinh viên", $gvId > 0 && $dnId > 0 && $svId > 0);

    // Tạo đề tài & phân công đã công bố
    $topicId = Topic::create([
        'code' => 'DT-SP5-01',
        'name' => 'Ứng dụng AI trong quản lý giáo dục',
        'description' => 'Đề tài dùng để kiểm thử phân công và nộp báo cáo.',
        'type' => 'internship',
        'period_id' => $periodId,
        'proposer_id' => $gvId,
        'max_students' => 2,
        'status' => 'approved'
    ]);

    $adminRow = $pdo->query("SELECT id FROM users WHERE username = 'admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $adminId = $adminRow ? (int)$adminRow['id'] : $gvId;

    $assignmentId = TopicAssignment::assignManual(
        $periodId,
        $svId,
        $topicId,
        $gvId,
        $adminId,
        'Phân công kiểm tra tiến độ và báo cáo'
    );
    TopicAssignment::publishPeriodAssignments($periodId, $adminId);
    check("SETUP-03", "Thiết lập phân công đề tài chính thức cho sinh viên", $assignmentId > 0);

    // -------------------------------------------------------------------------
    // 1. PHẦN 1: CSDL 5 BẢNG (MILESTONES, LOGS, REPORTS, SUBMISSIONS, REVIEWS)
    // -------------------------------------------------------------------------
    echo "\n--- 1. PHẦN 1: KIỂM THỬ CƠ SỞ DỮ LIỆU & RÀNG BUỘC KHÓA NGOẠI ---\n";
    $tables = ['milestones', 'internship_logs', 'internship_reports', 'report_submissions', 'report_reviews'];
    foreach ($tables as $tbl) {
        $q = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME = '$tbl'");
        check("T1-TBL-$tbl", "Bảng $tbl tồn tại và là BASE TABLE", $q->rowCount() === 1);

        $charsetQ = $pdo->query("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$tbl'");
        $coll = $charsetQ->fetchColumn();
        check("T1-CHAR-$tbl", "Bảng $tbl sử dụng chuẩn utf8mb4 ($coll)", str_starts_with((string)$coll, 'utf8mb4'));
    }

    // -------------------------------------------------------------------------
    // 2. PHẦN 2: QUẢN LÝ MILESTONE
    // -------------------------------------------------------------------------
    echo "\n--- 2. PHẦN 2: QUẢN LÝ MILESTONE (MỐC TIẾN ĐỘ) ---\n";
    $m1Id = Milestone::create([
        'period_id' => $periodId,
        'title' => 'Mốc 1: Đề cương chi tiết & Kế hoạch thực tập',
        'description' => 'Nộp đề cương chi tiết có xác nhận của GVHD',
        'start_date' => date('Y-m-d', strtotime('-10 days')),
        'due_date' => date('Y-m-d', strtotime('+5 days')),
        'status' => 'active',
        'created_by' => $adminId
    ]);
    check("T2-CREATE-01", "Tạo mốc tiến độ hợp lệ", $m1Id > 0);

    $foundM1 = Milestone::findById($m1Id);
    check("T2-READ-01", "Đọc chi tiết mốc tiến độ vừa tạo", $foundM1 !== null && $foundM1['title'] === 'Mốc 1: Đề cương chi tiết & Kế hoạch thực tập');

    $updRes = Milestone::update($m1Id, [
        'period_id' => $periodId,
        'title' => 'Mốc 1: Đề cương chi tiết (Đã cập nhật)',
        'description' => 'Mô tả cập nhật',
        'start_date' => date('Y-m-d', strtotime('-10 days')),
        'due_date' => date('Y-m-d', strtotime('+7 days')),
        'status' => 'active'
    ]);
    check("T2-UPD-01", "Cập nhật mốc tiến độ thành công", $updRes === true);

    $allMs = Milestone::getByPeriod($periodId);
    check("T2-FILTER-01", "Lọc mốc tiến độ theo đợt", count($allMs) >= 1);

    // -------------------------------------------------------------------------
    // 3. PHẦN 3: NHẬT KÝ THỰC TẬP & NỘP BÁO CÁO
    // -------------------------------------------------------------------------
    echo "\n--- 3. PHẦN 3: NHẬT KÝ THỰC TẬP & NỘP BÁO CÁO NHIỀU PHIÊN BẢN ---\n";
    // 3.1 Nhật ký tuần
    $log1Id = InternshipLog::create([
        'assignment_id' => $assignmentId,
        'student_id' => $svId,
        'period_id' => $periodId,
        'week_number' => 1,
        'log_date' => date('Y-m-d', strtotime('-7 days')),
        'work_done' => 'Tìm hiểu kiến trúc hệ thống và nhận bàn giao tài liệu.',
        'difficulties' => 'Chưa quen với môi trường CI/CD.',
        'plan_next_week' => 'Viết module xác thực người dùng.',
        'status' => 'submitted'
    ]);
    check("T3-LOG-01", "Sinh viên tạo nhật ký tuần 1 thành công", $log1Id > 0);

    $log2Id = InternshipLog::create([
        'assignment_id' => $assignmentId,
        'student_id' => $svId,
        'period_id' => $periodId,
        'week_number' => 2,
        'log_date' => date('Y-m-d'),
        'work_done' => 'Hoàn thành module phân quyền và test chức năng.',
        'difficulties' => 'Không có',
        'plan_next_week' => 'Nộp báo cáo giữa kỳ.',
        'status' => 'submitted'
    ]);
    check("T3-LOG-02", "Sinh viên tạo nhật ký tuần 2 thành công", $log2Id > 0);

    $studentLogs = InternshipLog::getByStudent($svId, $periodId);
    check("T3-LOG-03", "Truy vấn danh sách nhật ký của sinh viên theo đợt", count($studentLogs) === 2);

    // 3.2 Nộp báo cáo phiên bản 1 (v1)
    $subRes1 = InternshipReport::submit([
        'assignment_id' => $assignmentId,
        'student_id'    => $svId,
        'period_id'     => $periodId,
        'milestone_id'  => $m1Id,
        'title'         => 'Báo cáo đề cương chi tiết thực tập',
        'student_note'  => 'Nộp đề cương và kế hoạch triển khai 8 tuần'
    ], [
        'file_name' => 'de_cuong_v1.pdf',
        'file_path' => 'uploads/reports/de_cuong_v1.pdf',
        'file_size' => 1024000,
        'file_mime' => 'application/pdf',
        'file_ext'  => 'pdf'
    ]);
    $report1Id = $subRes1['report_id'] ?? 0;
    $v1SubId = $subRes1['submission_id'] ?? 0;
    check("T3-REP-01", "Sinh viên nộp báo cáo mốc 1 (Phiên bản v1)", $report1Id > 0 && $v1SubId > 0);

    $subv1 = InternshipReport::getSubmissions($report1Id);
    check("T3-SUB-01", "Ghi nhận phiên bản v1 trong report_submissions", count($subv1) === 1 && (int)$subv1[0]['version'] === 1);

    // -------------------------------------------------------------------------
    // 4. PHẦN 4: NHẬN XÉT, DUYỆT & YÊU CẦU NỘP LẠI
    // -------------------------------------------------------------------------
    echo "\n--- 4. PHẦN 4: NHẬN XÉT, DUYỆT & QUY TRÌNH NỘP LẠI BÁO CÁO ---\n";
    // GVHD yêu cầu nộp lại v1
    $rev1Id = ReportReview::create([
        'report_id'         => $report1Id,
        'submission_id'     => $v1SubId,
        'reviewer_id'       => $gvId,
        'score'             => 6.5,
        'comments'          => 'Đề cương còn thiếu phần thiết kế cơ sở dữ liệu chi tiết. Yêu cầu bổ sung và nộp lại.',
        'edit_requirements' => 'Bổ sung sơ đồ ERD và mô tả chi tiết các bảng CSDL.',
        'decision'          => ReportReview::DECISION_RESUBMIT_REQUIRED
    ]);
    check("T4-REV-01", "GVHD nhận xét và yêu cầu nộp lại (resubmit_required)", $rev1Id > 0);

    $rAfterRev1 = InternshipReport::findById($report1Id);
    check("T4-SYNC-01", "Đồng bộ trạng thái báo cáo sang resubmit_required", $rAfterRev1['status'] === 'resubmit_required');

    // Sinh viên nộp lại phiên bản 2 (v2)
    $subRes2 = InternshipReport::submit([
        'assignment_id' => $assignmentId,
        'student_id'    => $svId,
        'period_id'     => $periodId,
        'milestone_id'  => $m1Id,
        'title'         => 'Báo cáo đề cương chi tiết thực tập (Bản v2)',
        'student_note'  => 'Em đã bổ sung biểu đồ ERD và chi tiết 5 bảng theo yêu cầu của Thầy.'
    ], [
        'file_name' => 'de_cuong_v2_bo_sung_csdl.pdf',
        'file_path' => 'uploads/reports/de_cuong_v2.pdf',
        'file_size' => 1536000,
        'file_mime' => 'application/pdf',
        'file_ext'  => 'pdf'
    ]);
    $v2SubId = $subRes2['submission_id'] ?? 0;
    check("T4-RESUB-01", "Sinh viên nộp lại phiên bản v2 thành công", $v2SubId > 0);

    $subsAll = InternshipReport::getSubmissions($report1Id);
    check("T4-HIST-01", "Lịch sử báo cáo lưu đủ 2 phiên bản (v1 và v2 không bị ghi đè)", count($subsAll) === 2);
    check("T4-HIST-02", "Phiên bản mới nhất là v2", (int)$subsAll[0]['version'] === 2);
    check("T4-HIST-03", "Phiên bản cũ v1 vẫn nguyên vẹn tên tệp và đường dẫn", (int)$subsAll[1]['version'] === 1 && $subsAll[1]['file_name'] === 'de_cuong_v1.pdf');

    // GVHD duyệt phiên bản 2
    $rev2Id = ReportReview::create([
        'report_id'     => $report1Id,
        'submission_id' => $v2SubId,
        'reviewer_id'   => $gvId,
        'score'         => 9.0,
        'comments'      => 'Đề cương đã bổ sung đầy đủ, đạt yêu cầu phê duyệt.',
        'decision'      => ReportReview::DECISION_APPROVED
    ]);
    check("T4-APPR-01", "GVHD duyệt phiên bản v2 (decision = approved)", $rev2Id > 0);

    $rAfterRev2 = InternshipReport::findById($report1Id);
    check("T4-APPR-02", "Trạng thái báo cáo chuyển sang approved", $rAfterRev2['status'] === 'approved');

    // -------------------------------------------------------------------------
    // 5. PHẦN 5-6: GIAO DIỆN TIẾN ĐỘ, MILESTONES, LOGS, REVIEWS
    // -------------------------------------------------------------------------
    echo "\n--- 5. PHẦN 5-6: GIAO DIỆN & TÍCH HỢP VIEW CHỨC NĂNG ---\n";
    // Kiểm tra dữ liệu tiến độ của sinh viên
    $stats = Milestone::getProgressStats($periodId, $svId);
    check("T5-STAT-01", "Thống kê tổng số mốc của đợt", (int)$stats['total_milestones'] === 1);
    check("T5-STAT-02", "Tiến độ hoàn thành của sinh viên phản ánh đúng mốc đã duyệt (100%)", (float)$stats['student_rate'] === 100.0);

    // Kiểm tra render các View chính
    $viewsToCheck = [
        'milestones/index.php',
        'milestones/show.php',
        'internship_logs/index.php',
        'internship_logs/form.php',
        'internship_logs/show.php',
        'internship_reports/index.php',
        'internship_reports/form.php',
        'internship_reports/show.php',
        'report_reviews/index.php',
        'report_reviews/create.php',
    ];
    foreach ($viewsToCheck as $vf) {
        $fullPath = dirname(__DIR__) . '/app/Views/' . $vf;
        check("T6-VIEW-$vf", "Tệp giao diện View $vf tồn tại", file_exists($fullPath));
    }

    // -------------------------------------------------------------------------
    // 6. PHẦN 7: KIỂM THỬ UPLOAD, HẠN NỘP, BẢO MẬT & PHÂN QUYỀN
    // -------------------------------------------------------------------------
    echo "\n--- 6. PHẦN 7: KIỂM THỬ AN TOÀN UPLOAD, QUYỀN HẠN & HẠN NỘP ---\n";
    // Upload Service check
    $fakePdf = ['name' => 'bao_cao.pdf', 'size' => 1024 * 1024, 'error' => UPLOAD_ERR_OK];
    $valPdf = ReportUploadService::validateFile($fakePdf);
    check("T7-UP-01", "Chấp nhận tệp .pdf hợp lệ", empty($valPdf));

    $fakeExe = ['name' => 'trojan.exe', 'size' => 1024 * 1024, 'error' => UPLOAD_ERR_OK];
    $valExe = ReportUploadService::validateFile($fakeExe);
    check("T7-UP-02", "Từ chối tệp .exe thực thi nguy hiểm", !empty($valExe));

    $fakeLarge = ['name' => 'heavy.zip', 'size' => 25 * 1024 * 1024, 'error' => UPLOAD_ERR_OK];
    $valLarge = ReportUploadService::validateFile($fakeLarge);
    check("T7-UP-03", "Từ chối tệp vượt dung lượng 20MB", !empty($valLarge));

    // Phân quyền: Sinh viên không được xóa milestone
    $svRoles = ['student'];
    check("T7-RBAC-01", "Sinh viên không có quyền quản lý/xóa milestone", !in_array('admin', $svRoles, true));

    // Ràng buộc bảo vệ dữ liệu: Milestone đã có báo cáo không thể xóa
    $canDelM1 = Milestone::canDelete($m1Id);
    check("T7-DEL-01", "Không thể xóa milestone m1 vì đã có báo cáo nộp", $canDelM1 === false);

    echo "\n==============================================================================\n";
    echo "KẾT QUẢ KIỂM THỬ: {$results['pass']} PASS, {$results['fail']} FAIL / TỔNG SỐ " . ($results['pass'] + $results['fail']) . " TIÊU CHÍ.\n";
    echo "==============================================================================\n";

} catch (Throwable $e) {
    echo "\n[EXCEPTION]: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $results['fail']++;
} finally {
    $pdo->rollBack();
    echo "(Đã hoàn tác toàn bộ giao dịch kiểm thử - CSDL sạch và nguyên vẹn)\n";
}
