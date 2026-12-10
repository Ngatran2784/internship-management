<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\RubricEvaluation;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng.\n");
    exit(1);
}

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$pdo = Database::getConnection();
$model = new RubricEvaluation($pdo);
$tag = 'S604_' . bin2hex(random_bytes(5));
$userIds = [];
$periodId = $topicId = $assignmentId = 0;
$rubricIds = [];
$criterionIds = [];
$passed = 0;

$expect = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $label);
    }
    $passed++;
    echo 'PASS ' . $label . PHP_EOL;
};
$insert = static function (string $sql, array $params = []) use ($pdo): int {
    $pdo->prepare($sql)->execute($params);
    return (int)$pdo->lastInsertId();
};
$rejects = static function (callable $operation): bool {
    try {
        $operation();
    } catch (DomainException) {
        return true;
    }
    return false;
};

try {
    foreach (['student', 'supervisor', 'reviewer', 'manager', 'other_student'] as $name) {
        $userIds[$name] = $insert(
            'INSERT INTO users (username, email, password, full_name) VALUES (?, ?, ?, ?)',
            [$tag . $name, $tag . $name . '@example.invalid', password_hash($tag, PASSWORD_DEFAULT), $name]
        );
    }
    $periodId = $insert(
        "INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
         VALUES (?, ?, 'internship', CURRENT_DATE, DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY), 'active')",
        [$tag, $tag]
    );
    $topicId = $insert(
        "INSERT INTO topics (code, name, type, period_id, proposer_id, status)
         VALUES (?, ?, 'internship', ?, ?, 'approved')",
        [$tag, $tag, $periodId, $userIds['supervisor']]
    );
    $assignmentId = $insert(
        "INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status)
         VALUES (?, ?, ?, ?, 'published')",
        [$periodId, $userIds['student'], $topicId, $userIds['supervisor']]
    );
    $pdo->prepare('INSERT INTO assignment_reviewers (assignment_id, lecturer_id) VALUES (?, ?)')
        ->execute([$assignmentId, $userIds['reviewer']]);

    foreach (['supervisor', 'reviewer'] as $type) {
        $rubricIds[$type] = $insert(
            "INSERT INTO rubrics (period_id, form_type, name, max_score, status)
             VALUES (?, ?, ?, 10.00, 'active')",
            [$periodId, $type, $tag . $type]
        );
        $criterionIds[$type] = $insert(
            'INSERT INTO rubric_criteria (rubric_id, title, weight, max_score) VALUES (?, ?, 100.00, 10.00)',
            [$rubricIds[$type], $tag . $type]
        );
        $evaluationId = $insert(
            "INSERT INTO rubric_evaluations
                (assignment_id, rubric_id, form_type, evaluator_id, total_score, status)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $assignmentId,
                $rubricIds[$type],
                $type,
                $userIds[$type],
                $type === 'supervisor' ? '8.00' : '8.01',
                $type === 'supervisor' ? 'submitted' : 'draft',
            ]
        );
        $insert(
            'INSERT INTO rubric_evaluation_scores
                (evaluation_id, criterion_id, score, weight_snapshot, max_score_snapshot)
             VALUES (?, ?, ?, 100.00, 10.00)',
            [$evaluationId, $criterionIds[$type], $type === 'supervisor' ? '8.00' : '8.01']
        );
    }

    $beforeLock = $model->results(['period_id' => $periodId]);
    $expect(count($beforeLock) === 1 && !$beforeLock[0]['can_lock'], 'không khóa khi GVPB chưa nộp');
    $expect($beforeLock[0]['final_score'] === '8.01', 'điểm GVHD/GVPB lấy trung bình 50/50 và làm tròn half-up 2 chữ số');
    $expect($rejects(fn() => $model->publishResult($assignmentId)), 'không công bố trước khi khóa');

    $pdo->prepare(
        "UPDATE rubric_evaluations SET status = 'submitted'
         WHERE assignment_id = ? AND form_type = 'reviewer'"
    )->execute([$assignmentId]);
    $expect($model->results(['period_id' => $periodId])[0]['can_lock'], 'cho phép khóa khi hai phiếu đã nộp');
    $expect(!$model->studentResult($userIds['student'], $periodId)['isPublished']
        && $model->studentResult($userIds['student'], $periodId)['publishedResult'] === null,
        'sinh viên không nhận dữ liệu điểm trước công bố');

    $model->lockResult($assignmentId, $userIds['manager']);
    $locked = $model->results(['period_id' => $periodId])[0];
    $expect($locked['is_locked'] && $locked['can_publish'], 'khóa đồng thời cả hai phiếu trong kết quả');
    $expect($rejects(fn() => $model->saveSupervisor(
        $assignmentId,
        $userIds['supervisor'],
        $rubricIds['supervisor'],
        [$criterionIds['supervisor'] => '7'],
        null,
        []
    )), 'không sửa điểm GVHD đã khóa');
    $expect($rejects(fn() => $model->saveReviewer(
        $assignmentId,
        $userIds['reviewer'],
        $rubricIds['reviewer'],
        [$criterionIds['reviewer'] => '7'],
        null,
        []
    )), 'không sửa điểm GVPB đã khóa');

    $model->publishResult($assignmentId);
    $studentResult = $model->studentResult($userIds['student'], $periodId);
    $expect($studentResult['isPublished']
        && $studentResult['publishedResult']['final_score'] === '8.01',
        'sinh viên chỉ nhận điểm của mình sau khi cả hai phiếu được công bố');
    $otherStudentResult = $model->studentResult($userIds['other_student'], $periodId);
    $expect(!$otherStudentResult['isPublished'] && $otherStudentResult['publishedResult'] === null,
        'sinh viên khác không xem được kết quả');
    $expect($rejects(fn() => $model->lockResult($assignmentId, $userIds['manager'])),
        'không khóa lại phiếu đã công bố');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($assignmentId) {
        $pdo->prepare('DELETE FROM rubric_evaluation_scores WHERE evaluation_id IN
            (SELECT id FROM rubric_evaluations WHERE assignment_id = ?)')->execute([$assignmentId]);
        $pdo->prepare('DELETE FROM rubric_evaluations WHERE assignment_id = ?')->execute([$assignmentId]);
        $pdo->prepare('DELETE FROM assignment_reviewers WHERE assignment_id = ?')->execute([$assignmentId]);
        $pdo->prepare('DELETE FROM topic_assignments WHERE id = ?')->execute([$assignmentId]);
    }
    foreach ($criterionIds as $id) {
        $pdo->prepare('DELETE FROM rubric_criteria WHERE id = ?')->execute([$id]);
    }
    foreach ($rubricIds as $id) {
        $pdo->prepare('DELETE FROM rubrics WHERE id = ?')->execute([$id]);
    }
    if ($topicId) {
        $pdo->prepare('DELETE FROM topics WHERE id = ?')->execute([$topicId]);
    }
    if ($periodId) {
        $pdo->prepare('DELETE FROM internship_periods WHERE id = ?')->execute([$periodId]);
    }
    foreach ($userIds as $id) {
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }
}

echo "$passed PASS, 0 FAIL" . PHP_EOL;
