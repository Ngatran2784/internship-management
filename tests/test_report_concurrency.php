<?php
/**
 * Kiểm thử chống ghi trùng khi nộp lại báo cáo và nhận xét chạy song song (chỉ trên CSDL kiểm thử riêng).
 *
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
 *   & C:\xampp\php\php.exe tests/seed_dev.php
 *   & C:\xampp\php\php.exe tests/test_report_concurrency.php
 *
 * Hai yêu cầu đồng thời được tái hiện tuần tự đúng thứ tự mà khóa dòng tạo ra: yêu cầu thứ nhất ghi và commit,
 * yêu cầu thứ hai lấy được khóa sau đó nhưng còn mang dữ liệu đã đọc trước khi chờ. Ngoài ra kiểm tra khóa
 * FOR UPDATE thật sự chặn ghi khi một kết nối khác đang giữ dòng báo cáo.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng.\n");
    exit(2);
}

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) {
        $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use App\Core\Database;
use App\Models\InternshipReport;
use App\Models\ReportReview;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '[ PASS ] ' : '[ FAIL ] ') . $label . PHP_EOL;
}

$pdo = Database::getConnection();
$one = static function (string $sql, array $params = []) use ($pdo): mixed {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
};
$student = (int)$one("SELECT id FROM users WHERE username = 'sv001'");
$lecturer = (int)$one("SELECT id FROM users WHERE username = 'gv001'");
if (!$student || !$lecturer) {
    fwrite(STDERR, "Thiếu tài khoản sv001/gv001: chạy tests/seed_dev.php trước.\n");
    exit(2);
}

$tag = 'RC' . bin2hex(random_bytes(3));
$pdo->beginTransaction();
$pdo->prepare("INSERT INTO internship_periods (code, name, type, status, start_date, end_date) VALUES (?, ?, 'internship', 'active', CURDATE(), CURDATE() + INTERVAL 30 DAY)")
    ->execute([$tag, 'Đợt kiểm thử đồng thời ' . $tag]);
$periodId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO topics (code, name, type, period_id, proposer_id, status, max_students) VALUES (?, ?, 'internship', ?, ?, 'approved', 1)")
    ->execute([$tag, 'Đề tài ' . $tag, $periodId, $lecturer]);
$topicId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status) VALUES (?, ?, ?, ?, 'published')")
    ->execute([$periodId, $student, $topicId, $lecturer]);
$assignmentId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO milestones (period_id, title, start_date, due_date, created_by) VALUES (?, ?, CURDATE(), NOW() + INTERVAL 7 DAY, ?)")
    ->execute([$periodId, 'Mốc ' . $tag, $lecturer]);
$milestoneId = (int)$pdo->lastInsertId();
$pdo->commit();

$file = static fn(int $v): array => ['file_name' => "bao-cao-v$v.pdf", 'file_path' => "uploads/reports/test/$tag-v$v.pdf",
    'file_size' => 10, 'file_mime' => 'application/pdf', 'file_ext' => 'pdf'];
$payload = static fn(int $expected): array => ['milestone_id' => $milestoneId, 'assignment_id' => $assignmentId,
    'student_id' => $student, 'period_id' => $periodId, 'title' => 'Báo cáo ' . $tag, 'expected_version' => $expected];
$submissions = static fn(int $reportId): int => (int)$one('SELECT COUNT(*) FROM report_submissions WHERE report_id = ?', [$reportId]);

try {
    // 1. Lần nộp đầu: hai yêu cầu cùng thấy "chưa có báo cáo" (expected_version = 0).
    $first = InternshipReport::submit($payload(0), $file(1));
    check('Lần nộp đầu tạo phiên bản 1', $first['version'] === 1);
    $reportId = $first['report_id'];
    try {
        InternshipReport::submit($payload(0), $file(1));
        check('Yêu cầu nộp đầu thứ hai bị từ chối', false);
    } catch (InvalidArgumentException) {
        check('Yêu cầu nộp đầu thứ hai bị từ chối bằng lỗi nghiệp vụ', true);
    }
    check('Chỉ có một phiên bản sau hai lần nộp đầu đồng thời', $submissions($reportId) === 1);

    // 2. Giảng viên yêu cầu nộp lại, rồi hai lượt nộp lại cùng đọc current_version = 1.
    ReportReview::create(['report_id' => $reportId, 'submission_id' => $first['submission_id'], 'reviewer_id' => $lecturer,
        'decision' => ReportReview::DECISION_RESUBMIT_REQUIRED, 'comments' => 'Bổ sung', 'edit_requirements' => 'Bổ sung mục 2']);
    $second = InternshipReport::submit($payload(1), $file(2));
    check('Lượt nộp lại thứ nhất tạo phiên bản 2', $second['version'] === 2);
    try {
        InternshipReport::submit($payload(1), $file(2));
        check('Lượt nộp lại trùng bị từ chối', false);
    } catch (InvalidArgumentException) {
        check('Lượt nộp lại trùng bị từ chối, không tạo phiên bản 3', $submissions($reportId) === 2);
    }
    check('Trạng thái báo cáo vẫn là đã nộp', InternshipReport::findById($reportId)['status'] === InternshipReport::STATUS_SUBMITTED);

    // 3. Nhận xét cho phiên bản cũ (v1) sau khi sinh viên đã nộp v2 không được ghi đè trạng thái.
    $reviewsBefore = (int)$one('SELECT COUNT(*) FROM report_reviews WHERE report_id = ?', [$reportId]);
    try {
        ReportReview::create(['report_id' => $reportId, 'submission_id' => $first['submission_id'], 'reviewer_id' => $lecturer,
            'decision' => ReportReview::DECISION_REJECTED, 'comments' => 'Nhận xét bản cũ']);
        check('Nhận xét phiên bản cũ bị từ chối', false);
    } catch (InvalidArgumentException) {
        check('Nhận xét phiên bản cũ bị từ chối bằng lỗi nghiệp vụ', true);
    }
    check('Không thêm nhận xét và giữ trạng thái đã nộp của v2',
        (int)$one('SELECT COUNT(*) FROM report_reviews WHERE report_id = ?', [$reportId]) === $reviewsBefore
        && InternshipReport::findById($reportId)['status'] === InternshipReport::STATUS_SUBMITTED);
    $reviewId = ReportReview::create(['report_id' => $reportId, 'submission_id' => $second['submission_id'], 'reviewer_id' => $lecturer,
        'decision' => ReportReview::DECISION_APPROVED, 'comments' => 'Đạt']);
    check('Nhận xét phiên bản mới nhất vẫn lưu được', $reviewId > 0
        && InternshipReport::findById($reportId)['status'] === InternshipReport::STATUS_APPROVED);

    // 4. Khóa dòng thật sự tuần tự hóa: khi kết nối khác giữ báo cáo, ghi nhận xét phải chờ (hết thời gian chờ khóa).
    $other = new PDO('mysql:host=127.0.0.1;dbname=' . getenv('INTERNSHIP_TEST_DB') . ';charset=utf8mb4', 'root', '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $other->beginTransaction();
    $other->prepare('SELECT id FROM internship_reports WHERE id = ? FOR UPDATE')->execute([$reportId]);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $blocked = false;
    try {
        ReportReview::create(['report_id' => $reportId, 'submission_id' => $second['submission_id'], 'reviewer_id' => $lecturer,
            'decision' => ReportReview::DECISION_COMMENT_ONLY, 'comments' => 'Trong lúc bị khóa']);
    } catch (RuntimeException $e) {
        $blocked = str_contains($e->getMessage(), 'Lock wait timeout');
    } finally {
        $other->rollBack();
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = DEFAULT');
    }
    check('Nhận xét chờ khóa báo cáo đang được giữ bởi lượt ghi khác', $blocked);
    check('Không còn giao dịch dở dang', !$pdo->inTransaction());
} finally {
    $pdo->prepare('DELETE FROM report_reviews WHERE report_id IN (SELECT id FROM internship_reports WHERE period_id = ?)')->execute([$periodId]);
    $pdo->prepare('DELETE FROM report_submissions WHERE report_id IN (SELECT id FROM internship_reports WHERE period_id = ?)')->execute([$periodId]);
    $pdo->prepare('DELETE FROM internship_reports WHERE period_id = ?')->execute([$periodId]);
    $pdo->prepare('DELETE FROM milestones WHERE period_id = ?')->execute([$periodId]);
    $pdo->prepare('DELETE FROM topic_assignments WHERE period_id = ?')->execute([$periodId]);
    $pdo->prepare('DELETE FROM topics WHERE period_id = ?')->execute([$periodId]);
    $pdo->prepare('DELETE FROM internship_periods WHERE id = ?')->execute([$periodId]);
}

echo PHP_EOL . "KẾT QUẢ: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
