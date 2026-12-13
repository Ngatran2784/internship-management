<?php
declare(strict_types=1);
/**
 * Kiểm tra toàn vẹn và nghiệp vụ của bộ hồ sơ mở rộng trên cơ sở dữ liệu cách ly.
 * Dùng: INTERNSHIP_TEST_DB=internship_roles_xxx php tests/seeds/enrich/verify.php
 */
use App\Core\Database;
use App\Models\RubricEvaluation;
use App\Services\{MinCostMaxFlow, ProjectMatchingService, TopicMatchingService};
use Tests\Support\LegacyGreedyMatching;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) { exit(1); }
require dirname(__DIR__, 3) . '/public/index.php';
require dirname(__DIR__, 2) . '/support/LegacyGreedyMatching.php';
$pdo = Database::getConnection();
$fail = 0;
$q = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_ASSOC); })();
function check(string $name, bool $ok, string $detail = ''): void
{
    global $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    if (!$ok) { $fail++; }
}
function zero(string $name, string $sql, array $p = []): void
{
    global $q;
    $n = count($q($sql, $p));
    check($name, $n === 0, $n === 0 ? '' : "$n dòng vi phạm");
}
$new = "(SELECT id FROM internship_periods WHERE code REGEXP '^(TT|DA)(2526|2627)-')";

// --- danh tính và vai trò
$roles = array_column($q('SELECT r.name, COUNT(*) c FROM user_roles ur JOIN roles r ON r.id=ur.role_id JOIN users u ON u.id=ur.user_id WHERE u.id>=1000320 GROUP BY r.name'), 'c', 'name');
check('Đúng 5 vai trò', count($q('SELECT 1 FROM roles')) === 5);
check('Quản trị viên mới = 2', (int)($roles['admin'] ?? 0) === 2, (string)($roles['admin'] ?? 0));
check('Trưởng bộ môn mới = 5', (int)($roles['department_head'] ?? 0) === 5);
check('Giảng viên mới = 40', (int)($roles['lecturer'] ?? 0) === 40);
check('Sinh viên mới = 300', (int)($roles['student'] ?? 0) === 300);
check('Đại diện doanh nghiệp mới >= 20', (int)($roles['enterprise'] ?? 0) >= 20);
zero('Tài khoản mới có nhiều hơn một vai trò', 'SELECT user_id FROM user_roles WHERE user_id>=1000320 GROUP BY user_id HAVING COUNT(*)<>1');
zero('Email sai định dạng', "SELECT id FROM users WHERE email NOT REGEXP '^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\\\\.[A-Za-z]{2,}$'");
zero('Tên trùng giữa các tài khoản mới', 'SELECT full_name FROM users WHERE id>=1000320 GROUP BY full_name HAVING COUNT(*)>1');
zero('Tên hiển thị dạng số thứ tự', "SELECT id FROM users WHERE full_name REGEXP '(Sinh viên|Giảng viên|Doanh nghiệp) [0-9]+$'");
zero('Từ cấm trong dữ liệu hiển thị', "SELECT 'u' FROM users WHERE id>=1000320 AND CONCAT(full_name,email) REGEXP '(Demo|Sample|Fake|Sprint|[[:<:]]Test[[:>:]])'
  UNION ALL SELECT 't' FROM topics WHERE id>1000325 AND CONCAT(name,IFNULL(description,'')) REGEXP '(Demo|Sample|Fake|Sprint|[[:<:]]Test[[:>:]])'
  UNION ALL SELECT 'e' FROM enterprises WHERE id>1 AND CONCAT(name,IFNULL(description,'')) REGEXP '(Demo|Sample|Fake|Sprint|[[:<:]]Test[[:>:]])'
  UNION ALL SELECT 'p' FROM internship_periods WHERE id IN $new AND CONCAT(name,IFNULL(description,'')) REGEXP '(Demo|Sample|Fake|Sprint|[[:<:]]Test[[:>:]])'");

// --- đợt, đề tài
$ps = $q("SELECT type, status, COUNT(*) c FROM internship_periods WHERE id IN $new GROUP BY type, status");
check('13 đợt mới (7 thực tập, 6 đồ án)', array_sum(array_column($ps, 'c')) === 13);
zero('Đề tài sai loại đợt', 'SELECT t.id FROM topics t JOIN internship_periods p ON p.id=t.period_id WHERE t.type<>p.type');
zero('Tên đề tài trùng', 'SELECT name FROM topics GROUP BY name HAVING COUNT(*)>1');
zero('Đề tài vượt giới hạn 1..10', 'SELECT id FROM topics WHERE max_students<1 OR max_students>10');
zero('Đề tài đã duyệt/từ chối thiếu lịch sử xét duyệt', "SELECT t.id FROM topics t WHERE t.id>1000325 AND t.status IN ('approved','rejected') AND NOT EXISTS (SELECT 1 FROM topic_approvals a WHERE a.topic_id=t.id AND a.decision=t.status)");
zero('Đề tài đã duyệt không có giảng viên hướng dẫn hợp lệ', "SELECT t.id FROM topics t LEFT JOIN project_topic_details d ON d.topic_id=t.id WHERE t.id>1000325 AND t.status='approved'
  AND NOT EXISTS (SELECT 1 FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='lecturer' WHERE u.status=1 AND u.id=COALESCE(d.supervisor_id,t.proposer_id))");
$topicStatus = array_column($q("SELECT status, COUNT(*) c FROM topics WHERE id>1000325 GROUP BY status"), 'c', 'status');
check('Có đủ đề tài pending/approved/rejected/draft', isset($topicStatus['pending'], $topicStatus['approved'], $topicStatus['rejected'], $topicStatus['draft']), json_encode($topicStatus));
$full = (int)$q("SELECT COUNT(*) c FROM topics t WHERE t.id>1000325 AND t.status='approved' AND (SELECT COUNT(*) FROM topic_assignments a WHERE a.topic_id=t.id AND a.status<>'cancelled')>=t.max_students")[0]['c'];
$free = (int)$q("SELECT COUNT(*) c FROM topics t WHERE t.id>1000325 AND t.status='approved' AND (SELECT COUNT(*) FROM topic_assignments a WHERE a.topic_id=t.id AND a.status<>'cancelled')<t.max_students")[0]['c'];
check('Có đề tài hết chỉ tiêu và còn chỉ tiêu', $full > 0 && $free > 0, "hết=$full còn=$free");

// --- nguyện vọng, phân công, chỉ tiêu
zero('Nguyện vọng vào đề tài chưa duyệt hoặc khác đợt', "SELECT w.id FROM topic_wishes w JOIN topics t ON t.id=w.topic_id WHERE w.id>594 AND (t.status<>'approved' OR t.period_id<>w.period_id)");
zero('Sinh viên có quá 3 nguyện vọng trong một đợt', 'SELECT student_id FROM topic_wishes GROUP BY student_id, period_id HAVING COUNT(*)>3');
zero('Nguyện vọng không liên tiếp', 'SELECT student_id FROM topic_wishes GROUP BY student_id, period_id HAVING MAX(priority)<>COUNT(*)');
zero('Đề tài vượt chỉ tiêu', "SELECT t.id FROM topics t JOIN topic_assignments a ON a.topic_id=t.id AND a.status<>'cancelled' WHERE t.id>1000325 GROUP BY t.id, t.max_students HAVING COUNT(*)>t.max_students");
zero('Giảng viên vượt chỉ tiêu đã cấu hình', "SELECT a.period_id, a.lecturer_id FROM topic_assignments a JOIN project_supervisor_quotas q ON q.period_id=a.period_id AND q.lecturer_id=a.lecturer_id
  WHERE a.status<>'cancelled' AND a.period_id IN $new GROUP BY a.period_id, a.lecturer_id, q.slots HAVING COUNT(*)>q.slots");
zero('Giảng viên hướng dẫn khác giảng viên của đề tài', "SELECT a.id FROM topic_assignments a JOIN topics t ON t.id=a.topic_id LEFT JOIN project_topic_details d ON d.topic_id=t.id
  WHERE a.id>154 AND a.lecturer_id<>COALESCE(d.supervisor_id,t.proposer_id)");
zero('Phân công đã công bố mà đề tài chưa duyệt', "SELECT a.id FROM topic_assignments a JOIN topics t ON t.id=a.topic_id WHERE a.id>154 AND a.status='published' AND t.status<>'approved'");
zero('Phân công không có nguyện vọng tương ứng (tự động)', "SELECT a.id FROM topic_assignments a WHERE a.id>154 AND a.assignment_method='auto' AND a.matched_wish_priority IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM topic_wishes w WHERE w.student_id=a.student_id AND w.period_id=a.period_id AND w.topic_id=a.topic_id AND w.priority=a.matched_wish_priority)");
zero('Phân công thủ công ngoại lệ đồ án thiếu lý do', "SELECT a.id FROM topic_assignments a JOIN internship_periods p ON p.id=a.period_id WHERE a.id>154 AND a.assignment_method='manual' AND p.type='graduation_project'
  AND NOT EXISTS (SELECT 1 FROM assignment_exceptions e WHERE e.assignment_id=a.id)");
foreach (['TT2627-HK1C', 'TT2627-HK2A', 'TT2627-HK1D', 'DA2627-HK2A', 'DA2627-HK2B', 'TT2627-HK2B'] as $code) {
    $c = (int)$q("SELECT COUNT(*) c FROM topic_assignments a JOIN internship_periods p ON p.id=a.period_id WHERE p.code=?", [$code])[0]['c'];
    check("Đợt $code chưa có phân công sẵn", $c === 0);
}
// --- phản biện
zero('Phản biện trùng giảng viên hướng dẫn / người đề xuất / không hợp lệ', "SELECT r.assignment_id FROM assignment_reviewers r JOIN topic_assignments a ON a.id=r.assignment_id JOIN topics t ON t.id=a.topic_id
  WHERE a.id>154 AND (r.lecturer_id=a.lecturer_id OR r.lecturer_id=t.proposer_id OR a.status<>'published'
  OR NOT EXISTS (SELECT 1 FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles ro ON ro.id=ur.role_id AND ro.name='lecturer' WHERE u.id=r.lecturer_id AND u.status=1))");
check('Số phân công phản biện mới', (int)$q('SELECT COUNT(*) c FROM assignment_reviewers WHERE assignment_id>154')[0]['c'] >= 100);

// --- mốc, nhật ký, báo cáo
zero('Mốc ngoài khoảng thời gian của đợt', "SELECT m.id FROM milestones m JOIN internship_periods p ON p.id=m.period_id WHERE p.id IN $new AND (DATE(m.due_date)>p.end_date OR m.start_date<p.start_date OR m.start_date>DATE(m.due_date))");
zero('Nhật ký lệch sinh viên/đợt so với phân công', 'SELECT l.id FROM internship_logs l JOIN topic_assignments a ON a.id=l.assignment_id WHERE l.student_id<>a.student_id OR l.period_id<>a.period_id');
zero('Nhật ký của phân công đã hủy', "SELECT l.id FROM internship_logs l JOIN topic_assignments a ON a.id=l.assignment_id WHERE a.status<>'published' AND l.id>3");
zero('Nhật ký ghi ngày tương lai', 'SELECT id FROM internship_logs WHERE log_date>CURDATE()');
zero('Nhật ký đã xác nhận thiếu người xác nhận', "SELECT id FROM internship_logs WHERE status IN ('confirmed','rejected') AND (confirmed_by IS NULL OR confirmed_at IS NULL)");
zero('Báo cáo lệch sinh viên/đợt/mốc', 'SELECT r.id FROM internship_reports r JOIN topic_assignments a ON a.id=r.assignment_id JOIN milestones m ON m.id=r.milestone_id WHERE r.id>2 AND (r.student_id<>a.student_id OR r.period_id<>a.period_id OR m.period_id<>r.period_id)');
zero('Báo cáo có current_version khác số lượt nộp', 'SELECT r.id FROM internship_reports r WHERE r.id>2 AND r.current_version<>(SELECT MAX(version) FROM report_submissions s WHERE s.report_id=r.id)');
zero('Báo cáo có điểm nhưng chưa duyệt', "SELECT id FROM internship_reports WHERE id>3 AND grade IS NOT NULL AND status<>'approved'");
zero('Báo cáo đã duyệt thiếu điểm', "SELECT id FROM internship_reports WHERE id>3 AND status='approved' AND grade IS NULL");
zero('Cờ nộp muộn sai so với hạn mốc', 'SELECT s.id FROM report_submissions s JOIN internship_reports r ON r.id=s.report_id JOIN milestones m ON m.id=r.milestone_id WHERE s.id>3 AND s.is_late<>(s.submitted_at>m.due_date)');
zero('Nhận xét không khớp trạng thái báo cáo', "SELECT r.id FROM internship_reports r WHERE r.id>2 AND r.status<>'submitted' AND r.status<>'draft'
  AND r.status<>(SELECT CASE v.decision WHEN 'approved' THEN 'approved' WHEN 'rejected' THEN 'rejected' WHEN 'resubmit_required' THEN 'resubmit_required' ELSE 'reviewing' END
    FROM report_reviews v WHERE v.report_id=r.id ORDER BY v.id DESC LIMIT 1)");
$rs = array_column($q("SELECT status, COUNT(*) c FROM internship_reports WHERE id>3 GROUP BY status"), 'c', 'status');
check('Có đủ trạng thái báo cáo', isset($rs['submitted'], $rs['reviewing'], $rs['approved'], $rs['resubmit_required']), json_encode($rs));
// --- PDF
$bad = 0; $total = 0; $root = dirname(__DIR__, 3) . '/public/';
foreach ($q("SELECT id, file_path, file_size, file_mime FROM report_submissions WHERE id>3") as $f) {
    $total++;
    $p = $root . $f['file_path'];
    if (!is_file($p) || filesize($p) !== (int)$f['file_size'] || file_get_contents($p, false, null, 0, 5) !== '%PDF-' || $f['file_mime'] !== 'application/pdf') { $bad++; }
}
check("Tệp PDF tồn tại, đúng kích thước ($total tệp)", $bad === 0, "$bad lỗi");

// --- Rubric
zero('Rubric tổng trọng số khác 100', 'SELECT rubric_id FROM rubric_criteria GROUP BY rubric_id HAVING ROUND(SUM(weight),2)<>100.00');
$wrong = 0; $evals = $q('SELECT id, total_score FROM rubric_evaluations');
foreach ($evals as $e) {
    $sum = 0;
    foreach ($q('SELECT score, weight_snapshot FROM rubric_evaluation_scores WHERE evaluation_id=?', [$e['id']]) as $s) { $sum += (int)round($s['score'] * 100) * (int)round($s['weight_snapshot'] * 100); }
    $t = intdiv($sum + 5000, 10000);
    if (sprintf('%d.%02d', intdiv($t, 100), $t % 100) !== sprintf('%.2f', (float)$e['total_score'])) { $wrong++; }
}
check('Điểm tổng phiếu chấm tính đúng công thức (' . count($evals) . ' phiếu)', $wrong === 0, "$wrong sai");
zero('Phiếu chấm thiếu tiêu chí', 'SELECT e.id FROM rubric_evaluations e WHERE (SELECT COUNT(*) FROM rubric_evaluation_scores s WHERE s.evaluation_id=e.id)<>(SELECT COUNT(*) FROM rubric_criteria c WHERE c.rubric_id=e.rubric_id)');
zero('Phiếu chấm sai người chấm', "SELECT e.id FROM rubric_evaluations e JOIN topic_assignments a ON a.id=e.assignment_id LEFT JOIN assignment_reviewers r ON r.assignment_id=a.id
  WHERE (e.form_type='supervisor' AND e.evaluator_id<>a.lecturer_id) OR (e.form_type='reviewer' AND (r.lecturer_id IS NULL OR e.evaluator_id<>r.lecturer_id))");
zero('Phiếu đã công bố/khóa thiếu dấu thời gian', "SELECT id FROM rubric_evaluations WHERE (status IN ('locked','published') AND locked_at IS NULL) OR (status='published' AND published_at IS NULL)");
$ev = array_column($q('SELECT status, COUNT(*) c FROM rubric_evaluations GROUP BY status'), 'c', 'status');
check('Có phiếu draft/submitted/locked/published', isset($ev['draft'], $ev['submitted'], $ev['locked'], $ev['published']), json_encode($ev));
check('Có sinh viên có điểm hướng dẫn nhưng chưa có điểm phản biện', (int)$q("SELECT COUNT(*) c FROM rubric_evaluations s WHERE s.form_type='supervisor' AND NOT EXISTS (SELECT 1 FROM rubric_evaluations r WHERE r.assignment_id=s.assignment_id AND r.form_type='reviewer')")[0]['c'] > 0);
$publishedPairs = $q("SELECT s.total_score s, r.total_score r FROM rubric_evaluations s JOIN rubric_evaluations r ON r.assignment_id=s.assignment_id AND r.form_type='reviewer' WHERE s.form_type='supervisor' AND s.status='published' AND r.status='published'");
$wrongFinal = 0;
foreach ($publishedPairs as $pair) {
    $expected = number_format(round(((float)$pair['s'] + (float)$pair['r']) / 2, 2, PHP_ROUND_HALF_UP), 2, '.', '');
    if (RubricEvaluation::finalScore($pair['s'], $pair['r']) !== $expected) $wrongFinal++;
}
check('Điểm tổng kết = 50% GVHD + 50% GVPB, làm tròn half-up', count($publishedPairs) > 0 && $wrongFinal === 0,
    count($publishedPairs) . " cặp phiếu đã công bố, $wrongFinal sai");

// --- doanh nghiệp
zero('Vị trí vượt chỉ tiêu tiếp nhận', "SELECT p.id FROM internship_positions p JOIN position_placements pl ON pl.position_id=p.id AND pl.status IN ('active','completed') GROUP BY p.id, p.capacity HAVING COUNT(*)>p.capacity");
zero('Tiếp nhận sai đề tài vị trí', 'SELECT pl.id FROM position_placements pl JOIN internship_positions p ON p.id=pl.position_id JOIN topic_assignments a ON a.id=pl.assignment_id WHERE a.topic_id<>p.topic_id');
check('20 doanh nghiệp mới', (int)$q('SELECT COUNT(*) c FROM enterprises WHERE id>1')[0]['c'] === 20);
zero('Đại diện doanh nghiệp không có vai trò enterprise', "SELECT er.id FROM enterprise_representatives er WHERE NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id AND r.name='enterprise' WHERE ur.user_id=er.user_id)");
zero('JSON hồ sơ không hợp lệ', "SELECT user_id FROM project_profiles WHERE JSON_VALID(fields)=0");

// --- thuật toán trên dữ liệu thật
$ids = array_column($q("SELECT code, id FROM internship_periods WHERE code REGEXP '^(TT|DA)(2526|2627)-'"), 'id', 'code');
echo "\n== Đối chiếu thuật toán (chạy thật, không ghi CSDL) ==\n";
foreach (['TT2627-HK1C', 'TT2627-HK2A', 'TT2627-HK1D'] as $code) {
    $newR = (new TopicMatchingService($pdo))->matchPeriod((int)$ids[$code], ['dry_run' => true]);
    $oldR = (new LegacyGreedyMatching($pdo))->matchPeriod((int)$ids[$code], ['dry_run' => true, 'max_per_lecturer' => 5]);
    printf("%s: %d sinh viên có nguyện vọng | tham lam cũ %d | Min-Cost Max-Flow %d | chênh lệch %+d\n", $code, $newR['total_students_registered'], $oldR['total_assigned'], $newR['total_assigned'], $newR['total_assigned'] - $oldR['total_assigned']);
    check("MCMF không kém tham lam ($code)", $newR['total_assigned'] >= $oldR['total_assigned']);
}
$svc = new ProjectMatchingService($pdo);
$in = ProjectMatchingService::inputs($svc->snapshot((int)$ids['DA2627-HK2A']));
$m = (new MinCostMaxFlow())->solve($in['topicRemaining'], $in['supervisors'], $in['options']);
printf("DA2627-HK2A: đủ điều kiện %d, đã đăng ký %d, tổng chỉ tiêu giảng viên %d, MCMF xếp %d\n", count($in['eligible']), count($in['registered']), array_sum(array_map(fn($s) => $s['capacity'], $in['supervisors'])), count($m));
check('Đợt thiếu chỉ tiêu: số xếp được < số đủ điều kiện', count($m) < count($in['eligible']));
check('Đợt không bị ghi phân công khi mô phỏng', (int)$q("SELECT COUNT(*) c FROM topic_assignments WHERE period_id=?", [$ids['DA2627-HK2A']])[0]['c'] === 0);

echo "\nTổng số kiểm tra thất bại: $fail\n";
exit($fail === 0 ? 0 : 1);
