<?php
declare(strict_types=1);

/**
 * Quy trình doanh nghiệp: đăng vị trí -> nhà trường duyệt -> sinh viên ứng tuyển -> doanh nghiệp tiếp nhận/từ chối
 * -> tiếp nhận (placement) -> phạm vi truy cập nhật ký/báo cáo/đánh giá của doanh nghiệp. Chạy trong giao dịch, hoàn tác cuối.
 */

use App\Core\Database;
use App\Models\EnterpriseAccess;
use App\Models\InternshipPosition;
use App\Models\PeriodEligibility;
use App\Models\PositionApplication;
use App\Models\RubricEvaluation;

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
    $tag = 'PA' . bin2hex(random_bytes(3));
    $role = static fn(string $n): int => (int)$pdo->query("SELECT id FROM roles WHERE name='$n'")->fetchColumn();
    $user = static function (string $name, string $r) use ($pdo, $tag, $role): int {
        $pdo->prepare('INSERT INTO users (username,email,password,full_name,status) VALUES (?,?,?,?,1)')->execute([$tag . $name, $tag . $name . '@example.invalid', 'x', $name]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?,?)')->execute([$id, $role($r)]);
        return $id;
    };
    $head = $user('head', 'department_head');
    $lect = $user('gv', 'lecturer');
    $repA = $user('repA', 'enterprise');
    $repB = $user('repB', 'enterprise');
    $s1 = $user('s1', 'student');
    $s2 = $user('s2', 'student');
    $s3 = $user('s3', 'student');
    $pdo->prepare("INSERT INTO internship_periods (code,name,type,start_date,end_date,status) VALUES (?,?,'internship',DATE_SUB(CURDATE(),INTERVAL 1 DAY),DATE_ADD(CURDATE(),INTERVAL 60 DAY),'active')")->execute([$tag, $tag]);
    $period = (int)$pdo->lastInsertId();
    PeriodEligibility::confirmEligible($period, [$s1, $s2, $s3], $head);
    $topic = static function (string $code) use ($pdo, $period, $lect): int {
        $pdo->prepare("INSERT INTO topics (code,name,type,period_id,proposer_id,status,max_students) VALUES (?,?,'internship',?,?,'approved',5)")->execute([$code, $code, $period, $lect]);
        return (int)$pdo->lastInsertId();
    };
    $t1 = $topic($tag . 'T1');
    $assign = static function (int $student, int $topicId, string $status = 'published') use ($pdo, $period, $lect): int {
        $pdo->prepare('INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status) VALUES (?,?,?,?,?)')->execute([$period, $student, $topicId, $lect, $status]);
        return (int)$pdo->lastInsertId();
    };
    $a1 = $assign($s1, $t1);
    $a2 = $assign($s2, $t1);
    $a3 = $assign($s3, $t1, 'draft');
    $ent = static function (string $code, int $rep) use ($pdo): int {
        $pdo->prepare("INSERT INTO enterprises (code, name, status) VALUES (?, ?, 'active')")->execute([$code, $code]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO enterprise_representatives (enterprise_id, user_id, status) VALUES (?, ?, 'active')")->execute([$id, $rep]);
        return $id;
    };
    $eA = $ent($tag . 'A', $repA);
    $eB = $ent($tag . 'B', $repB);
    $positions = new InternshipPosition($pdo);
    $base = ['period_id' => $period, 'description' => 'Mô tả', 'requirements' => 'Yêu cầu', 'topic_id' => null];
    $pA = $positions->create(['enterprise_id' => $eA, 'code' => 'dev', 'title' => 'Lập trình viên', 'capacity' => 1] + $base, $repA);
    $pB = $positions->create(['enterprise_id' => $eB, 'code' => 'qa', 'title' => 'Kiểm thử', 'capacity' => 2] + $base, $repB);
    $apps = new PositionApplication($pdo);

    // ---- 1. Doanh nghiệp đăng vị trí -> nhà trường duyệt ----
    $expect($positions->find($pA)['status'] === 'draft', 'Vị trí mới ở trạng thái chờ nhà trường duyệt');
    $expect($throws(fn() => $apps->apply($s1, $pA, null), 'đang tiếp nhận'), 'Sinh viên không ứng tuyển vị trí chưa được duyệt');
    $expect($throws(fn() => $positions->transition($pA, 'open', false), 'duyệt'), 'Doanh nghiệp không tự mở vị trí chưa duyệt');
    $positions->transition($pA, 'open', true);
    $positions->transition($pB, 'open', true);
    $expect($positions->find($pA)['status'] === 'open', 'Nhà trường duyệt: vị trí mở tiếp nhận');

    // ---- 2. Sinh viên ứng tuyển ----
    $expect($throws(fn() => $apps->apply($s3, $pA, null), 'đã công bố'), 'Sinh viên chưa có phân công đã công bố không ứng tuyển được');
    $open = array_column($apps->openPositionsForStudent($s1), 'block_reason', 'id');
    $expect(array_key_exists($pA, $open) && $open[$pA] === null, 'Sinh viên thấy vị trí đang mở trong đợt của mình');
    $app1A = $apps->apply($s1, $pA, 'Em quan tâm vị trí này');
    $app1B = $apps->apply($s1, $pB, null);
    $app2A = $apps->apply($s2, $pA, null);
    $expect($throws(fn() => $apps->apply($s1, $pA, null), 'đã ứng tuyển'), 'Không ứng tuyển trùng một vị trí');

    // ---- 3. Doanh nghiệp xét đơn: phạm vi, tiếp nhận, chỉ tiêu ----
    $expect($throws(fn() => $apps->decide($app1A, $repB, true, null), 'doanh nghiệp của bạn'), 'Doanh nghiệp B không xét đơn vào vị trí của doanh nghiệp A');
    $listB = array_column($apps->list(['enterprise_user' => $repB]), 'id');
    $expect(in_array($app1B, $listB, true) && !in_array($app1A, $listB, true), 'Danh sách đơn của doanh nghiệp chỉ gồm đơn vào vị trí của mình');
    $expect($throws(fn() => $apps->decide($app2A, $repA, false, '  '), 'lý do'), 'Từ chối cần lý do');
    $expect(!EnterpriseAccess::canAccessAssignment($repA, $a1), 'Trước khi tiếp nhận: doanh nghiệp chưa truy cập hồ sơ sinh viên');
    $apps->decide($app1A, $repA, true, 'Phỏng vấn đạt');
    $row = $pdo->query("SELECT status, placement_id FROM position_applications WHERE id=$app1A")->fetch(PDO::FETCH_ASSOC);
    $expect($row['status'] === 'accepted' && $row['placement_id'] !== null, 'Tiếp nhận: đơn accepted, tạo bản ghi tiếp nhận');
    $expect($pdo->query("SELECT status FROM position_applications WHERE id=$app1B")->fetchColumn() === 'withdrawn', 'Đơn đang chờ khác của sinh viên tự rút');
    $expect(EnterpriseAccess::canAccessAssignment($repA, $a1) && !EnterpriseAccess::canAccessAssignment($repB, $a1), 'Sau tiếp nhận: chỉ doanh nghiệp A truy cập hồ sơ (nhật ký, báo cáo, đánh giá)');
    $expect($throws(fn() => $apps->decide($app2A, $repA, true, null), 'đủ chỉ tiêu'), 'Vị trí đủ chỉ tiêu: không tiếp nhận thêm');
    $apps->decide($app2A, $repA, false, 'Vị trí đã đủ người');
    $expect($pdo->query("SELECT status FROM position_applications WHERE id=$app2A")->fetchColumn() === 'rejected', 'Từ chối có lý do được lưu');
    $expect($throws(fn() => $apps->apply($s2, $pA, null)), 'Sinh viên bị từ chối không ứng tuyển lại cùng vị trí');
    $expect($throws(fn() => $apps->apply($s1, $pB, null), 'đang hoạt động'), 'Sinh viên đã có vị trí không ứng tuyển thêm');

    // ---- 4. Rút đơn ----
    $app2B = $apps->apply($s2, $pB, null);
    $expect($throws(fn() => $apps->withdraw($app2B, $s1)), 'Sinh viên khác không rút đơn hộ');
    $apps->withdraw($app2B, $s2);
    $expect($pdo->query("SELECT status FROM position_applications WHERE id=$app2B")->fetchColumn() === 'withdrawn', 'Sinh viên rút đơn đang chờ');
    $expect($apps->apply($s2, $pB, 'Nộp lại') === $app2B, 'Đơn đã rút có thể nộp lại (không tạo bản ghi trùng)');

    // ---- 5. Doanh nghiệp đánh giá sinh viên đã tiếp nhận; không truy cập sinh viên chưa tiếp nhận ----
    $model = new RubricEvaluation($pdo);
    $pdo->prepare("INSERT INTO rubrics (period_id, form_type, name, status) VALUES (?, 'enterprise', 'DN', 'active')")->execute([$period]);
    $rid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO rubric_criteria (rubric_id, title, weight, max_score) VALUES (?, ?, 100, 10)')->execute([$rid, 'Tổng thể']);
    $expect($model->enterpriseForm($a1, $repA) !== null && $model->enterpriseForm($a2, $repA) === null, 'Doanh nghiệp chỉ mở phiếu đánh giá của sinh viên đã tiếp nhận');

    // ---- 6. Sinh viên không còn đủ điều kiện: chặn ứng tuyển mới, giữ lịch sử ----
    $pdo->prepare("INSERT INTO internship_periods (code,name,type,start_date,end_date,status,eligibility_rules) VALUES (?,?,'internship',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 60 DAY),'active',?)")
        ->execute([$tag . 'R', $tag, json_encode(['min_credits' => 70])]);
    $pdo->prepare('UPDATE internship_periods SET eligibility_rules = ? WHERE id = ?')->execute([json_encode(['min_credits' => 70]), $period]);
    $pdo->prepare("REPLACE INTO student_academic_records (student_id, major, cohort, class_name, credits_earned, academic_status) VALUES (?, 'CNTT', 'K22', 'L1', 40, 'studying')")->execute([$s2]);
    $pdo->prepare("UPDATE position_applications SET status='withdrawn' WHERE id=?")->execute([$app2B]);
    $expect($throws(fn() => $apps->apply($s2, $pB, null), 'không còn đủ điều kiện'), 'Sinh viên lệch điều kiện bị chặn ứng tuyển mới');
    $expect((int)$pdo->query("SELECT COUNT(*) FROM position_applications WHERE student_id=$s2")->fetchColumn() === 2, 'Đơn cũ của sinh viên lệch được giữ nguyên');
} catch (Throwable $e) {
    $failed++;
    echo 'FAIL exception ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . PHP_EOL;
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
echo "$passed PASS, $failed FAIL" . PHP_EOL;
exit($failed ? 1 : 0);
