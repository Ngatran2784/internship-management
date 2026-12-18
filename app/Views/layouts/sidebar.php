<?php
$currentRoles = $_SESSION['roles'] ?? ($currentRoles ?? []);
$escape = static fn (mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$menu = [
    ['/dashboard', 'Bảng điều khiển', 'ti-dashboard', []],
    ['/profile', 'Hồ sơ cá nhân', 'ti-user', []],
    ['/users', 'Quản lý người dùng', 'ti-users', ['admin']],
    ['/periods', 'Đợt thực tập & đồ án', 'ti-calendar', ['admin']],
    ['/academic-records', 'Dữ liệu học vụ', 'ti-school', ['admin']],
    ['/periods/eligibility', 'Xét điều kiện tham gia', 'ti-user-check', ['admin', 'department_head']],
    ['/topics', 'Danh sách đề tài', 'ti-books', ['admin', 'department_head', 'lecturer', 'student']],
    ['/topics/create', 'Đề xuất đề tài', 'ti-file-plus', ['lecturer']],
    ['/topics/pending', 'Đề tài chờ duyệt', 'ti-checklist', ['department_head']],
    ['/assignments', 'Phân công đề tài', 'ti-list-check', ['department_head', 'admin']],
    ['/assignments/my-students', 'Sinh viên được giao', 'ti-school', ['lecturer']],
    ['/rubrics/reviewer-dossiers', 'Hồ sơ phản biện', 'ti-clipboard-check', ['lecturer']],
    ['/rubrics', 'Bộ tiêu chí đánh giá', 'ti-list-details', ['admin', 'department_head']],
    ['/rubrics/results', 'Quản lý kết quả đánh giá', 'ti-report-analytics', ['admin', 'department_head']],
    ['/rubrics/student-result', 'Kết quả đánh giá', 'ti-certificate', ['student']],
    ['/enterprises', 'Quản lý doanh nghiệp', 'ti-building-skyscraper', ['admin', 'department_head']],
    ['/positions', 'Vị trí thực tập', 'ti-briefcase', ['admin', 'department_head', 'enterprise']],
    ['/placements', 'Tiếp nhận sinh viên', 'ti-user-check', ['admin', 'department_head', 'enterprise']],
    ['/applications', 'Ứng tuyển vị trí thực tập', 'ti-send', ['student', 'enterprise', 'admin', 'department_head']],
    ['/assignments/enterprise-students', 'Sinh viên tại doanh nghiệp', 'ti-building', ['enterprise']],
    ['/my-academic', 'Học vụ & điều kiện tham gia', 'ti-school', ['student']],
    ['/wishes', 'Đăng ký nguyện vọng', 'ti-list-numbers', ['student']],
    ['/assignments/my-result', 'Kết quả phân công', 'ti-award', ['student']],
    // Trưởng bộ môn/Quản trị viên xem đồ án trong "Phân công đề tài"; mục này chỉ còn chức năng riêng của SV/GV.
    ['/project-matching', 'Đăng ký đồ án', 'ti-school', ['student', 'lecturer']],
    ['/milestones', 'Mốc tiến độ', 'ti-flag', ['admin', 'department_head', 'lecturer', 'enterprise', 'student']],
    ['/internship-logs', 'Nhật ký', 'ti-notebook', ['lecturer', 'enterprise', 'student', 'admin']],
    ['/internship-reports', 'Báo cáo và đánh giá', 'ti-file-description', ['lecturer', 'enterprise', 'student', 'admin']],
    // Giảng viên và doanh nghiệp nhận xét báo cáo trong trang "Báo cáo" (tab Cần nhận xét); không còn mục riêng.
    ['/statistics', 'Thống kê', 'ti-chart-bar', ['admin', 'department_head', 'lecturer', 'enterprise']],
];
$menu[] = ['/admin/audit-logs', 'Nhật ký hệ thống', 'ti-history', ['admin']];
$menu[] = ['/admin/settings', 'Cấu hình hệ thống', 'ti-settings', ['admin']];
$navigationLabels = require __DIR__ . '/navigation_labels.php';
$menu = array_map(static function (array $item) use ($navigationLabels): array {
    $item[1] = $navigationLabels[$item[0]] ?? $item[1];
    return $item;
}, $menu);
$siteName = $sidebarSiteName ?? 'QUẢN LÝ THỰC TẬP & ĐỒ ÁN';
// Liên kết kèm chế độ vai trò khi một tài khoản có nhiều vai trò (chế độ chỉ nhận vai trò tài khoản thực có).
$menuQuery = [];
if (in_array('lecturer', $currentRoles, true) && in_array('department_head', $currentRoles, true)
    && !in_array('student', $currentRoles, true)) {
    $menuQuery['/project-matching'] = '?mode=lecturer';
}
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = parse_url($baseUrl ?? '', PHP_URL_PATH) ?: '';
if ($basePath && str_starts_with($path, $basePath . '/')) {
    $path = substr($path, strlen($basePath));
}
$path = preg_replace('~^/index\.php(?=/|$)~', '', $path);
$path = str_replace(
    ['/assignments/supervisor-students', '/assignments/result', '/rubrics/supervisor'],
    ['/assignments/my-students', '/assignments/my-result', '/assignments/my-students'],
    $path
);
// Không còn mục riêng "Báo cáo cần nhận xét": mọi trang /report-reviews* đánh dấu mục "Báo cáo".
if (str_starts_with($path, '/report-reviews')) {
    $path = '/internship-reports';
}
if ($path === '/rubrics/enterprise') {
    $path = '/assignments/enterprise-students';
}
if ($path === '/rubrics/reviewer') {
    $path = '/rubrics/reviewer-dossiers';
}
if ($path === '/assignments/progress' && !array_intersect(['admin', 'department_head'], $currentRoles)) {
    $path = in_array('lecturer', $currentRoles, true) ? '/assignments/my-students' : '/assignments/enterprise-students';
}
$visibleMenu = array_filter($menu, static fn (array $item): bool => !$item[3] || (bool)array_intersect($item[3], $currentRoles));
$active = '';
foreach ($visibleMenu as [$href]) {
    if (($path === $href || str_starts_with($path, $href . '/')) && strlen($href) > strlen($active)) {
        $active = $href;
    }
}
$sidebarRoles = $currentRoles;
sort($sidebarRoles, SORT_STRING);
$sidebarRole = isset($primaryRole) && in_array($primaryRole, $currentRoles, true)
    ? $primaryRole : ($currentRoles[0] ?? 'unknown');
if (is_string($_GET['mode'] ?? null) && in_array($_GET['mode'], $currentRoles, true)) {
    $sidebarRole = $_GET['mode'];
}
$sidebarScrollKey = 'internship.sidebar.v1:' . ($baseUrl ?? '') . ':user:' . (int)($_SESSION['user_id'] ?? 0)
    . ':roles:' . implode(',', $sidebarRoles) . ':mode:' . $sidebarRole;
$sidebarRoleLabels = ['admin' => 'Quản trị viên', 'department_head' => 'Trưởng bộ môn',
    'lecturer' => 'Giảng viên', 'student' => 'Sinh viên', 'enterprise' => 'Đại diện doanh nghiệp'];
// Số báo cáo cần nhận xét (nhiệm vụ của chính tài khoản: GVHD hoặc doanh nghiệp, phân công đã công bố) cạnh mục "Báo cáo".
$menuBadges = $menuBadges ?? [];
$badgeRoles = array_values(array_intersect(['lecturer', 'enterprise'], $currentRoles));
if ($badgeRoles) {
    try {
        $needed = [];
        foreach ($badgeRoles as $badgeRole) {
            // Controller có thể đã tính sẵn danh sách này cho cùng tài khoản trong request hiện tại.
            $badgeTasks = $reviewTasksByRole[$badgeRole]
                ?? \App\Models\InternshipReport::reviewTasks((int)\App\Controllers\AuthController::id(), $badgeRole);
            foreach ($badgeTasks as $r) {
                if ($r['review_task'] === 'needed') {
                    $needed[(int)$r['id']] = true;
                }
            }
        }
        $menuBadges['/internship-reports'] = count($needed);
    } catch (\Throwable $e) {
        error_log('Sidebar badge error: ' . $e->getMessage());
    }
}
if (!empty($useAppShell) || in_array('admin', $currentRoles, true)) {
    require __DIR__ . '/admin_sidebar.php';
    require __DIR__ . '/sidebar_state.php';
    return;
}
?>
<aside class="navbar navbar-vertical navbar-expand-lg app-sidebar" data-bs-theme="dark" data-sidebar-root>
    <div class="container-fluid">
        <!-- Logo và Tên trường Đại học Vinh -->
        <div class="navbar-brand navbar-brand-autodark px-3 py-3 text-start">
            <a href="<?= $escape($baseUrl) ?>/dashboard" class="d-flex align-items-center text-decoration-none text-reset">
                <img src="<?= $escape($baseUrl) ?>/assets/images/vinhuni-logo.png"
                     alt="Logo Trường Đại học Vinh"
                     class="vinhuni-logo-sidebar me-2 flex-shrink-0"
                     width="44" height="44">
                <span class="app-brand-title text-white text-truncate">
                    <span class="d-block fw-bold text-uppercase brand-text-school">TRƯỜNG ĐẠI HỌC VINH</span>
                    <small class="brand-text-system d-block text-uppercase"><?= $escape($siteName) ?></small>
                </span>
            </a>
        </div>

        <!-- Nút đóng/mở trên màn hình di động -->
        <button class="navbar-toggler d-lg-none me-3" type="button" data-bs-toggle="collapse"
                data-bs-target="#sidebar-menu" aria-controls="sidebar-menu"
                aria-expanded="false" aria-label="Mở hoặc đóng menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="sidebar-menu">
            <div class="sidebar-role"><i class="ti ti-id" aria-hidden="true"></i><span><?= $escape($sidebarRoleLabels[$sidebarRole] ?? 'Thành viên') ?></span></div>
            <nav aria-label="Điều hướng chính" class="w-100 sidebar-menu-scroll" tabindex="0" data-sidebar-scroll data-sidebar-scroll-key="<?= $escape($sidebarScrollKey) ?>">
                <ul class="navbar-nav pt-lg-2">

                    <?php foreach ($visibleMenu as [$href, $label, $icon]): ?>
                        <?php if ($href === '/admin/audit-logs'): ?>
                            <li class="nav-item"><span class="nav-link-title d-block px-3 pt-3 pb-1 small">Quản trị hệ thống</span></li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link<?= $active === $href ? ' active' : '' ?>" href="<?= $escape($baseUrl . $href . ($menuQuery[$href] ?? '')) ?>" <?= $active === $href ? 'aria-current="page"' : '' ?>>
                                <span class="nav-link-icon"><i class="ti <?= $escape($icon) ?> fs-2"></i></span>
                                <span class="nav-link-title"><?= $escape($label) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
            <div class="sidebar-fixed-footer"><i class="ti ti-school" aria-hidden="true"></i>Cổng thông tin đào tạo</div>
        </div>
    </div>
</aside>
<?php require __DIR__ . '/sidebar_state.php'; ?>
