<?php
declare(strict_types=1);

use App\Models\User;

if (PHP_SAPI !== 'cli' || !getenv('INTERNSHIP_TEST_DB')) {
    exit(1);
}
require dirname(__DIR__) . '/public/index.php';
$student = User::findByUsernameOrEmail('sv001');
$ok = $student && in_array('student', User::getRoles((int)$student['id']), true);
echo $ok ? "PASS vai trò tài khoản sinh viên mẫu\n" : "FAIL vai trò tài khoản sinh viên mẫu\n";
exit($ok ? 0 : 1);
