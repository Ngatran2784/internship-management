<?php
/**
 * Test kiểm thử giao diện các trang xác thực (Login, Forgot, Reset)
 */

$urls = [
    'login'           => 'http://localhost/CNPM/internship-management/public/login',
    'forgot-password' => 'http://localhost/CNPM/internship-management/public/forgot-password',
    'reset-password'  => 'http://localhost/CNPM/internship-management/public/reset-password',
];

$allPassed = true;

foreach ($urls as $name => $url) {
    $ctx = stream_context_create(['http' => ['timeout' => 5]]);
    $html = @file_get_contents($url, false, $ctx);
    if ($html === false) {
        echo "[ FAIL ] Không thể kết nối tới $url" . PHP_EOL;
        $allPassed = false;
        continue;
    }

    echo "=== KIỂM THỬ TRANG: $name ===" . PHP_EOL;
    $checks = [
        'Sử dụng class vinhuni-logo-auth riêng biệt' => str_contains($html, 'vinhuni-logo-auth'),
        'Thuộc tính width=96 height=96 trên logo'   => str_contains($html, 'width="96" height="96"'),
        'Có khối auth-brand căn giữa'                => str_contains($html, 'auth-brand'),
        'Hiển thị tên trường TRƯỜNG ĐẠI HỌC VINH'    => str_contains($html, 'TRƯỜNG ĐẠI HỌC VINH'),
        'Hiển thị tên hệ thống'                       => str_contains($html, 'HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN'),
        'Sử dụng bố cục auth-page'                   => str_contains($html, 'auth-page'),
        'Sử dụng auth-card'                          => str_contains($html, 'auth-card'),
    ];

    foreach ($checks as $desc => $ok) {
        if ($ok) {
            echo "  [ PASS ] $desc" . PHP_EOL;
        } else {
            echo "  [ FAIL ] $desc" . PHP_EOL;
            $allPassed = false;
        }
    }
}

// Kiểm tra CSS vinhuni-theme.css
$css = file_get_contents(dirname(__DIR__) . '/public/assets/css/vinhuni-theme.css');
echo "=== KIỂM THỬ CSS VINHUNI-THEME ===" . PHP_EOL;
$cssChecks = [
    'vinhuni-logo-auth width: 96px'     => str_contains($css, 'width: 96px !important'),
    'vinhuni-logo-auth height: 96px'    => str_contains($css, 'height: 96px !important'),
    'vinhuni-logo-auth object-fit: contain' => str_contains($css, 'object-fit: contain !important'),
    'vinhuni-logo-sidebar width: 44px'  => str_contains($css, 'width: 44px !important'),
    'vinhuni-logo-sidebar height: 44px' => str_contains($css, 'height: 44px !important'),
    'Có quy tắc .auth-page'              => str_contains($css, '.auth-page'),
    'Có quy tắc .auth-brand'             => str_contains($css, '.auth-brand'),
    'Có quy tắc .auth-card'              => str_contains($css, '.auth-card'),
];

foreach ($cssChecks as $desc => $ok) {
    if ($ok) {
        echo "  [ PASS ] $desc" . PHP_EOL;
    } else {
        echo "  [ FAIL ] $desc" . PHP_EOL;
        $allPassed = false;
    }
}

exit($allPassed ? 0 : 1);
