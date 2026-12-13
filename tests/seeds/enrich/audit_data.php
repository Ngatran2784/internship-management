<?php
/**
 * Rà soát dữ liệu chỉ đọc cho bất kỳ cơ sở dữ liệu nào (kể cả cơ sở dữ liệu chính).
 * Dùng: php audit_data.php <tên_cơ_sở_dữ_liệu>
 */
if (PHP_SAPI !== 'cli' || empty($argv[1])) { exit(1); }
$db = $argv[1];
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=$db;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$root = dirname(__DIR__, 3);
$fail = 0; $n = 0;
$q = fn($sql, $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); })();
$check = function (string $name, bool $ok, string $info = '') use (&$fail, &$n) { $n++; if (!$ok) $fail++; printf("[%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $name, $info !== '' ? " — $info" : ''); };
$zero = function (string $name, string $sql) use ($q, $check) { $r = $q($sql); $check($name, count($r) === 0, count($r) ? count($r) . ' dòng, ví dụ ' . json_encode($r[0], JSON_UNESCAPED_UNICODE) : ''); };

// 1. Vai trò
$roles = array_column($q('SELECT name FROM roles ORDER BY id'), 'name');
$check('Đúng 5 vai trò chuẩn', $roles === ['admin', 'department_head', 'lecturer', 'student', 'enterprise'], implode(',', $roles));
$zero('Không có liên kết vai trò ngoài 5 vai trò', "SELECT ur.user_id FROM user_roles ur LEFT JOIN roles r ON r.id=ur.role_id WHERE r.id IS NULL");
$zero('Không còn vai trò training_dept', "SELECT id FROM roles WHERE name LIKE '%training%' OR name LIKE '%phong_dao_tao%'");
$zero('Tài khoản đang hoạt động không có vai trò', "SELECT u.id FROM users u WHERE u.status=1 AND NOT EXISTS (SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id)");

// 2. Khóa ngoại mồ côi
$orph = 0; $fks = 0;
foreach ($q('SHOW TABLES') as $row) {
    $t = array_values($row)[0];
    $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
    preg_match_all('/FOREIGN KEY \(`([^`]+)`\) REFERENCES `([^`]+)` \(`([^`]+)`\)/', $create, $m, PREG_SET_ORDER);
    foreach ($m as $f) { $fks++; $orph += (int)$pdo->query("SELECT COUNT(*) FROM `$t` a LEFT JOIN `{$f[2]}` b ON a.`{$f[1]}`=b.`{$f[3]}` WHERE a.`{$f[1]}` IS NOT NULL AND b.`{$f[3]}` IS NULL")->fetchColumn(); }
}
$check("Không có khóa ngoại mồ côi ($fks khóa ngoại)", $orph === 0, (string)$orph);

// 3. Chỉ tiêu
$zero('Đề tài vượt chỉ tiêu', "SELECT t.id FROM topics t JOIN topic_assignments a ON a.topic_id=t.id AND a.status<>'cancelled' GROUP BY t.id HAVING COUNT(*)>MAX(t.max_students)");
$zero('Giảng viên vượt chỉ tiêu đã cấu hình (trừ phân công ngoại lệ có lý do)', "SELECT a.period_id, a.lecturer_id FROM topic_assignments a JOIN project_supervisor_quotas q ON q.period_id=a.period_id AND q.lecturer_id=a.lecturer_id
  WHERE a.status<>'cancelled' GROUP BY a.period_id, a.lecturer_id, q.slots HAVING COUNT(*) > q.slots + (SELECT COUNT(*) FROM assignment_exceptions e JOIN topic_assignments x ON x.id=e.assignment_id WHERE x.period_id=a.period_id AND x.lecturer_id=a.lecturer_id AND x.status<>'cancelled')");
$zero('Giảng viên vượt giới hạn mặc định 5 sinh viên/đợt khi đợt không cấu hình chỉ tiêu', "SELECT a.period_id, a.lecturer_id FROM topic_assignments a WHERE a.status<>'cancelled'
  AND NOT EXISTS (SELECT 1 FROM project_supervisor_quotas q WHERE q.period_id=a.period_id) GROUP BY a.period_id, a.lecturer_id HAVING COUNT(*)>5");
$zero('Đề tài đã duyệt thiếu bản ghi xét duyệt (đề tài mới)', "SELECT t.id FROM topics t WHERE t.status IN ('approved','rejected') AND NOT EXISTS (SELECT 1 FROM topic_approvals p WHERE p.topic_id=t.id) AND t.id>1000325");

// 4. Phân công trùng và sai
$zero('Sinh viên có hai phân công còn hiệu lực trong cùng đợt', "SELECT period_id, student_id FROM topic_assignments WHERE status<>'cancelled' GROUP BY period_id, student_id HAVING COUNT(*)>1");
$zero('Phân công sai loại đề tài so với đợt', "SELECT a.id FROM topic_assignments a JOIN topics t ON t.id=a.topic_id JOIN internship_periods p ON p.id=a.period_id WHERE t.type<>p.type OR t.period_id<>a.period_id");
$zero('Người dùng được phân công không có vai trò sinh viên', "SELECT a.id FROM topic_assignments a WHERE NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=a.student_id AND r.name='student')");
$zero('Giảng viên hướng dẫn không có vai trò giảng viên', "SELECT a.id FROM topic_assignments a WHERE NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=a.lecturer_id AND r.name='lecturer')");
$zero('Đợt nháp đã có phân công', "SELECT a.id FROM topic_assignments a JOIN internship_periods p ON p.id=a.period_id WHERE p.status='draft'");
$zero('Nguyện vọng đã duyệt không khớp phân công', "SELECT w.id FROM topic_wishes w WHERE w.status='approved' AND NOT EXISTS (SELECT 1 FROM topic_assignments a WHERE a.student_id=w.student_id AND a.period_id=w.period_id AND a.topic_id=w.topic_id AND a.status<>'cancelled')");

// 5. Phản biện
$zero('Phản biện trùng giảng viên hướng dẫn', "SELECT r.assignment_id FROM assignment_reviewers r JOIN topic_assignments a ON a.id=r.assignment_id WHERE r.lecturer_id=a.lecturer_id");
$zero('Phản biện không phải giảng viên đang hoạt động', "SELECT r.assignment_id FROM assignment_reviewers r WHERE NOT EXISTS (SELECT 1 FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles ro ON ro.id=ur.role_id AND ro.name='lecturer' WHERE u.id=r.lecturer_id AND u.status=1)");
$zero('Phản biện gán cho phân công chưa công bố', "SELECT r.assignment_id FROM assignment_reviewers r JOIN topic_assignments a ON a.id=r.assignment_id WHERE a.status<>'published'");
$zero('Phản biện chính là sinh viên được phản biện', "SELECT r.assignment_id FROM assignment_reviewers r JOIN topic_assignments a ON a.id=r.assignment_id WHERE r.lecturer_id=a.student_id");

// 6. Báo cáo và tệp
$missing = []; $checked = 0;
foreach ($q('SELECT id, file_path, file_size FROM report_submissions') as $s) {
    $checked++; $f = $root . '/public/' . ltrim($s['file_path'], '/');
    if (!is_file($f) || filesize($f) <= 0 || (int)$s['file_size'] !== filesize($f) || file_get_contents($f, false, null, 0, 5) !== '%PDF-') $missing[] = $s['id'] . ':' . $s['file_path'];
}
$check("Mọi lượt nộp trỏ tới tệp PDF tồn tại, đúng dung lượng ($checked lượt)", $missing === [], implode(', ', array_slice($missing, 0, 3)) . (count($missing) > 3 ? '…' : ''));
$zero('Báo cáo đã duyệt không có nhận xét duyệt', "SELECT r.id FROM internship_reports r WHERE r.status='approved' AND NOT EXISTS (SELECT 1 FROM report_reviews v WHERE v.report_id=r.id AND v.decision='approved')");
$zero('Báo cáo có điểm nhưng chưa duyệt', "SELECT id FROM internship_reports WHERE grade IS NOT NULL AND status<>'approved'");
$zero('Báo cáo hoặc nhật ký của phân công đã hủy (ngoài dữ liệu gốc)', "SELECT r.id FROM internship_reports r JOIN topic_assignments a ON a.id=r.assignment_id WHERE a.status='cancelled' AND r.id>2");
$zero('Báo cáo nộp trước ngày bắt đầu đợt', "SELECT s.id FROM report_submissions s JOIN internship_reports r ON r.id=s.report_id JOIN internship_periods p ON p.id=r.period_id WHERE DATE(s.submitted_at)<p.start_date");
$zero('Nộp báo cáo/nhật ký ở tương lai', "SELECT id FROM report_submissions WHERE submitted_at>NOW() UNION SELECT id FROM internship_logs WHERE log_date>CURDATE()");

// 7. Rubric
$zero('Rubric có tổng trọng số khác 100', 'SELECT rubric_id FROM rubric_criteria GROUP BY rubric_id HAVING ROUND(SUM(weight),2)<>100.00');
$bad = 0; $cnt = 0;
foreach ($q('SELECT id, total_score FROM rubric_evaluations') as $e) {
    $sum = 0; foreach ($q('SELECT score, weight_snapshot FROM rubric_evaluation_scores WHERE evaluation_id=?', [$e['id']]) as $s) $sum += (int)round($s['score'] * 100) * (int)round($s['weight_snapshot'] * 100);
    $cnt++; if (intdiv($sum + 5000, 10000) !== (int)round($e['total_score'] * 100)) $bad++;
}
$check("Điểm Rubric đúng công thức Σ(điểm×trọng số) làm tròn 2 chữ số ($cnt phiếu)", $bad === 0, (string)$bad);
$zero('Điểm tiêu chí vượt thang điểm', 'SELECT id FROM rubric_evaluation_scores WHERE score<0 OR score>max_score_snapshot');
$zero('Phiếu chấm đã khóa/công bố thiếu dấu thời gian', "SELECT id FROM rubric_evaluations WHERE (status IN ('locked','published') AND locked_at IS NULL) OR (status='published' AND published_at IS NULL)");
$zero('Phiếu chấm thuộc phân công đã hủy', "SELECT e.id FROM rubric_evaluations e JOIN topic_assignments a ON a.id=e.assignment_id WHERE a.status='cancelled'");

// 8. Tiến độ và trạng thái
$zero('Mốc nằm ngoài thời gian đợt (mốc mới)', "SELECT m.id FROM milestones m JOIN internship_periods p ON p.id=m.period_id WHERE m.id>8 AND (DATE(m.due_date)>p.end_date OR m.start_date<p.start_date)");
$zero('Nhật ký sai sinh viên/đợt so với phân công', 'SELECT l.id FROM internship_logs l JOIN topic_assignments a ON a.id=l.assignment_id WHERE l.student_id<>a.student_id OR l.period_id<>a.period_id');
$zero('Nhật ký đã xác nhận thiếu người xác nhận', "SELECT id FROM internship_logs WHERE status IN ('confirmed','rejected') AND (confirmed_by IS NULL OR confirmed_at IS NULL)");
$zero('Cờ nộp muộn sai', 'SELECT s.id FROM report_submissions s JOIN internship_reports r ON r.id=s.report_id JOIN milestones m ON m.id=r.milestone_id WHERE s.id>3 AND s.is_late<>(s.submitted_at>m.due_date)');
$zero('current_version khác lượt nộp mới nhất', 'SELECT r.id FROM internship_reports r WHERE r.current_version<>(SELECT MAX(version) FROM report_submissions s WHERE s.report_id=r.id)');

// 9. Dữ liệu cá nhân và từ cấm
$zero('Email ngoài miền giả lập (tài khoản mới)', "SELECT id, username FROM users WHERE id>=1000320 AND email NOT REGEXP '@(sv\\\\.khoacntt\\\\.edu\\\\.vn|gv\\\\.khoacntt\\\\.edu\\\\.vn|khoacntt\\\\.edu\\\\.vn|[a-z0-9.-]+\\\\.example)$'");
$zero('Số điện thoại sai mẫu hoặc trùng (tài khoản mới)', "SELECT phone FROM users WHERE id>=1000320 AND phone IS NOT NULL AND phone<>'' GROUP BY phone HAVING COUNT(*)>1 OR phone NOT REGEXP '^0[0-9]{9}$'");
$pii = $q("SELECT id, username, email FROM users WHERE id<1000320 AND (email NOT LIKE '%.example' AND email NOT LIKE '%@example.%' AND email NOT LIKE '%.local' AND email NOT LIKE '%.test')");
// Email thật ở CSDL vận hành không phải lỗi nghiệp vụ. Cài mới phải không chứa tài khoản cũ;
// trên CSDL chính chỉ kiểm tra định dạng, không sửa email hay mật khẩu người dùng.
$seedOnly = in_array('--seed', $argv, true);
$invalidLegacy = array_filter($q('SELECT email FROM users WHERE id<1000320'),
    static fn(array $u): bool => filter_var($u['email'], FILTER_VALIDATE_EMAIL) === false);
$check($seedOnly ? 'Seed không chứa tài khoản cá nhân cũ' : 'Email tài khoản cũ có định dạng hợp lệ',
    $seedOnly ? count($pii) === 0 : count($invalidLegacy) === 0,
    $seedOnly ? '' : count($pii) . ' email ngoài miền giả lập được giữ nguyên; không xuất vào seed');
$textCols = ['users' => ['full_name'], 'topics' => ['name', 'description'], 'enterprises' => ['name', 'description', 'address'], 'internship_periods' => ['name', 'description'],
    'internship_logs' => ['work_done', 'difficulties', 'plan_next_week', 'supervisor_comment'], 'report_reviews' => ['comments', 'edit_requirements'], 'milestones' => ['title', 'description'],
    'internship_reports' => ['title'], 'report_submissions' => ['file_name', 'student_note'], 'rubrics' => ['name'], 'rubric_criteria' => ['title', 'description'], 'rubric_evaluations' => ['general_comment'], 'internship_positions' => ['title', 'description']];
$bannedHits = [];
foreach ($textCols as $t => $cols) {
    $have = array_column($q("SHOW COLUMNS FROM `$t`"), 'Field');
    foreach ($cols as $c) { if (!in_array($c, $have, true)) continue;
        $r = $q("SELECT COUNT(*) c FROM `$t` WHERE `$c` REGEXP '(^|[^[:alpha:]])(Demo|Sample|Fake|Sprint)([^[:alpha:]]|$)' OR `$c` REGEXP '(^|[[:space:]])Test([[:space:]]|$)' OR `$c` REGEXP 'Sinh viên [0-9]+'");
        if ((int)$r[0]['c'] > 0) $bannedHits[] = "$t.$c=" . $r[0]['c']; }
}
$check('Không có tên đặt qua loa Demo/Test/Sample/Fake/Sprint hay "Sinh viên 01" trong dữ liệu hiển thị', $bannedHits === [], implode(', ', $bannedHits));

echo "\nTổng số kiểm tra: $n, thất bại: $fail\n";
exit($fail === 0 ? 0 : 1);
