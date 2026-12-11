<?php
/**
 * Bảng điều khiển theo vai trò (Trưởng bộ môn, Giảng viên, Sinh viên, Doanh nghiệp) – cùng bố cục với Tổng quan hệ thống của Admin.
 * Mọi số liệu lấy từ $workspace (DashboardController::workspaceData) trong phạm vi quyền của tài khoản; không có số liệu minh họa.
 */
$dashRole = $workspaceRole;
$ws = $workspace ?? [];
$titles = [
    'department_head' => ['Tổng quan bộ môn', 'Đề tài, nguyện vọng và phân công của bộ môn theo từng đợt.'],
    'lecturer' => ['Tổng quan hướng dẫn', 'Sinh viên hướng dẫn, hồ sơ phản biện và các việc cần xử lý trong đợt.'],
    'student' => ['Tổng quan học tập', 'Theo dõi quá trình thực tập và thực hiện đồ án của bạn.'],
    'enterprise' => ['Tổng quan doanh nghiệp', 'Vị trí thực tập, sinh viên tiếp nhận và báo cáo cần nhận xét.'],
];
[$pageTitle, $pageDescription] = $titles[$dashRole];
$pageHeading = $pageTitle;
$activePage = 'dashboard';
require dirname(__DIR__) . '/layouts/header.php';

$h = $escape;
$date = static fn($value, string $format = 'd/m/Y'): string => $value ? date($format, strtotime((string)$value)) : '—';
$periodLabel = $selectedPeriod ? $selectedPeriod['code'] : null;
$badge = static fn(string $tone, string $text, string $icon = ''): string =>
    '<span class="ui-badge ui-tone-' . $tone . '">' . ($icon ? '<i class="ti ' . $icon . '" aria-hidden="true"></i>' : '') . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span>';
$assignmentBadge = static fn(?string $status): string => match ($status) {
    'published' => $badge('green', 'Đã công bố', 'ti-circle-check'),
    'draft' => $badge('amber', 'Bản nháp', 'ti-clock'),
    'cancelled' => $badge('gray', 'Đã hủy'),
    default => $badge('gray', 'Chưa có'),
};
$stats = [];
// Liên kết thẳng tới tab "Cần nhận xét" của trang Báo cáo, giữ đợt đang chọn.
$reviewUrl = $baseUrl . '/internship-reports?tab=review' . ($selectedPeriodId ? '&period_id=' . (int)$selectedPeriodId : '');
if ($dashRole === 'department_head') {
    $st = $ws['stats'] ?? [];
    $stats = [
        ['Đề tài chờ duyệt', count($ws['pending'] ?? []), 'ti-file-time', 'amber', 'Cần Trưởng bộ môn xem xét'],
        ['Đề tài đã duyệt', count($ws['topics'] ?? []), 'ti-file-check', 'blue', 'Trong đợt đang chọn'],
        ['Đã phân công', (int)($st['active_assignments'] ?? 0), 'ti-stack-2', 'violet', 'Gồm bản nháp và đã công bố'],
        ['Đã công bố', (int)($st['published_count'] ?? 0), 'ti-speakerphone', 'green', 'Sinh viên đã xem được kết quả'],
    ];
} elseif ($dashRole === 'lecturer') {
    $stats = [
        ['Sinh viên hướng dẫn', count($ws['students'] ?? []), 'ti-users', 'blue', 'Trong đợt đang chọn'],
        ['Hồ sơ phản biện', (int)($ws['dossier_total'] ?? 0), 'ti-folder', 'green', 'Được giao phản biện'],
        ['Báo cáo cần nhận xét', count($ws['reports_needed'] ?? []), 'ti-file-description', 'amber', 'Bạn chưa nhận xét bản mới nhất', $reviewUrl],
        ['Phiếu phản biện chưa hoàn tất', (int)($ws['dossier_open'] ?? 0), 'ti-clipboard-x', 'violet', 'Chưa gửi phiếu chấm'],
    ];
} elseif ($dashRole === 'student') {
    $total = count($ws['milestones'] ?? []);
    $stats = [
        ['Mốc đã hoàn thành', ($ws['milestones_done'] ?? 0) . '/' . $total, 'ti-circle-check', 'blue', 'Báo cáo đã được duyệt'],
        ['Nhật ký đã ghi', count($ws['logs'] ?? []), 'ti-notebook', 'green', 'Trong đợt đang chọn'],
        ['Báo cáo đã nộp', (int)($ws['reports_submitted'] ?? 0), 'ti-file-upload', 'violet', 'Theo các mốc của đợt'],
        ['Việc sắp đến hạn', count($ws['upcoming'] ?? []), 'ti-hourglass', 'amber', 'Mốc chưa nộp, còn hạn'],
    ];
} else {
    $positions = $ws['positions'] ?? [];
    $stats = [
        ['Vị trí đang mở', count(array_filter($positions, static fn($p) => $p['status'] === 'open')), 'ti-briefcase', 'blue', 'Trong đợt đang chọn'],
        ['Sinh viên đang thực tập', count($ws['students'] ?? []), 'ti-users', 'green', 'Phân công đã công bố'],
        ['Chỗ còn trống', array_sum(array_map(static fn($p) => $p['status'] === 'open' ? max(0, (int)$p['remaining']) : 0, $positions)), 'ti-armchair', 'amber', 'Tổng suất còn nhận'],
        ['Báo cáo cần nhận xét', count($ws['reports_needed'] ?? []), 'ti-file-description', 'violet', 'Doanh nghiệp chưa nhận xét', $reviewUrl],
    ];
}
?>
<div class="container-xl ui-dashboard ui-role-dashboard">
    <div class="ui-overview-toolbar">
        <form class="ui-period-filter" method="get" action="<?= $h($baseUrl) ?>/dashboard">
            <label for="period_select">Đợt</label>
            <select class="form-select" id="period_select" name="period_id" onchange="this.form.submit()" <?= $allPeriods ? '' : 'disabled' ?>>
                <?php if (!$allPeriods): ?><option>Chưa có đợt</option><?php endif; ?>
                <?php foreach ($allPeriods as $item): ?>
                    <option value="<?= (int)$item['id'] ?>" <?= (int)$item['id'] === (int)($selectedPeriodId ?? 0) ? 'selected' : '' ?>
                            title="<?= $h('[' . $item['code'] . '] ' . $item['name']) ?>">[<?= $h($item['code']) ?>] <?= $h($item['name']) ?> — <?= $h($statusLabels[$item['status']] ?? $item['status']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-primary" type="submit">Chọn đợt</button></noscript>
        </form>
        <div class="ui-date"><i class="ti ti-calendar" aria-hidden="true"></i><?= date('d/m/Y') ?></div>
    </div>
    <div class="ui-overview-note"><span class="ui-status-dot"></span><?= $periodLabel ? 'Số liệu theo đợt ' . $h($periodLabel) . ' và trong phạm vi tài khoản của bạn' : 'Chưa chọn đợt – số liệu sẽ hiển thị khi có đợt' ?></div>
    <?php if (!empty($ws['error'])): ?><div class="alert alert-warning">Một phần số liệu chưa tải được. Vui lòng thử lại sau.</div><?php endif; ?>

    <div class="ui-stat-grid">
        <?php foreach ($stats as $stat): [$label, $value, $icon, $tone, $hint] = $stat; $link = $stat[5] ?? null; ?>
        <<?= $link ? 'a href="' . $h($link) . '"' : 'div' ?> class="card ui-stat-card<?= $link ? ' ui-stat-link' : '' ?>">
            <span class="ui-stat-icon ui-tone-<?= $tone ?>"><i class="ti <?= $icon ?>" aria-hidden="true"></i></span>
            <div><div class="ui-stat-label"><?= $h($label) ?></div><div class="ui-stat-value"><?= $h(is_int($value) ? number_format($value, 0, ',', '.') : $value) ?></div><div class="ui-stat-hint"><?= $h($hint) ?></div></div>
            <?php if ($link): ?><span class="ui-stat-detail" aria-hidden="true"><i class="ti ti-arrow-up-right"></i></span><?php endif; ?>
        </<?= $link ? 'a' : 'div' ?>>
        <?php endforeach; ?>
    </div>

<?php if ($dashRole === 'department_head'): ?>
    <div class="ui-dashboard-columns">
        <section class="card" aria-labelledby="dh-topics">
            <div class="card-header"><div><h2 class="card-title" id="dh-topics">Đề tài đã duyệt trong đợt</h2><p class="ui-section-description">Suất tối đa, đã phân công và còn trống theo từng đề tài.</p></div>
                <?php if ($selectedPeriodId): ?><a class="ui-text-link" href="<?= $h($baseUrl) ?>/assignments?period_id=<?= (int)$selectedPeriodId ?>&tab=results">Phân công đề tài<i class="ti ti-arrow-right" aria-hidden="true"></i></a><?php endif; ?></div>
            <div class="table-responsive"><table class="table card-table ui-data-table">
                <thead><tr><th>Đề tài</th><th>Giảng viên</th><th class="text-end">Tối đa</th><th class="text-end">Đã phân công</th><th class="text-end">Còn trống</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($ws['topics'] ?? [], 0, 8) as $t): ?>
                    <tr><td><strong class="text-body"><?= $h($t['topic_name']) ?></strong><span class="ui-table-subtitle"><?= $h($t['topic_code']) ?></span></td>
                        <td><?= $h($t['lecturer_name'] ?? '—') ?></td><td class="text-end"><?= (int)$t['max_students'] ?></td>
                        <td class="text-end"><?= (int)$t['assigned_count'] ?></td><td class="text-end"><?= (int)$t['remaining_slots'] ?></td></tr>
                <?php endforeach; ?>
                <?php if (empty($ws['topics'])): ?><tr><td colspan="5" class="ui-empty-state"><i class="ti ti-file-off" aria-hidden="true"></i>Đợt này chưa có đề tài được duyệt.</td></tr><?php endif; ?>
                </tbody></table></div>
        </section>
        <section class="card ui-quick-actions" aria-labelledby="dh-quick">
            <div class="card-header"><div><span class="ui-eyebrow">CẦN XỬ LÝ</span><h2 class="card-title" id="dh-quick">Việc của bộ môn</h2></div><span class="ui-small-icon"><i class="ti ti-bolt" aria-hidden="true"></i></span></div>
            <div class="card-body">
                <a class="ui-quick-link ui-quick-primary" href="<?= $h($baseUrl) ?>/topics/pending"><span class="ui-quick-icon"><i class="ti ti-file-time" aria-hidden="true"></i></span><span><strong>Duyệt đề tài (<?= count($ws['pending'] ?? []) ?>)</strong><small>Đề tài đang chờ xem xét</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                <a class="ui-quick-link" href="<?= $h($baseUrl) ?>/assignments<?= $selectedPeriodId ? '?period_id=' . (int)$selectedPeriodId . '&tab=wishes' : '' ?>"><span class="ui-quick-icon"><i class="ti ti-list-numbers" aria-hidden="true"></i></span><span><strong>Nguyện vọng sinh viên</strong><small>Rà soát đăng ký theo đợt</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                <a class="ui-quick-link" href="<?= $h($baseUrl) ?>/statistics"><span class="ui-quick-icon"><i class="ti ti-chart-bar" aria-hidden="true"></i></span><span><strong>Thống kê</strong><small>Số liệu và xuất Excel</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
            </div>
        </section>
    </div>
    <section class="card mb-4" aria-labelledby="dh-pending">
        <div class="card-header"><div><h2 class="card-title" id="dh-pending">Đề tài chờ duyệt</h2><p class="ui-section-description">Năm đề tài gửi gần nhất.</p></div><a class="ui-text-link" href="<?= $h($baseUrl) ?>/topics/pending">Tất cả<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
        <div class="table-responsive"><table class="table card-table ui-data-table">
            <thead><tr><th>Đề tài</th><th>Người đề xuất</th><th>Loại</th><th class="w-1"></th></tr></thead><tbody>
            <?php foreach (array_slice($ws['pending'] ?? [], 0, 5) as $t): ?>
                <tr><td><strong class="text-body"><?= $h($t['name']) ?></strong><span class="ui-table-subtitle"><?= $h($t['code'] ?? '') ?></span></td>
                    <td><?= $h($t['proposer_name'] ?? '—') ?></td>
                    <td><?= ($t['type'] ?? '') === 'internship' ? $badge('blue', 'Thực tập') : $badge('violet', 'Đồ án') ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="<?= $h($baseUrl) ?>/topics/detail?id=<?= (int)$t['id'] ?>"><i class="ti ti-eye me-1" aria-hidden="true"></i>Xem</a></td></tr>
            <?php endforeach; ?>
            <?php if (empty($ws['pending'])): ?><tr><td colspan="4" class="ui-empty-state"><i class="ti ti-checks" aria-hidden="true"></i>Không có đề tài nào đang chờ duyệt.</td></tr><?php endif; ?>
            </tbody></table></div>
    </section>

<?php elseif ($dashRole === 'lecturer'): ?>
    <div class="ui-dashboard-columns">
        <section class="card" aria-labelledby="lc-students">
            <div class="card-header"><div><h2 class="card-title" id="lc-students">Sinh viên hướng dẫn</h2><p class="ui-section-description"><?= count($ws['students'] ?? []) ?> sinh viên trong đợt đang chọn</p></div><a class="ui-text-link" href="<?= $h($baseUrl) ?>/assignments/my-students<?= $selectedPeriodId ? '?period_id=' . (int)$selectedPeriodId : '' ?>">Tất cả<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
            <div class="table-responsive"><table class="table card-table ui-data-table">
                <thead><tr><th>Sinh viên</th><th>Đề tài</th><th>Phân công</th><th class="w-1">Thao tác</th></tr></thead><tbody>
                <?php foreach (array_slice($ws['students'] ?? [], 0, 8) as $a): ?>
                    <tr><td><strong class="text-body"><?= $h($a['student_name'] ?? '') ?></strong><span class="ui-table-subtitle"><?= $h($a['student_code'] ?? '') ?></span></td>
                        <td><?= $h($a['topic_name'] ?? '') ?></td><td><?= $assignmentBadge($a['status'] ?? null) ?></td>
                        <td><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= $h($baseUrl) ?>/assignments/progress?id=<?= (int)$a['id'] ?>"><i class="ti ti-eye me-1" aria-hidden="true"></i>Xem hồ sơ</a></td></tr>
                <?php endforeach; ?>
                <?php if (empty($ws['students'])): ?><tr><td colspan="4" class="ui-empty-state"><i class="ti ti-users" aria-hidden="true"></i>Chưa có sinh viên được giao trong đợt này.</td></tr><?php endif; ?>
                </tbody></table></div>
        </section>
        <section class="card ui-quick-actions" aria-labelledby="lc-todo">
            <div class="card-header"><div><span class="ui-eyebrow">CẦN XỬ LÝ</span><h2 class="card-title" id="lc-todo">Việc của bạn</h2></div><span class="ui-small-icon"><i class="ti ti-bolt" aria-hidden="true"></i></span></div>
            <div class="card-body">
                <a class="ui-quick-link<?= !empty($ws['reports_needed']) ? ' ui-quick-primary' : '' ?>" href="<?= $h($reviewUrl) ?>"><span class="ui-quick-icon"><i class="ti ti-file-description" aria-hidden="true"></i></span><span><strong><?= count($ws['reports_needed'] ?? []) ?> báo cáo cần nhận xét</strong><small>Báo cáo sinh viên đã nộp</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                <a class="ui-quick-link" href="<?= $h($baseUrl) ?>/rubrics/reviewer-dossiers"><span class="ui-quick-icon"><i class="ti ti-clipboard-check" aria-hidden="true"></i></span><span><strong><?= (int)($ws['dossier_open'] ?? 0) ?> phiếu phản biện chưa hoàn tất</strong><small>Hồ sơ được giao phản biện</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                <a class="ui-quick-link" href="<?= $h($baseUrl . '/project-matching' . (in_array('department_head', $userRoles, true) && !in_array('student', $userRoles, true) ? '?mode=lecturer' : '')) ?>"><span class="ui-quick-icon"><i class="ti ti-adjustments" aria-hidden="true"></i></span><span><strong>Xét chọn &amp; chỉ tiêu đồ án</strong><small>Chuyên môn, chỉ tiêu, xét lựa chọn</small></span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
            </div>
        </section>
    </div>
    <section class="card mb-4" aria-labelledby="lc-reports">
        <div class="card-header"><div><h2 class="card-title" id="lc-reports">Báo cáo cần nhận xét</h2><p class="ui-section-description">Báo cáo bạn chưa nhận xét phiên bản mới nhất.</p></div><a class="ui-text-link" href="<?= $h($reviewUrl) ?>">Tất cả<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
        <div class="table-responsive"><table class="table card-table ui-data-table">
            <thead><tr><th>Sinh viên</th><th>Mốc / báo cáo</th><th>Nộp lúc</th><th class="w-1">Thao tác</th></tr></thead><tbody>
            <?php foreach (array_slice($ws['reports_needed'] ?? [], 0, 5) as $r): ?>
                <tr><td><strong class="text-body"><?= $h($r['student_name']) ?></strong><span class="ui-table-subtitle"><?= $h($r['student_code']) ?></span></td>
                    <td><?= $h($r['milestone_title']) ?><span class="ui-table-subtitle"><?= $h($r['title']) ?></span></td><td><?= $h($date($r['submitted_at'], 'd/m/Y H:i')) ?></td>
                    <td><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= $h($baseUrl) ?>/internship-reports/detail?id=<?= (int)$r['id'] ?>"><i class="ti ti-file-text me-1" aria-hidden="true"></i>Xem báo cáo</a></td></tr>
            <?php endforeach; ?>
            <?php if (empty($ws['reports_needed'])): ?><tr><td colspan="4" class="ui-empty-state"><i class="ti ti-checks" aria-hidden="true"></i>Không có báo cáo nào đang chờ bạn nhận xét.</td></tr><?php endif; ?>
            </tbody></table></div>
    </section>

<?php elseif ($dashRole === 'student'):
    $a = $ws['assignment'] ?? null; $place = $ws['placement'] ?? null; $next = ($ws['upcoming'] ?? [])[0] ?? null; ?>
    <div class="ui-dashboard-columns ui-columns-even">
        <section class="card" aria-labelledby="st-assignment">
            <div class="card-header"><div><h2 class="card-title" id="st-assignment">Phân công của tôi</h2></div>
                <a class="btn btn-sm btn-outline-primary" href="<?= $h($baseUrl) ?>/assignments/my-result<?= $selectedPeriodId ? '?period_id=' . (int)$selectedPeriodId : '' ?>">Xem chi tiết</a></div>
            <div class="card-body pt-0">
            <?php if ($a): ?>
                <div class="d-flex gap-3 align-items-start mb-3"><span class="ui-stat-icon ui-tone-blue"><i class="ti ti-stack-2" aria-hidden="true"></i></span>
                    <div><strong class="d-block fs-3 text-body"><?= $h($a['topic_name']) ?></strong><?= $assignmentBadge('published') ?></div></div>
                <dl class="ui-kv">
                    <div><dt>Giảng viên hướng dẫn</dt><dd><?= $h($a['lecturer_name'] ?? '—') ?></dd></div>
                    <?php if (!empty($a['reviewer_name'])): ?><div><dt>Giảng viên phản biện</dt><dd><?= $h($a['reviewer_name']) ?></dd></div><?php endif; ?>
                    <?php if ($place): ?><div><dt>Doanh nghiệp</dt><dd><?= $h($place['enterprise_name']) ?></dd></div><div><dt>Vị trí thực tập</dt><dd><?= $h($place['position_title']) ?></dd></div><?php endif; ?>
                </dl>
            <?php else: ?>
                <div class="ui-empty-state"><i class="ti ti-clipboard-off" aria-hidden="true"></i>Chưa có kết quả phân công được công bố trong đợt này.<a href="<?= $h($baseUrl) ?>/wishes">Xem nguyện vọng của tôi</a></div>
            <?php endif; ?>
            </div>
        </section>
        <section class="card" aria-labelledby="st-next">
            <div class="card-header"><div><h2 class="card-title" id="st-next">Công việc sắp đến hạn</h2></div></div>
            <div class="card-body pt-0">
            <?php if ($next): $days = (int)ceil((strtotime($next['due_date']) - time()) / 86400); ?>
                <div class="ui-next-task">
                    <span class="ui-stat-icon ui-tone-blue"><i class="ti ti-file-text" aria-hidden="true"></i></span>
                    <div class="flex-fill"><strong class="d-block text-body"><?= $h($next['title']) ?></strong>
                        <span class="ui-table-subtitle"><i class="ti ti-calendar me-1" aria-hidden="true"></i><?= $h($date($next['due_date'], 'd/m/Y H:i')) ?></span>
                        <span class="mt-2 d-inline-block"><?= $badge($days <= 3 ? 'amber' : 'blue', $days <= 0 ? 'Hết hạn hôm nay' : 'Còn ' . $days . ' ngày', 'ti-clock') ?></span></div>
                    <a class="btn btn-primary" href="<?= $h($baseUrl) ?>/internship-reports/create?milestone_id=<?= (int)$next['id'] ?>">Nộp báo cáo</a>
                </div>
                <?php if (count($ws['upcoming']) > 1): ?><p class="ui-section-description mt-3">Còn <?= count($ws['upcoming']) - 1 ?> mốc khác chưa nộp. <a href="<?= $h($baseUrl) ?>/milestones">Xem tiến độ</a></p><?php endif; ?>
            <?php else: ?>
                <div class="ui-empty-state"><i class="ti ti-calendar-check" aria-hidden="true"></i>Không có mốc nào sắp đến hạn.</div>
            <?php endif; ?>
            </div>
        </section>
    </div>
    <section class="card mb-4" aria-labelledby="st-progress">
        <div class="card-header"><div><h2 class="card-title" id="st-progress">Tiến độ thực hiện</h2></div><a class="ui-text-link" href="<?= $h($baseUrl) ?>/milestones">Mốc tiến độ<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
        <div class="card-body pt-2">
        <?php if (!empty($ws['milestones'])): $stateText = ['completed' => 'Đã hoàn thành', 'submitted' => 'Đã nộp, chờ duyệt', 'in_progress' => 'Đang thực hiện', 'overdue' => 'Quá hạn', 'pending' => 'Chưa bắt đầu']; ?>
            <ol class="ui-steps">
                <?php foreach ($ws['milestones'] as $m): $state = $m['student_progress_state']; ?>
                    <li class="ui-step is-<?= $h($state) ?>"><span class="ui-step-dot" aria-hidden="true"><?= $state === 'completed' ? '<i class="ti ti-check"></i>' : '' ?></span>
                        <strong><?= $h($m['title']) ?></strong><small><?= $h($stateText[$state] ?? $state) ?> · hạn <?= $h($date($m['due_date'])) ?></small></li>
                <?php endforeach; ?>
            </ol>
        <?php else: ?><div class="ui-empty-state"><i class="ti ti-flag-off" aria-hidden="true"></i>Đợt này chưa có mốc tiến độ.</div><?php endif; ?>
        </div>
    </section>
    <section class="card mb-4" aria-labelledby="st-activity">
        <div class="card-header"><div><h2 class="card-title" id="st-activity">Hoạt động gần đây</h2><p class="ui-section-description">Nhật ký và báo cáo bạn đã gửi trong đợt.</p></div></div>
        <div class="table-responsive"><table class="table card-table ui-data-table">
            <thead><tr><th>Thời gian</th><th>Hoạt động</th><th>Chi tiết</th></tr></thead><tbody>
            <?php foreach ($ws['activity'] ?? [] as [$when, $icon, $what, $detail]): ?>
                <tr><td class="text-nowrap"><i class="ti ti-calendar me-1" aria-hidden="true"></i><?= $h($date($when, 'd/m/Y H:i')) ?></td><td class="text-nowrap"><i class="ti <?= $h($icon) ?> me-1" aria-hidden="true"></i><?= $h($what) ?></td><td><?= $h($detail) ?></td></tr>
            <?php endforeach; ?>
            <?php if (empty($ws['activity'])): ?><tr><td colspan="3" class="ui-empty-state"><i class="ti ti-history" aria-hidden="true"></i>Chưa có hoạt động trong đợt này.</td></tr><?php endif; ?>
            </tbody></table></div>
    </section>

<?php else: ?>
    <div class="ui-dashboard-columns ui-columns-wide-side">
        <section class="card" aria-labelledby="en-positions">
            <div class="card-header"><div><h2 class="card-title" id="en-positions">Vị trí thực tập</h2><p class="ui-section-description">Các vị trí của doanh nghiệp trong đợt đang chọn.</p></div>
                <a class="btn btn-primary btn-sm" href="<?= $h($baseUrl) ?>/positions/create"><i class="ti ti-plus me-1" aria-hidden="true"></i>Tạo vị trí</a></div>
            <div class="table-responsive"><table class="table card-table ui-data-table">
                <thead><tr><th>Vị trí</th><th class="text-end">Số lượng</th><th class="text-end">Đã tiếp nhận</th><th class="text-end">Còn trống</th><th>Trạng thái</th><th class="w-1"></th></tr></thead><tbody>
                <?php $positionStatus = ['open' => ['green', 'Đang mở'], 'draft' => ['gray', 'Bản nháp'], 'closed' => ['gray', 'Đã đóng'], 'inactive' => ['amber', 'Ngừng hoạt động']]; ?>
                <?php foreach (array_slice($positions, 0, 8) as $p): [$tone, $text] = $positionStatus[$p['status']] ?? ['gray', $p['status']]; ?>
                    <tr><td><strong class="text-body"><?= $h($p['title']) ?></strong><span class="ui-table-subtitle"><?= $h($p['code']) ?> · <?= $h($p['enterprise_name']) ?></span></td>
                        <td class="text-end"><?= (int)$p['capacity'] ?></td><td class="text-end"><?= (int)$p['occupied'] ?></td><td class="text-end"><?= max(0, (int)$p['remaining']) ?></td>
                        <td><?= $badge($tone, $text) ?></td>
                        <td><a class="btn btn-sm btn-outline-primary" href="<?= $h($baseUrl) ?>/positions/detail?id=<?= (int)$p['id'] ?>"><i class="ti ti-eye me-1" aria-hidden="true"></i>Xem</a></td></tr>
                <?php endforeach; ?>
                <?php if (!$positions): ?><tr><td colspan="6" class="ui-empty-state"><i class="ti ti-briefcase-off" aria-hidden="true"></i>Chưa có vị trí thực tập trong đợt này.</td></tr><?php endif; ?>
                </tbody></table></div>
        </section>
        <section class="card" aria-labelledby="en-reports">
            <div class="card-header"><div><h2 class="card-title" id="en-reports">Báo cáo cần xem</h2><p class="ui-section-description">Báo cáo doanh nghiệp chưa nhận xét.</p></div><a class="ui-text-link" href="<?= $h($reviewUrl) ?>">Tất cả<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
            <div class="table-responsive"><table class="table card-table ui-data-table">
                <thead><tr><th>Sinh viên</th><th class="w-1">Thao tác</th></tr></thead><tbody>
                <?php foreach (array_slice($ws['reports_needed'] ?? [], 0, 5) as $r): ?>
                    <tr><td><strong class="text-body"><?= $h($r['student_name']) ?></strong><span class="ui-table-subtitle"><?= $h($r['student_code']) ?> · <?= $h($r['milestone_title']) ?></span></td>
                        <td><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= $h($baseUrl) ?>/internship-reports/detail?id=<?= (int)$r['id'] ?>"><i class="ti ti-file-text me-1" aria-hidden="true"></i>Xem báo cáo</a></td></tr>
                <?php endforeach; ?>
                <?php if (empty($ws['reports_needed'])): ?><tr><td colspan="2" class="ui-empty-state"><i class="ti ti-checks" aria-hidden="true"></i>Không có báo cáo cần nhận xét.</td></tr><?php endif; ?>
                </tbody></table></div>
        </section>
    </div>
    <section class="card mb-4" aria-labelledby="en-students">
        <div class="card-header"><div><h2 class="card-title" id="en-students">Sinh viên đang thực tập</h2><p class="ui-section-description">Sinh viên có phân công đã công bố tại doanh nghiệp.</p></div><a class="ui-text-link" href="<?= $h($baseUrl) ?>/assignments/enterprise-students<?= $selectedPeriodId ? '?period_id=' . (int)$selectedPeriodId : '' ?>">Tất cả<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
        <div class="table-responsive"><table class="table card-table ui-data-table">
            <thead><tr><th>Sinh viên</th><th>Đề tài</th><th>Giảng viên hướng dẫn</th><th class="w-1">Thao tác</th></tr></thead><tbody>
            <?php foreach (array_slice($ws['students'] ?? [], 0, 8) as $a): ?>
                <tr><td><strong class="text-body"><?= $h($a['student_name']) ?></strong><span class="ui-table-subtitle"><?= $h($a['student_code']) ?></span></td>
                    <td><?= $h($a['topic_name']) ?></td><td><?= $h($a['lecturer_name']) ?></td>
                    <td><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= $h($baseUrl) ?>/assignments/progress?id=<?= (int)$a['id'] ?>"><i class="ti ti-eye me-1" aria-hidden="true"></i>Xem hồ sơ</a></td></tr>
            <?php endforeach; ?>
            <?php if (empty($ws['students'])): ?><tr><td colspan="4" class="ui-empty-state"><i class="ti ti-users" aria-hidden="true"></i>Chưa có sinh viên được công bố phân công tại doanh nghiệp trong đợt này.</td></tr><?php endif; ?>
            </tbody></table></div>
    </section>
<?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
