<?php
declare(strict_types=1);

/**
 * Sinh phần dữ liệu mẫu cho tự động xét điều kiện (tất định, không ngẫu nhiên theo lần chạy):
 *  - student_academic_records cho sinh viên của 02_seed_data.sql (tín chỉ/GPA theo khóa; thang chương trình 150 tín chỉ);
 *  - quy tắc điều kiện + mốc thời gian cho mọi đợt (UPDATE theo mã đợt, ngày tính từ chính ngày của đợt);
 *  - người/ngày xác nhận cho danh sách đủ điều kiện đã có;
 *  - chỉ tiêu phản biện cho các đợt đồ án đang hoạt động.
 * Bảo đảm: mọi sinh viên đã nằm trong danh sách chính thức đều ĐẠT quy tắc của đợt (không tạo "lệch" giả);
 * một số sinh viên ngoài danh sách thiếu dữ liệu / bảo lưu / chưa đủ tín chỉ để minh họa đủ ba kết quả xét.
 * Dùng: php academic_data.php <db_nạp_từ_01_và_02> > phần_sql
 */
if (PHP_SAPI !== 'cli' || empty($argv[1])) { fwrite(STDERR, "Thiếu tên CSDL\n"); exit(1); }
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname={$argv[1]};charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

const PROGRAM = 150;
$rules = [
    'graduation_project' => ['program_credits' => PROGRAM, 'min_credits' => 110, 'min_gpa' => 2.0, 'allowed_statuses' => ['studying']],
    'internship' => ['program_credits' => PROGRAM, 'min_credits' => 70, 'min_gpa' => null, 'allowed_statuses' => ['studying']],
];
$full = static fn(array $r): array => array_replace(['majors' => [], 'cohorts' => [], 'classes' => [], 'program_credits' => null,
    'min_credits' => null, 'min_credit_ratio' => null, 'min_gpa' => null, 'prerequisites' => [], 'completed_blocks' => [], 'allowed_statuses' => ['studying']], $r);
$h = static fn(string $s, int $mod): int => crc32($s) % $mod;
$q = static fn($v): string => $v === null ? 'NULL' : $pdo->quote((string)$v);

$students = $pdo->query("SELECT u.id, u.username, u.status, p.fields FROM users u
    JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id AND r.name = 'student'
    LEFT JOIN project_profiles p ON p.user_id = u.id AND p.kind = 'student' ORDER BY u.id")->fetchAll();
$need = [];
foreach ($pdo->query('SELECT e.student_id, p.type FROM project_eligible_students e JOIN internship_periods p ON p.id = e.period_id') as $r) {
    $need[(int)$r['student_id']][$r['type']] = true;
}
$head = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='department_head' ORDER BY u.id LIMIT 1")->fetchColumn();
$admin = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='admin' ORDER BY u.id LIMIT 1")->fetchColumn();
$courses = [40 => 'INT1008', 60 => 'INT2204', 75 => 'INT2208', 90 => 'INT3306', 105 => 'INT3110', 120 => 'INT3507', 135 => 'INT4050'];
$band = ['K21' => [122, 146], 'K22' => [96, 128], 'K23' => [66, 98], 'K24' => [30, 62]];

$rows = [];
$stats = ['records' => 0, 'missing' => 0, 'suspended' => 0, 'low' => 0];
foreach ($students as $s) {
    $id = (int)$s['id'];
    $u = $s['username'];
    $profile = json_decode($s['fields'] ?? '{}', true) ?: [];
    $cohort = (string)($profile['cohort'] ?? '');
    $rostered = isset($need[$id]);
    // Minh họa "thiếu dữ liệu": vài sinh viên ngoài mọi danh sách chưa được Phòng Đào tạo cập nhật học vụ.
    if (!$rostered && $h("missing:$u", 9) === 0) { $stats['missing']++; continue; }
    [$lo, $hi] = $band[$cohort] ?? [60, 120];
    $credits = $lo + $h("credits:$u", $hi - $lo + 1);
    $gpa = 2.10 + $h("gpa:$u", 171) / 100;               // 2.10–3.80
    $status = 'studying';
    if (!$rostered && $h("status:$u", 14) === 0) { $status = 'suspended'; $stats['suspended']++; }
    if (!$rostered && $h("low:$u", 11) === 0) { $gpa = 1.55 + $h("lowgpa:$u", 40) / 100; $stats['low']++; }
    // Sinh viên đã có trong danh sách chính thức luôn đạt quy tắc của mọi loại đợt mình tham gia.
    if (isset($need[$id]['graduation_project'])) { $credits = max($credits, 112 + $h("da:$u", 20)); $gpa = max($gpa, 2.2); }
    if (isset($need[$id]['internship'])) { $credits = max($credits, 72 + $h("tt:$u", 20)); }
    $credits = min($credits, PROGRAM);
    $done = array_values(array_filter($courses, static fn(string $c, int $k): bool => $credits >= $k, ARRAY_FILTER_USE_BOTH));
    $rows[] = sprintf('(%d,%s,%s,%s,%d,%.2f,%s,%s,%s,%d,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -%d DAY), \'%02d:%02d:00\'))',
        $id, $q($profile['major'] ?? ''), $q($cohort), $q($profile['class'] ?? ''), $credits, round($gpa, 2), $q($status),
        $q(json_encode($done, JSON_UNESCAPED_UNICODE)), $q('excel'), $admin, 30 + $h("day:$u", 20), 8 + $h("hh:$u", 9), $h("mm:$u", 60));
    $stats['records']++;
}

echo "\n-- `student_academic_records`: {$stats['records']} bản ghi (dữ liệu học vụ chính thức do Quản trị viên nhập Excel;"
    . " {$stats['missing']} sinh viên chưa có dữ liệu, {$stats['suspended']} bảo lưu, {$stats['low']} GPA dưới 2.0 để minh họa kết quả xét)\n";
foreach (array_chunk($rows, 50) as $chunk) {
    echo "INSERT INTO `student_academic_records` (`student_id`, `major`, `cohort`, `class_name`, `credits_earned`, `gpa`, `academic_status`, `completed_courses`, `source`, `updated_by`, `updated_at`) VALUES\n"
        . implode(",\n", $chunk) . ";\n";
}

echo "\n-- Quy tắc điều kiện và mốc thời gian của từng đợt (mốc tính theo ngày bắt đầu/kết thúc của chính đợt;"
    . " cửa sổ đăng ký trùng thời gian đợt nên không đổi hành vi đăng ký hiện có)\n";
foreach ($pdo->query('SELECT code, type FROM internship_periods ORDER BY id') as $p) {
    $json = json_encode($full($rules[$p['type']]), JSON_UNESCAPED_UNICODE);
    echo "UPDATE `internship_periods` SET `eligibility_rules` = " . $q($json) . ",\n"
        . "  `schedule` = JSON_OBJECT('registration_start', DATE_FORMAT(`start_date`, '%Y-%m-%dT00:00'), 'registration_end', DATE_FORMAT(`end_date`, '%Y-%m-%dT23:59'),\n"
        . "    'assignment_start', DATE_FORMAT(`start_date`, '%Y-%m-%dT00:00'), 'assignment_end', DATE_FORMAT(`end_date`, '%Y-%m-%dT23:59'),\n"
        . "    'report_due', DATE_FORMAT(DATE_SUB(`end_date`, INTERVAL 7 DAY), '%Y-%m-%dT17:00'), 'evaluation_end', DATE_FORMAT(`end_date`, '%Y-%m-%dT17:00'),\n"
        . "    'publish_date', DATE_FORMAT(DATE_ADD(`end_date`, INTERVAL 3 DAY), '%Y-%m-%dT09:00'))\n"
        . "WHERE `code` = " . $q($p['code']) . ";\n";
}

echo "\n-- Danh sách đủ điều kiện đã có: do Trưởng bộ môn xác nhận trước ngày bắt đầu đợt\n";
echo "UPDATE `project_eligible_students` e JOIN `internship_periods` p ON p.id = e.period_id\n"
    . "SET e.`confirmed_by` = $head, e.`confirmed_at` = TIMESTAMP(DATE_SUB(p.`start_date`, INTERVAL 3 DAY), '09:00:00')\n"
    . "WHERE e.`confirmed_by` IS NULL;\n";

$quotas = [];
foreach ($pdo->query("SELECT q.period_id, q.lecturer_id, q.slots FROM project_supervisor_quotas q JOIN internship_periods p ON p.id = q.period_id
    WHERE p.type = 'graduation_project' AND p.status = 'active' ORDER BY q.period_id, q.lecturer_id") as $r) {
    if ($h("rq:{$r['period_id']}:{$r['lecturer_id']}", 4) !== 0) continue;   // chỉ đặt riêng cho một phần giảng viên; còn lại dùng mặc định 5
    $quotas[] = sprintf('(%d,%d,%d,%d,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -%d DAY), \'10:00:00\'))',
        $r['period_id'], $r['lecturer_id'], 3 + $h("rs:{$r['period_id']}:{$r['lecturer_id']}", 6), $head, 5 + $h("rd:{$r['lecturer_id']}", 20));
}
echo "\n-- `reviewer_quotas`: " . count($quotas) . " bản ghi (chỉ tiêu phản biện đặt riêng; giảng viên khác dùng mặc định 5)\n";
if ($quotas) {
    echo "INSERT INTO `reviewer_quotas` (`period_id`, `lecturer_id`, `slots`, `updated_by`, `updated_at`) VALUES\n" . implode(",\n", $quotas) . ";\n";
}
