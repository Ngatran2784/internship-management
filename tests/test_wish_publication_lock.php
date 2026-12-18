<?php
declare(strict_types=1);

// Regression: deleting wishes must wait for a concurrent publication and recheck its result.
if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Use an isolated INTERNSHIP_TEST_DB.\n");
    exit(1);
}
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    }
});

use App\Core\Database;
use App\Models\TopicWish;

$pdo = Database::getConnection();
if (($argv[1] ?? '') === 'delete') {
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 5');
    echo "READY\n";
    flush();
    try {
        TopicWish::deleteByStudentAndPeriod((int)$argv[2], (int)$argv[3]);
        exit("DELETED\n");
    } catch (InvalidArgumentException) {
        exit("REJECTED\n");
    }
}

$period = 0;
$child = null;
try {
    $student = (int)$pdo->query("SELECT id FROM users WHERE username='sv001'")->fetchColumn();
    $lecturer = (int)$pdo->query("SELECT id FROM users WHERE username='gv001'")->fetchColumn();
    if (!$student || !$lecturer) {
        throw new RuntimeException('Seed the isolated test database first.');
    }
    $key = 'LOCK-' . bin2hex(random_bytes(5));
    $stmt = $pdo->prepare("INSERT INTO internship_periods(code,name,type,start_date,end_date,status)
        VALUES(?,?,'internship',CURDATE(),CURDATE()+INTERVAL 5 DAY,'active')");
    $stmt->execute([$key, $key]);
    $period = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO project_eligible_students(period_id,student_id) VALUES(?,?)')->execute([$period,$student]);
    $stmt = $pdo->prepare("INSERT INTO topics(code,name,type,period_id,proposer_id,status)
        VALUES(?,?,'internship',?,?,'approved')");
    $stmt->execute([$key, $key, $period, $lecturer]);
    $topic = (int)$pdo->lastInsertId();
    TopicWish::saveWishes($student, $period, [['topic_id' => $topic, 'priority' => 1]]);
    $pdo->prepare("INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status)
        VALUES(?,?,?,?,'draft')")->execute([$period, $student, $topic, $lecturer]);

    $pdo->beginTransaction();
    $pdo->prepare('SELECT id FROM internship_periods WHERE id=? FOR UPDATE')->execute([$period]);
    $child = proc_open([PHP_BINARY, __FILE__, 'delete', (string)$student, (string)$period],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($child) || trim((string)fgets($pipes[1])) !== 'READY') {
        throw new RuntimeException('Cannot start the competing deletion.');
    }
    usleep(300000);
    if (!proc_get_status($child)['running']) {
        throw new RuntimeException('Deletion bypassed the period publication lock.');
    }
    $pdo->prepare("UPDATE topic_assignments SET status='published' WHERE period_id=?")->execute([$period]);
    $pdo->commit();
    $result = trim(stream_get_contents($pipes[1]));
    $errors = stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    proc_close($child);
    $child = null;
    if ($result !== 'REJECTED' || $errors !== '' || count(TopicWish::getByStudentAndPeriod($student, $period)) !== 1) {
        throw new RuntimeException('Concurrent publication did not preserve wishes: ' . $result . $errors);
    }
    echo "PASS deletion waits for publication and preserves the published wishes\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (is_resource($child)) {
        proc_terminate($child);
        proc_close($child);
    }
    if ($period) {
        foreach (['topic_wishes', 'topic_assignments', 'topics', 'project_eligible_students'] as $table) {
            $pdo->prepare("DELETE FROM $table WHERE period_id=?")->execute([$period]);
        }
        $pdo->prepare('DELETE FROM internship_periods WHERE id=?')->execute([$period]);
    }
}
