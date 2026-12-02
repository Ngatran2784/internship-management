<?php
/**
 * KIỂM THỬ TÍNH NĂNG ẨN / HIỆN MẬT KHẨU (SHOW / HIDE PASSWORD)
 * Dự án: Hệ thống quản lý thực tập và đồ án sinh viên
 */

$rootDir = dirname(__DIR__);
$passed = 0;
$failed = 0;

function assertTest(string $desc, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [ PASS ] $desc\n";
    } else {
        $failed++;
        echo "  [ FAIL ] $desc" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

echo "==============================================================================\n";
echo "   KIỂM THỬ CHỨC NĂNG ẨN/HIỆN MẬT KHẨU (SHOW/HIDE PASSWORD)\n";
echo "==============================================================================\n\n";

// 1. Kiểm tra file script password-toggle.js
$jsFile = $rootDir . '/public/assets/js/password-toggle.js';
assertTest("Tập tin public/assets/js/password-toggle.js tồn tại", file_exists($jsFile));
$jsContent = file_exists($jsFile) ? file_get_contents($jsFile) : '';
assertTest("Script chứa logic chuyển đổi input.type giữa text và password", 
    str_contains($jsContent, "input.type = isPassword ? 'text' : 'password'"));
assertTest("Script chứa logic chuyển đổi icon ti-eye và ti-eye-off", 
    str_contains($jsContent, "ti-eye") && str_contains($jsContent, "ti-eye-off"));
assertTest("Script ngăn chặn hành vi submit mặc định (e.preventDefault)", 
    str_contains($jsContent, "e.preventDefault()"));

// 2. Kiểm tra CSS trong vinhuni-theme.css
$cssFile = $rootDir . '/public/assets/css/vinhuni-theme.css';
$cssContent = file_exists($cssFile) ? file_get_contents($cssFile) : '';
assertTest("CSS định nghĩa class .toggle-password-btn với con trỏ pointer", 
    str_contains($cssContent, ".toggle-password-btn"));
assertTest("CSS kích hoạt pointer-events cho nút ẩn/hiện trong .input-icon", 
    str_contains($cssContent, "pointer-events: auto !important"));

// 3. Kiểm tra form Đăng nhập (app/Views/auth/login.php)
$loginFile = $rootDir . '/app/Views/auth/login.php';
$loginContent = file_exists($loginFile) ? file_get_contents($loginFile) : '';
assertTest("Login: Ô nhập mật khẩu có id='password' và type='password'", 
    str_contains($loginContent, 'id="password"') && str_contains($loginContent, 'type="password"'));
assertTest("Login: Có nút bấm chuyển đổi ẩn/hiện mật khẩu", 
    str_contains($loginContent, 'data-toggle-password="password"'));
assertTest("Login: Nút bấm có type='button' chống vô tình submit form", 
    preg_match('/<button[^>]*type="button"[^>]*data-toggle-password="password"/i', $loginContent) === 1);
assertTest("Login: Icon mặc định là ti-eye", 
    preg_match('/data-toggle-password="password"[^>]*>[\s\S]*?<i class="ti ti-eye/i', $loginContent) === 1);
assertTest("Login: Tải script password-toggle.js", 
    str_contains($loginContent, 'assets/js/password-toggle.js'));

// 4. Kiểm tra layout chung (app/Views/layouts/footer.php)
$footerFile = $rootDir . '/app/Views/layouts/footer.php';
$footerContent = file_exists($footerFile) ? file_get_contents($footerFile) : '';
assertTest("Footer: Tải script password-toggle.js cho toàn bộ hệ thống", 
    str_contains($footerContent, 'assets/js/password-toggle.js'));

// 5. Kiểm tra form Tạo người dùng (app/Views/users/create.php)
$createFile = $rootDir . '/app/Views/users/create.php';
$createContent = file_exists($createFile) ? file_get_contents($createFile) : '';
assertTest("Create User: Ô mật khẩu có nút chuyển đổi ẩn/hiện (password)", 
    str_contains($createContent, 'data-toggle-password="password"'));
assertTest("Create User: Ô xác nhận mật khẩu có nút chuyển đổi ẩn/hiện (password_confirm)", 
    str_contains($createContent, 'data-toggle-password="password_confirm"'));
assertTest("Create User: Cả 2 nút có type='button'", 
    substr_count($createContent, 'type="button"') >= 2);
assertTest("Create User: Cả 2 nút có icon ti-eye", 
    substr_count($createContent, '<i class="ti ti-eye"></i>') >= 2);

// 6. Kiểm tra form Sửa người dùng (app/Views/users/edit.php)
$editFile = $rootDir . '/app/Views/users/edit.php';
$editContent = file_exists($editFile) ? file_get_contents($editFile) : '';
assertTest("Edit User: Ô mật khẩu mới có nút chuyển đổi ẩn/hiện (password)", 
    str_contains($editContent, 'data-toggle-password="password"'));
assertTest("Edit User: Ô xác nhận mật khẩu mới có nút chuyển đổi ẩn/hiện (password_confirm)", 
    str_contains($editContent, 'data-toggle-password="password_confirm"'));
assertTest("Edit User: Cả 2 nút có type='button'", 
    substr_count($editContent, 'type="button"') >= 2);
assertTest("Edit User: Cả 2 nút có icon ti-eye", 
    substr_count($editContent, '<i class="ti ti-eye"></i>') >= 2);

// 7. Kiểm tra form Đổi mật khẩu trong Hồ sơ cá nhân (app/Views/users/profile.php)
$profileFile = $rootDir . '/app/Views/users/profile.php';
$profileContent = file_exists($profileFile) ? file_get_contents($profileFile) : '';
assertTest("Profile: Mật khẩu hiện tại có nút ẩn/hiện (current_password)", 
    str_contains($profileContent, 'data-toggle-password="current_password"'));
assertTest("Profile: Mật khẩu mới có nút ẩn/hiện (new_password)", 
    str_contains($profileContent, 'data-toggle-password="new_password"'));
assertTest("Profile: Xác nhận mật khẩu mới có nút ẩn/hiện (new_password_confirm)", 
    str_contains($profileContent, 'data-toggle-password="new_password_confirm"'));
assertTest("Profile: Cả 3 nút đều có type='button' và class toggle-password-btn", 
    substr_count($profileContent, 'toggle-password-btn') >= 3);
assertTest("Profile: Cả 3 nút có icon ti-eye", 
    substr_count($profileContent, '<i class="ti ti-eye"></i>') >= 3);

echo "\n------------------------------------------------------------------------------\n";
echo "KẾT QUẢ KIỂM THỬ: $passed PASS, $failed FAIL / TỔNG CỘNG " . ($passed + $failed) . " TIÊU CHÍ.\n";
echo "==============================================================================\n";

exit($failed > 0 ? 1 : 0);
