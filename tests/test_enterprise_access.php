<?php
declare(strict_types=1);

/**
 * Phạm vi của tài khoản Đại diện doanh nghiệp: đề tài do mình đề xuất hoặc sinh viên được tiếp nhận
 * vào vị trí của doanh nghiệp mình đang đại diện. Tự tạo dữ liệu có mã riêng và xóa lại khi kết thúc.
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_enterprise_qa'
 *   & C:/xampp/php/php.exe tests/test_enterprise_access.php
 */

use App\Core\Database;
use App\Models\Enterprise;
use App\Models\EnterpriseAccess;
use App\Models\InternshipLog;
use App\Models\InternshipPosition;
use App\Models\InternshipReport;
use App\Models\PositionPlacement;
use App\Models\TopicAssignment;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng (internship_roles_*).\n");
    exit(1);
}
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

$pdo = Database::getConnection();
$failed = 0;
$expect = static function (bool $ok, string $label) use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};

$key = 'EA' . strtoupper(bin2hex(random_bytes(3)));
try {
    $insert = static function (string $sql, array $params) use ($pdo): int {
        $pdo->prepare($sql)->execute($params);
        return (int)$pdo->lastInsertId();
    };
    $account = static function (string $suffix, string $role) use ($pdo, $insert, $key): int {
        $id = $insert('INSERT INTO users (username, email, password, full_name, status) VALUES (?, ?, ?, ?, 1)', [
            strtolower("{$key}_{$suffix}"), strtolower("{$key}_{$suffix}@example.com"),
            password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), "Tài khoản {$suffix} {$key}",
        ]);
        $insert('INSERT INTO user_roles (user_id, role_id) VALUES (?, (SELECT id FROM roles WHERE name = ?))', [$id, $role]);
        return $id;
    };
    $admin = $account('qt', 'admin');
    $lecturer = $account('gv', 'lecturer');
    $student = $account('sv', 'student');
    $rep = $account('dn', 'enterprise');
    $otherRep = $account('dn2', 'enterprise');
    $proposer = $account('dn3', 'enterprise');

    $period = $insert("INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
        VALUES (?, ?, 'internship', CURDATE() - INTERVAL 30 DAY, CURDATE() + INTERVAL 60 DAY, 'active')", [$key, "Đợt phạm vi doanh nghiệp {$key}"]);
    $topic = $insert("INSERT INTO topics (code, name, type, period_id, proposer_id, max_students, status)
        VALUES (?, 'Đề tài tiếp nhận qua vị trí', 'internship', ?, ?, 2, 'approved')", [$key, $period, $admin]);
    $proposed = $insert("INSERT INTO topics (code, name, type, period_id, proposer_id, max_students, status)
        VALUES (?, 'Đề tài doanh nghiệp đề xuất', 'internship', ?, ?, 1, 'approved')", [$key . 'P', $period, $proposer]);
    $assignment = $insert("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status, assigned_by)
        VALUES (?, ?, ?, ?, 'manual', 'published', ?)", [$period, $student, $topic, $lecturer, $admin]);

    $enterprises = new Enterprise($pdo);
    $enterprise = $enterprises->create(['code' => $key, 'name' => "Doanh nghiệp {$key}"], $admin);
    $other = $enterprises->create(['code' => $key . 'B', 'name' => "Doanh nghiệp khác {$key}"], $admin);
    $enterprises->addRepresentative($enterprise, $rep, null, true);
    $enterprises->addRepresentative($other, $otherRep, null, true);
    $positions = new InternshipPosition($pdo);
    $position = $positions->create(['enterprise_id' => $enterprise, 'period_id' => $period, 'topic_id' => $topic,
        'code' => $key, 'title' => 'Vị trí kiểm tra phạm vi', 'capacity' => 2], $admin);
    $positions->transition($position, InternshipPosition::STATUS_OPEN);

    $expect(!EnterpriseAccess::canAccessAssignment($rep, $assignment), 'chưa tiếp nhận thì đại diện chưa xem được');
    $placements = new PositionPlacement($pdo);
    $placement = $placements->place($position, $assignment, $admin);

    $ids = static fn(array $rows): array => array_map('intval', array_column($rows, 'id'));
    $expect(EnterpriseAccess::canAccessAssignment($rep, $assignment), 'đại diện xem được sinh viên đã tiếp nhận');
    $expect(in_array($assignment, $ids(TopicAssignment::getByEnterprise($rep, $period, true)), true), 'danh sách sinh viên của đại diện có phân công');
    $expect(!EnterpriseAccess::canAccessAssignment($otherRep, $assignment), 'đại diện doanh nghiệp khác không xem được');
    $expect(!in_array($assignment, $ids(TopicAssignment::getByEnterprise($otherRep, $period, true)), true), 'danh sách của doanh nghiệp khác không có phân công');
    $expect(!EnterpriseAccess::canAccessAssignment($proposer, $assignment), 'người đề xuất đề tài khác không xem được');

    $log = $insert("INSERT INTO internship_logs (assignment_id, student_id, period_id, week_number, log_date, work_done, status)
        VALUES (?, ?, ?, 1, CURDATE(), 'Tìm hiểu quy trình làm việc.', 'submitted')", [$assignment, $student, $period]);
    $expect(in_array($log, $ids(InternshipLog::getByEnterprise($rep, $period)), true), 'nhật ký của sinh viên tiếp nhận hiển thị cho đại diện');
    $expect(!in_array($log, $ids(InternshipLog::getByEnterprise($otherRep, $period)), true), 'nhật ký không hiển thị cho doanh nghiệp khác');
    $milestone = $insert("INSERT INTO milestones (period_id, title, start_date, due_date, order_index, status, created_by)
        VALUES (?, 'Mốc kiểm tra phạm vi', CURDATE(), CURDATE() + INTERVAL 7 DAY, 1, 'active', ?)", [$period, $admin]);
    $report = $insert("INSERT INTO internship_reports (milestone_id, assignment_id, student_id, period_id, title, status)
        VALUES (?, ?, ?, ?, 'Báo cáo tuần đầu', 'submitted')", [$milestone, $assignment, $student, $period]);
    $expect(in_array($report, $ids(InternshipReport::getByReviewer($rep, 'enterprise')), true), 'báo cáo hiển thị cho đại diện');
    $expect(!in_array($report, $ids(InternshipReport::getByReviewer($otherRep, 'enterprise')), true), 'báo cáo không hiển thị cho doanh nghiệp khác');

    $pdo->prepare("UPDATE enterprise_representatives SET status = 'inactive' WHERE enterprise_id = ? AND user_id = ?")->execute([$enterprise, $rep]);
    $expect(!EnterpriseAccess::canAccessAssignment($rep, $assignment), 'đại diện đã kết thúc không còn xem được');
    $pdo->prepare("UPDATE enterprise_representatives SET status = 'active' WHERE enterprise_id = ? AND user_id = ?")->execute([$enterprise, $rep]);
    $pdo->prepare("UPDATE enterprises SET status = 'inactive' WHERE id = ?")->execute([$enterprise]);
    $expect(!EnterpriseAccess::canAccessAssignment($rep, $assignment), 'doanh nghiệp ngừng hợp tác thì đại diện không xem được');
    $pdo->prepare("UPDATE enterprises SET status = 'active' WHERE id = ?")->execute([$enterprise]);
    $placements->end($placement, 'completed', $admin, 'Hoàn thành thực tập.');
    $expect(EnterpriseAccess::canAccessAssignment($rep, $assignment), 'tiếp nhận đã hoàn thành vẫn xem được lịch sử');

    $second = $account('sv2', 'student');
    $secondAssignment = $insert("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status, assigned_by)
        VALUES (?, ?, ?, ?, 'manual', 'published', ?)", [$period, $second, $topic, $lecturer, $admin]);
    $secondPlacement = $placements->place($position, $secondAssignment, $admin);
    $placements->end($secondPlacement, 'withdrawn', $admin, 'Sinh viên rút khỏi vị trí.');
    $expect(!EnterpriseAccess::canAccessAssignment($rep, $secondAssignment), 'tiếp nhận đã rút không còn xem được');
    $pdo->prepare("UPDATE topic_assignments SET status = 'draft' WHERE id = ?")->execute([$assignment]);
    $expect(!EnterpriseAccess::canAccessAssignment($rep, $assignment), 'phân công chưa công bố không xem được');

    $proposedAssignment = $insert("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status, assigned_by)
        VALUES (?, ?, ?, ?, 'manual', 'published', ?)", [$period, $account('sv3', 'student'), $proposed, $lecturer, $admin]);
    $expect(!EnterpriseAccess::canAccessAssignment($proposer, $proposedAssignment), 'đề tài do doanh nghiệp từng đề xuất không còn cấp quyền (chỉ theo vị trí–tiếp nhận)');
    $expect(!EnterpriseAccess::canAccessAssignment($rep, $proposedAssignment), 'đại diện không xem đề tài đề xuất của tài khoản khác');
} finally {
    // Xóa đúng dữ liệu do bộ kiểm thử tạo (mã $key), theo thứ tự khóa ngoại.
    $periodIds = "SELECT id FROM internship_periods WHERE code = " . $pdo->quote($key);
    $userIds = "SELECT id FROM users WHERE username LIKE " . $pdo->quote(strtolower($key) . '\_%');
    $enterpriseIds = "SELECT id FROM enterprises WHERE code IN (" . $pdo->quote($key) . ', ' . $pdo->quote($key . 'B') . ')';
    foreach ([
        "DELETE FROM position_placements WHERE position_id IN (SELECT id FROM internship_positions WHERE period_id IN ($periodIds))",
        "DELETE FROM internship_positions WHERE period_id IN ($periodIds)",
        "DELETE FROM enterprise_representatives WHERE enterprise_id IN ($enterpriseIds)",
        "DELETE FROM enterprises WHERE id IN ($enterpriseIds)",
        "DELETE FROM internship_reports WHERE period_id IN ($periodIds)",
        "DELETE FROM milestones WHERE period_id IN ($periodIds)",
        "DELETE FROM internship_logs WHERE period_id IN ($periodIds)",
        "DELETE FROM topic_assignments WHERE period_id IN ($periodIds)",
        "DELETE FROM topics WHERE period_id IN ($periodIds)",
        "DELETE FROM internship_periods WHERE id IN ($periodIds)",
        "DELETE FROM user_roles WHERE user_id IN ($userIds)",
        "DELETE FROM users WHERE id IN (SELECT id FROM ($userIds) AS created_users)",
    ] as $sql) {
        $pdo->exec($sql);
    }
}

echo $failed === 0 ? "Tất cả PASS\n" : "{$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
