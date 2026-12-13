<?php
/**
 * KIỂM THỬ HỒI QUY: VAI TRÒ CŨ KHÔNG ĐƯỢC TRỞ LẠI NHƯ MỘT VAI TRÒ HOẠT ĐỘNG
 *
 * Chạy trên CSDL kiểm thử cách ly (INTERNSHIP_TEST_DB), mọi thay đổi được hoàn tác.
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
 *   & C:\xampp\php\php.exe tests/test_role_cleanup.php
 */

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (strncmp($class, 'App\\', 4) === 0 && is_file($file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php')) {
        require $file;
    }
});

use App\Core\Database;
use App\Models\Role;
use App\Models\User;

if (PHP_SAPI !== 'cli' || !getenv('INTERNSHIP_TEST_DB')) {
    fwrite(STDERR, "Cần đặt INTERNSHIP_TEST_DB trỏ tới CSDL kiểm thử riêng.\n");
    exit(2);
}

$passed = $failed = 0;
function check(string $label, bool $ok): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[ PASS ] ' : '[ FAIL ] ') . $label . "\n";
}

$pdo = Database::getConnection();
check('Chạy ở chế độ kiểm thử, không phải CSDL chính', Database::isTestMode());
$pdo->beginTransaction();

try {
    check('Role::LABELS có đúng 5 vai trò', count(Role::LABELS) === 5
        && array_keys(Role::LABELS) === ['admin', 'department_head', 'lecturer', 'enterprise', 'student']);
    check('Nhãn admin và enterprise chuẩn hóa', Role::label('admin') === 'Quản trị viên'
        && Role::label('enterprise') === 'Đại diện doanh nghiệp' && Role::label('training_dept') === null);

    // Mô phỏng CSDL cũ: một vai trò cũ và một tài khoản chỉ mang vai trò đó.
    $pdo->exec("INSERT INTO roles (name, display_name) VALUES ('training_dept', 'Phòng đào tạo')");
    $legacyRoleId = (int)$pdo->lastInsertId();
    $suffix = bin2hex(random_bytes(3));
    $legacyUser = User::create(['username' => "legacy_$suffix", 'email' => "legacy_$suffix@example.test",
        'password' => 'Legacy@12345', 'full_name' => 'Tài khoản vai trò cũ']);
    $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$legacyUser, $legacyRoleId]);

    check('Role::all() không trả vai trò cũ', !in_array('training_dept', array_column(Role::all(), 'name'), true)
        && count(Role::all()) === 5);
    check('Role::findByName không trả vai trò cũ', Role::findByName('training_dept') === null);
    check('User::getRoles bỏ vai trò cũ', User::getRoles($legacyUser) === []);

    $list = array_values(array_filter(User::all(), static fn(array $u): bool => (int)$u['id'] === $legacyUser));
    check('Tài khoản vai trò cũ vẫn hiện trong danh sách để Admin xử lý',
        count($list) === 1 && $list[0]['roles'] === [] && $list[0]['has_valid_role'] === false);
    check('Bộ lọc theo vai trò cũ không khớp tài khoản nào', User::all('training_dept') === []);

    $before = User::statusCounts();
    check('Đếm tài khoản chưa có vai trò hợp lệ gồm tài khoản vai trò cũ', $before['no_valid_role'] >= 1);
    check('total = active + locked', $before['total'] === $before['active'] + $before['locked']);
    check('Đếm theo vai trò bỏ qua mã cũ', array_keys(User::countsByRoles(['admin', 'training_dept'])) === ['admin']);

    $threw = false;
    try {
        User::assignRoles($legacyUser, [$legacyRoleId]);
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    check('User::assignRoles từ chối ID vai trò cũ', $threw);

    $admin = Role::findByName('admin');
    User::assignRoles($legacyUser, [(int)$admin['id']]);
    check('Gán vai trò hợp lệ thay thế liên kết cũ', User::getRoles($legacyUser) === ['admin']
        && (int)$pdo->query("SELECT COUNT(*) FROM user_roles WHERE user_id = $legacyUser AND role_id = $legacyRoleId")->fetchColumn() === 0);

    $multi = User::create(['username' => "multi_$suffix", 'email' => "multi_$suffix@example.test",
        'password' => 'Multi@12345', 'full_name' => 'Tài khoản kiêm nhiệm']);
    User::assignRoles($multi, [(int)$admin['id'], (int)Role::findByName('student')['id']]);
    $after = User::statusCounts();
    check('Tài khoản kiêm nhiệm được đếm một lần ở tổng và vào multi_role',
        $after['total'] === $before['total'] + 1 && $after['multi_role'] === $before['multi_role'] + 1);
} finally {
    $pdo->rollBack();
}

echo "\n$passed PASS, $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
