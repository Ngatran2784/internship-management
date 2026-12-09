<?php
/**
 * S6-06 A: Danh sách hồ sơ phản biện được giao cho Giảng viên phản biện (GVPB).
 *
 * Biến kỳ vọng từ Backend Controller:
 * - array $dossiers          Danh sách hồ sơ được phân công cho GVPB hiện tại
 * - array $periods           Danh sách đợt để lọc
 * - array $filters           ['period_id' => ..., 'status' => ..., 'keyword' => ...]
 * - array|null $pagination   Tùy chọn ['page' => int, 'per_page' => int, 'total' => int, 'total_pages' => int]
 * - string|null $listPath    Route hiện tại (nếu có)
 * - string|null $detailPath  Route chi tiết hồ sơ (chỉ render nút khi Backend truyền hợp lệ)
 * - string|null $evaluatePath Route chấm điểm GVPB (chỉ render nút khi Backend truyền hợp lệ và có quyền)
 * - string|null $error, $success
 */

$pageTitle = 'Hồ sơ phản biện';
$pageHeading = 'Hồ sơ phản biện được phân công';
$activePage = 'reviewer-dossiers';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$dossiers = is_array($dossiers ?? null) ? $dossiers : [];
$periods = is_array($periods ?? null) ? $periods : [];
$filters = is_array($filters ?? null) ? $filters : [
    'period_id' => $_GET['period_id'] ?? '',
    'status' => $_GET['status'] ?? '',
    'keyword' => $_GET['keyword'] ?? '',
];
$pagination = is_array($pagination ?? null) ? $pagination : null;
$listPath = isset($listPath) && is_string($listPath) && $listPath !== '' ? $listPath : null;
$detailPath = isset($detailPath) && is_string($detailPath) && $detailPath !== '' ? $detailPath : null;
$evaluatePath = isset($evaluatePath) && is_string($evaluatePath) && $evaluatePath !== '' ? $evaluatePath : null;

$evalStatusLabels = [
    'not_started' => 'Chưa chấm',
    'draft'       => 'Bản nháp',
    'submitted'   => 'Đã lưu điểm',
    'locked'      => 'Đã khóa',
    'published'   => 'Đã công bố',
];
$evalStatusBadges = [
    'not_started' => 'bg-yellow-lt text-yellow',
    'draft'       => 'bg-secondary-lt text-secondary',
    'submitted'   => 'bg-blue-lt text-blue',
    'locked'      => 'bg-warning-lt text-warning',
    'published'   => 'bg-success-lt text-success',
];

$formatScore = static function (mixed $score): string {
    if ($score === null || $score === '') {
        return '—';
    }
    return number_format((float)$score, 2, '.', '');
};
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h2 mb-1">
                <i class="ti ti-folders text-primary me-2"></i>Danh sách hồ sơ phản biện
            </h1>
            <p class="text-secondary mb-0">
                Chỉ hiển thị các hồ sơ thực tập / đồ án được phân công cho bạn với vai trò Giảng viên phản biện.
            </p>
        </div>
        <a href="<?= $escape($baseUrl) ?>/assignments/my-students" class="btn btn-outline-secondary btn-sm">
            <i class="ti ti-arrow-left me-1"></i>Sinh viên được giao
        </a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
            <i class="ti ti-alert-circle me-2"></i><?= $escape($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="alert alert-success alert-dismissible fade show mb-4" role="status">
            <i class="ti ti-circle-check me-2"></i><?= $escape($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <?php if ($listPath !== null || $periods !== []): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="get" action="<?= $escape($baseUrl . ($listPath ?? '')) ?>" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="dossier-keyword">Tìm theo mã SV, họ tên hoặc đề tài</label>
                        <input type="search"
                               class="form-control"
                               id="dossier-keyword"
                               name="keyword"
                               value="<?= $escape($filters['keyword'] ?? '') ?>"
                               placeholder="Nhập mã sinh viên, họ tên hoặc đề tài">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="dossier-period">Đợt thực tập / đồ án</label>
                        <select class="form-select" id="dossier-period" name="period_id">
                            <option value="">Tất cả các đợt</option>
                            <?php foreach ($periods as $period): ?>
                                <?php $pid = (int)($period['id'] ?? 0); ?>
                                <option value="<?= $pid ?>" <?= (string)($filters['period_id'] ?? '') === (string)$pid ? 'selected' : '' ?>>
                                    [<?= $escape($period['code'] ?? '') ?>] <?= $escape($period['name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="dossier-status">Trạng thái phản biện</label>
                        <select class="form-select" id="dossier-status" name="status">
                            <option value="">Tất cả trạng thái</option>
                            <?php foreach ($evalStatusLabels as $key => $label): ?>
                                <option value="<?= $escape($key) ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>>
                                    <?= $escape($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">
                            <i class="ti ti-filter me-1"></i>Lọc
                        </button>
                        <?php if ($listPath !== null): ?>
                            <a href="<?= $escape($baseUrl . $listPath) ?>" class="btn btn-outline-secondary" title="Đặt lại bộ lọc">
                                <i class="ti ti-rotate-clockwise"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="card-title h4 mb-0">Hồ sơ được giao phản biện</h2>
            <span class="badge bg-blue-lt text-blue">
                <?= $pagination ? (int)($pagination['total'] ?? count($dossiers)) : count($dossiers) ?> hồ sơ
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter table-hover card-table">
                <thead>
                    <tr>
                        <th class="w-1">STT</th>
                        <th>Mã sinh viên</th>
                        <th>Họ và tên</th>
                        <th>Tên đề tài</th>
                        <th>Đợt thực tập</th>
                        <th>Báo cáo thực tập</th>
                        <th>Trạng thái phản biện</th>
                        <th class="text-end">Điểm phản biện</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($dossiers === []): ?>
                        <tr>
                            <td colspan="9" class="text-center py-5 text-secondary">
                                <span class="empty-state-icon mb-2"><i class="ti ti-folder-off fs-2"></i></span>
                                <div class="fw-medium">Chưa có hồ sơ phản biện nào được phân công phù hợp bộ lọc.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php
                        $offset = $pagination ? max(0, ((int)($pagination['page'] ?? 1) - 1) * (int)($pagination['per_page'] ?? 15)) : 0;
                        foreach ($dossiers as $index => $item):
                            $assignmentId = (int)($item['assignment_id'] ?? ($item['id'] ?? 0));
                            $reviewStatus = (string)($item['review_status'] ?? ($item['evaluation_status'] ?? 'not_started'));
                            if ($reviewStatus === '') {
                                $reviewStatus = 'not_started';
                            }
                            $reviewScore = $item['reviewer_score'] ?? ($item['total_score'] ?? null);
                            $reportTitle = trim((string)($item['report_title'] ?? ''));
                            $reportStatusLabel = trim((string)($item['report_status_label'] ?? ($item['report_status'] ?? '')));
                            $canViewDetail = $detailPath !== null && $assignmentId > 0 && (!array_key_exists('can_view', $item) || !empty($item['can_view']));
                            $canEvaluate = $evaluatePath !== null && $assignmentId > 0 && !empty($item['can_evaluate']) && in_array($reviewStatus, ['not_started', 'draft', 'submitted'], true);
                        ?>
                            <tr>
                                <td class="text-secondary"><?= $offset + $index + 1 ?></td>
                                <td class="text-nowrap fw-semibold"><?= $escape($item['student_code'] ?? '—') ?></td>
                                <td>
                                    <div class="fw-semibold"><?= $escape($item['student_name'] ?? '—') ?></div>
                                    <?php if (!empty($item['student_email'])): ?>
                                        <div class="text-secondary small"><?= $escape($item['student_email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= $escape($item['topic_name'] ?? '—') ?></div>
                                    <?php if (!empty($item['topic_code'])): ?>
                                        <div class="text-secondary small"><?= $escape($item['topic_code']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?= $escape($item['period_name'] ?? '—') ?></div>
                                    <?php if (!empty($item['period_code'])): ?>
                                        <div class="text-secondary small"><?= $escape($item['period_code']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($reportTitle !== '' || !empty($item['report_file_name'])): ?>
                                        <div class="fw-medium"><?= $escape($reportTitle !== '' ? $reportTitle : $item['report_file_name']) ?></div>
                                        <?php if ($reportStatusLabel !== ''): ?>
                                            <div class="text-secondary small"><?= $escape($reportStatusLabel) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary">Chưa nộp báo cáo</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $escape($evalStatusBadges[$reviewStatus] ?? 'bg-secondary-lt text-secondary') ?>">
                                        <?= $escape($evalStatusLabels[$reviewStatus] ?? $reviewStatus) ?>
                                    </span>
                                </td>
                                <td class="text-end fw-semibold">
                                    <?= $escape($formatScore($reviewScore)) ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <?php if ($canViewDetail): ?>
                                            <a href="<?= $escape($baseUrl . $detailPath . '?assignment_id=' . $assignmentId) ?>"
                                               class="btn btn-sm btn-outline-info">
                                                <i class="ti ti-eye me-1"></i>Chi tiết
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($canEvaluate): ?>
                                            <a href="<?= $escape($baseUrl . $evaluatePath . '?assignment_id=' . $assignmentId) ?>"
                                               class="btn btn-sm btn-primary">
                                                <i class="ti ti-clipboard-check me-1"></i>Chấm điểm
                                            </a>
                                        <?php elseif (!$canViewDetail): ?>
                                            <span class="text-secondary small">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pagination && (int)($pagination['total_pages'] ?? 1) > 1 && $listPath !== null): ?>
            <?php
            $currentPage = max(1, (int)($pagination['page'] ?? 1));
            $totalPages = max(1, (int)($pagination['total_pages'] ?? 1));
            $buildPageUrl = static function (int $targetPage) use ($baseUrl, $listPath, $filters): string {
                $params = array_filter([
                    'keyword' => $filters['keyword'] ?? '',
                    'period_id' => $filters['period_id'] ?? '',
                    'status' => $filters['status'] ?? '',
                    'page' => $targetPage,
                ], static fn ($v) => $v !== '' && $v !== null);
                return $baseUrl . $listPath . '?' . http_build_query($params);
            };
            ?>
            <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="text-secondary small">
                    Trang <?= $currentPage ?> / <?= $totalPages ?>
                </div>
                <ul class="pagination pagination-sm m-0">
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $escape($buildPageUrl(max(1, $currentPage - 1))) ?>">Trước</a>
                    </li>
                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $escape($buildPageUrl(min($totalPages, $currentPage + 1))) ?>">Sau</a>
                    </li>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
