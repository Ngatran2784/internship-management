<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\Role;
use App\Services\MinCostMaxFlow;
use App\Services\ProjectMatchingService;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    exit(1);
}
require dirname(__DIR__) . '/public/index.php';
$pdo = Database::getConnection();
$service = new ProjectMatchingService($pdo);
$root = dirname(__DIR__);

function checkAcademic(string $label, bool $condition): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $label);
    }
    echo 'PASS ' . $label . PHP_EOL;
}

$roles = array_column($service->rows('SELECT name,display_name FROM roles'), 'display_name', 'name');
checkAcademic('Đúng năm vai trò', $roles == Role::LABELS);
// "Kiểm thử" là thuật ngữ chuyên ngành hợp lệ, không phải dấu hiệu tên mẫu qua loa.
$forbidden = '(^|[^[:alnum:]])(demo|test|dữ liệu mẫu|coming soon|lorem ipsum|sprint)([^[:alnum:]]|$)';
$checks = [
    'Người dùng, đề tài, đợt và báo cáo có nội dung nghiệp vụ' => [
        "SELECT COUNT(*) FROM (
            SELECT CONCAT(username,' ',full_name) AS content FROM users
            UNION ALL SELECT CONCAT(name,' ',COALESCE(description,'')) FROM topics
            UNION ALL SELECT CONCAT(name,' ',COALESCE(description,'')) FROM internship_periods
            UNION ALL SELECT title FROM internship_reports
            UNION ALL SELECT CONCAT(work_done,' ',COALESCE(difficulties,''),' ',COALESCE(plan_next_week,'')) FROM internship_logs
            UNION ALL SELECT comments FROM report_reviews
        ) x WHERE content REGEXP ?", [$forbidden],
    ],
    'Nguyện vọng đúng đợt và đúng vai trò' => [
        "SELECT COUNT(*) FROM topic_wishes w JOIN topics t ON t.id=w.topic_id
        WHERE t.period_id<>w.period_id OR t.status<>'approved' OR NOT EXISTS (
            SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=w.student_id AND r.name='student')", [],
    ],
    'Phân công đúng đề tài, nguyện vọng và vai trò' => [
        "SELECT COUNT(*) FROM topic_assignments a JOIN topics t ON t.id=a.topic_id
        JOIN internship_periods p ON p.id=a.period_id LEFT JOIN project_topic_details d ON d.topic_id=t.id
        LEFT JOIN topic_wishes w ON w.student_id=a.student_id AND w.period_id=a.period_id
            AND w.topic_id=a.topic_id AND w.priority=a.matched_wish_priority
        WHERE t.period_id<>a.period_id OR t.type<>p.type OR (w.id IS NULL AND a.assignment_method<>'manual')
            OR (p.type='graduation_project' AND (d.supervisor_id IS NULL OR d.supervisor_id<>a.lecturer_id))
            OR NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=a.lecturer_id AND r.name='lecturer')", [],
    ],
    'Phân công thủ công không theo nguyện vọng ở đợt đồ án đều có lý do ngoại lệ' => [
        "SELECT COUNT(*) FROM topic_assignments a JOIN internship_periods p ON p.id=a.period_id
        LEFT JOIN topic_wishes w ON w.student_id=a.student_id AND w.period_id=a.period_id AND w.topic_id=a.topic_id AND w.priority=a.matched_wish_priority
        WHERE p.type='graduation_project' AND a.assignment_method='manual' AND w.id IS NULL
            AND NOT EXISTS (SELECT 1 FROM assignment_exceptions e WHERE e.assignment_id=a.id)", [],
    ],
    'Chỉ tiêu đề tài và giảng viên đều hợp lệ' => [
        "SELECT COUNT(*) FROM (
            SELECT a.topic_id AS key_id FROM topic_assignments a JOIN topics t ON t.id=a.topic_id
            WHERE a.status<>'cancelled' GROUP BY a.topic_id,t.max_students HAVING COUNT(*)>t.max_students
            UNION ALL SELECT a.lecturer_id FROM topic_assignments a JOIN internship_periods p ON p.id=a.period_id
            LEFT JOIN project_supervisor_quotas q ON q.period_id=a.period_id AND q.lecturer_id=a.lecturer_id
            WHERE p.type='graduation_project' AND a.status<>'cancelled' GROUP BY a.period_id,a.lecturer_id,q.slots
            HAVING q.slots IS NULL OR COUNT(*)>q.slots
        ) x", [],
    ],
    'Mỗi sinh viên có tối đa một phân công theo đợt' => [
        "SELECT COUNT(*) FROM (SELECT period_id,student_id FROM topic_assignments WHERE status<>'cancelled'
        GROUP BY period_id,student_id HAVING COUNT(*)>1) x", [],
    ],
    'Phản biện khác người hướng dẫn và thuộc vai trò giảng viên' => [
        "SELECT COUNT(*) FROM assignment_reviewers ar JOIN topic_assignments a ON a.id=ar.assignment_id
        JOIN internship_periods p ON p.id=a.period_id WHERE ar.lecturer_id=a.lecturer_id
            OR NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=ar.lecturer_id AND r.name='lecturer')", [],
    ],
    'Nhật ký, báo cáo và phiên bản đúng sinh viên, đợt và thời điểm' => [
        "SELECT COUNT(*) FROM (
            SELECT l.id FROM internship_logs l JOIN topic_assignments a ON a.id=l.assignment_id
            JOIN internship_periods p ON p.id=l.period_id WHERE l.student_id<>a.student_id OR l.period_id<>a.period_id
                OR l.log_date<p.start_date OR l.log_date>p.end_date OR l.log_date>CURDATE()
            UNION ALL SELECT r.id FROM internship_reports r JOIN milestones m ON m.id=r.milestone_id
            JOIN topic_assignments a ON a.id=r.assignment_id LEFT JOIN report_submissions s ON s.report_id=r.id AND s.version=r.current_version
            WHERE a.student_id<>r.student_id OR r.period_id<>a.period_id OR r.period_id<>m.period_id OR s.id IS NULL OR s.submitted_at<>r.submitted_at
            UNION ALL SELECT s.id FROM report_submissions s JOIN internship_reports r ON r.id=s.report_id JOIN milestones m ON m.id=r.milestone_id
            WHERE s.is_late<>(s.submitted_at>m.due_date) OR s.submitted_at<m.start_date
        ) x", [],
    ],
    'Nhận xét thuộc đúng báo cáo, phiên bản và người phụ trách' => [
        "SELECT COUNT(*) FROM report_reviews rr JOIN internship_reports r ON r.id=rr.report_id
        JOIN topic_assignments a ON a.id=r.assignment_id JOIN topics t ON t.id=a.topic_id
        JOIN report_submissions s ON s.id=rr.submission_id
        WHERE s.report_id<>r.id OR rr.reviewed_at<s.submitted_at
            OR (rr.reviewer_id<>a.lecturer_id AND NOT (t.type='internship' AND rr.reviewer_id=t.proposer_id))", [],
    ],
    'Mọi tài khoản đang hoạt động có ít nhất một vai trò hợp lệ' => [
        'SELECT COUNT(*) FROM users u WHERE u.status=1 AND NOT EXISTS (SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id)', [],
    ],
];
foreach ($checks as $label => [$sql, $params]) {
    checkAcademic($label, (int)array_values($service->rows($sql,$params)[0])[0] === 0);
}

$foreignKeys = $service->rows('SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
    FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
    ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION');
$constraints = [];
foreach ($foreignKeys as $key) {
    $constraints[$key['TABLE_NAME']][$key['CONSTRAINT_NAME']][]=$key;
}
$quote = static function (string $identifier): string {
    if (!preg_match('/^[A-Za-z0-9_]+$/D',$identifier)) {
        throw new RuntimeException('Tên định danh không hợp lệ.');
    }
    return chr(96) . $identifier . chr(96);
};
$constraintCount = 0;
foreach ($constraints as $table => $byName) {
    foreach ($byName as $name => $keys) {
        $joins = $populated = [];
        foreach ($keys as $key) {
            $local = 'c.' . $quote($key['COLUMN_NAME']);
            $target = 'p.' . $quote($key['REFERENCED_COLUMN_NAME']);
            $joins[] = "$local=$target";
            $populated[] = "$local IS NOT NULL";
        }
        $child = $quote($table);
        $parent = $quote($keys[0]['REFERENCED_TABLE_NAME']);
        $probe = 'p.' . $quote($keys[0]['REFERENCED_COLUMN_NAME']);
        $sql = "SELECT COUNT(*) FROM $child c LEFT JOIN $parent p ON " . implode(' AND ', $joins)
             . ' WHERE ' . implode(' AND ', $populated) . " AND $probe IS NULL";
        if ((int)$pdo->query($sql)->fetchColumn() !== 0) {
            throw new RuntimeException("FAIL Khóa ngoại $name có dữ liệu mồ côi.");
        }
        $constraintCount++;
    }
}
checkAcademic("Không có dữ liệu mồ côi trên $constraintCount khóa ngoại", $constraintCount > 0);

$files = $service->rows("SELECT file_path,file_size FROM report_submissions WHERE file_path LIKE 'uploads/reports/%'");
checkAcademic('Có tối thiểu 150 lần nộp liên kết với tệp báo cáo hợp lệ', count($files) >= 150);
foreach($files as $file) {
    $path=$root.'/public/'.$file['file_path'];
    if (!is_file($path) || filesize($path)!==(int)$file['file_size'] || file_get_contents($path,false,null,0,5)!=='%PDF-') {
        throw new RuntimeException('FAIL Tệp báo cáo không hợp lệ.');
    }
}
checkAcademic('Toàn bộ PDF có trên đĩa và khớp dung lượng', true);
$period = (int)$service->rows("SELECT id FROM internship_periods WHERE code='DA2627-HK2A'")[0]['id'];
$snapshot=$service->snapshot($period);
$input=ProjectMatchingService::inputs($snapshot);
$assignments=(new MinCostMaxFlow())->solve($input['topicRemaining'],$input['supervisors'],$input['options']);
checkAcademic('Đợt mở có kết quả đối sánh tính trực tiếp và chưa công bố',
    !$snapshot['assignments'] && count($assignments)>0 && count($assignments)<count($input['eligible']));
printf("Đợt mở: %d đủ điều kiện, %d tìm được phương án.\n",count($input['eligible']),count($assignments));
