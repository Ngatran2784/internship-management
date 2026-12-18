<?php
// Sidebar dùng chung cho mọi vai trò (bố cục theo bản Admin). Quyền xem từng mục vẫn do $visibleMenu trong sidebar.php quyết định;
// tệp này chỉ sắp xếp các mục đã được phép vào nhóm theo vai trò đang dùng.
$groupsByRole = [
    'admin' => [
        'Tổng quan' => ['/dashboard', '/profile'],
        'Quản lý đào tạo' => ['/users', '/academic-records', '/periods', '/periods/eligibility', '/topics', '/topics/pending', '/milestones'],
        'Nguyện vọng & phân công' => ['/assignments', '/assignments/my-students', '/wishes', '/assignments/my-result', '/project-matching'],
        'Thực tập doanh nghiệp' => ['/enterprises', '/positions', '/placements', '/applications', '/assignments/enterprise-students'],
        'Theo dõi & đánh giá' => ['/internship-logs', '/internship-reports', '/rubrics/reviewer-dossiers', '/rubrics', '/rubrics/results', '/rubrics/student-result', '/statistics'],
        'Quản trị hệ thống' => ['/admin/audit-logs', '/admin/settings'],
    ],
    'department_head' => [
        'Tổng quan' => ['/dashboard', '/profile'],
        'Đề tài' => ['/topics', '/topics/pending'],
        'Xét điều kiện' => ['/periods/eligibility'],
        'Nguyện vọng & phân công' => ['/assignments'],
        'Thực tập doanh nghiệp' => ['/enterprises', '/positions', '/placements', '/applications'],
        'Theo dõi & đánh giá' => ['/milestones', '/rubrics', '/rubrics/results', '/statistics'],
    ],
    'lecturer' => [
        'Cá nhân' => ['/dashboard', '/profile'],
        'Đề tài' => ['/topics', '/topics/create', '/project-matching'],
        'Hướng dẫn' => ['/assignments/my-students', '/milestones', '/internship-logs', '/internship-reports'],
        'Phản biện' => ['/rubrics/reviewer-dossiers'],
        'Tổng hợp' => ['/statistics'],
    ],
    'student' => [
        'Cá nhân' => ['/dashboard', '/profile'],
        'Học tập' => ['/my-academic', '/topics', '/wishes', '/project-matching', '/assignments/my-result', '/applications'],
        'Thực hiện' => ['/milestones', '/internship-logs', '/internship-reports'],
        'Kết quả' => ['/rubrics/student-result'],
    ],
    'enterprise' => [
        'Tổng quan' => ['/dashboard', '/profile'],
        'Thực tập' => ['/positions', '/applications', '/placements', '/assignments/enterprise-students'],
        'Theo dõi' => ['/milestones', '/internship-logs', '/internship-reports'],
        'Tổng hợp' => ['/statistics'],
    ],
];
$workspaces = [
    'admin' => ['Không gian quản trị', 'ti-shield-check'],
    'department_head' => ['Không gian bộ môn', 'ti-building-community'],
    'lecturer' => ['Không gian giảng viên', 'ti-presentation'],
    'student' => ['Không gian sinh viên', 'ti-school'],
    'enterprise' => ['Không gian doanh nghiệp', 'ti-building'],
];
$shellRole = isset($groupsByRole[$sidebarRole]) ? $sidebarRole : ($currentRoles[0] ?? 'student');
// Tài khoản nhiều vai trò: nhóm của vai trò đang dùng đứng trước, mục của vai trò khác ghép vào nhóm cùng tên hoặc thêm nhóm.
$roleOrder = array_values(array_unique(array_merge([$shellRole], array_intersect(array_keys($groupsByRole), $currentRoles))));
$groups = [];
$placed = [];
// Dùng tên biến riêng: file này được nạp trong phạm vi của view, $role rò ra ngoài sẽ làm sai biểu mẫu (mode) của trang gộp phân công.
foreach ($roleOrder as $orderedRole) {
    foreach ($groupsByRole[$orderedRole] ?? [] as $groupLabel => $paths) {
        foreach ($paths as $groupPath) {
            if (!isset($placed[$groupPath])) {
                $groups[$groupLabel][] = $groupPath;
                $placed[$groupPath] = true;
            }
        }
    }
}
$leftover = array_values(array_filter(array_column($visibleMenu, 0), static fn(string $href): bool => !isset($placed[$href])));
if ($leftover) {
    $groups['Khác'] = $leftover;
}
[$workspaceLabel, $workspaceIcon] = $workspaces[$shellRole] ?? ['Không gian làm việc', 'ti-id'];
// Dòng phụ cạnh logo: ngắt có chủ đích "QUẢN LÝ THỰC TẬP" / "& ĐỒ ÁN" khi buộc phải xuống dòng.
$brandParts = preg_split('/\s+(?=&)/u', trim((string)$siteName), 2) ?: [(string)$siteName];
?>
<aside class="ui-sidebar offcanvas-lg offcanvas-start" id="ui-sidebar" tabindex="-1" aria-label="Menu điều hướng" data-sidebar-root>
    <button class="ui-sidebar-close d-lg-none" type="button" data-bs-dismiss="offcanvas" data-bs-target="#ui-sidebar" aria-label="Đóng menu"><i class="ti ti-x" aria-hidden="true"></i></button>
    <a class="ui-brand" href="<?= $escape($baseUrl) ?>/dashboard">
        <img src="<?= $escape($baseUrl) ?>/assets/images/vinhuni-logo.png" width="44" height="44" alt="Logo Trường Đại học Vinh">
        <span class="ui-brand-copy"><strong>TRƯỜNG ĐẠI HỌC VINH</strong><small><?php foreach ($brandParts as $i => $part): ?><?= $i ? ' ' : '' ?><span><?= $escape($part) ?></span><?php endforeach; ?></small></span>
    </a>
    <div class="ui-workspace"><span class="ui-workspace-icon"><i class="ti <?= $escape($workspaceIcon) ?>" aria-hidden="true"></i></span><span><?= $escape($workspaceLabel) ?><small><?= $escape($sidebarRoleLabels[$shellRole] ?? 'Thành viên') ?></small></span></div>
    <nav class="ui-nav" aria-label="Điều hướng chính" tabindex="0" data-sidebar-scroll data-sidebar-scroll-key="<?= $escape($sidebarScrollKey) ?>">
        <?php foreach ($groups as $groupLabel => $paths): ?>
            <?php
            $items = [];
            foreach ($paths as $groupPath) {
                foreach ($visibleMenu as $item) {
                    if ($item[0] === $groupPath) {
                        $items[] = $item;
                    }
                }
            }
            ?>
            <?php if (!$items) continue; ?>
            <div class="ui-nav-group">
                <div class="ui-nav-heading"><?= $escape($groupLabel) ?></div>
                <?php foreach ($items as [$href, $label, $icon]): ?>
                <a class="ui-nav-link<?= $active === $href ? ' active' : '' ?>" href="<?= $escape($baseUrl . $href . ($menuQuery[$href] ?? '')) ?>" <?= $active === $href ? 'aria-current="page"' : '' ?> title="<?= $escape($label) ?>">
                    <i class="ti <?= $escape($icon) ?>" aria-hidden="true"></i><span><?= $escape($label) ?></span>
                    <?php if ($active === $href): ?><span class="ui-nav-dot" aria-hidden="true"></span><?php endif; ?>
                    <?php if (!empty($menuBadges[$href])): ?><span class="ui-nav-badge" aria-label="<?= (int)$menuBadges[$href] ?> cần xử lý"><?= (int)$menuBadges[$href] ?></span><?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>
    <div class="ui-sidebar-bottom"><span class="ui-status-dot"></span><span>Cổng thông tin đào tạo</span><i class="ti ti-school" aria-hidden="true"></i></div>
</aside>
