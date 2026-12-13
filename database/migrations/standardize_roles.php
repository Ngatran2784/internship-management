<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\Role;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/public/index.php';

$pdo = Database::getConnection();
$args = array_slice($argv, 1);
$confirmMain = in_array('--confirm-main-db', $args, true);
$manifest = array_values(array_filter($args, static fn(string $a): bool => !str_starts_with($a, '--')))[0] ?? null;
// Thao tác ghi trên CSDL chính (không phải CSDL kiểm thử) phải được xác nhận rõ ràng.
if ($manifest !== null && !Database::isTestMode() && !$confirmMain) {
    fwrite(STDERR, 'Đang trỏ tới CSDL chính "' . Database::databaseName() . "\". Thêm --confirm-main-db để xác nhận áp dụng, hoặc đặt INTERNSHIP_TEST_DB để chạy thử.\n");
    exit(2);
}
try {
    $pdo->beginTransaction();
    $roles = $pdo->query('SELECT id, name FROM roles ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
    $legacy = array_diff($roles, array_keys(Role::LABELS));
    $accounts = $pdo->query('SELECT u.id, u.username, r.name AS role, ur.assigned_at
        FROM user_roles ur JOIN users u ON u.id = ur.user_id JOIN roles r ON r.id = ur.role_id
        ORDER BY u.id, r.name FOR UPDATE')->fetchAll();
    $accounts = array_values(array_filter($accounts, static fn(array $row): bool => in_array($row['role'], $legacy, true)));
    foreach ($accounts as $account) {
        printf("%d\t%s\t%s\n", $account['id'], $account['username'], $account['role']);
    }

    if ($manifest === null) {
        $pdo->rollBack();
        echo "Kiểm kê hoàn tất. Cần tệp JSON xác nhận từng tài khoản để áp dụng.\n";
        exit;
    }

    if (!is_readable($manifest)) {
        throw new RuntimeException('Không đọc được tệp ánh xạ.');
    }
    $contents = file_get_contents($manifest);
    if (str_starts_with($contents, "\xEF\xBB\xBF")) {
        $contents = substr($contents, 3);
    }
    $mapping = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($mapping)) {
        throw new RuntimeException('Tệp ánh xạ JSON không hợp lệ.');
    }
    foreach ($accounts as $account) {
        $source = $account['role'];
        $target = $mapping[$source][$account['username']] ?? null;
        // "disable": giữ tài khoản và dữ liệu, gỡ vai trò cũ, tạm khóa đăng nhập để cấp đúng vai trò sau (không nâng quyền).
        if (!is_string($target) || (!isset(Role::LABELS[$target]) && $target !== 'disable')
            || ($source === 'training_dept' && !in_array($target, ['admin', 'disable'], true))) {
            throw new RuntimeException("Chưa xác nhận vai trò đích hợp lệ cho {$account['username']} ({$source}).");
        }
    }

    $saveRole = $pdo->prepare('INSERT INTO roles (name, display_name) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE display_name = VALUES(display_name)');
    foreach (Role::LABELS as $name => $label) {
        $saveRole->execute([$name, $label]);
    }
    $roleIds = $pdo->query('SELECT name, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
    $assign = $pdo->prepare('INSERT INTO user_roles (user_id, role_id, assigned_at) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE assigned_at = LEAST(assigned_at, VALUES(assigned_at))');
    $unlink = $pdo->prepare('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?');
    $disable = $pdo->prepare('UPDATE users SET status = 0 WHERE id = ?');
    foreach ($accounts as $account) {
        $source = $account['role'];
        $target = $mapping[$source][$account['username']];
        if ($target === 'disable') {
            $disable->execute([$account['id']]);
        } else {
            $assign->execute([$account['id'], $roleIds[$target], $account['assigned_at']]);
        }
        $unlink->execute([$account['id'], $roleIds[$source]]);
        printf("%s: %s -> %s\n", $account['username'], $source, $target === 'disable' ? 'tạm khóa, chờ cấp vai trò' : $target);
    }
    $remove = $pdo->prepare('DELETE FROM roles WHERE id = ?');
    foreach (array_keys($legacy) as $id) {
        $remove->execute([$id]);
    }
    $pdo->commit();
    printf("Đã chuyển %d liên kết vai trò.\n", count($accounts));
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
