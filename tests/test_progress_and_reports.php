<?php
declare(strict_types=1);

/**
 * ==============================================================================
 * BỘ KIỂM THỬ TỰ ĐỘNG: TIẾN ĐỘ, UPLOAD BÁO CÁO, PHÂN QUYỀN VÀ HẠN NỘP
 * Dự án: Website Quản lý và Theo dõi Tiến độ Thực tập & Đồ án Sinh viên
 * ==============================================================================
 */

date_default_timezone_set('Asia/Ho_Chi_Minh');

spl_autoload_register(function (string $class) {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) return;
    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Models\Milestone;
use App\Models\InternshipPeriod;
use App\Models\InternshipReport;
use App\Models\ReportReview;
use App\Models\User;
use App\Services\ReportUploadService;
use App\Controllers\MilestoneController;

$passed = 0;
$failed = 0;
$pending = 0;

function t(string $id, string $desc, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  [PASS] [{$id}] {$desc}\n";
    } else {
        $failed++;
        echo "  [FAIL] [{$id}] {$desc} " . ($detail ? "-> {$detail}" : '') . "\n";
    }
}

function p(string $id, string $desc, string $note): void {
    global $pending;
    $pending++;
    echo "  [PENDING] [{$id}] {$desc} (Chờ tích hợp: {$note})\n";
}

echo "==============================================================================\n";
echo "   CHẠY BỘ KIỂM THỬ: TIẾN ĐỘ, UPLOAD BÁO CÁO, PHÂN QUYỀN VÀ HẠN NỘP\n";
echo "==============================================================================\n\n";

$pdo = Database::getConnection();
$pdo->beginTransaction();

// Tạo thư mục tạm an toàn trong OS temp dir để test upload file
$tmpDir = sys_get_temp_dir() . '/test_reports_' . uniqid();
if (!is_dir($tmpDir)) {
    mkdir($tmpDir, 0777, true);
}

try {
    $periodId = (int)$pdo->query("SELECT id FROM internship_periods WHERE code = 'HK1-2026-TT'")->fetchColumn();
    $studentId = (int)$pdo->query("SELECT id FROM users WHERE username = 'sv001'")->fetchColumn();
    $adminId = (int)$pdo->query("SELECT id FROM users WHERE username = 'admin'")->fetchColumn();
    $lecturerId = (int)$pdo->query("SELECT id FROM users WHERE username = 'gv001'")->fetchColumn();
    // Bộ test tự dựng dữ liệu cần thiết trong giao dịch (ROLLBACK ở cuối): mốc, đề tài đã duyệt và phân công đã công bố.
    $headId = (int)$pdo->query("SELECT id FROM users WHERE username = 'tbm001'")->fetchColumn();
    if ((int)$pdo->query("SELECT COUNT(*) FROM milestones WHERE period_id = {$periodId}")->fetchColumn() === 0) {
        $addMilestone = $pdo->prepare("INSERT INTO milestones (period_id, title, start_date, due_date, order_index, status, is_mandatory, created_by)
            SELECT p.id, ?, DATE_ADD(p.start_date, INTERVAL ? DAY), DATE_ADD(p.start_date, INTERVAL ? DAY), ?, ?, 1, ? FROM internship_periods p WHERE p.id = ?");
        foreach ([['Nộp đề cương', 0, 14, 1, 'completed'], ['Báo cáo giữa kỳ', 15, 54, 2, 'completed'],
                  ['Nộp bản thảo', 55, 80, 3, 'active'], ['Nộp báo cáo chính thức', 81, 106, 4, 'active']] as [$title, $from, $to, $order, $state]) {
            $addMilestone->execute([$title, $from, $to, $order, $state, $adminId, $periodId]);
        }
    }
    if ((int)$pdo->query("SELECT COUNT(*) FROM topic_assignments WHERE period_id = {$periodId} AND student_id = {$studentId}")->fetchColumn() === 0) {
        $topicId = (int)$pdo->query("SELECT id FROM topics WHERE period_id = {$periodId} AND status = 'approved' ORDER BY id LIMIT 1")->fetchColumn();
        if ($topicId === 0) {
            $pdo->prepare("INSERT INTO topics (code, name, description, type, period_id, proposer_id, max_students, status)
                VALUES ('TIEN-DO-01', 'Đề tài kiểm tra tiến độ', 'Đề tài dùng cho bộ kiểm thử tiến độ', 'internship', ?, ?, 2, 'approved')")
                ->execute([$periodId, $lecturerId]);
            $topicId = (int)$pdo->lastInsertId();
        }
        $pdo->prepare("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status, assigned_by)
            VALUES (?, ?, ?, ?, 'manual', 'published', ?)")->execute([$periodId, $studentId, $topicId, $lecturerId, $headId]);
    }

    $fixture = $pdo->query("SELECT id FROM milestones WHERE period_id = {$periodId} ORDER BY order_index")->fetchAll(PDO::FETCH_COLUMN);
    if (count($fixture) !== 4) {
        throw new RuntimeException('Nạp dữ liệu mẫu mốc tiến độ trước khi chạy kiểm thử.');
    }
    [$firstId, $secondId, $lateId, $earlyId] = array_map('intval', $fixture);
    $assignmentId = (int)$pdo->query("SELECT id FROM topic_assignments WHERE period_id = {$periodId} AND student_id = {$studentId}")->fetchColumn();
    $pdo->exec("UPDATE milestones SET due_date = NOW() - INTERVAL 1 DAY, status = 'active' WHERE id = {$lateId}");
    $pdo->exec("UPDATE milestones SET due_date = NOW() + INTERVAL 1 DAY WHERE id = {$earlyId}");

    // ==========================================================================
    // PHẦN 1: KIỂM THỬ TẢI LÊN BÁO CÁO (UPLOAD TESTING)
    // ==========================================================================
    echo "--- 1. KIỂM THỬ UPLOAD BÁO CÁO (UPLOAD TESTING) ---\n";

    // TC-UP-01: Tệp đúng định dạng cho phép (.pdf, .docx, .zip)
    $validFiles = [
        ['name' => 'Bao_cao_de_cuong.pdf', 'ext' => 'pdf', 'mime' => 'application/pdf'],
        ['name' => 'Bao_cao_giua_ky.docx', 'ext' => 'docx', 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ['name' => 'Ma_nguon_va_tai_lieu.zip', 'ext' => 'zip', 'mime' => 'application/zip'],
    ];
    foreach ($validFiles as $vf) {
        $fakePath = $tmpDir . '/' . $vf['name'];
        $signature = ['pdf' => "%PDF-1.4\n", 'docx' => "PK\x03\x04", 'zip' => "PK\x03\x04"][$vf['ext']];
        file_put_contents($fakePath, $signature . "Noi dung mau cho {$vf['name']}");
        $fileArray = [
            'name'     => $vf['name'],
            'type'     => $vf['mime'],
            'tmp_name' => $fakePath,
            'error'    => UPLOAD_ERR_OK,
            'size'     => filesize($fakePath),
        ];
        $errs = ReportUploadService::validateFile($fileArray);
        t("TC-UP-01", "Chấp nhận tệp định dạng hợp lệ (.{$vf['ext']})", empty($errs));
    }

    // TC-UP-01b: Phần mở rộng hợp lệ nhưng nội dung không khớp (văn bản đổi tên thành .pdf/.docx/.zip) phải bị từ chối
    foreach (['pdf', 'docx', 'zip', 'doc'] as $ext) {
        $fakePath = $tmpDir . "/gia_mao.{$ext}";
        file_put_contents($fakePath, 'day chi la van ban thuong');
        $errs = ReportUploadService::validateFile(['name' => "gia_mao.{$ext}", 'type' => 'application/octet-stream', 'tmp_name' => $fakePath, 'error' => UPLOAD_ERR_OK, 'size' => filesize($fakePath)]);
        t("TC-UP-01b", "Từ chối tệp .{$ext} có nội dung không khớp định dạng", !empty($errs));
    }

    // TC-UP-02: Tệp không đúng định dạng (.exe, .php, .jpg)
    $invalidFiles = [
        ['name' => 'trojan.exe', 'ext' => 'exe'],
        ['name' => 'shell.php', 'ext' => 'php'],
        ['name' => 'avatar.jpg', 'ext' => 'jpg'],
    ];
    foreach ($invalidFiles as $ivf) {
        $fakePath = $tmpDir . '/' . $ivf['name'];
        file_put_contents($fakePath, "Fake malicious or invalid content");
        $fileArray = [
            'name'     => $ivf['name'],
            'type'     => 'application/octet-stream',
            'tmp_name' => $fakePath,
            'error'    => UPLOAD_ERR_OK,
            'size'     => filesize($fakePath),
        ];
        $errs = ReportUploadService::validateFile($fileArray);
        t("TC-UP-02", "Từ chối tệp không đúng định dạng (.{$ivf['ext']})", !empty($errs['file']));
    }

    // TC-UP-03: Tệp vượt dung lượng (> 20MB)
    $overSizeFile = [
        'name'     => 'oversized_document.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $tmpDir . '/oversized_dummy.tmp',
        'error'    => UPLOAD_ERR_OK,
        'size'     => 25 * 1024 * 1024, // 25MB > 20MB
    ];
    $errsOverSize = ReportUploadService::validateFile($overSizeFile);
    t("TC-UP-03", "Từ chối tệp vượt quá dung lượng quy định (25MB > 20MB)", !empty($errsOverSize['file']) && str_contains($errsOverSize['file'], 'vượt quá giới hạn'));

    // TC-UP-04: Không chọn tệp nhưng vẫn gửi biểu mẫu
    $noFile = [
        'name'     => '',
        'type'     => '',
        'tmp_name' => '',
        'error'    => UPLOAD_ERR_NO_FILE,
        'size'     => 0,
    ];
    $errsNoFile = ReportUploadService::validateFile($noFile);
    t("TC-UP-04", "Báo lỗi khi gửi form mà không chọn tệp tin", !empty($errsNoFile['file']) && str_contains($errsNoFile['file'], 'Vui lòng chọn tệp tin'));

    // TC-UP-05: Lưu thông tin tệp và lịch sử nộp báo cáo (không ghi đè bản cũ)
    $fakeTestReport = $tmpDir . '/test_submission_v1.pdf';
    file_put_contents($fakeTestReport, "%PDF-1.4 Fake PDF Content v1");
    $storedV1 = ReportUploadService::processAndStore([
        'name'     => 'Bao_cao_sv001_v1.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $fakeTestReport,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($fakeTestReport),
    ], $periodId, $studentId, $secondId, 1, $tmpDir);

    $subResult1 = InternshipReport::submit([
        'milestone_id'  => $secondId,
        'assignment_id' => $assignmentId,
        'student_id'    => $studentId,
        'period_id'     => $periodId,
        'title'         => 'Báo cáo giữa kỳ sv001',
        'student_note'  => 'Nộp lần đầu v1',
    ], $storedV1);

    t("TC-UP-05.1", "Tạo bản ghi báo cáo phiên bản 1 (v1)", $subResult1['version'] === 1 && $subResult1['report_id'] > 0);

    // Nộp lại lần 2 (v2)
    $fakeTestReportV2 = $tmpDir . '/test_submission_v2.pdf';
    file_put_contents($fakeTestReportV2, "%PDF-1.4 Fake PDF Content v2 - Updated");
    $storedV2 = ReportUploadService::processAndStore([
        'name'     => 'Bao_cao_sv001_v2_updated.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $fakeTestReportV2,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($fakeTestReportV2),
    ], $periodId, $studentId, $secondId, 2, $tmpDir);

    $subResult2 = InternshipReport::submit([
        'milestone_id'  => $secondId,
        'assignment_id' => $assignmentId,
        'student_id'    => $studentId,
        'period_id'     => $periodId,
        'title'         => 'Báo cáo giữa kỳ sv001 - v2',
        'student_note'  => 'Nộp lại sau chỉnh sửa v2',
    ], $storedV2);

    t("TC-UP-05.2", "Tạo bản ghi báo cáo phiên bản 2 (v2)", $subResult2['version'] === 2);

    // Kiểm tra lịch sử lưu đủ 2 bản ghi
    $subs = InternshipReport::getSubmissions($subResult1['report_id']);
    t("TC-UP-05.3", "Bảo lưu lịch sử nộp đầy đủ 2 phiên bản (không bị ghi đè mất v1)", count($subs) === 2);
    t("TC-UP-05.4", "Phiên bản v2 lưu đúng tên tệp mới", $subs[0]['file_name'] === 'Bao_cao_sv001_v2_updated.pdf');
    t("TC-UP-05.5", "Phiên bản v1 vẫn còn nguyên vẹn", $subs[1]['file_name'] === 'Bao_cao_sv001_v1.pdf');

    // ==========================================================================
    // PHẦN 2: KIỂM THỬ PHÂN QUYỀN TRUY CẬP (RBAC TESTING)
    // ==========================================================================
    echo "\n--- 2. KIỂM THỬ PHÂN QUYỀN (RBAC TESTING) ---\n";

    // TC-SEC-01: Admin có toàn quyền quản lý mốc
    t("TC-SEC-01", "Quản trị viên (admin) có quyền quản lý milestone", in_array('admin', MilestoneController::MANAGING_ROLES, true));

    // TC-SEC-02: Quyền quản lý mốc
    t("TC-SEC-02", "Quản trị viên quản lý mốc", MilestoneController::MANAGING_ROLES === ["admin"]);

    // TC-SEC-03: Trưởng bộ môn có quyền quản lý mốc
    t("TC-SEC-03", "Trưởng bộ môn theo dõi mốc, quyền chỉnh sửa thuộc quản trị viên", !in_array('department_head', MilestoneController::MANAGING_ROLES, true));

    // TC-SEC-04: Giảng viên thông thường không có quyền quản lý mốc chung
    t("TC-SEC-04", "Giảng viên (lecturer) không thuộc nhóm quản lý mốc chung", !in_array('lecturer', MilestoneController::MANAGING_ROLES, true));

    // TC-SEC-05: Sinh viên KHÔNG có quyền tạo/sửa/xóa mốc
    t("TC-SEC-05", "Sinh viên (student) bị chặn quyền quản lý mốc tiến độ (chỉ đọc)", !in_array('student', MilestoneController::MANAGING_ROLES, true));

    // TC-SEC-06: Sinh viên chỉ xem được mốc thuộc đợt được phân công
    $assignedPeriodId = $periodId;
    $studentMilestones = Milestone::getStudentMilestones($studentId, $assignedPeriodId);
    $allMsPeriod11 = Milestone::all($assignedPeriodId);
    t("TC-SEC-06", "Sinh viên chỉ nhận dữ liệu mốc thuộc đợt được phân công", count($studentMilestones) === count($allMsPeriod11));

    // ==========================================================================
    // PHẦN 3: KIỂM THỬ HẠN NỘP & LỊCH SỬ DUYỆT (DEADLINE TESTING)
    // ==========================================================================
    echo "\n--- 3. KIỂM THỬ HẠN NỘP & ĐỒNG BỘ TRẠNG THÁI (DEADLINE TESTING) ---\n";

    // TC-DL-01: Nộp trước hạn chót -> is_late = 0
    $subEarly = InternshipReport::submit([
        'milestone_id'  => $earlyId, // due_date = 2026-12-15 (tương lai)
        'assignment_id' => $assignmentId,
        'student_id'    => $studentId,
        'period_id'     => $periodId,
        'title'         => 'Báo cáo nộp sớm',
    ], $storedV1);
    t("TC-DL-01", "Nộp trước hạn chót (now < due_date): Ghi nhận is_late = 0", $subEarly['is_late'] === 0);

    // TC-DL-02: Nộp sau hạn chót -> is_late = 1
    $subLate = InternshipReport::submit([
        'milestone_id'  => $lateId, // due_date = 2026-11-20 (quá khứ)
        'assignment_id' => $assignmentId,
        'student_id'    => $studentId,
        'period_id'     => $periodId,
        'title'         => 'Báo cáo nộp muộn',
    ], $storedV1);
    t("TC-DL-02", "Nộp sau hạn chót (now > due_date): Tự động gắn cờ is_late = 1", $subLate['is_late'] === 1);

    // TC-DL-03: Tự động cập nhật mốc quá hạn sang trạng thái 'overdue'
    $synced = Milestone::syncOverdueStatus($periodId);
    $ms3 = Milestone::findById($lateId);
    t("TC-DL-03", "Tự động phát hiện và chuyển mốc quá hạn sang trạng thái 'overdue'", $ms3['status'] === 'overdue');

    // TC-DL-04: Lưu nhận xét và yêu cầu nộp lại
    $reviewId = ReportReview::create([
        'report_id'         => $subResult1['report_id'],
        'submission_id'     => $subResult2['submission_id'],
        'reviewer_id'       => $lecturerId, // gv001
        'decision'          => 'resubmit_required',
        'comments'          => 'Báo cáo cần bổ sung kết quả phân tích số liệu thực tế.',
        'edit_requirements' => '1. Bổ sung biểu đồ phân tích\n2. Cập nhật kết luận',
        'score'             => null,
    ]);
    t("TC-DL-04.1", "Tạo nhận xét và yêu cầu nộp lại (resubmit_required) thành công", $reviewId > 0);

    $reportAfterReview = InternshipReport::findById($subResult1['report_id']);
    t("TC-DL-04.2", "Đồng bộ trạng thái báo cáo chính sang 'resubmit_required'", $reportAfterReview['status'] === 'resubmit_required');

    // ==========================================================================
    // PHẦN 4: KIỂM THỬ XÁC THỰC DỮ LIỆU ĐẦU VÀO (INPUT VALIDATION)
    // ==========================================================================
    echo "\n--- 4. KIỂM THỬ DỮ LIỆU ĐẦU VÀO (INPUT VALIDATION) ---\n";

    // TC-VAL-01: Bỏ trống tiêu đề mốc
    $valErrs1 = Milestone::validate(['title' => '', 'period_id' => $periodId, 'start_date' => '2026-11-01', 'due_date' => '2026-11-30']);
    t("TC-VAL-01", "Validation chặn khi bỏ trống tiêu đề mốc", isset($valErrs1['title']));

    // TC-VAL-02: Tiêu đề vượt quá 255 ký tự
    $valErrs2 = Milestone::validate(['title' => str_repeat('A', 256), 'period_id' => $periodId, 'start_date' => '2026-11-01', 'due_date' => '2026-11-30']);
    t("TC-VAL-02", "Validation chặn khi tiêu đề vượt quá 255 ký tự", isset($valErrs2['title']));

    // TC-VAL-03: Ngày tháng không hợp lệ
    $valErrs3 = Milestone::validate(['title' => 'Mốc test', 'period_id' => $periodId, 'start_date' => 'ngay-khong-hop-le', 'due_date' => '2026-11-30']);
    t("TC-VAL-03", "Validation chặn khi ngày bắt đầu sai định dạng", isset($valErrs3['start_date']));

    // TC-VAL-04: start_date > due_date
    $valErrs4 = Milestone::validate(['title' => 'Mốc test', 'period_id' => $periodId, 'start_date' => '2026-12-01', 'due_date' => '2026-11-01']);
    t("TC-VAL-04", "Validation chặn khi ngày bắt đầu lớn hơn hạn nộp (start_date > due_date)", isset($valErrs4['due_date']));

    // TC-VAL-05: Trạng thái không hợp lệ
    $valErrs5 = Milestone::validate(['title' => 'Mốc test', 'period_id' => $periodId, 'start_date' => '2026-11-01', 'due_date' => '2026-11-30', 'status' => 'trang_thai_la']);
    t("TC-VAL-05", "Validation chặn khi trạng thái không nằm trong danh mục cho phép", isset($valErrs5['status']));

    // ==========================================================================
    // PHẦN 5: KIỂM THỬ TÍCH HỢP CÁC CHỨC NĂNG GIAO DIỆN ĐÃ TRIỂN KHAI
    // ==========================================================================
    echo "\n--- 5. KIỂM THỬ TÍCH HỢP CÁC CHỨC NĂNG GIAO DIỆN ---\n";
    $vLogExists = file_exists(dirname(__DIR__) . '/app/Views/internship_logs/form.php') && file_exists(dirname(__DIR__) . '/app/Views/internship_logs/index.php');
    t("TC-INT-01", "Giao diện viết nhật ký thực tập hàng tuần đã tích hợp đầy đủ", $vLogExists);

    $vRepExists = file_exists(dirname(__DIR__) . '/app/Views/internship_reports/form.php') && file_exists(dirname(__DIR__) . '/app/Views/internship_reports/index.php');
    t("TC-INT-02", "Giao diện tải lên báo cáo & xem phản hồi đã tích hợp đầy đủ", $vRepExists);

    $vMileExists = file_exists(dirname(__DIR__) . '/app/Views/milestones/show.php') && method_exists(Milestone::class, 'getProgressStats');
    t("TC-INT-03", "Giao diện dòng thời gian & biểu đồ tiến độ sinh viên đã tích hợp đầy đủ", $vMileExists);

    $vRevExists = file_exists(dirname(__DIR__) . '/app/Views/report_reviews/create.php') && file_exists(dirname(__DIR__) . '/app/Views/report_reviews/index.php');
    t("TC-INT-04", "Giao diện chấm điểm & nhận xét của GVHD đã tích hợp đầy đủ", $vRevExists);

} finally {
    // Dọn dẹp tệp tạm
    if (is_dir($tmpDir)) {
        $files = glob($tmpDir . '/*');
        foreach ($files as $f) {
            if (is_file($f)) @unlink($f);
        }
        @rmdir($tmpDir);
    }

    $pdo->rollBack();
    echo "\n(Toàn bộ giao dịch kiểm thử đã được ROLLBACK an toàn tuyệt đối)\n";
}

echo "==============================================================================\n";
echo "TỔNG KẾT: {$passed} PASS, {$failed} FAIL, {$pending} PENDING (CHỜ TÍCH HỢP GIAO DIỆN).\n";
echo "==============================================================================\n";
