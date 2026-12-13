<?php
/**
 * Xuất các bản ghi mới (so với CSDL gốc) thành database/02_seed_data.sql.
 * Dùng: php export_seed.php <db_đã_bổ_sung> <db_gốc> <tệp_đầu_ra> [ngày_gốc=YYYY-MM-DD]
 * Ngày giờ được chuyển thành biểu thức tương đối so với CURDATE() lúc nạp.
 */
if (PHP_SAPI !== 'cli') { exit(1); }
[$_, $dbNew, $dbBase, $out] = $argv + [null, null, null, null];
$origin = $argv[4] ?? date('Y-m-d');
if (!$out) { fwrite(STDERR, "Thiếu tham số\n"); exit(1); }
$mk = fn($d) => new PDO("mysql:host=127.0.0.1;port=3306;dbname=$d;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$new = $mk($dbNew); $base = $mk($dbBase);
$o = new DateTimeImmutable($origin);

$order = ['roles','users','user_roles','enterprises','enterprise_representatives','internship_periods','topics','project_topic_details',
 'topic_approvals','project_eligible_students','project_profiles','project_supervisor_quotas','project_quota_requests','project_fallbacks',
 'topic_wishes','project_preferences','project_matching_runs','topic_assignments','assignment_exceptions','project_assignment_locks',
 'assignment_reviewers','milestones','internship_positions','position_placements','internship_logs','internship_reports','report_submissions',
 'report_reviews','rubrics','rubric_criteria','rubric_evaluations','rubric_evaluation_scores','audit_logs'];

$sqlDate = function (string $v, string $type) use ($o) {
    $d = new DateTimeImmutable(substr($v, 0, 10));
    $n = (int)$o->diff($d)->format('%r%a');
    $expr = "DATE_ADD(CURDATE(), INTERVAL $n DAY)";
    if ($type === 'date') return $expr;
    return "TIMESTAMP($expr, '" . substr($v, 11, 8) . "')";
};

$fh = fopen($out, 'w');
fwrite($fh, <<<H
-- ==============================================================================
-- DỮ LIỆU KHỞI TẠO — tệp cài đặt 2/2. Nạp SAU database/01_schema.sql, trên cơ sở dữ liệu trống.
-- Nội dung: 5 vai trò; 2 quản trị viên, 5 trưởng bộ môn, 40 giảng viên, 300 sinh viên, 20 doanh nghiệp (kèm người đại diện);
-- 13 đợt thực tập/đồ án ở các giai đoạn khác nhau, 192 đề tài, nguyện vọng, phân công (do thuật toán chạy thật),
-- giảng viên phản biện, mốc tiến độ, nhật ký, báo cáo và tệp PDF, nhận xét, Rubric, phiếu chấm, vị trí thực tập, nhật ký hệ thống.
-- Toàn bộ thông tin là hư cấu. Mật khẩu chỉ lưu dạng băm bcrypt; mật khẩu khởi tạo ghi trong README.md.
-- Mọi ngày giờ tính tương đối so với ngày nạp (CURDATE) để các đợt luôn nằm đúng giai đoạn.
-- Tệp PDF báo cáo nằm trong public/uploads/reports/seed/.
-- Không nạp tệp này lần thứ hai trên cùng cơ sở dữ liệu (khóa duy nhất sẽ báo trùng).
-- ==============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET UNIQUE_CHECKS = 1;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';


H);
$total = 0;
foreach ($order as $t) {
    $cols = $new->query("SHOW COLUMNS FROM `$t`")->fetchAll();
    $names = array_column($cols, 'Field');
    $types = [];
    foreach ($cols as $c) {
        $ty = strtolower($c['Type']);
        $types[$c['Field']] = str_starts_with($ty, 'datetime') || str_starts_with($ty, 'timestamp') ? 'datetime' : (str_starts_with($ty, 'date') ? 'date' : 'x');
    }
    $pk = array_column(array_filter($cols, fn($c) => $c['Key'] === 'PRI'), 'Field');
    $rows = $new->query("SELECT * FROM `$t` ORDER BY " . implode(',', array_map(fn($p) => "`$p`", $pk)))->fetchAll();
    $keep = [];
    if ($t === 'roles') { $keep = $rows; }
    else {
        $baseKeys = [];
        foreach ($base->query("SELECT `" . implode('`,`', $pk) . "` FROM `$t`")->fetchAll() as $r) $baseKeys[implode('|', $r)] = 1;
        foreach ($rows as $r) {
            $k = implode('|', array_map(fn($p) => $r[$p], $pk));
            if (!isset($baseKeys[$k])) $keep[] = $r;
        }
    }
    if (!$keep) continue;
    fwrite($fh, "-- `$t`: " . count($keep) . " bản ghi\n");
    $colList = '`' . implode('`, `', $names) . '`';
    foreach (array_chunk($keep, 1) as $chunk) {
        foreach ($chunk as $r) {
            $vals = [];
            foreach ($names as $n) {
                $v = $r[$n];
                if ($v === null) $vals[] = 'NULL';
                elseif ($types[$n] !== 'x' && preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$v) && !str_starts_with((string)$v, '0000')) $vals[] = $sqlDate((string)$v, $types[$n]);
                elseif (is_numeric($v) && !preg_match('/^0\d/', (string)$v) && strlen((string)$v) < 16 && !str_contains((string)$v, 'e') && !str_contains((string)$v, 'E')) $vals[] = (string)$v;
                else $vals[] = $new->quote((string)$v);
            }
            fwrite($fh, "INSERT INTO `$t` ($colList) VALUES (" . implode(',', $vals) . ");\n");
        }
    }
    fwrite($fh, "\n");
    $total += count($keep);
    echo str_pad($t, 30) . count($keep) . "\n";
}
fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
fclose($fh);
echo "Tổng: $total bản ghi\n";
