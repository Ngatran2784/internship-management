<?php
declare(strict_types=1);

/**
 * Xét lại điều kiện: sinh viên đã có tên nhưng nay không còn đạt (lệch) bị chặn MỌI đường đăng ký / phân công mới
 * (nguyện vọng, phân công thủ công thực tập, MCMF thực tập, MCMF đồ án, phân công ngoại lệ đồ án) trong khi dữ liệu
 * lịch sử (danh sách, nguyện vọng, phân công đã công bố) được giữ nguyên; ngoại lệ có lý do của TBM mở lại quyền.
 * Kèm các tình huống: vừa đủ tín chỉ, thiếu tín chỉ, thiếu dữ liệu, sai ngành, sai khóa, tài khoản khóa.
 * Toàn bộ chạy trong một giao dịch và được hoàn tác.
 */

use App\Core\Database;
use App\Models\PeriodEligibility;
use App\Models\TopicAssignment;
use App\Models\TopicWish;
use App\Services\EligibilityEvaluator as E;
use App\Services\ProjectMatchingService;
use App\Services\TopicMatchingService;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng (internship_roles_*).\n");
    exit(1);
}
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) require $file;
});
$passed = $failed = 0;
$expect = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    $ok ? $passed++ : $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};
$throws = static function (callable $f, string $needle = ''): bool {
    try { $f(); return false; } catch (Throwable $e) { return $needle === '' || str_contains($e->getMessage(), $needle); }
};

$pdo = Database::getConnection();
$pdo->beginTransaction();
try {
    $tag = 'EB' . bin2hex(random_bytes(3));
    $studentRole = (int)$pdo->query("SELECT id FROM roles WHERE name='student'")->fetchColumn();
    $lecturerRole = (int)$pdo->query("SELECT id FROM roles WHERE name='lecturer'")->fetchColumn();
    $head = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='department_head' ORDER BY u.id LIMIT 1")->fetchColumn();
    $user = static function (string $name, int $role, array $profile = []) use ($pdo, $tag): int {
        $pdo->prepare('INSERT INTO users (username,email,password,full_name,status) VALUES (?,?,?,?,1)')
            ->execute([$tag . $name, $tag . $name . '@example.invalid', 'x', $name]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?,?)')->execute([$id, $role]);
        if ($profile) {
            $pdo->prepare("INSERT INTO project_profiles (user_id, kind, fields) VALUES (?, 'student', ?)")->execute([$id, json_encode($profile, JSON_UNESCAPED_UNICODE)]);
        }
        return $id;
    };
    $record = static function (int $id, int $credits, ?string $gpa = '3.00', string $major = 'CNTT', string $cohort = 'K22', string $status = 'studying') use ($pdo): void {
        $pdo->prepare('REPLACE INTO student_academic_records (student_id, major, cohort, class_name, credits_earned, gpa, academic_status) VALUES (?,?,?,?,?,?,?)')
            ->execute([$id, $major, $cohort, 'L1', $credits, $gpa, $status]);
    };
    $rules = json_encode(['majors' => ['CNTT'], 'cohorts' => ['K21', 'K22'], 'program_credits' => 150, 'min_credits' => 70, 'allowed_statuses' => ['studying']]);
    $pdo->prepare("INSERT INTO internship_periods (code,name,type,start_date,end_date,status,eligibility_rules) VALUES (?,?,'internship',DATE_SUB(CURDATE(),INTERVAL 1 DAY),DATE_ADD(CURDATE(),INTERVAL 60 DAY),'active',?)")
        ->execute([$tag . 'TT', $tag, $rules]);
    $period = (int)$pdo->lastInsertId();

    $s = [];
    foreach (['ok', 'drift', 'exact', 'under', 'missing', 'major', 'cohort', 'locked', 'excepted'] as $k) {
        $s[$k] = $user($k, $studentRole);
    }
    $lect = $user('gv', $lecturerRole);
    $record($s['ok'], 100);
    $record($s['drift'], 90);
    $record($s['exact'], 70);
    $record($s['under'], 69);
    $record($s['major'], 120, '3.00', 'Kinh tế');
    $record($s['cohort'], 120, '3.00', 'CNTT', 'K24');
    $record($s['locked'], 120);
    $record($s['excepted'], 90);

    // ---- Kết quả xét theo từng tình huống ----
    $st = static fn(string $k): array => PeriodEligibility::studentStatus($period, $s[$k]);
    $expect($st('exact')['evaluation'] === E::ELIGIBLE, 'Vừa đủ tín chỉ (70/70) → đủ điều kiện');
    $expect($st('under')['evaluation'] === E::INELIGIBLE && str_contains(implode(' ', $st('under')['reasons']), '69/70'), 'Thiếu 1 tín chỉ (69/70) → chưa đủ, nêu rõ 69/70');
    $expect($st('missing')['evaluation'] === E::MISSING, 'Chưa có dữ liệu học vụ → thiếu dữ liệu để xét');
    $expect(!$st('major')['in_scope'] && str_contains(implode(' ', $st('major')['reasons']), 'ngành'), 'Sai ngành → ngoài phạm vi, nêu lý do ngành');
    $expect(!$st('cohort')['in_scope'] && str_contains(implode(' ', $st('cohort')['reasons']), 'khóa'), 'Sai khóa → ngoài phạm vi, nêu lý do khóa');

    $r = PeriodEligibility::confirmEligible($period, null, $head);
    $roster = array_map('intval', $pdo->query("SELECT student_id FROM project_eligible_students WHERE period_id=$period")->fetchAll(PDO::FETCH_COLUMN));
    $expect(in_array($s['exact'], $roster, true) && !in_array($s['under'], $roster, true) && !in_array($s['missing'], $roster, true)
        && !in_array($s['major'], $roster, true) && !in_array($s['cohort'], $roster, true), 'TBM xác nhận hàng loạt chỉ thêm sinh viên đủ điều kiện');
    $expect(PeriodEligibility::blockedReason($period, $s['under']) !== null && PeriodEligibility::blockedReason($period, $s['major']) !== null,
        'Sinh viên chưa trong danh sách bị chặn đăng ký');

    // Nghiệp vụ đã có trước khi xét lại: nguyện vọng + phân công đã công bố của sinh viên sẽ bị lệch.
    $pdo->prepare("INSERT INTO topics (code,name,type,period_id,proposer_id,status,max_students) VALUES (?,?,'internship',?,?,'approved',10)")->execute([$tag . 'T', $tag, $period, $lect]);
    $topic = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO topics (code,name,type,period_id,proposer_id,status,max_students) VALUES (?,?,'internship',?,?,'approved',10)")->execute([$tag . 'T2', $tag, $period, $lect]);
    $topic2 = (int)$pdo->lastInsertId();
    foreach (['drift', 'excepted'] as $k) {
        TopicWish::saveWishes($s[$k], $period, [['topic_id' => $topic, 'priority' => 1]]);
    }
    $expect((int)$pdo->query("SELECT COUNT(*) FROM topic_wishes WHERE period_id=$period")->fetchColumn() === 2, 'Trước khi xét lại: sinh viên đủ điều kiện đăng ký được');
    $published = TopicAssignment::assignManual($period, $s['locked'], $topic2, $lect, $head, 'Phân công trước khi khóa', 10);
    $pdo->prepare("UPDATE topic_assignments SET status='published' WHERE id=?")->execute([$published]);

    // ---- Xét lại: dữ liệu học vụ thay đổi / tài khoản bị khóa ----
    $record($s['drift'], 60);
    $record($s['excepted'], 60);
    $pdo->prepare('UPDATE users SET status=0 WHERE id=?')->execute([$s['locked']]);
    $drift = array_column(PeriodEligibility::evaluate($period, ['scope' => 'drift']), 'id');
    $expect(in_array($s['drift'], $drift, true) && in_array($s['excepted'], $drift, true), 'Xét lại phát hiện sinh viên lệch điều kiện');
    $expect(in_array($s['drift'], $roster, true) && (int)$pdo->query("SELECT COUNT(*) FROM project_eligible_students WHERE period_id=$period AND student_id={$s['drift']}")->fetchColumn() === 1,
        'Danh sách chính thức KHÔNG bị xóa tự động (bảo toàn lịch sử)');
    $reason = PeriodEligibility::blockedReason($period, $s['drift']);
    $expect($reason !== null && str_contains($reason, 'không còn đủ điều kiện') && str_contains($reason, '60/70'), 'Lý do chặn nêu rõ không còn đủ điều kiện (60/70)');
    $expect(PeriodEligibility::blockedReason($period, $s['locked']) !== null, 'Tài khoản bị khóa bị chặn nghiệp vụ mới');
    $blocked = PeriodEligibility::blockedIds($period);
    $expect(in_array($s['drift'], $blocked, true) && in_array($s['locked'], $blocked, true) && !in_array($s['ok'], $blocked, true), 'blockedIds gồm sinh viên lệch và bị khóa, không gồm sinh viên hợp lệ');

    // ---- Chặn mọi đường đăng ký / phân công mới ----
    $expect($throws(fn() => TopicWish::saveWishes($s['drift'], $period, [['topic_id' => $topic2, 'priority' => 1]]), 'không còn đủ điều kiện'), 'Chặn sửa/đăng ký nguyện vọng của sinh viên lệch');
    $expect((int)$pdo->query("SELECT topic_id FROM topic_wishes WHERE period_id=$period AND student_id={$s['drift']}")->fetchColumn() === $topic, 'Nguyện vọng cũ của sinh viên lệch được giữ nguyên');
    $expect($throws(fn() => TopicAssignment::assignManual($period, $s['drift'], $topic, $lect, $head, null, 10), 'không còn đủ điều kiện'), 'Chặn phân công thủ công thực tập cho sinh viên lệch');
    $expect($throws(fn() => TopicAssignment::assignManual($period, $s['under'], $topic, $lect, $head, null, 10)), 'Chặn phân công thủ công cho sinh viên chưa trong danh sách (không có đường bỏ qua xét điều kiện)');
    $okAssign = TopicAssignment::assignManual($period, $s['ok'], $topic, $lect, $head, null, 10);
    $expect($okAssign > 0, 'Sinh viên hợp lệ vẫn được phân công thủ công');
    $expect($pdo->query("SELECT status FROM topic_assignments WHERE id=$published")->fetchColumn() === 'published', 'Phân công đã công bố của sinh viên bị khóa giữ nguyên');
    $pdo->prepare('DELETE FROM topic_assignments WHERE id=?')->execute([$okAssign]);
    $pdo->prepare("UPDATE topic_assignments SET status='draft' WHERE id=?")->execute([$published]);

    $result = (new TopicMatchingService($pdo))->matchPeriod($period, ['dry_run' => true, 'max_per_lecturer' => 10]);
    $assigned = array_column($result['assigned'] ?? $result['assignments'] ?? [], 'student_id');
    $unassigned = array_column($result['unassigned'] ?? [], 'primary_reason', 'student_id');
    $expect(!in_array($s['drift'], $assigned, true) && ($unassigned[$s['drift']]['code'] ?? '') === 'not_eligible', 'MCMF thực tập không phân công mới sinh viên lệch (lý do: not_eligible)');

    // ---- Ngoại lệ có lý do của TBM mở lại quyền ----
    PeriodEligibility::confirmException($period, $s['excepted'], 'Đang học bổ sung học phần, Hội đồng khoa cho phép', $head);
    $expect(PeriodEligibility::allows($period, $s['excepted']), 'Ngoại lệ có lý do: sinh viên lệch được đăng ký trở lại');
    $result = (new TopicMatchingService($pdo))->matchPeriod($period, ['dry_run' => true, 'max_per_lecturer' => 10]);
    $expect(in_array($s['excepted'], array_column($result['assigned'] ?? $result['assignments'] ?? [], 'student_id'), true), 'MCMF phân công sinh viên có ngoại lệ');

    // ---- Đồ án: MCMF + đăng ký + phân công ngoại lệ ----
    $pdo->prepare("INSERT INTO internship_periods (code,name,type,start_date,end_date,status,eligibility_rules) VALUES (?,?,'graduation_project',DATE_SUB(CURDATE(),INTERVAL 1 DAY),DATE_ADD(CURDATE(),INTERVAL 60 DAY),'active',?)")
        ->execute([$tag . 'DA', $tag, json_encode(['min_credits' => 110, 'min_gpa' => 2.0])]);
    $project = (int)$pdo->lastInsertId();
    $record($s['ok'], 120, '2.50');
    $record($s['exact'], 110, '2.00');
    PeriodEligibility::confirmEligible($project, [$s['ok'], $s['exact']], $head);
    $record($s['exact'], 110, '1.90');
    $svc = new ProjectMatchingService($pdo);
    $snap = $svc->snapshot($project);
    $input = ProjectMatchingService::inputs($snap);
    $expect(in_array($s['exact'], array_column($snap['eligible'], 'student_id') ? array_map('intval', array_column($snap['eligible'], 'student_id')) : [], true)
        && !in_array($s['exact'], $input['eligible'], true) && in_array($s['ok'], $input['eligible'], true), 'MCMF đồ án: sinh viên lệch (GPA 1.90) bị loại khỏi tập ứng viên, danh sách vẫn giữ');
    $why = ProjectMatchingService::registrationBlockReason($snap, $input, $s['exact']);
    $expect($why !== null && str_contains($why, 'không còn đủ điều kiện'), 'Đồ án: chặn đăng ký nguyện vọng của sinh viên lệch');
    $expect($throws(fn() => $svc->assignException($snap, $input, $project, $s['exact'], 0, $lect, 'Phân công ngoại lệ để kiểm thử chặn', $head), 'không còn đủ điều kiện'),
        'Đồ án: chặn phân công ngoại lệ cho sinh viên lệch');
} catch (Throwable $e) {
    $failed++;
    echo 'FAIL exception ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . PHP_EOL;
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
echo "$passed PASS, $failed FAIL" . PHP_EOL;
exit($failed ? 1 : 0);
