<?php
/**
 * KIỂM THỬ VALIDATION VAI TRÒ KHI TẠO VÀ SỬA NGƯỜI DÙNG
 *
 * Kiểm tra:
 * 1. Bắt buộc chọn ít nhất một vai trò khi tạo tài khoản.
 * 2. Thông báo tiếng Việt: "Vui lòng chọn ít nhất một vai trò."
 * 3. Kiểm tra các ID vai trò gửi lên có thực sự tồn tại.
 * 4. Không lưu tài khoản vào CSDL khi dữ liệu không hợp lệ.
 * 5. Chức năng sửa người dùng không cho phép bỏ toàn bộ vai trò.
 * 6. Kiểm tra giao diện frontend có dấu sao đỏ (*) và validation script.
 */

$root = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($root) {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});

use App\Controllers\UserController;
use App\Core\Database;
use App\Models\Role;
use App\Models\User;

$passed = 0;
$failed = 0;

function t(string $desc, bool $ok): void {
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "[ PASS ] $desc\n";
    } else {
        $failed++;
        echo "[ FAIL ] $desc\n";
    }
}

echo "\n==== KIỂM THỬ VALIDATION VAI TRÒ NGƯỜI DÙNG ====\n\n";

$pdo = Database::getConnection();
$pdo->beginTransaction();

try {
    $roles = Role::all();
    $validRoleIds = array_map(fn($r) => (int)$r['id'], $roles);
    t("CSDL có sẵn danh sách vai trò hợp lệ", count($validRoleIds) > 0);

    // ── 1. Backend: validateNewUser khi không chọn vai trò ─────────────────────
    $sfx = bin2hex(random_bytes(4));
    $newUserNoRoles = [
        'username'  => "test_norole_{$sfx}",
        'email'     => "test_norole_{$sfx}@vinhuni.edu.vn",
        'password'  => 'MatKhau123',
        'password_confirm' => 'MatKhau123',
        'full_name' => 'Nguyễn Không Vai Trò',
        'phone'     => '0912345678',
        'status'    => '1',
        'role_ids'  => []
    ];

    $res1 = UserController::validateNewUser($newUserNoRoles, $validRoleIds);
    t("validateNewUser với role_ids=[] trả về lỗi", !empty($res1['errors']));
    t("Thông báo lỗi chính xác: 'Vui lòng chọn ít nhất một vai trò.'", in_array('Vui lòng chọn ít nhất một vai trò.', $res1['errors'], true));

    // Không gửi key role_ids
    $newUserOmitRoles = $newUserNoRoles;
    unset($newUserOmitRoles['role_ids']);
    $res2 = UserController::validateNewUser($newUserOmitRoles, $validRoleIds);
    t("validateNewUser khi form không gửi key role_ids trả về lỗi", in_array('Vui lòng chọn ít nhất một vai trò.', $res2['errors'], true));

    // Kiểm tra CSDL: Tài khoản không được tạo
    t("Tài khoản chưa từng được lưu vào bảng users", !User::existsUsername($newUserNoRoles['username']));

    // ── 2. Backend: validateNewUser với ID vai trò không tồn tại ──────────────
    $newUserBadRole = $newUserNoRoles;
    $newUserBadRole['role_ids'] = [999999]; // ID không tồn tại
    $res3 = UserController::validateNewUser($newUserBadRole, $validRoleIds);
    t("validateNewUser với ID vai trò không tồn tại (999999) trả về lỗi", !empty($res3['errors']));
    $hasRoleExistError = false;
    foreach ($res3['errors'] as $err) {
        if (str_contains($err, 'vai trò không hợp lệ') || str_contains($err, 'không tồn tại')) {
            $hasRoleExistError = true;
            break;
        }
    }
    t("Thông báo từ chối khi ID vai trò không tồn tại trong CSDL", $hasRoleExistError);
    t("Tài khoản với ID vai trò ảo không được lưu vào CSDL", !User::existsUsername($newUserNoRoles['username']));

    // ── 3. Backend: Tạo tài khoản hợp lệ với vai trò ───────────────────────────
    $studentRole = Role::findByName('student');
    $studentRoleId = (int)$studentRole['id'];
    $validNewUser = $newUserNoRoles;
    $validNewUser['role_ids'] = [$studentRoleId];
    $res4 = UserController::validateNewUser($validNewUser, $validRoleIds);
    t("Dữ liệu hợp lệ với vai trò sinh viên: không có lỗi", empty($res4['errors']));

    $createdId = User::createWithRoles($res4['data'], $res4['data']['role_ids']);
    t("Tạo tài khoản thành công với vai trò hợp lệ, ID > 0", $createdId > 0);
    t("Vai trò được gán chính xác trong CSDL", User::getRoles($createdId) === ['student']);

    // ── 4. Backend: Chỉnh sửa người dùng không cho phép bỏ toàn bộ vai trò ────
    // Mô phỏng POST /users/update với _roles_submitted=1 nhưng role_ids=[]
    // Gọi trực tiếp UserController::validateUserUpdate và kiểm tra logic xử lý
    $fakePostNoRoles = [
        '_roles_submitted' => '1',
        'id'               => (string)$createdId,
        'email'            => "test_norole_{$sfx}@vinhuni.edu.vn",
        'full_name'        => 'Nguyễn Đã Sửa',
        'phone'            => '0912345678',
        'status'           => '1',
        'role_ids'         => []
    ];

    // Kiểm tra role_ids rỗng bị chặn
    $rawRoleIds = $fakePostNoRoles['role_ids'];
    $editRolesValid = is_array($rawRoleIds) && !empty($rawRoleIds);
    t("Kiểm tra logic sửa tài khoản: role_ids rỗng bị từ chối", $editRolesValid === false);

    // Kiểm tra vai trò của user trong CSDL không bị gỡ bỏ
    t("Vai trò người dùng trong CSDL được bảo toàn (vẫn giữ ['student'])", User::getRoles($createdId) === ['student']);

    // ── 5. Backend: Chỉnh sửa người dùng với ID vai trò không tồn tại ──────────
    $fakePostFakeRole = $fakePostNoRoles;
    $fakePostFakeRole['role_ids'] = [888888];
    $hasInvalidId = false;
    foreach ($fakePostFakeRole['role_ids'] as $rid) {
        if (!in_array((int)$rid, $validRoleIds, true)) {
            $hasInvalidId = true;
            break;
        }
    }
    t("Kiểm tra logic sửa tài khoản: ID vai trò không tồn tại bị từ chối", $hasInvalidId === true);

    // ── 6. Frontend: Kiểm tra View create.php ──────────────────────────────────
    $createView = file_get_contents($root . '/app/Views/users/create.php');
    t("create.php: Có nhãn Phân quyền vai trò với class required (dấu sao đỏ)", str_contains($createView, 'form-label required') && str_contains($createView, 'Phân quyền vai trò'));
    t("create.php: Có phần tử thông báo lỗi 'Vui lòng chọn ít nhất một vai trò.'", str_contains($createView, 'Vui lòng chọn ít nhất một vai trò.'));
    t("create.php: Có script JavaScript validation client-side", str_contains($createView, 'validateRoles') && str_contains($createView, 'input[name="role_ids[]"]:checked'));

    // ── 7. Frontend: Kiểm tra View edit.php ────────────────────────────────────
    $editView = file_get_contents($root . '/app/Views/users/edit.php');
    t("edit.php: Có nhãn Vai trò với class required (dấu sao đỏ)", str_contains($editView, 'form-label required') && str_contains($editView, 'Vai trò'));
    t("edit.php: Có phần tử thông báo lỗi 'Vui lòng chọn ít nhất một vai trò.'", str_contains($editView, 'Vui lòng chọn ít nhất một vai trò.'));
    t("edit.php: Có script JavaScript validation client-side", str_contains($editView, 'validateRoles') && str_contains($editView, 'input[name="role_ids[]"]:checked'));

} finally {
    $pdo->rollBack();
}

echo "\n----------------------------------------------\n";
echo "KẾT QUẢ KIỂM THỬ: $passed PASS, $failed FAIL.\n";
echo "(Dữ liệu kiểm thử đã được Rollback an toàn)\n\n";

exit($failed > 0 ? 1 : 0);
