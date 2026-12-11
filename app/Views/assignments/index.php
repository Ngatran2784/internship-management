<?php
/**
 * Trang gộp "Phân công đề tài" cho Quản trị viên (chỉ xem) và Trưởng bộ môn (thao tác).
 * Thực tập và đồ án giữ quy trình riêng; trang chỉ gom điều hướng: chọn loại đợt, đợt và 4 tab.
 */
use App\Models\InternshipPeriod;

$pageTitle = 'Phân công đề tài';
$pageHeading = 'Phân công đề tài';
$activePage = 'assignments';
$hidePageHeader = true;
$extraStyles = ['/assets/css/assignment-hub.css?v=20261213_1'];
$extraScripts = ['/assets/js/assignment-hub.js?v=20261213_1'];
require dirname(__DIR__) . '/layouts/header.php';

$h = static fn(mixed $value): string => htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES, 'UTF-8');
$periods = is_array($periods ?? null) ? $periods : [];
$canEdit = !empty($canEdit);
$isProject = !empty($isProject);
$tab = $tab ?? 'overview';
$currentPeriod = (int)($currentPeriod ?? 0);
$selectedPeriod = is_array($selectedPeriod ?? null) ? $selectedPeriod : null;
$filters = is_array($filters ?? null) ? $filters : [];
$typeCounts = is_array($typeCounts ?? null) ? $typeCounts : [];
$periodType = $periodType ?? InternshipPeriod::TYPE_INTERNSHIP;
$typeLabels = [InternshipPeriod::TYPE_INTERNSHIP => 'Thực tập', InternshipPeriod::TYPE_GRADUATION_PROJECT => 'Đồ án'];
$periodStatusLabels = InternshipPeriod::STATUS_LABELS;
$hubUrl = static function (array $query) use ($baseUrl): string {
    return $baseUrl . '/assignments' . ($query ? '?' . http_build_query($query) : '');
};
$tabs = [
    'overview'  => ['Tổng quan', 'ti-layout-dashboard'],
    'wishes'    => ['Nguyện vọng sinh viên', 'ti-list-numbers'],
    'lecturers' => ['Giảng viên & chỉ tiêu', 'ti-users-group'],
    'results'   => ['Kết quả phân công', 'ti-list-check'],
];
$assignmentStatus = [
    'draft'      => ['Bản dự thảo', 'ah-badge-amber'],
    'published'  => ['Đã công bố', 'ah-badge-green'],
    'cancelled'  => ['Đã hủy', 'ah-badge-gray'],
    'unassigned' => ['Chưa phân công', 'ah-badge-red'],
];
$formatDate = static fn(?string $date): string => $date ? date('d/m/Y', strtotime($date)) : '';

// Số liệu theo đợt đang chọn.
$cards = [];
if ($selectedPeriod && $isProject) {
    $users = $input['users'] ?? ['student' => [], 'lecturer' => []];
    $eligible = $input['eligible'] ?? [];
    $registeredEligible = array_values(array_intersect($eligible, array_keys($input['registered'] ?? [])));
    $assignedStudents = [];
    foreach ($s['assignments'] ?? [] as $row) {
        if ($row['status'] !== 'cancelled') {
            $assignedStudents[(int)$row['student_id']] = true;
        }
    }
    $unassignedEligible = array_values(array_filter($eligible, static fn(int $id): bool => !isset($assignedStudents[$id])));
    $cards = [
        ['Đủ điều kiện', count($eligible), 'ti-users', 'green', 'Trong danh sách đủ điều kiện của đợt'],
        ['Đã đăng ký', count($registeredEligible), 'ti-clipboard-check', 'blue', 'Sinh viên đủ điều kiện đã nộp nguyện vọng'],
        ['Đã phân công', count($assignedStudents), 'ti-stack-2', 'violet', 'Gồm bản dự thảo và đã công bố'],
        ['Chưa phân công', count($unassignedEligible), 'ti-user-x', 'red', 'Sinh viên đủ điều kiện chưa có phân công'],
    ];
} elseif ($selectedPeriod) {
    $statistics = is_array($statistics ?? null) ? $statistics : [];
    $cards = [
        ['Đã đăng ký nguyện vọng', (int)($statistics['total_registered'] ?? 0), 'ti-clipboard-check', 'blue', 'Sinh viên có ít nhất một nguyện vọng'],
        ['Đã phân công', (int)($statistics['active_assignments'] ?? 0), 'ti-stack-2', 'violet', 'Gồm bản dự thảo và đã công bố'],
        ['Chưa phân công', (int)($statistics['unassigned_count'] ?? 0), 'ti-user-x', 'red', 'Đã đăng ký nhưng chưa có phân công'],
        ['Đã công bố', (int)($statistics['published_count'] ?? 0), 'ti-speakerphone', 'green', 'Sinh viên đã xem được kết quả'],
    ];
}
?>
<div class="container-xl ah-page" id="ah-region" data-nav-region>
    <header class="ah-head">
        <h1 class="ah-title">Phân công đề tài</h1>
        <p class="ah-lead">Theo dõi nguyện vọng, giảng viên – chỉ tiêu và kết quả phân công theo từng đợt.</p>
    </header>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success alert-dismissible" role="alert"><i class="ti ti-circle-check me-2" aria-hidden="true"></i><?= $h($success) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible" role="alert"><i class="ti ti-alert-circle me-2" aria-hidden="true"></i><?= $h($error) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button></div>
    <?php endif; ?>

    <?php if (!$canEdit): ?>
        <div class="ah-readonly" role="note">
            <i class="ti ti-lock" aria-hidden="true"></i>
            <strong>Chế độ chỉ xem · Quản trị viên</strong>
            <span>Được tìm kiếm, lọc và xem chi tiết. Phân công, duyệt và công bố do Trưởng bộ môn thực hiện.</span>
        </div>
    <?php endif; ?>

    <form class="ah-filter" method="get" action="<?= $h($baseUrl) ?>/assignments" data-ah-period-form>
        <div class="ah-filter-group">
            <span class="ah-filter-label" id="ah-type-label">Loại đợt</span>
            <div class="ah-segment" role="group" aria-labelledby="ah-type-label">
                <?php foreach ($typeLabels as $typeKey => $typeLabel): ?>
                    <a class="ah-segment-item<?= $typeKey === $periodType ? ' active' : '' ?>"
                       href="<?= $h($hubUrl(['type' => $typeKey, 'tab' => $tab])) ?>"
                       <?= $typeKey === $periodType ? 'aria-current="true"' : '' ?>>
                        <?= $h($typeLabel) ?><span class="ah-segment-count" aria-label="<?= (int)($typeCounts[$typeKey] ?? 0) ?> đợt"><?= (int)($typeCounts[$typeKey] ?? 0) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="ah-filter-group ah-filter-period">
            <label class="ah-filter-label" for="ah-period">Đợt</label>
            <select class="form-select" id="ah-period" name="period_id" data-ah-autosubmit
                    title="<?= $h($selectedPeriod ? '[' . $selectedPeriod['code'] . '] ' . $selectedPeriod['name'] : '') ?>"
                    <?= $periods ? '' : 'disabled' ?>>
                <?php if (!$periods): ?><option value="">Chưa có đợt <?= $h(mb_strtolower($typeLabels[$periodType] ?? '')) ?></option><?php endif; ?>
                <?php foreach ($periods as $period): ?>
                    <option value="<?= (int)$period['id'] ?>" <?= (int)$period['id'] === $currentPeriod ? 'selected' : '' ?>
                            title="<?= $h('[' . $period['code'] . '] ' . $period['name']) ?>">
                        [<?= $h($period['code']) ?>] <?= $h($period['name']) ?> — <?= $h($periodStatusLabels[$period['status']] ?? $period['status']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="hidden" name="tab" value="<?= $h($tab) ?>">
            <button class="btn btn-outline-primary ah-filter-submit" type="submit">Xem</button>
        </div>
        <?php if ($selectedPeriod): ?>
            <div class="ah-period-meta" aria-live="polite">
                <span class="ah-badge <?= $isProject ? 'ah-badge-violet' : 'ah-badge-blue' ?>"><?= $h($typeLabels[$selectedPeriod['type']] ?? '') ?></span>
                <span class="ah-period-code"><?= $h($selectedPeriod['code']) ?></span>
                <span class="ah-period-name"><?= $h($selectedPeriod['name']) ?></span>
                <span class="ah-period-dates"><i class="ti ti-calendar" aria-hidden="true"></i><?= $h($formatDate($selectedPeriod['start_date'] ?? null)) ?> – <?= $h($formatDate($selectedPeriod['end_date'] ?? null)) ?></span>
                <span class="ah-badge <?= $selectedPeriod['status'] === 'active' ? 'ah-badge-green' : 'ah-badge-gray' ?>"><?= $h($periodStatusLabels[$selectedPeriod['status']] ?? $selectedPeriod['status']) ?></span>
            </div>
        <?php endif; ?>
    </form>

    <?php if (!empty($invalidPeriod)): ?>
        <div class="ah-empty card"><i class="ti ti-calendar-question" aria-hidden="true"></i><strong>Không tìm thấy đợt đã chọn</strong><span>Đợt không tồn tại hoặc bạn không có quyền xem. Hãy chọn một đợt trong danh sách.</span></div>
    <?php elseif (!$selectedPeriod): ?>
        <div class="ah-empty card"><i class="ti ti-calendar-off" aria-hidden="true"></i><strong>Chưa có đợt <?= $h(mb_strtolower($typeLabels[$periodType] ?? '')) ?></strong><span>Khi có đợt <?= $h(mb_strtolower($typeLabels[$periodType] ?? '')) ?>, nguyện vọng và kết quả phân công sẽ hiển thị tại đây.</span></div>
    <?php else: ?>
        <p class="ah-scope"><i class="ti ti-info-circle" aria-hidden="true"></i>Số liệu tính theo đợt đang chọn (<?= $h($selectedPeriod['code']) ?>).</p>
        <div class="ah-stats">
            <?php foreach ($cards as [$label, $value, $icon, $tone, $hint]): ?>
                <div class="ah-stat">
                    <span class="ah-stat-icon ah-tone-<?= $h($tone) ?>"><i class="ti <?= $h($icon) ?>" aria-hidden="true"></i></span>
                    <div class="ah-stat-copy">
                        <div class="ah-stat-label"><?= $h($label) ?></div>
                        <div class="ah-stat-value"><?= number_format((int)$value, 0, ',', '.') ?></div>
                        <div class="ah-stat-hint"><?= $h($hint) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <nav class="ah-tabs" aria-label="Nội dung phân công" data-nav-anchor>
            <?php foreach ($tabs as $key => [$label, $icon]): ?>
                <a class="ah-tab<?= $key === $tab ? ' active' : '' ?>" href="<?= $h($hubUrl(['period_id' => $currentPeriod, 'tab' => $key])) ?>"
                   <?= $key === $tab ? 'aria-current="page"' : '' ?>><i class="ti <?= $h($icon) ?>" aria-hidden="true"></i><span><?= $h($label) ?></span></a>
            <?php endforeach; ?>
        </nav>

        <section class="ah-panel" data-nav-content aria-label="<?= $h($tabs[$tab][0]) ?>">
            <?php
            if ($isProject) {
                // Biến dùng chung cho các tab đồ án (giống trang /project-matching cũ).
                $url = $baseUrl . '/project-matching';
                $escape = $h;
                $users = $input['users'] ?? ['student' => [], 'lecturer' => []];
                $topics = $input['topics'] ?? [];
                $name = static fn(string $kind, int $id): string => $users[$kind][$id]['full_name'] ?? ('Tài khoản #' . $id);
                $code = static fn(string $kind, int $id): string => $users[$kind][$id]['username'] ?? '';
                $topicName = static function (int $id) use ($topics, $s): string {
                    if (isset($topics[$id])) {
                        return $topics[$id]['name'];
                    }
                    foreach ($s['topics'] ?? [] as $topic) {
                        if ((int)$topic['id'] === $id) {
                            return $topic['name'];
                        }
                    }
                    return 'Đề tài #' . $id;
                };
                $fields = ['fields' => 'Lĩnh vực', 'keywords' => 'Từ khóa', 'skills' => 'Kỹ năng', 'technology' => 'Công nghệ',
                    'research' => 'Hướng nghiên cứu', 'requirements' => 'Kỹ năng bắt buộc', 'difficulty' => 'Mức độ khó'];
                $hidden = static function (string $action) use ($csrf, $role, $currentPeriod, $h): void {
                    ?>
                    <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="mode" value="<?= $h($role) ?>">
                    <input type="hidden" name="period_id" value="<?= $currentPeriod ?>">
                    <input type="hidden" name="action" value="<?= $h($action) ?>">
                    <?php
                };
                $userOptions = static function (string $kind, array $ids) use ($name, $code, $h): void {
                    foreach ($ids as $id) {
                        $label = trim($code($kind, (int)$id) . ' · ' . $name($kind, (int)$id), ' ·');
                        echo '<option value="' . (int)$id . '">' . $h($label) . '</option>';
                    }
                };
                $period = $currentPeriod;
                require __DIR__ . '/hub/project_' . $tab . '.php';
            } else {
                require __DIR__ . '/hub/internship_' . $tab . '.php';
            }
            ?>
        </section>

        <?php if (!$canEdit): ?>
            <p class="ah-footnote"><i class="ti ti-info-circle" aria-hidden="true"></i>Việc phân công và công bố kết quả do Trưởng bộ môn thực hiện.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="modal fade" id="ah-detail" tabindex="-1" aria-labelledby="ah-detail-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="ah-detail-title">Chi tiết</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body"><dl class="ah-detail-list" data-ah-detail-body></dl></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button></div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
