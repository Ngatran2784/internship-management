<?php
declare(strict_types=1);

/**
 * Sinh dữ liệu mẫu đơn ứng tuyển vị trí thực tập (tất định):
 *  - mỗi tiếp nhận đã có (position_placements) có một đơn "accepted" trỏ tới bản ghi tiếp nhận, do đại diện doanh nghiệp xử lý;
 *  - ở các vị trí đang tiếp nhận, sinh viên đã có phân công thực tập công bố nhưng chưa có vị trí: một số đơn đang chờ
 *    và một số đơn bị từ chối có lý do — chỉ sinh ra khi PositionApplication::blockReason cho phép (đúng nghiệp vụ).
 * Dùng: php position_application_data.php <db_nạp_từ_01_và_02_chưa_có_phần_này> > phần_sql
 */
if (PHP_SAPI !== 'cli' || empty($argv[1])) { fwrite(STDERR, "Thiếu tên CSDL\n"); exit(1); }
putenv('INTERNSHIP_TEST_DB=' . $argv[1]);
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__, 3) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) require $file;
});
$pdo = \App\Core\Database::getConnection();
$q = static fn($v): string => $v === null ? 'NULL' : $pdo->quote((string)$v);
$at = static function (?string $ts) use ($pdo): string {
    if ($ts === null) return 'NULL';
    $days = (int)$pdo->query('SELECT DATEDIFF(' . $pdo->quote($ts) . ', CURDATE())')->fetchColumn();
    return "TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL $days DAY), '" . substr($ts, 11, 8) . "')";
};
$letters = ['Em mong muốn được học hỏi quy trình phát triển phần mềm thực tế tại doanh nghiệp.',
    'Em đã làm đồ án môn học liên quan và muốn áp dụng vào dự án thực tế.',
    'Em có thể làm việc toàn thời gian trong suốt đợt thực tập.'];
$rows = [];
$id = 0;
$placements = $pdo->query("SELECT pp.id, pp.position_id, pp.assignment_id, pp.status, pp.created_by, pp.started_at, a.student_id,
        (SELECT MIN(er.user_id) FROM enterprise_representatives er WHERE er.enterprise_id = ip.enterprise_id) AS rep
    FROM position_placements pp JOIN internship_positions ip ON ip.id = pp.position_id JOIN topic_assignments a ON a.id = pp.assignment_id
    ORDER BY pp.id")->fetchAll(PDO::FETCH_ASSOC);
$used = [];
foreach ($placements as $p) {
    $key = $p['position_id'] . ':' . $p['assignment_id'];
    if (isset($used[$key])) continue;
    $used[$key] = true;
    $created = date('Y-m-d H:i:s', strtotime($p['started_at'] . ' -' . (3 + crc32($key) % 5) . ' days'));
    $decider = $p['rep'] ?? $p['created_by'];
    $status = in_array($p['status'], ['active', 'completed'], true) ? 'accepted' : 'withdrawn';
    $rows[] = sprintf("(%d,%d,%d,%d,%s,%s,%s,%s,%s,%s,%s,%s)", ++$id, $p['position_id'], $p['assignment_id'], $p['student_id'],
        $q($letters[crc32($key) % 3]), $q($status), $q($status === 'accepted' ? 'Phỏng vấn đạt yêu cầu' : 'Đã chuyển vị trí'), $q($decider),
        $at($p['started_at']), $status === 'accepted' ? (int)$p['id'] : 'NULL', $at($created), $at($p['started_at']));
}
$model = new \App\Models\PositionApplication($pdo);
$positions = (new \App\Models\InternshipPosition($pdo))->list(['status' => 'open']);
$candidates = $pdo->query("SELECT a.student_id, a.period_id FROM topic_assignments a JOIN topics t ON t.id = a.topic_id
    WHERE a.status = 'published' AND t.type = 'internship'
      AND NOT EXISTS (SELECT 1 FROM position_placements pp WHERE pp.assignment_id = a.id AND pp.status IN ('active','completed'))
    ORDER BY a.period_id, a.student_id")->fetchAll(PDO::FETCH_ASSOC);
$pending = $rejected = 0;
foreach ($candidates as $i => $c) {
    $options = array_values(array_filter($positions, static fn(array $p): bool => (int)$p['period_id'] === (int)$c['period_id']
        && $model->blockReason((int)$c['student_id'], $p) === null));
    if (!$options) continue;
    $p = $options[crc32('app:' . $c['student_id']) % count($options)];
    $assignment = $model->assignmentFor((int)$c['student_id'], (int)$c['period_id']);
    $reject = $i % 4 === 3;
    $days = -1 - crc32('d:' . $c['student_id']) % 6;
    $when = "TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL $days DAY), '09:" . sprintf('%02d', crc32('m:' . $c['student_id']) % 60) . ":00')";
    $rep = $pdo->query('SELECT MIN(user_id) FROM enterprise_representatives WHERE enterprise_id = ' . (int)$p['enterprise_id'])->fetchColumn();
    $rows[] = sprintf("(%d,%d,%d,%d,%s,%s,%s,%s,%s,NULL,%s,%s)", ++$id, $p['id'], $assignment['id'], $c['student_id'], $q($letters[crc32('l:' . $c['student_id']) % 3]),
        $q($reject ? 'rejected' : 'pending'), $reject ? $q('Chưa phù hợp yêu cầu kỹ năng của vị trí') : 'NULL', $reject ? $q($rep) : 'NULL',
        $reject ? $when : 'NULL', $when, $when);
    $reject ? $rejected++ : $pending++;
    if ($pending + $rejected >= 16) break;
}
echo "\n-- ==============================================================================\n";
echo "-- ĐƠN ỨNG TUYỂN VỊ TRÍ THỰC TẬP (position_applications)\n";
echo "-- Sinh bởi tests/seeds/enrich/position_application_data.php (tất định).\n";
echo '-- `position_applications`: ' . count($rows) . " bản ghi (đơn đã tiếp nhận ứng với tiếp nhận đã có; $pending đơn đang chờ, $rejected đơn bị từ chối có lý do)\n";
echo "-- ==============================================================================\n";
if ($rows) {
    echo "INSERT INTO `position_applications` (`id`, `position_id`, `assignment_id`, `student_id`, `motivation`, `status`, `decision_note`, `decided_by`, `decided_at`, `placement_id`, `created_at`, `updated_at`) VALUES\n"
        . implode(",\n", $rows) . ";\n";
}
