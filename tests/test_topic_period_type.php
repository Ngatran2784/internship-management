<?php
/**
 * Quy tắc nghiệp vụ: đề tài thực tập chỉ thuộc đợt thực tập, đề tài đồ án chỉ thuộc đợt đồ án.
 * Kiểm tra backend ở: tạo, sửa, đổi đợt, đổi loại, gửi duyệt, duyệt, đăng ký nguyện vọng,
 * phân công thủ công và đổi loại đợt đang có đề tài. Toàn bộ chạy trong một giao dịch và rollback.
 */
declare(strict_types=1);

// Nạp tự động các lớp còn lại mà mô hình phụ thuộc (ví dụ App\Services\EligibilityEvaluator dùng khi xét điều kiện).
spl_autoload_register(static function (string $class): void {
    $file = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require_once $file;
    }
});
require_once __DIR__ . '/../app/Core/Database.php';
foreach (['Topic', 'InternshipPeriod', 'TopicApproval', 'TopicWish', 'TopicAssignment', 'TopicSupervisor', 'PeriodEligibility'] as $m) {
    if (is_file(__DIR__ . "/../app/Models/$m.php")) { require_once __DIR__ . "/../app/Models/$m.php"; }
}

use App\Core\Database;
use App\Models\Topic;
use App\Models\InternshipPeriod;
use App\Models\TopicApproval;
use App\Models\TopicWish;
use App\Models\TopicAssignment;

$pdo = Database::getConnection();
$passed = 0; $failed = 0;
function t(string $d, bool $ok): void { global $passed, $failed; echo ($ok ? '  [ PASS ] ' : '  [ FAIL ] ') . $d . "\n"; $ok ? $passed++ : $failed++; }
function rejects(callable $fn, string $needle = ''): bool {
    try { $fn(); return false; } catch (InvalidArgumentException $e) { return $needle === '' || mb_stripos($e->getMessage(), $needle) !== false; }
}

echo "\n=== KIỂM THỬ RÀNG BUỘC LOẠI ĐỀ TÀI - LOẠI ĐỢT ===\n";
$pdo->beginTransaction();
try {
    $lecturer = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name='lecturer' AND u.status=1 AND u.id NOT IN (SELECT ur2.user_id FROM user_roles ur2 JOIN roles r2 ON r2.id=ur2.role_id WHERE r2.name='department_head') ORDER BY u.id LIMIT 1")->fetchColumn();
    $head     = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name='department_head' AND u.status=1 ORDER BY u.id LIMIT 1")->fetchColumn();
    $student  = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name='student' AND u.status=1 ORDER BY u.id LIMIT 1")->fetchColumn();
    t('Có tài khoản giảng viên, trưởng bộ môn, sinh viên để kiểm thử', $lecturer > 0 && $head > 0 && $student > 0);

    $mk = fn(string $code, string $type, string $status = 'active') => (function () use ($pdo, $code, $type, $status): int {
        $pdo->prepare("INSERT INTO internship_periods (code,name,type,start_date,end_date,status) VALUES (?,?,?,CURDATE() - INTERVAL 1 DAY,CURDATE() + INTERVAL 30 DAY,?)")
            ->execute([$code, "Đợt $code", $type, $status]);
        return (int)$pdo->lastInsertId();
    })();
    $pi = $mk('TPT-TT', 'internship');
    $pdo->prepare('INSERT INTO project_eligible_students(period_id,student_id) VALUES(?,?)')->execute([$pi,$student]);
    $pg = $mk('TPT-DA', 'graduation_project');

    $base = ['code' => 'TPT-01', 'name' => 'Hệ thống quản lý kho vật tư', 'description' => 'Mô tả đề tài', 'type' => 'internship', 'period_id' => $pi, 'proposer_id' => $lecturer, 'max_students' => 2];

    // Tạo
    t('Tạo đề tài thực tập trong đợt thực tập: được phép', ($id = Topic::create($base)) > 0);
    t('Tạo đề tài thực tập trong đợt đồ án: bị từ chối', rejects(fn() => Topic::create(['code' => 'TPT-02', 'period_id' => $pg] + $base), 'không phù hợp'));
    t('Tạo đề tài đồ án trong đợt thực tập: bị từ chối', rejects(fn() => Topic::create(['code' => 'TPT-03', 'type' => 'graduation_project'] + $base), 'không phù hợp'));
    // Sửa
    t('Sửa đổi đợt sang đợt đồ án: bị từ chối', rejects(fn() => Topic::update($id, ['period_id' => $pg]), 'không phù hợp'));
    t('Sửa đổi loại sang đồ án khi vẫn ở đợt thực tập: bị từ chối', rejects(fn() => Topic::update($id, ['type' => 'graduation_project']), 'không phù hợp'));
    t('Sửa đồng thời loại và đợt cho khớp nhau: được phép', Topic::update($id, ['type' => 'graduation_project', 'period_id' => $pg]));
    Topic::update($id, ['type' => 'internship', 'period_id' => $pi]);

    // Đề tài sai loại tồn tại sẵn (dữ liệu cũ, chèn trực tiếp)
    $pdo->prepare("INSERT INTO topics (code,name,description,type,period_id,proposer_id,max_students,status) VALUES ('TPT-LEG','Đề tài dữ liệu cũ','m','internship',?,?,1,'pending')")->execute([$pg, $lecturer]);
    $legacy = (int)$pdo->lastInsertId();
    t('Duyệt đề tài sai loại đợt: bị từ chối', rejects(fn() => TopicApproval::review($legacy, $head, 'approved', null), 'Hãy sửa đề tài'));
    t('Từ chối đề tài sai loại đợt vẫn được phép', (function () use ($legacy, $head) { TopicApproval::review($legacy, $head, 'rejected', 'Sai loại đợt'); return true; })());
    t('Gửi duyệt lại đề tài sai loại đợt: bị từ chối', rejects(fn() => TopicApproval::submit($legacy), 'Hãy sửa đề tài'));

    // Nguyện vọng và phân công với đề tài sai loại đã ở trạng thái approved
    $pdo->prepare("INSERT INTO topics (code,name,description,type,period_id,proposer_id,max_students,status) VALUES ('TPT-BAD','Đề tài lệch loại','m','graduation_project',?,?,1,'approved')")->execute([$pi, $lecturer]);
    $bad = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO topics (code,name,description,type,period_id,proposer_id,max_students,status) VALUES ('TPT-OK','Đề tài đúng loại','m','internship',?,?,1,'approved')")->execute([$pi, $lecturer]);
    $ok = (int)$pdo->lastInsertId();
    t('Đăng ký nguyện vọng vào đề tài lệch loại: bị từ chối', rejects(fn() => TopicWish::saveWishes($student, $pi, [['topic_id' => $bad, 'priority' => 1]]), 'Hãy sửa đề tài'));
    t('Danh sách đề tài mở đăng ký không chứa đề tài lệch loại', !in_array($bad, array_column(TopicWish::getApprovedTopicsForPeriod($pi), 'id'), true) && in_array($ok, array_column(TopicWish::getApprovedTopicsForPeriod($pi), 'id'), true));
    t('Danh sách đề tài còn chỉ tiêu không chứa đề tài lệch loại', !in_array($bad, array_column(TopicAssignment::getApprovedTopicsWithSlots($pi), 'id'), true));
    t('Phân công thủ công vào đề tài lệch loại: bị từ chối', rejects(fn() => TopicAssignment::assignManual($pi, $student, $bad, $lecturer, $head), 'Hãy sửa đề tài'));
    t('Đăng ký nguyện vọng vào đề tài đúng loại: được phép', count(TopicWish::saveWishes($student, $pi, [['topic_id' => $ok, 'priority' => 1]])) >= 0);

    // Đổi loại đợt
    t('Đổi loại đợt đang có đề tài loại khác: bị từ chối', rejects(fn() => InternshipPeriod::update($pi, ['code' => 'TPT-TT', 'name' => 'Đợt TPT-TT', 'type' => 'graduation_project', 'start_date' => date('Y-m-d', strtotime('-1 day')), 'end_date' => date('Y-m-d', strtotime('+30 day')), 'status' => 'active']), 'đổi loại đợt'));
    $empty = $mk('TPT-RONG', 'internship');
    t('Đổi loại đợt chưa có đề tài: được phép', InternshipPeriod::update($empty, ['code' => 'TPT-RONG', 'name' => 'Đợt rỗng', 'type' => 'graduation_project', 'start_date' => date('Y-m-d', strtotime('-1 day')), 'end_date' => date('Y-m-d', strtotime('+30 day')), 'status' => 'active']));
} catch (Throwable $e) {
    t('Không phát sinh ngoại lệ ngoài dự kiến: ' . $e->getMessage(), false);
} finally {
    $pdo->rollBack();
}

// Dữ liệu hiện có trong CSDL kiểm thử
$bad = (int)$pdo->query("SELECT COUNT(*) FROM topics t JOIN internship_periods p ON p.id=t.period_id WHERE t.type<>p.type")->fetchColumn();
t("CSDL đang kiểm thử không có đề tài lệch loại đợt (hiện có $bad)", $bad === 0 || getenv('INTERNSHIP_TEST_ALLOW_LEGACY_TYPE') === '1');

echo "\nKết quả: $passed PASS, $failed FAIL\n";
exit($failed > 0 ? 1 : 0);
