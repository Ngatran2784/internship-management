<?php
declare(strict_types=1);

$baseUrl = '/CNPM/internship-management/public';
$escapedBase = htmlspecialchars($baseUrl);
$passed = 0;
$failed = 0;

function checkSidebar(string $name, bool $ok): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
}

$routes = [
    'admin' => ['/users', '/periods', '/milestones', '/admin/audit-logs', '/admin/settings'],
    'department_head' => ['/topics/pending', '/assignments'],
    // "Báo cáo cần nhận xét" là tab trong mục Báo cáo (/internship-reports?tab=review).
    'lecturer' => ['/topics/create', '/assignments/my-students', '/internship-reports'],
    'student' => ['/wishes', '/assignments/my-result', '/internship-reports'],
    // Doanh nghiệp: "Báo cáo cần nhận xét" nằm trong tab của mục Báo cáo (/internship-reports?tab=review).
    'enterprise' => ['/topics/create', '/assignments/enterprise-students', '/internship-reports'],
];

foreach ([...array_map(static fn(string $role): array => [$role], array_keys($routes)), ['department_head', 'lecturer']] as $roles) {
    $label = implode('+', $roles);
    $_SESSION['roles'] = $roles;
    $_SERVER['REQUEST_URI'] = $baseUrl . $routes[$roles[0]][0];
    ob_start();
    require dirname(__DIR__) . '/app/Views/layouts/sidebar.php';
    $html = ob_get_clean();
    preg_match_all('/href="([^"]+)"/', $html, $links);
    $expected = [];
    foreach ($roles as $role) {
        $expected = array_merge($expected, $routes[$role]);
    }
    foreach (array_unique($expected) as $path) {
        checkSidebar("$label thấy $path", in_array($escapedBase . $path, $links[1], true));
    }
    checkSidebar("$label có duy nhất một mục đang chọn", substr_count($html, 'aria-current="page"') === 1);
    $navigationLinks = array_filter($links[1], static fn(string $link): bool => $link !== $escapedBase . '/dashboard');
    checkSidebar("$label không có mục trùng", count($navigationLinks) === count(array_unique($navigationLinks)));
    $restricted = [
        '/users' => 'admin',
        '/admin/audit-logs' => 'admin',
        '/admin/settings' => 'admin',
        '/topics/pending' => 'department_head',
        '/wishes' => 'student',
    ];
    foreach ($restricted as $path => $required) {
        if (!in_array($required, $roles, true)) {
            checkSidebar("$label không thấy $path", !in_array($escapedBase . $path, $links[1], true));
        }
    }
}

$_SESSION['roles'] = ['admin'];
$sidebarSiteName = 'Cổng quản lý & đào tạo';
foreach (['/admin/audit-logs?q=period&page=2', '/admin/settings?return=dashboard'] as $request) {
    $_SERVER['REQUEST_URI'] = $baseUrl . $request;
    ob_start();
    require dirname(__DIR__) . '/app/Views/layouts/sidebar.php';
    $html = ob_get_clean();
    $href = $escapedBase . parse_url($request, PHP_URL_PATH);
    checkSidebar("active theo đường dẫn $request", str_contains($html, 'href="' . $href . '" aria-current="page"')
        && substr_count($html, 'aria-current="page"') === 1);
    // Dòng phụ được tách thành hai cụm không ngắt dòng trước dấu "&"; vẫn phải escape ký tự.
    checkSidebar('hiển thị tên đã cấu hình và escape ký tự', str_contains($html, '<span>Cổng quản lý</span> <span>&amp; đào tạo</span>'));
    checkSidebar('nhóm quản trị ở cuối, sau Mốc tiến độ', preg_match(
        '~Mốc tiến độ.*Quản trị hệ thống.*Nhật ký hệ thống.*Cấu hình hệ thống(?!.*nav-link-icon)~s', $html
    ) === 1);
}
echo "$passed PASS, $failed FAIL\n";
exit($failed ? 1 : 0);
