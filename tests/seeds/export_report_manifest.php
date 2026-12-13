<?php
/**
 * Xuất bản kê báo cáo (JSON) từ CSDL đã nạp 02_seed_data.sql để render PDF theo từng lượt nộp.
 * Dùng: INTERNSHIP_TEST_DB=<csdl> php tests/seeds/export_report_manifest.php <out.json>
 */
declare(strict_types=1);
require_once __DIR__ . '/../../app/Core/Database.php';
$pdo = App\Core\Database::getConnection();
$rows = $pdo->query("
  SELECT rs.id sid, rs.report_id, rs.version, rs.file_name, rs.is_late,
         DATEDIFF(rs.submitted_at, m.due_date) AS days_vs_due,
         r.title, r.status, r.grade, r.current_version, r.assignment_id, r.student_id, r.period_id,
         m.title milestone, m.order_index, m.description m_desc,
         (SELECT COUNT(*) FROM milestones m2 WHERE m2.period_id = m.period_id) m_total,
         p.code pcode, p.name pname, p.type ptype,
         s.username scode, s.full_name sname,
         t.code tcode, t.name tname,
         l.full_name lname,
         a.assignment_method
  FROM report_submissions rs
  JOIN internship_reports r ON r.id = rs.report_id
  JOIN milestones m ON m.id = r.milestone_id
  JOIN internship_periods p ON p.id = r.period_id
  JOIN users s ON s.id = r.student_id
  JOIN topic_assignments a ON a.id = r.assignment_id
  JOIN topics t ON t.id = a.topic_id
  JOIN users l ON l.id = a.lecturer_id
  ORDER BY rs.id")->fetchAll(PDO::FETCH_ASSOC);
$logStmt = $pdo->prepare("SELECT week_number, work_done, difficulties, plan_next_week, status FROM internship_logs WHERE assignment_id = ? ORDER BY week_number");
$revStmt = $pdo->prepare("SELECT rv.decision, rv.comments, rv.edit_requirements, rv.score FROM report_reviews rv WHERE rv.submission_id = ? ORDER BY rv.id");
$out = [];
foreach ($rows as $r) {
    $logStmt->execute([$r['assignment_id']]);
    $r['logs'] = $logStmt->fetchAll(PDO::FETCH_ASSOC);
    $revStmt->execute([$r['sid']]);
    $r['own_reviews'] = $revStmt->fetchAll(PDO::FETCH_ASSOC);
    $prev = $pdo->prepare("SELECT rv.decision, rv.comments, rv.edit_requirements FROM report_reviews rv JOIN report_submissions x ON x.id = rv.submission_id WHERE x.report_id = ? AND x.version < ? ORDER BY rv.id");
    $prev->execute([$r['report_id'], $r['version']]);
    $r['prev_reviews'] = $prev->fetchAll(PDO::FETCH_ASSOC);
    $out[] = $r;
}
file_put_contents($argv[1], json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo count($out) . " báo cáo\n";
