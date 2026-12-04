<?php
declare(strict_types=1);

use App\Controllers\AuthController;

if (PHP_SAPI !== 'cli' || !getenv('INTERNSHIP_TEST_DB')) {
    exit(1);
}
require dirname(__DIR__) . '/public/index.php';
$ok = AuthController::attempt('sv001', 'Sv@12345')['ok'];
echo $ok ? "PASS đăng nhập tài khoản sinh viên mẫu\n" : "FAIL đăng nhập tài khoản sinh viên mẫu\n";
exit($ok ? 0 : 1);
