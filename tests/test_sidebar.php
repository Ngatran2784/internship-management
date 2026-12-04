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
    'admin' => ['/users', '/periods', '/milestones'],
    'department_head' => ['/topics/pending', '/assignments'],
    'lecturer' => ['/topics/create', '/assignments/my-students', '/report-reviews'],
    'student' => ['/wishes', '/assignments/my-result', '/internship-reports'],
    'enterprise' => ['/topics/create', '/assignments/enterprise-students', '/report-reviews'],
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
    foreach (['/users' => 'admin', '/topics/pending' => 'department_head', '/wishes' => 'student'] as $path => $required) {
        if (!in_array($required, $roles, true)) {
            checkSidebar("$label không thấy $path", !in_array($escapedBase . $path, $links[1], true));
        }
    }
}
echo "$passed PASS, $failed FAIL\n";
exit($failed ? 1 : 0);
