<?php
$pageTitle = 'Tổng quan hệ thống';
$pageHeading = 'Tổng quan hệ thống';
$pageDescription = 'Thông tin tổng hợp về người dùng, đợt thực tập và đồ án sinh viên.';
$activePage = 'dashboard';
require dirname(__DIR__) . '/layouts/header.php';
$admin = $roleData['admin'] ?? [];
$periodRows = $activePeriods ?? [];
$stats = [
    ['Tổng tài khoản', (int)($admin['total_users'] ?? 0), 'ti-users', 'blue', 'Tài khoản trong hệ thống'],
    ['Đợt đang mở', count($periodRows), 'ti-calendar-event', 'green', 'Thực tập & đồ án'],
    ['Đề tài đã duyệt', array_sum($approvedTopicCounts ?? []), 'ti-file-check', 'amber', 'Đã được phê duyệt'],
    ['Sinh viên', (int)($admin['count_students'] ?? 0), 'ti-school', 'violet', 'Tài khoản có vai trò sinh viên'],
];
$recentActivity = $admin['recent_activity'] ?? [];
?>
<div class="container-xl ui-dashboard">
    <div class="ui-overview-toolbar">
        <form class="ui-period-filter" method="get" action="<?= $escape($baseUrl) ?>/dashboard">
            <label for="period_select">Đợt làm việc</label>
            <select class="form-select" id="period_select" name="period_id" onchange="this.form.submit()">
                <?php foreach (($allPeriods ?? []) as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (int)$item['id'] === (int)($selectedPeriodId ?? 0) ? 'selected' : '' ?>>[<?= $escape($item['code']) ?>] <?= $escape($item['name']) ?></option><?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-primary" type="submit">Chọn đợt</button></noscript>
            <?php if (!empty($selectedPeriodId)): ?><a class="ui-period-open" href="<?= $escape($baseUrl) ?>/periods/detail?id=<?= (int)$selectedPeriodId ?>" aria-label="Mở chi tiết đợt đang chọn"><i class="ti ti-arrow-up-right" aria-hidden="true"></i></a><?php endif; ?>
        </form>
        <div class="ui-date"><i class="ti ti-calendar" aria-hidden="true"></i><?= date('d/m/Y') ?></div>
    </div>
    <div class="ui-overview-note"><span class="ui-status-dot"></span>Số liệu tổng hợp toàn hệ thống</div>
    <div class="ui-stat-grid">
        <?php foreach ($stats as [$label, $value, $icon, $tone, $hint]): ?>
        <div class="card ui-stat-card">
            <span class="ui-stat-icon ui-tone-<?= $tone ?>"><i class="ti <?= $icon ?>" aria-hidden="true"></i></span>
            <div><div class="ui-stat-label"><?= $escape($label) ?></div><div class="ui-stat-value"><?= number_format($value, 0, ',', '.') ?></div><div class="ui-stat-hint"><?= $escape($hint) ?></div></div>
            <?php if ($icon === 'ti-users'): ?><button class="ui-stat-detail" type="button" data-bs-toggle="modal" data-bs-target="#admin-role-overview" aria-label="Xem cơ cấu tài khoản"><i class="ti ti-arrow-up-right" aria-hidden="true"></i></button><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="ui-dashboard-columns">
        <section class="card ui-period-card" aria-labelledby="active-period-title">
            <div class="card-header"><div><h2 class="card-title" id="active-period-title">Các đợt đang hoạt động</h2><p class="ui-section-description"><?= count($periodRows) ?> đợt đang mở · Sắp xếp theo thời gian bắt đầu</p></div><a class="ui-text-link" href="<?= $escape($baseUrl) ?>/periods">Tất cả đợt<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
            <div class="table-responsive"><table class="table card-table ui-data-table">
                <thead><tr><th>Đợt thực tập / đồ án</th><th>Loại</th><th>Thời gian</th><th>Trạng thái</th><th class="w-1"></th></tr></thead>
                <tbody>
                <?php foreach ($periodRows as $period): ?>
                    <tr><td><a class="ui-period-code" href="<?= $escape($baseUrl) ?>/periods/detail?id=<?= (int)$period['id'] ?>"><?= $escape($period['code']) ?></a><div class="ui-table-subtitle"><?= $escape($period['name']) ?></div></td>
                        <td><span class="ui-badge <?= $period['type'] === 'internship' ? 'ui-tone-blue' : 'ui-tone-violet' ?>"><?= $period['type'] === 'internship' ? 'Thực tập' : 'Đồ án' ?></span></td>
                        <td class="ui-period-dates"><?= date('d/m/Y', strtotime($period['start_date'])) ?><span>đến <?= date('d/m/Y', strtotime($period['end_date'])) ?></span></td>
                        <td><span class="ui-badge ui-tone-green"><span class="ui-status-dot"></span><?= $escape($statusLabels[$period['status']] ?? $period['status']) ?></span></td>
                        <td><a class="ui-row-link" href="<?= $escape($baseUrl) ?>/dashboard?period_id=<?= (int)$period['id'] ?>" aria-label="Xem dữ liệu đợt <?= $escape($period['code']) ?>"><i class="ti ti-arrow-up-right" aria-hidden="true"></i></a></td></tr>
                <?php endforeach; ?>
                <?php if (!$periodRows): ?><tr><td colspan="5" class="ui-empty-state"><i class="ti ti-calendar-off" aria-hidden="true"></i>Hiện chưa có đợt đang mở.<a href="<?= $escape($baseUrl) ?>/periods">Xem danh sách đợt</a></td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <div class="ui-card-footnote"><i class="ti ti-info-circle" aria-hidden="true"></i>Trạng thái đợt được quản lý tại Đợt thực tập &amp; đồ án.</div>
        </section>
        <section class="card ui-quick-actions" aria-labelledby="quick-actions-title">
            <div class="card-header"><div><span class="ui-eyebrow">LỐI TẮT</span><h2 class="card-title" id="quick-actions-title">Thao tác quản trị</h2></div><span class="ui-small-icon"><i class="ti ti-bolt" aria-hidden="true"></i></span></div>
            <div class="card-body">
                <a class="ui-quick-link ui-quick-primary" href="<?= $escape($baseUrl) ?>/users/create"><span class="ui-quick-icon"><i class="ti ti-user-plus" aria-hidden="true"></i></span><span><strong>Tạo tài khoản</strong><small>Thêm người dùng vào hệ thống</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                <a class="ui-quick-link" href="<?= $escape($baseUrl) ?>/periods/create"><span class="ui-quick-icon"><i class="ti ti-calendar-plus" aria-hidden="true"></i></span><span><strong>Tạo đợt mới</strong><small>Thiết lập kỳ thực tập hoặc đồ án</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                <a class="ui-quick-link" href="<?= $escape($baseUrl) ?>/statistics"><span class="ui-quick-icon"><i class="ti ti-chart-bar" aria-hidden="true"></i></span><span><strong>Xem thống kê</strong><small>Theo dõi số liệu và báo cáo</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
            </div>
        </section>
    </div>
    <section class="card ui-activity-card" aria-labelledby="recent-activity-title">
        <div class="card-header"><div><h2 class="card-title" id="recent-activity-title">Hoạt động gần đây</h2><p class="ui-section-description">Các hoạt động mới nhất được ghi nhận trong hệ thống</p></div><a class="ui-text-link" href="<?= $escape($baseUrl) ?>/admin/audit-logs">Xem toàn bộ nhật ký<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
        <div class="table-responsive"><table class="table card-table ui-data-table">
            <thead><tr><th>Người thực hiện</th><th>Vai trò</th><th>Hoạt động</th><th>Thời gian</th><th>Kết quả</th></tr></thead>
            <tbody>
            <?php foreach ($recentActivity as $entry): ?>
                <tr><td><div class="ui-actor"><span class="ui-actor-avatar"><?= $escape(mb_strtoupper(mb_substr($entry['actor_full_name'] ?: $entry['actor_name'], 0, 1))) ?></span><div><strong><?= $escape($entry['actor_full_name'] ?: $entry['actor_name']) ?></strong><small><?= $escape($entry['actor_name']) ?></small></div></div></td>
                    <td><?= $escape(\App\Models\AuditLog::ROLE_LABELS[$entry['actor_role']] ?? $entry['actor_role']) ?></td><td><strong class="ui-activity-action"><?= $escape(\App\Models\AuditLog::ACTIONS[$entry['action']] ?? $entry['action']) ?></strong><span class="ui-table-subtitle"><?= $escape(\App\Models\AuditLog::TARGETS[$entry['target_type']] ?? $entry['target_type']) ?><?= $entry['target_id'] ? ' #' . (int)$entry['target_id'] : '' ?></span></td>
                    <td class="text-nowrap"><?= date('d/m/Y', strtotime($entry['created_at'])) ?><span class="ui-table-subtitle"><?= date('H:i', strtotime($entry['created_at'])) ?></span></td>
                    <td><span class="ui-badge <?= $entry['result'] === 'success' ? 'ui-tone-green' : 'ui-tone-amber' ?>"><i class="ti <?= $entry['result'] === 'success' ? 'ti-circle-check' : 'ti-alert-circle' ?>" aria-hidden="true"></i><?= $entry['result'] === 'success' ? 'Thành công' : 'Không thành công' ?></span></td></tr>
            <?php endforeach; ?>
            <?php if (!$recentActivity): ?><tr><td colspan="5" class="ui-empty-state"><i class="ti ti-history" aria-hidden="true"></i>Chưa có hoạt động để hiển thị.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
    <div class="ui-dashboard-caption"><i class="ti ti-shield-check" aria-hidden="true"></i>Không gian quản trị · Theo dõi và điều hành đào tạo</div>
</div>
<div class="modal fade" id="admin-role-overview" tabindex="-1" aria-labelledby="admin-role-overview-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title" id="admin-role-overview-title">Cơ cấu tài khoản</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div><div class="modal-body"><p class="text-secondary">Một tài khoản có thể có nhiều vai trò nên tổng theo vai trò có thể lớn hơn tổng tài khoản.</p><div class="ui-role-list">
    <?php foreach (['count_admins' => 'Quản trị viên', 'count_dept_heads' => 'Trưởng bộ môn', 'count_lecturers' => 'Giảng viên', 'count_students' => 'Sinh viên', 'count_enterprises' => 'Đại diện doanh nghiệp'] as $key => $label): ?><div><span><?= $label ?></span><strong><?= (int)($admin[$key] ?? 0) ?></strong></div><?php endforeach; ?>
    <div><span>Số vai trò hệ thống</span><strong><?= (int)($admin['role_total'] ?? 0) ?></strong></div>
    <div><span>Tài khoản đang hoạt động</span><strong><?= (int)($admin['active_users'] ?? 0) ?></strong></div>
    <div><span>Tài khoản bị khóa / vô hiệu hóa</span><strong><?= (int)($admin['locked_users'] ?? 0) ?></strong></div>
    <div><span>Tài khoản kiêm nhiệm nhiều vai trò</span><strong><?= (int)($admin['multi_role_users'] ?? 0) ?></strong></div>
    <div><span>Tài khoản chưa có vai trò hợp lệ</span><strong><?= (int)($admin['no_valid_role'] ?? 0) ?></strong></div>
</div></div><div class="modal-footer"><a class="btn btn-primary" href="<?= $escape($baseUrl) ?>/users">Quản lý người dùng</a></div></div></div></div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
