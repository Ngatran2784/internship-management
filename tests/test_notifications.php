<?php
declare(strict_types=1);

/**
 * Thông báo trong hệ thống: gửi theo sự kiện, đếm chưa đọc, phạm vi người nhận (không đọc/đánh dấu thông báo của người khác),
 * chỉ cho phép liên kết nội bộ. Mọi thay đổi nằm trong một giao dịch và được hoàn nguyên.
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_audit'
 *   & C:/xampp/php/php.exe tests/test_notifications.php
 */

use App\Core\Database;
use App\Models\Notification;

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

$pdo->beginTransaction();
try {
    $students = array_map('intval', $pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
        WHERE r.name = 'student' AND u.status = 1 ORDER BY u.id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN));
    [$a, $b] = $students;
    $baseA = Notification::unreadCount($a);
    $baseB = Notification::unreadCount($b);

    $sent = Notification::send([$a, $a, 0, -3], 'test', 'Tiêu đề <script>x</script>', 'Nội dung', '/assignments/my-result');
    $expect($sent === 1 && Notification::unreadCount($a) === $baseA + 1, 'Gửi: bỏ trùng và id không hợp lệ, tăng đúng 1 chưa đọc');
    $expect(Notification::unreadCount($b) === $baseB, 'Người khác không nhận thông báo không gửi cho họ');

    Notification::send([$a], 'test', 'Liên kết ngoài', null, 'https://evil.example/phish');
    Notification::send([$a], 'test', 'Liên kết giao thức tương đối', null, '//evil.example/phish');
    $links = array_column(array_slice(Notification::forUser($a), 0, 2), 'link');
    $expect($links === [null, null], 'Chỉ lưu liên kết nội bộ bắt đầu bằng "/" (chặn chuyển hướng ra ngoài)');

    $id = (int)Notification::forUser($a)[2]['id'];
    $expect(Notification::linkFor($b, $id) === null, 'Người khác không mở được thông báo của A (trả 404)');
    $expect(Notification::markRead($b, $id) === 0 && Notification::unreadCount($a) === $baseA + 3, 'Người khác không đánh dấu đã đọc thông báo của A');
    $expect(Notification::linkFor($a, $id) === '/assignments/my-result', 'Chủ thông báo mở đúng liên kết');
    $expect(Notification::markRead($a, $id) === 1 && Notification::unreadCount($a) === $baseA + 2, 'Đánh dấu một thông báo đã đọc');
    $expect(Notification::linkFor($a, (int)Notification::forUser($a)[0]['id']) === '/notifications', 'Thông báo không có liên kết mở về trang Thông báo');
    Notification::markRead($a);
    $expect(Notification::unreadCount($a) === 0, 'Đánh dấu tất cả đã đọc');
    $expect(count(Notification::forUser($a, true)) === 0 && count(Notification::forUser($a)) >= 3, 'Lọc chưa đọc / tất cả');

    // Người nhận theo vai trò và theo vị trí thực tập (đại diện đang hoạt động của doanh nghiệp).
    $heads = Notification::usersWithRole('department_head');
    $expect($heads !== [] && !array_diff($heads, array_map('intval', $pdo->query("SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id JOIN users u ON u.id = ur.user_id WHERE r.name = 'department_head' AND u.status = 1")->fetchAll(PDO::FETCH_COLUMN))),
        'usersWithRole chỉ trả tài khoản đang hoạt động đúng vai trò');
    $position = (int)$pdo->query('SELECT id FROM internship_positions ORDER BY id LIMIT 1')->fetchColumn();
    $reps = Notification::representativesOfPosition($position);
    $own = array_map('intval', $pdo->query("SELECT er.user_id FROM internship_positions ip JOIN enterprise_representatives er ON er.enterprise_id = ip.enterprise_id AND er.status = 'active' WHERE ip.id = $position")->fetchAll(PDO::FETCH_COLUMN));
    sort($reps); sort($own);
    $expect($reps === $own, 'Thông báo đơn ứng tuyển chỉ tới đại diện của đúng doanh nghiệp sở hữu vị trí');
} finally {
    $pdo->rollBack();
}

echo PHP_EOL . ($failed === 0 ? 'TẤT CẢ ĐẠT' : $failed . ' FAIL') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
