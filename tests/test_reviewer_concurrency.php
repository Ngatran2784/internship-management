<?php
declare(strict_types=1);

/**
 * Phân công phản biện đồng thời: hai Trưởng bộ môn cùng giao hồ sơ cho một giảng viên chỉ còn 1 chỉ tiêu.
 * Tiến trình A giữ giao dịch đang mở; tiến trình B (một tiến trình PHP khác, kết nối CSDL riêng) phải chờ khóa
 * rồi bị từ chối vì hết chỉ tiêu — không vượt chỉ tiêu. Dữ liệu thử được hoàn nguyên sau khi chạy.
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_audit'
 *   & C:/xampp/php/php.exe tests/test_reviewer_concurrency.php
 */

use App\Core\Database;
use App\Services\ReviewerSuggestionService;

$db = getenv('INTERNSHIP_TEST_DB') ?: '';
if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', $db)) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng (internship_roles_*).\n");
    exit(1);
}
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

// Chế độ tiến trình con: thực hiện một lần giao phản biện và in kết quả.
if (($argv[1] ?? '') === '--worker') {
    try {
        (new ReviewerSuggestionService(Database::getConnection()))->assign((int)$argv[2], (int)$argv[3], (int)$argv[4], 0);
        echo 'OK';
    } catch (InvalidArgumentException $e) {
        echo 'REJECTED: ' . $e->getMessage();
    }
    exit(0);
}

$pdo = Database::getConnection();
$failed = 0;
$expect = static function (bool $ok, string $label) use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};

// Hai phân công đã công bố, cùng đợt, chưa có phản biện và chưa có phiếu; một giảng viên không liên quan đến cả hai.
$pairs = $pdo->query("SELECT a.period_id, GROUP_CONCAT(a.id ORDER BY a.id) ids FROM topic_assignments a
    WHERE a.status = 'published' AND NOT EXISTS (SELECT 1 FROM assignment_reviewers r WHERE r.assignment_id = a.id)
      AND NOT EXISTS (SELECT 1 FROM rubric_evaluations e WHERE e.assignment_id = a.id AND e.form_type = 'reviewer')
    GROUP BY a.period_id HAVING COUNT(*) >= 2 ORDER BY a.period_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$pairs) {
    // Tạo điều kiện từ dữ liệu sẵn có: bỏ phản biện chưa lập phiếu của hai phân công (sẽ hoàn nguyên).
    $pairs = $pdo->query("SELECT a.period_id, GROUP_CONCAT(a.id ORDER BY a.id) ids FROM topic_assignments a
        WHERE a.status = 'published' AND NOT EXISTS (SELECT 1 FROM rubric_evaluations e WHERE e.assignment_id = a.id AND e.form_type = 'reviewer')
        GROUP BY a.period_id HAVING COUNT(*) >= 2 ORDER BY a.period_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}
$expect((bool)$pairs, 'Có hai phân công đã công bố cùng đợt để thử');
if (!$pairs) {
    exit(1);
}
$period = (int)$pairs['period_id'];
[$x, $y] = array_map('intval', array_slice(explode(',', $pairs['ids']), 0, 2));
$saved = $pdo->query("SELECT assignment_id, lecturer_id FROM assignment_reviewers WHERE assignment_id IN ($x, $y)")->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->exec("DELETE FROM assignment_reviewers WHERE assignment_id IN ($x, $y)");
$lecturer = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
    WHERE r.name = 'lecturer' AND u.status = 1
      AND u.id NOT IN (SELECT a.lecturer_id FROM topic_assignments a WHERE a.id IN ($x, $y))
      AND u.id NOT IN (SELECT t.proposer_id FROM topic_assignments a JOIN topics t ON t.id = a.topic_id WHERE a.id IN ($x, $y))
    ORDER BY u.id LIMIT 1")->fetchColumn();
$quotaRow = $pdo->prepare('SELECT slots FROM reviewer_quotas WHERE period_id = ? AND lecturer_id = ?');
$quotaRow->execute([$period, $lecturer]);
$oldSlots = $quotaRow->fetchColumn();
$service = new ReviewerSuggestionService($pdo);
$load = $service->quotaFor($period, $lecturer)['load'];
$pdo->prepare('INSERT INTO reviewer_quotas (period_id, lecturer_id, slots) VALUES (?,?,?) ON DUPLICATE KEY UPDATE slots = VALUES(slots)')
    ->execute([$period, $lecturer, $load + 1]);
$expect($service->quotaFor($period, $lecturer)['remaining'] === 1, "Giảng viên #$lecturer còn đúng 1 chỉ tiêu (đang phản biện $load)");

try {
    // A: mở giao dịch, giao hồ sơ X, chưa commit.
    $pdo->beginTransaction();
    $service->assign($x, $lecturer, $period, 0);
    // B: tiến trình khác giao hồ sơ Y cho cùng giảng viên trong lúc A còn giữ khóa.
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " --worker $y $lecturer $period";
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['INTERNSHIP_TEST_DB' => $db] + getenv());
    usleep(1500000);
    $expect(proc_get_status($proc)['running'] === true, 'B phải chờ trong khi A đang giữ khóa giảng viên (không đọc số liệu cũ)');
    $pdo->commit();
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($proc);
    $expect(str_starts_with($out, 'REJECTED') && str_contains($out, 'hết chỉ tiêu'), 'Sau khi A hoàn tất, B bị từ chối vì hết chỉ tiêu: ' . trim($out));
    $count = (int)$pdo->query("SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id IN ($x, $y) AND lecturer_id = $lecturer")->fetchColumn();
    $expect($count === 1, 'Chỉ đúng một hồ sơ được giao, không vượt chỉ tiêu');
    $final = $service->quotaFor($period, $lecturer);
    $expect($final['load'] === $final['quota'], 'Khối lượng = chỉ tiêu (' . $final['load'] . '/' . $final['quota'] . ')');

    // Đổi người phản biện khi phiếu đã lập bị chặn; giao trùng người bị chặn.
    try {
        $service->assign($x, $lecturer, $period, 0);
        $expect(false, 'Giao trùng giảng viên đang phản biện phải bị từ chối');
    } catch (InvalidArgumentException $e) {
        $expect(str_contains($e->getMessage(), 'đã là phản biện'), 'Giao trùng giảng viên đang phản biện bị từ chối');
    }
    try {
        $service->assign($x, $lecturer, $period + 100000, 0);
        $expect(false, 'Sai đợt phải bị từ chối');
    } catch (InvalidArgumentException $e) {
        $expect(str_contains($e->getMessage(), 'không thuộc đợt'), 'Sai đợt bị từ chối, không ghi gì');
    }
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec("DELETE FROM assignment_reviewers WHERE assignment_id IN ($x, $y)");
    $restore = $pdo->prepare('INSERT INTO assignment_reviewers VALUES (?, ?)');
    foreach ($saved as $assignment => $reviewer) {
        $restore->execute([$assignment, $reviewer]);
    }
    if ($oldSlots === false) {
        $pdo->prepare('DELETE FROM reviewer_quotas WHERE period_id = ? AND lecturer_id = ?')->execute([$period, $lecturer]);
    } else {
        $pdo->prepare('UPDATE reviewer_quotas SET slots = ? WHERE period_id = ? AND lecturer_id = ?')->execute([$oldSlots, $period, $lecturer]);
    }
}

echo PHP_EOL . ($failed === 0 ? 'TẤT CẢ ĐẠT' : $failed . ' FAIL') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
