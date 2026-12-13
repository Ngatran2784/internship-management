<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\Role;

if (getenv('INTERNSHIP_TEST_DB') !== 'internship_roles_migration') {
    exit("Chọn riêng cơ sở dữ liệu thử internship_roles_migration.\n");
}
require dirname(__DIR__) . '/public/index.php';

$pdo = Database::getConnection();
$mappingFile = tempnam(sys_get_temp_dir(), 'internship_role_mapping_');
$passed = 0;
function verifyMigration(string $label, bool $condition): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $label);
    }
    $passed++;
    echo "PASS $label\n";
}

function runMigration(?string $manifest = null): array
{
    $command = [PHP_BINARY, dirname(__DIR__) . '/database/migrations/standardize_roles.php'];
    if ($manifest !== null) {
        $command[] = $manifest;
    }
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $output . $error];
}

try {
    $businessTables = 'users, internship_periods, topics, topic_approvals, topic_wishes, topic_assignments,
        milestones, internship_logs, internship_reports, report_submissions, report_reviews';
    $before = $pdo->query('CHECKSUM TABLE ' . $businessTables)->fetchAll(PDO::FETCH_KEY_PAIR);
    $pdo->exec("INSERT INTO roles (name, display_name) VALUES ('training_dept', 'Phòng Đào tạo'), ('faculty_staff', 'Cán bộ khoa'), ('company', 'Doanh nghiệp cũ')");
    $pdo->exec("INSERT INTO user_roles (user_id, role_id)
        SELECT u.id, r.id FROM users u JOIN roles r
        ON (u.username = 'admin' AND r.name = 'training_dept') OR (u.username = 'sv001' AND r.name = 'faculty_staff') OR (u.username = 'dn001' AND r.name = 'company')");
    verifyMigration('Tạo ba liên kết vai trò cũ', (int)$pdo->query("SELECT COUNT(*) FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id WHERE r.name IN ('training_dept', 'faculty_staff', 'company')")->fetchColumn() === 3);

    [$status, $output] = runMigration();
    verifyMigration('Kiểm kê in tài khoản và vai trò cũ', $status === 0
        && str_contains($output, "admin\ttraining_dept") && str_contains($output, "sv001\tfaculty_staff"));

    file_put_contents($mappingFile, '{}');
    [$status] = runMigration($mappingFile);
    verifyMigration('Từ chối ánh xạ thiếu', $status === 1 && (int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn() === 8);

    file_put_contents($mappingFile, '{"training_dept":{"admin":"admin"},"faculty_staff":{"sv001":"lecturer"},"company":{"dn001":"enterprise"}}');
    [$status, $output] = runMigration($mappingFile);
    verifyMigration('Áp dụng ba liên kết đã được xác minh', $status === 0 && str_contains($output, 'Đã chuyển 3 liên kết'));
    $actual = array_column(Role::all(), 'display_name', 'name');
    verifyMigration('Danh mục đúng năm mã và nhãn UTF-8', count($actual) === 5 && $actual == Role::LABELS);
    $accounts = $pdo->query("SELECT u.username, GROUP_CONCAT(r.name ORDER BY r.name) FROM user_roles ur
        JOIN roles r ON r.id = ur.role_id JOIN users u ON u.id = ur.user_id
        WHERE u.username IN ('admin','dn001','sv001') GROUP BY u.username")->fetchAll(PDO::FETCH_KEY_PAIR);
    verifyMigration('Gộp admin trùng và giữ đa vai trò của tài khoản còn lại',
        $accounts === ['admin' => 'admin', 'dn001' => 'enterprise', 'sv001' => 'lecturer,student']);

    [$status, $output] = runMigration($mappingFile);
    verifyMigration('Chạy lại chuyển 0 liên kết', $status === 0 && str_contains($output, 'Đã chuyển 0 liên kết'));
    $after = $pdo->query('CHECKSUM TABLE ' . $businessTables)->fetchAll(PDO::FETCH_KEY_PAIR);
    verifyMigration('Checksum dữ liệu nghiệp vụ và tài khoản nguyên vẹn', $before === $after);
    // Phương án "disable": giữ tài khoản và dữ liệu, gỡ vai trò cũ, khóa đăng nhập, không nâng quyền.
    $pdo->exec("INSERT INTO roles (name, display_name) VALUES ('training_dept', 'Phòng Đào tạo')");
    $pdo->exec("INSERT INTO user_roles (user_id, role_id) SELECT u.id, r.id FROM users u JOIN roles r ON u.username = 'sv001' AND r.name = 'training_dept'");
    $studentLinksBefore = (int)$pdo->query("SELECT COUNT(*) FROM user_roles ur JOIN users u ON u.id = ur.user_id WHERE u.username = 'sv001'")->fetchColumn();
    file_put_contents($mappingFile, '{"training_dept":{"sv001":"disable"}}');
    [$status, $output] = runMigration($mappingFile);
    $row = $pdo->query("SELECT status FROM users WHERE username = 'sv001'")->fetchColumn();
    $roleNames = $pdo->query('SELECT GROUP_CONCAT(name ORDER BY name) FROM roles')->fetchColumn();
    $legacyLinks = (int)$pdo->query("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.name = 'training_dept'")->fetchColumn();
    verifyMigration('Phương án disable: khóa tài khoản, gỡ liên kết cũ, giữ nguyên tài khoản',
        $status === 0 && (int)$row === 0 && $legacyLinks === 0 && $studentLinksBefore === 3
        && $roleNames === 'admin,department_head,enterprise,lecturer,student');
    [$status, $output] = runMigration($mappingFile);
    verifyMigration('Chạy lại sau disable chuyển 0 liên kết', $status === 0 && str_contains($output, 'Đã chuyển 0 liên kết'));
    echo "$passed PASS, 0 FAIL\n";
} finally {
    unlink($mappingFile);
}
