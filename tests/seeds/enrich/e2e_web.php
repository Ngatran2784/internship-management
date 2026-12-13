<?php
/**
 * Kiểm thử luồng nghiệp vụ qua HTTP thật cho 5 tác nhân, đối chiếu kết quả trong CSDL (không chỉ mã HTTP).
 * Chỉ chạy với máy chủ trỏ tới CSDL cách ly: INTERNSHIP_TEST_DB=internship_roles_xxx php -S 127.0.0.1:8099 -t public public/index.php
 * Dùng: php e2e_web.php <csdl_cách_ly> [cổng=8099]
 */
if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/', (string)($argv[1] ?? ''))) { exit(1); }
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname={$argv[1]};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$base = 'http://127.0.0.1:' . ($argv[2] ?? '8099');
$fail = 0; $n = 0;
function check(string $name, bool $ok, string $info = ''): void { global $fail, $n; $n++; if (!$ok) $fail++; printf("[%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $name, $info !== '' ? " — $info" : ''); }
function val(string $sql, array $p = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
function rows(string $sql, array $p = []): array { global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); }
final class Client {
    public string $jar; public int $code = 0; public string $body = '';
    public function __construct(public string $user, string $pass = 'Cnpm@2026') {
        global $base; $this->jar = tempnam(sys_get_temp_dir(), 'cj'); $this->get('/login');
        $this->post('/login', ['username' => $user, 'password' => $pass, '_csrf' => $this->csrf()]);
    }
    private function req(string $path, ?array $post): string {
        global $base; $c = curl_init($base . $path);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_TIMEOUT => 120]);
        if ($post !== null) { curl_setopt($c, CURLOPT_POST, 1); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
        $this->body = (string)curl_exec($c); $this->code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); return $this->body;
    }
    public function get(string $p): string { return $this->req($p, null); }
    public function post(string $p, array $d): string { return $this->req($p, $d); }
    public function csrf(?string $page = null): string { if ($page) $this->get($page); preg_match('/name="(?:_csrf|csrf_token)" value="([^"]*)"/', $this->body, $m); return $m[1] ?? ''; }
    public function postWith(string $page, string $path, array $d): string { $d['_csrf'] = $this->csrf($page); return $this->post($path, $d); }
    public function flash(): string { return trim(preg_replace('/\s+/', ' ', strip_tags(preg_match('/alert[^>]*>(.*?)<\/div>/s', $this->body, $m) ? $m[1] : ''))); }
}
$id = fn(string $u) => (int)val('SELECT id FROM users WHERE username=?', [$u]);
$period = fn(string $c) => (int)val('SELECT id FROM internship_periods WHERE code=?', [$c]);

echo "== Quản trị viên QT01 ==\n";
$qt = new Client('QT01');
$qt->get('/dashboard'); check('Đăng nhập và mở bảng điều khiển', $qt->code === 200 && str_contains($qt->body, '373') );
$u0 = (int)val('SELECT COUNT(*) FROM users');
$qt->postWith('/users/create', '/users/create', ['username' => 'GV9001', 'email' => 'gv9001@gv.khoacntt.edu.vn', 'password' => 'Cnpm@2026x', 'full_name' => 'Nguyễn Văn Kiểm', 'phone' => '0900000001', 'status' => 1, 'role_ids' => [(int)val("SELECT id FROM roles WHERE name='lecturer'")]]);
check('Admin tạo tài khoản giảng viên', (int)val('SELECT COUNT(*) FROM users') === $u0 + 1 && (int)val("SELECT COUNT(*) FROM user_roles ur JOIN users u ON u.id=ur.user_id WHERE u.username='GV9001'") === 1);
$qt->postWith('/users/create', '/users/create', ['username' => 'GV9001', 'email' => 'gv9002@gv.khoacntt.edu.vn', 'password' => 'Cnpm@2026x', 'full_name' => 'Trùng Tên', 'role_ids' => [3]]);
check('Không cho tạo tài khoản trùng tên đăng nhập', (int)val("SELECT COUNT(*) FROM users WHERE username='GV9001'") === 1 && $qt->code === 422);
$qt->postWith('/users', '/users/status', ['id' => $id('GV9001'), 'status' => 0]);
check('Admin khóa tài khoản', (int)val("SELECT status FROM users WHERE username='GV9001'") === 0);
$c = new Client('GV9001'); $c->get('/dashboard');
check('Tài khoản bị khóa không đăng nhập được', $c->code === 200 && str_contains($c->body, 'name="username"'));
$t4 = $period('TT2627-HK1C');
$qt->postWith('/assignments?period_id=' . $t4, '/assignments/auto-match', ['period_id' => $t4]);
check('Admin chỉ xem: không chạy được phân công tự động', $qt->code === 403 && (int)val('SELECT COUNT(*) FROM topic_assignments WHERE period_id=?', [$t4]) === 0, "HTTP {$qt->code}");
$qt->postWith('/assignments?period_id=' . $t4, '/assignments/manual', ['period_id' => $t4, 'student_id' => $id('SV22052'), 'topic_id' => 1, 'lecturer_id' => 1]);
check('Admin không phân công thủ công', in_array($qt->code, [403, 404, 422], true) && (int)val('SELECT COUNT(*) FROM topic_assignments WHERE period_id=?', [$t4]) === 0);
$ex = $qt->get('/statistics'); check('Thống kê hiển thị', $qt->code === 200 && str_contains($ex, 'Thống kê'));

echo "\n== Trưởng bộ môn TBM01: xét duyệt đề tài ==\n";
$tb = new Client('TBM01');
$pend = rows("SELECT t.id, t.type, t.period_id FROM topics t WHERE t.status='pending' ORDER BY t.id LIMIT 3");
$a = $pend[0]['id']; $r = $pend[1]['id'];
$sup = fn($tid) => (int)val('SELECT supervisor_id FROM project_topic_details WHERE topic_id=?', [$tid]);
$withSup = function ($tid) use ($pdo) { $sv = val('SELECT supervisor_id FROM project_topic_details WHERE topic_id=?', [$tid]); if ($sv) return []; $l = (int)val("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='lecturer' WHERE u.status=1 LIMIT 1"); return ['supervisor_id' => $l]; };
$tb->postWith("/topics/detail?id=$a", '/topics/approve', ['id' => $a, 'comments' => 'Phạm vi và chỉ tiêu phù hợp.'] + $withSup($a));
check('Duyệt đề tài chờ duyệt', val('SELECT status FROM topics WHERE id=?', [$a]) === 'approved', $tb->flash());
$tb->postWith("/topics/detail?id=$r", '/topics/reject', ['id' => $r, 'comments' => '']);
check('Từ chối đề tài bắt buộc có lý do', val('SELECT status FROM topics WHERE id=?', [$r]) === 'pending', $tb->flash());
$tb->postWith("/topics/detail?id=$r", '/topics/reject', ['id' => $r, 'comments' => 'Đề tài trùng nội dung với đề tài đã có.']);
check('Từ chối đề tài kèm lý do', val('SELECT status FROM topics WHERE id=?', [$r]) === 'rejected' && (int)val('SELECT COUNT(*) FROM topic_approvals WHERE topic_id=? AND decision=\'rejected\'', [$r]) >= 1);
$gv = new Client('GV0001'); $gv->postWith("/topics/detail?id=$a", '/topics/approve', ['id' => $a, 'comments' => 'x']);
check('Giảng viên không được duyệt đề tài', $gv->code === 403);

echo "\n== Sinh viên: nguyện vọng ==\n";
$p5 = $period('TT2627-HK2A');
$sv = rows("SELECT w.student_id, u.username FROM topic_wishes w JOIN users u ON u.id=w.student_id WHERE w.period_id=? GROUP BY w.student_id HAVING COUNT(*)=1 LIMIT 1", [$p5])[0] ?? null;
$sv ??= rows("SELECT w.student_id, u.username FROM topic_wishes w JOIN users u ON u.id=w.student_id WHERE w.period_id=? GROUP BY w.student_id HAVING COUNT(*)<3 LIMIT 1", [$p5])[0];
$s = new Client($sv['username']); $have = (int)val('SELECT COUNT(*) FROM topic_wishes WHERE student_id=? AND period_id=?', [$sv['student_id'], $p5]);
$mine = array_column(rows('SELECT topic_id FROM topic_wishes WHERE student_id=? AND period_id=?', [$sv['student_id'], $p5]), 'topic_id');
$free = array_column(rows("SELECT id FROM topics WHERE period_id=? AND status='approved' AND id NOT IN (" . implode(',', array_merge([0], $mine)) . ") LIMIT 4", [$p5]), 'id');
$prio = array_diff([1, 2, 3], array_column(rows('SELECT priority FROM topic_wishes WHERE student_id=? AND period_id=?', [$sv['student_id'], $p5]), 'priority'));
$k = reset($prio);
$cur = rows('SELECT topic_id, priority, note FROM topic_wishes WHERE student_id=? AND period_id=? ORDER BY priority', [$sv['student_id'], $p5]);
$s->postWith('/wishes', '/wishes/save', ['period_id' => $p5, 'wishes' => array_merge($cur, [['topic_id' => $free[0], 'priority' => $k, 'note' => 'Phù hợp với kỹ năng đã học']])]);
check("Sinh viên {$sv['username']} gửi thêm nguyện vọng $k", (int)val('SELECT COUNT(*) FROM topic_wishes WHERE student_id=? AND period_id=?', [$sv['student_id'], $p5]) === $have + 1, $s->flash());
$s->postWith('/wishes', '/wishes/save', ['period_id' => $p5, 'wishes' => [['topic_id' => $free[0], 'priority' => 1], ['topic_id' => $free[0], 'priority' => 2]]]);
check('Không cho chọn một đề tài ở hai thứ tự', (int)val('SELECT COUNT(DISTINCT topic_id) FROM topic_wishes WHERE student_id=? AND period_id=?', [$sv['student_id'], $p5]) === (int)val('SELECT COUNT(*) FROM topic_wishes WHERE student_id=? AND period_id=?', [$sv['student_id'], $p5]));
$s->postWith('/wishes', '/wishes/save', ['period_id' => $p5, 'wishes' => [['topic_id' => $free[0], 'priority' => 1], ['topic_id' => $free[1], 'priority' => 2], ['topic_id' => $free[2], 'priority' => 3], ['topic_id' => $free[3], 'priority' => 4]]]);
check('Không cho nguyện vọng thứ 4', (int)val('SELECT COUNT(*) FROM topic_wishes WHERE student_id=? AND period_id=? AND priority>3', [$sv['student_id'], $p5]) === 0);

$closed = $period('TT2526-HK2'); $b4 = (int)val('SELECT COUNT(*) FROM topic_wishes WHERE student_id=?', [$sv['student_id']]);
$s->postWith('/wishes', '/wishes/save', ['period_id' => $closed, 'topic_id' => (int)val('SELECT id FROM topics WHERE period_id=? LIMIT 1', [$closed]), 'priority' => 1]);
check('Không gửi nguyện vọng vào đợt đã đóng', (int)val('SELECT COUNT(*) FROM topic_wishes WHERE student_id=?', [$sv['student_id']]) === $b4);

echo "\n== Phân công tự động (Min-Cost Max-Flow) và công bố: TT2627-HK1C ==\n";
$tb->postWith('/assignments?period_id=' . $t4, '/assignments/auto-match', ['period_id' => $t4, 'max_per_lecturer' => 5, 'dry_run' => 1]);
check('Chạy thử không ghi dữ liệu', (int)val('SELECT COUNT(*) FROM topic_assignments WHERE period_id=?', [$t4]) === 0);
$tb->postWith('/assignments?period_id=' . $t4, '/assignments/auto-match', ['period_id' => $t4, 'max_per_lecturer' => 5]);
$drafts = (int)val("SELECT COUNT(*) FROM topic_assignments WHERE period_id=? AND status='draft' AND assignment_method='auto'", [$t4]);
check('Phân công tự động tạo 41 bản nháp (khớp luồng cực đại độc lập)', $drafts === 41, "$drafts");
check('Mọi bản nháp tuân thủ chỉ tiêu đề tài', (int)val("SELECT COUNT(*) FROM (SELECT a.topic_id FROM topic_assignments a JOIN topics t ON t.id=a.topic_id WHERE a.period_id=? GROUP BY a.topic_id, t.max_students HAVING COUNT(*)>t.max_students) x", [$t4]) === 0);
check('Mọi bản nháp tuân thủ chỉ tiêu giảng viên đã cấu hình', (int)val("SELECT COUNT(*) FROM (SELECT a.lecturer_id FROM topic_assignments a LEFT JOIN project_supervisor_quotas q ON q.period_id=a.period_id AND q.lecturer_id=a.lecturer_id WHERE a.period_id=? GROUP BY a.lecturer_id, q.slots HAVING COUNT(*)>COALESCE(q.slots,5)) x", [$t4]) === 0);
check('Mọi phân công khớp một nguyện vọng chưa bị từ chối', (int)val("SELECT COUNT(*) FROM topic_assignments a WHERE a.period_id=? AND NOT EXISTS (SELECT 1 FROM topic_wishes w WHERE w.student_id=a.student_id AND w.period_id=a.period_id AND w.topic_id=a.topic_id AND w.priority=a.matched_wish_priority AND w.status<>'rejected')", [$t4]) === 0);
$sv52 = new Client('SV22052'); $sv52->get('/assignments/my-result?period_id=' . $t4);
check('Sinh viên chưa công bố không thấy kết quả', !str_contains($sv52->body, 'Đã công bố'));
$left = rows("SELECT w.student_id FROM topic_wishes w WHERE w.period_id=? AND w.status<>'rejected' AND NOT EXISTS (SELECT 1 FROM topic_assignments a WHERE a.student_id=w.student_id AND a.period_id=w.period_id) GROUP BY w.student_id LIMIT 1", [$t4]);
$full = rows("SELECT t.id, d.supervisor_id FROM topics t JOIN project_topic_details d ON d.topic_id=t.id WHERE t.period_id=? AND t.status='approved' AND (SELECT COUNT(*) FROM topic_assignments a WHERE a.topic_id=t.id)>=t.max_students LIMIT 1", [$t4])[0];
if ($left) {
    $n0 = (int)val('SELECT COUNT(*) FROM topic_assignments WHERE period_id=?', [$t4]);
    $tb->postWith('/assignments/create?period_id=' . $t4, '/assignments/manual', ['period_id' => $t4, 'student_id' => $left[0]['student_id'], 'topic_id' => $full['id'], 'lecturer_id' => $full['supervisor_id'], 'notes' => 'Thử vượt chỉ tiêu']);
    check('Phân công thủ công vào đề tài đã đủ chỉ tiêu bị chặn', (int)val('SELECT COUNT(*) FROM topic_assignments WHERE period_id=?', [$t4]) === $n0, $tb->flash());
}
$tb->postWith('/assignments?period_id=' . $t4, '/assignments/publish', ['period_id' => $t4]);
$pub = (int)val("SELECT COUNT(*) FROM topic_assignments WHERE period_id=? AND status='published'", [$t4]);
check('Công bố phân công', $pub === 41, "$pub");
$sv52a = new Client((string)val('SELECT u.username FROM topic_assignments a JOIN users u ON u.id=a.student_id WHERE a.period_id=? LIMIT 1', [$t4])); $sv52a->get('/assignments/my-result?period_id=' . $t4);
check('Sinh viên được phân công thấy kết quả sau công bố', $sv52a->code === 200 && str_contains($sv52a->body, (string)val('SELECT t.name FROM topic_assignments a JOIN topics t ON t.id=a.topic_id JOIN users u ON u.id=a.student_id WHERE a.period_id=? AND u.username=?', [$t4, $sv52a->user])));

echo "\n== Giao phản biện ==\n";
$d4 = $period('DA2627-HK1C');
$as = rows("SELECT a.id, a.lecturer_id, a.period_id FROM topic_assignments a WHERE a.period_id=? AND a.status='published' AND NOT EXISTS (SELECT 1 FROM assignment_reviewers r WHERE r.assignment_id=a.id) LIMIT 1", [$d4])[0];
$tb->postWith('/assignments?period_id=' . $d4, '/assignments/reviewer', ['assignment_id' => $as['id'], 'reviewer_id' => $as['lecturer_id'], 'period_id' => $d4]);
check('Không giao chính giảng viên hướng dẫn làm phản biện', (int)val('SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id=?', [$as['id']]) === 0, $tb->flash());
$other = (int)val("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='lecturer' WHERE u.status=1 AND u.id<>? ORDER BY u.id LIMIT 1", [$as['lecturer_id']]);
$tb->postWith('/assignments?period_id=' . $d4, '/assignments/reviewer', ['assignment_id' => $as['id'], 'reviewer_id' => $other, 'period_id' => $d4]);
check('Giao giảng viên khác làm phản biện', (int)val('SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id=? AND lecturer_id=?', [$as['id'], $other]) === 1, $tb->flash());

echo "\n== Nhận xét báo cáo và nhật ký (giảng viên GV0015, doanh nghiệp) ==\n";
$rep = rows("SELECT r.id, r.student_id, (SELECT MAX(s.id) FROM report_submissions s WHERE s.report_id=r.id) sid FROM internship_reports r JOIN users u ON u.id=r.student_id WHERE r.status='submitted' AND u.username='SV22030' LIMIT 1")[0];
$g15 = new Client('GV0015');
$g15->postWith('/internship-reports/detail?id=' . $rep['id'], '/report-reviews/store', ['report_id' => $rep['id'], 'submission_id' => $rep['sid'], 'decision' => 'khong_hop_le', 'comments' => 'x']);
check('Quyết định nhận xét không hợp lệ bị từ chối', val('SELECT status FROM internship_reports WHERE id=?', [$rep['id']]) === 'submitted');
$g15->postWith('/internship-reports/detail?id=' . $rep['id'], '/report-reviews/store', ['report_id' => $rep['id'], 'submission_id' => $rep['sid'], 'decision' => 'resubmit_required', 'comments' => 'Cần bổ sung kết quả đo thực nghiệm.', 'edit_requirements' => 'Thêm bảng số liệu và phân tích.']);
check('Giảng viên yêu cầu nộp lại → trạng thái báo cáo đổi', val('SELECT status FROM internship_reports WHERE id=?', [$rep['id']]) === 'resubmit_required' && (int)val('SELECT COUNT(*) FROM report_reviews WHERE report_id=? AND decision=\'resubmit_required\'', [$rep['id']]) >= 1, $g15->flash());
$stu = new Client('SV22030'); $stu->get('/internship-reports'); check('Sinh viên thấy yêu cầu nộp lại', str_contains($stu->body, 'nộp lại') || str_contains($stu->body, 'Nộp lại'));
$gOther = new Client('GV0030'); $gOther->postWith('/internship-reports/detail?id=' . $rep['id'], '/report-reviews/store', ['report_id' => $rep['id'], 'submission_id' => $rep['sid'], 'decision' => 'approved', 'comments' => 'x', 'score' => 9]);
check('Giảng viên không phụ trách không nhận xét được', val('SELECT status FROM internship_reports WHERE id=?', [$rep['id']]) === 'resubmit_required');
$gl = rows("SELECT l.id, a.lecturer_id FROM internship_logs l JOIN topic_assignments a ON a.id=l.assignment_id WHERE l.status='submitted' LIMIT 1");
if ($gl) { $lu = (string)val('SELECT username FROM users WHERE id=?', [$gl[0]['lecturer_id']]); $lc = new Client($lu);
    $lc->postWith('/internship-logs', '/internship-logs/confirm', ['id' => $gl[0]['id'], 'supervisor_comment' => 'Tiến độ đúng kế hoạch.']);
    check('Giảng viên hướng dẫn xác nhận nhật ký', val('SELECT status FROM internship_logs WHERE id=?', [$gl[0]['id']]) === 'confirmed', $lc->flash());
    $sv0 = new Client('SV21001'); $sv0->postWith('/internship-logs', '/internship-logs/confirm', ['id' => $gl[0]['id']]); check('Sinh viên không tự xác nhận nhật ký', in_array($sv0->code, [403, 404], true)); }

echo "\n== Rubric ==\n";
$ev = rows("SELECT e.id, e.assignment_id, e.rubric_id, e.evaluator_id FROM rubric_evaluations e WHERE e.form_type='supervisor' AND e.status='draft' LIMIT 1")[0];
$crit = rows('SELECT id, max_score FROM rubric_criteria WHERE rubric_id=? ORDER BY sort_order', [$ev['rubric_id']]);
$eu = (string)val('SELECT username FROM users WHERE id=?', [$ev['evaluator_id']]); $ec = new Client($eu);
$bad = []; $good = []; $cm = [];
foreach ($crit as $i => $cr) { $good[$cr['id']] = round($cr['max_score'] * (0.7 + 0.03 * $i), 2); $bad[$cr['id']] = $cr['max_score'] + 5; $cm[$cr['id']] = 'Đáp ứng yêu cầu của tiêu chí.'; }
$ec->postWith('/rubrics/supervisor?assignment_id=' . $ev['assignment_id'], '/rubrics/supervisor', ['assignment_id' => $ev['assignment_id'], 'rubric_id' => $ev['rubric_id'], 'scores' => $bad, 'criterion_comments' => $cm, 'general_comment' => 'x']);
check('Điểm vượt thang bị từ chối', $ec->code === 422 && val('SELECT status FROM rubric_evaluations WHERE id=?', [$ev['id']]) === 'draft', "HTTP {$ec->code}");
$ec->postWith('/rubrics/supervisor?assignment_id=' . $ev['assignment_id'], '/rubrics/supervisor', ['assignment_id' => $ev['assignment_id'], 'rubric_id' => $ev['rubric_id'], 'scores' => $good, 'criterion_comments' => $cm, 'general_comment' => 'Hoàn thành tốt nội dung đề tài.']);
$tot = (float)val('SELECT total_score FROM rubric_evaluations WHERE id=?', [$ev['id']]);
$exp = 0; foreach (rows('SELECT c.id, c.weight FROM rubric_criteria c WHERE c.rubric_id=?', [$ev['rubric_id']]) as $c) { $exp += (int)round($good[$c['id']] * 100) * (int)round($c['weight'] * 100); } $exp = intdiv($exp + 5000, 10000) / 100;
check('Lưu phiếu GVHD, tổng điểm đúng công thức', val('SELECT status FROM rubric_evaluations WHERE id=?', [$ev['id']]) !== 'draft' && abs($tot - $exp) < 0.001, "tổng $tot, kỳ vọng $exp, {$ec->code}");
$lk = rows("SELECT a.id FROM topic_assignments a JOIN rubric_evaluations s ON s.assignment_id=a.id AND s.form_type='supervisor' AND s.status='locked' JOIN rubric_evaluations r ON r.assignment_id=a.id AND r.form_type='reviewer' AND r.status='locked' LIMIT 1")[0]['id'];
$tb->postWith('/rubrics/results', '/rubrics/results/publish', ['assignment_id' => $lk]);
check('Trưởng bộ môn công bố điểm đã khóa', (int)val("SELECT COUNT(*) FROM rubric_evaluations WHERE assignment_id=? AND status='published'", [$lk]) === 2, $tb->flash());
$stuName = (string)val('SELECT u.username FROM topic_assignments a JOIN users u ON u.id=a.student_id WHERE a.id=?', [$lk]); $sr = new Client($stuName); $sr->get('/rubrics/student-result');
check('Sinh viên xem điểm tổng hợp sau công bố', $sr->code === 200 && preg_match('/\d+[.,]\d{2}/', $sr->body) === 1);
$notYet = rows("SELECT a.id FROM topic_assignments a JOIN rubric_evaluations s ON s.assignment_id=a.id AND s.form_type='supervisor' AND s.status='draft' LIMIT 1")[0]['id'] ?? null;
if ($notYet) { $tb->postWith('/rubrics/results', '/rubrics/results/lock', ['assignment_id' => $notYet]); check('Không khóa điểm khi phiếu chưa nộp đủ', (int)val("SELECT COUNT(*) FROM rubric_evaluations WHERE assignment_id=? AND status IN ('locked','published')", [$notYet]) === 0, $tb->flash()); }
$bad2 = new Client('SV21001'); $bad2->get('/rubrics/results'); check('Sinh viên không vào được bảng tổng hợp điểm', $bad2->code === 403);

echo "\n== Doanh nghiệp ==\n";
$dn = new Client('DN13A'); $dn->get('/assignments/enterprise-students?period_id=' . $period('TT2627-HK1B'));
$names = array_column(rows("SELECT DISTINCT u.full_name FROM topic_assignments a JOIN topics t ON t.id=a.topic_id JOIN users u ON u.id=a.student_id JOIN users p ON p.id=t.proposer_id WHERE p.username='DN13A' AND a.status='published' AND a.period_id=(SELECT id FROM internship_periods WHERE code='TT2627-HK1B') LIMIT 3"), 'full_name');
check('Doanh nghiệp thấy sinh viên thuộc đề tài mình đề xuất', $dn->code === 200 && $names && count(array_filter($names, fn($x) => str_contains($dn->body, htmlspecialchars($x)))) === count($names));
$foreign = (string)val("SELECT u.full_name FROM topic_assignments a JOIN topics t ON t.id=a.topic_id JOIN users u ON u.id=a.student_id JOIN users p ON p.id=t.proposer_id WHERE p.username='DN09A' AND a.status='published' LIMIT 1");
check('Doanh nghiệp không thấy sinh viên của doanh nghiệp khác', $foreign === '' || !str_contains($dn->body, htmlspecialchars($foreign)));
$dn->get('/rubrics/results'); check('Doanh nghiệp không vào được kết quả Rubric toàn khoa', $dn->code === 403);
$dn->get('/users'); check('Doanh nghiệp không vào được quản lý tài khoản', $dn->code === 403);

echo "\nTổng số kiểm tra: $n, thất bại: $fail\n";
exit($fail === 0 ? 0 : 1);
