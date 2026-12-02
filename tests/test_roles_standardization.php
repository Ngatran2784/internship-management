<?php
/**
 * KIỂM THỬ CHUẨN HÓA 6 VAI TRÒ & XỬ LÝ TRÙNG LẶP DOANH NGHIỆP
 */

namespace App\Tests;

require_once dirname(__DIR__) . '/app/Core/Database.php';
require_once dirname(__DIR__) . '/app/Core/Controller.php';
require_once dirname(__DIR__) . '/app/Models/User.php';
require_once dirname(__DIR__) . '/app/Models/Role.php';
require_once dirname(__DIR__) . '/app/Controllers/AuthController.php';
require_once dirname(__DIR__) . '/app/Controllers/UserController.php';

use App\Core\Database;
use App\Models\User;
use App\Models\Role;
use App\Controllers\AuthController;
use App\Controllers\UserController;
use PDO;

$pass = 0;
$fail = 0;

function check(string $id, string $desc, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [ PASS ] $id: $desc\n";
    } else {
        $fail++;
        echo "  [ FAIL ] $id: $desc" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

echo "==============================================================================\n";
echo "   KIỂM THỬ CHUẨN HÓA VAI TRÒ HỆ THỐNG (ĐÚNG 6 VAI TRÒ CHUẨN)\n";
echo "==============================================================================\n\n";

$pdo = Database::getConnection();

// 1. Kiểm tra bảng roles trong CSDL
echo "--- 1. Kiểm tra cấu trúc & danh mục bảng roles ---\n";
$allRoles = Role::all();
$roleNames = array_column($allRoles, 'name');

check("ROLE-01", "Bảng roles có chính xác 6 vai trò", count($allRoles) === 6, "Thực tế: " . count($allRoles));
check("ROLE-02", "Vai trò thừa 'company' không còn tồn tại", !in_array('company', $roleNames, true));
check("ROLE-03", "Vai trò chuẩn 'enterprise' tồn tại trong roles", in_array('enterprise', $roleNames, true));

$expectedRoles = [
    'admin'           => 'Quản trị hệ thống',
    'training_dept'   => 'Phòng đào tạo',
    'department_head' => 'Trưởng bộ môn',
    'lecturer'        => 'Giảng viên',
    'student'         => 'Sinh viên',
    'enterprise'      => 'Doanh nghiệp',
];

foreach ($expectedRoles as $name => $displayName) {
    $found = Role::findByName($name);
    check("ROLE-EXIST-$name", "Vai trò '$name' tồn tại và có tên hiển thị hợp lệ", 
        $found !== null && !empty($found['display_name']));
}

$enterpriseRole = Role::findByName('enterprise');
check("ROLE-UTF8-01", "Vai trò 'enterprise' hiển thị tiếng Việt chuẩn (Doanh nghiệp)", 
    $enterpriseRole !== null && $enterpriseRole['display_name'] === 'Doanh nghiệp');
check("ROLE-UTF8-02", "Mô tả vai trò 'enterprise' không chứa ký tự '???'", 
    $enterpriseRole !== null && !str_contains($enterpriseRole['description'] ?? '', '???'));

// 2. Kiểm tra gán vai trò enterprise cho người dùng & bảo toàn tài khoản
echo "\n--- 2. Kiểm tra gán vai trò & bảo toàn tài khoản dn001 ---\n";
$dn001 = User::findByUsernameOrEmail('dn001');
check("USER-DN-01", "Tài khoản mẫu Doanh nghiệp 'dn001' tồn tại", $dn001 !== null);

if ($dn001) {
    $dnRoles = User::getRoles((int)$dn001['id']);
    check("USER-DN-02", "Tài khoản 'dn001' mang vai trò chuẩn 'enterprise'", 
        in_array('enterprise', $dnRoles, true) && !in_array('company', $dnRoles, true));
}

// 3. Kiểm thử tạo mới tài khoản và gán vai trò enterprise trong Transaction
echo "\n--- 3. Kiểm thử tạo mới user và gán vai trò enterprise ---\n";
$pdo->beginTransaction();
try {
    $testUsername = 'dn_test_' . time();
    $testEmail = $testUsername . '@company.vn';
    $newUserId = User::createWithRoles([
        'username' => $testUsername,
        'email' => $testEmail,
        'password' => 'TestPass@123',
        'full_name' => 'Công ty TNHH Phần mềm ABC',
        'phone' => '0988776655',
        'status' => 1
    ], [$enterpriseRole['id']]);

    check("CRUD-USER-01", "Tạo tài khoản mới và gán vai trò enterprise thành công", $newUserId > 0);

    $savedRoles = User::getRoles($newUserId);
    check("CRUD-USER-02", "Tài khoản mới lưu đúng vai trò enterprise", 
        count($savedRoles) === 1 && $savedRoles[0] === 'enterprise');

    // Kiểm tra đăng nhập với tài khoản vừa tạo
    AuthController::startSession();
    $loginRes = AuthController::attempt($testUsername, 'TestPass@123');
    check("AUTH-LOGIN-01", "Đăng nhập thành công với tài khoản Doanh nghiệp vừa tạo", ($loginRes['ok'] ?? false) === true);

    if (!empty($loginRes['user'])) {
        AuthController::signIn($loginRes['user']);
        check("AUTH-ROLE-01", "Session lưu đúng vai trò enterprise", AuthController::hasRole('enterprise'));
        check("AUTH-ROLE-02", "Session xác định primaryRole là enterprise", AuthController::primaryRole() === 'enterprise');
    }

    // Thử cập nhật đổi sang vai trò khác (ví dụ kiêm nhiệm thêm giảng viên)
    $lecturerRole = Role::findByName('lecturer');
    $updRes = User::update($newUserId, [
        'full_name' => 'Công ty ABC - Cập nhật',
        'email' => $testEmail,
        'phone' => '0988776655',
        'status' => 1
    ]);
    User::assignRoles($newUserId, [$enterpriseRole['id'], $lecturerRole['id']]);
    check("CRUD-USER-03", "Cập nhật gán đa vai trò (enterprise + lecturer) thành công", $updRes === true);

    $updatedRoles = User::getRoles($newUserId);
    check("CRUD-USER-04", "Tài khoản có đủ 2 vai trò enterprise và lecturer", 
        in_array('enterprise', $updatedRoles, true) && in_array('lecturer', $updatedRoles, true));

    // Lọc danh sách user theo vai trò enterprise
    $enterpriseUsers = User::all('enterprise');
    $foundInFilter = false;
    foreach ($enterpriseUsers as $eu) {
        if ((int)$eu['id'] === $newUserId) {
            $foundInFilter = true;
            break;
        }
    }
    check("FILTER-01", "Bộ lọc User::all('enterprise') tìm thấy tài khoản vừa tạo", $foundInFilter);

} finally {
    $pdo->rollBack();
    echo "\n(Đã ROLLBACK an toàn dữ liệu kiểm thử - CSDL sạch và nguyên vẹn)\n";
}

echo "==============================================================================\n";
echo "KẾT QUẢ KIỂM THỬ VAI TRÒ: $pass PASS, $fail FAIL / TỔNG SỐ " . ($pass + $fail) . " TIÊU CHÍ.\n";
echo "==============================================================================\n";
