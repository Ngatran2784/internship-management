<?php
/**
 * Giao diện quản lý kết quả đánh giá (GVHD, GVPB, điểm tổng hợp, khóa & công bố).
 *
 * Nguyên tắc:
 * - Điểm chưa có (null / '') hiển thị dấu "—"; điểm 0 hiển thị đúng "0.00" (hoặc giá trị Backend).
 * - Không tự tính công thức điểm tổng hợp; chỉ hiển thị giá trị từ Backend ($row['final_score']).
 * - Nút khóa / công bố chỉ hiển thị khi Backend cho phép (can_lock, can_publish) và có route POST hợp lệ.
 * - Yêu cầu hộp thoại xác nhận trước khi thực hiện khóa hoặc công bố.
 */

$pageTitle = 'Quản lý kết quả đánh giá';
$pageHeading = 'Quản lý kết quả đánh giá';
$activePage = 'rubric-results';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$results = is_array($results ?? null) ? $results : [];
$periods = is_array($periods ?? null) ? $periods : [];
$filters = is_array($filters ?? null) ? $filters : [
    'period_id' => $_GET['period_id'] ?? '',
    'keyword' => $_GET['keyword'] ?? '',
];
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$filterPath = isset($filterPath) && is_string($filterPath) && $filterPath !== '' ? $filterPath : null;
$lockAction = isset($lockAction) && is_string($lockAction) && $lockAction !== '' ? $lockAction : null;
$publishAction = isset($publishAction) && is_string($publishAction) && $publishAction !== '' ? $publishAction : null;
$supervisorEditPath = isset($supervisorEditPath) && is_string($supervisorEditPath) && $supervisorEditPath !== '' ? $supervisorEditPath : null;
$reviewerEditPath = isset($reviewerEditPath) && is_string($reviewerEditPath) && $reviewerEditPath !== '' ? $reviewerEditPath : null;

$formatScore = static function (mixed $score): string {
    if ($score === null || $score === '') {
        return '—';
    }
    if (is_numeric($score)) {
        return number_format((float)$score, 2, '.', '');
    }
    return (string)$score;
};
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h2 mb-1"><i class="ti ti-list-details text-primary me-2"></i><?= $escape($pageHeading) ?></h1>
            <p class="text-secondary mb-0">
                Theo dõi điểm GVHD, GVPB, điểm tổng hợp, trạng thái khóa điểm và công bố kết quả theo đợt.
            </p>
        </div>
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

    <?php if ($filterPath !== null || $periods !== []): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="get" action="<?= $escape($baseUrl . ($filterPath ?? '')) ?>" class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label" for="result-keyword">Tìm theo mã sinh viên, họ tên hoặc đề tài</label>
                        <input type="search" class="form-control" id="result-keyword" name="keyword"
                               value="<?= $escape($filters['keyword'] ?? '') ?>"
                               placeholder="Nhập mã sinh viên, họ tên hoặc đề tài">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="result-period">Đợt thực tập / đồ án</label>
                        <select class="form-select" id="result-period" name="period_id">
                            <option value="">Tất cả các đợt</option>
                            <?php foreach ($periods as $period): ?>
                                <?php $pid = (int)($period['id'] ?? 0); ?>
                                <option value="<?= $pid ?>" <?= (string)($filters['period_id'] ?? '') === (string)$pid ? 'selected' : '' ?>>
                                    [<?= $escape($period['code'] ?? '') ?>] <?= $escape($period['name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">
                            <i class="ti ti-filter me-1"></i>Lọc kết quả
                        </button>
                        <?php if ($filterPath !== null): ?>
                            <a href="<?= $escape($baseUrl . $filterPath) ?>" class="btn btn-outline-secondary">Đặt lại</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="card-title h4 mb-0">Bảng tổng hợp kết quả đánh giá</h2>
            <span class="badge bg-blue-lt text-blue"><?= (int)($pager['total'] ?? count($results)) ?> hồ sơ</span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter table-hover card-table">
                <thead>
                    <tr>
                        <th>Mã SV</th>
                        <th>Họ và tên</th>
                        <th>Tên đề tài</th>
                        <th>Đợt thực tập</th>
                        <th class="text-end">Điểm GVHD</th>
                        <th class="text-end">Điểm GVPB</th>
                        <th class="text-end" title="Phiếu đánh giá của doanh nghiệp tiếp nhận (chỉ đợt thực tập), hiển thị tham khảo; không tính vào điểm tổng hợp 50/50">Điểm DN</th>
                        <th class="text-end" title="<?= $escape(\App\Models\RubricEvaluation::FINAL_SCORE_RULE) ?>">Điểm tổng hợp <span class="text-secondary small">(50/50)</span></th>
                        <th>Trạng thái kết quả</th>
                        <th>Khóa điểm</th>
                        <th>Công bố</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($results === []): ?>
                        <tr>
                            <td colspan="12" class="text-center py-5 text-secondary">
                                <span class="empty-state-icon mb-2"><i class="ti ti-clipboard-list fs-2"></i></span>
                                <div class="fw-medium">Chưa có dữ liệu kết quả đánh giá trong phạm vi hiện tại.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($results as $row): ?>
                            <?php
                            $assignmentId = (int)($row['assignment_id'] ?? ($row['id'] ?? 0));
                            $isLocked = !empty($row['is_locked']);
                            $isPublished = !empty($row['is_published']);
                            $canLock = !empty($row['can_lock']) && $lockAction !== null && !$isLocked;
                            $canPublish = !empty($row['can_publish']) && $publishAction !== null && !$isPublished;
                            $canEditSupervisor = !$isLocked && !empty($row['can_edit_supervisor']) && $supervisorEditPath !== null;
                            $canEditReviewer = !$isLocked && !empty($row['can_edit_reviewer']) && $reviewerEditPath !== null;
                            $resultLabel = (string)($row['result_status_label'] ?? ($row['result_status'] ?? ($isPublished ? 'Đã hoàn tất' : 'Chờ xử lý')));
                            ?>
                            <tr>
                                <td class="text-nowrap fw-semibold"><?= $escape($row['student_code'] ?? '—') ?></td>
                                <td><?= $escape($row['student_name'] ?? '—') ?></td>
                                <td>
                                    <div class="fw-medium"><?= $escape($row['topic_name'] ?? '—') ?></div>
                                    <?php if (!empty($row['topic_code'])): ?>
                                        <div class="text-secondary small"><?= $escape($row['topic_code']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?= $escape($row['period_name'] ?? '—') ?></div>
                                    <?php if (!empty($row['period_code'])): ?>
                                        <div class="text-secondary small"><?= $escape($row['period_code']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold"><?= $escape($formatScore($row['supervisor_score'] ?? null)) ?></td>
                                <td class="text-end fw-semibold"><?= $escape($formatScore($row['reviewer_score'] ?? null)) ?></td>
                                <td class="text-end"><?= ($row['topic_type'] ?? '') === 'internship' ? $escape($formatScore($row['enterprise_score'] ?? null)) . (($row['enterprise_status'] ?? '') === 'draft' ? ' <span class="badge bg-secondary-lt">nháp</span>' : '') : '<span class="text-secondary">—</span>' ?></td>
                                <td class="text-end fw-bold text-primary"><?= $escape($formatScore($row['final_score'] ?? null)) ?></td>
                                <td>
                                    <span class="badge bg-blue-lt text-blue"><?= $escape($resultLabel) ?></span>
                                </td>
                                <td>
                                    <?php if ($isLocked): ?>
                                        <span class="badge bg-warning-lt text-warning"><i class="ti ti-lock me-1"></i>Đã khóa</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-lt text-secondary"><i class="ti ti-lock-open me-1"></i>Chưa khóa</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isPublished): ?>
                                        <span class="badge bg-success-lt text-success"><i class="ti ti-speakerphone me-1"></i>Đã công bố</span>
                                    <?php else: ?>
                                        <span class="badge bg-yellow-lt text-yellow">Chưa công bố</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <?php if ($canEditSupervisor): ?>
                                            <a href="<?= $escape($baseUrl . $supervisorEditPath . '?assignment_id=' . $assignmentId) ?>"
                                               class="btn btn-sm btn-outline-primary">Sửa GVHD</a>
                                        <?php endif; ?>
                                        <?php if ($canEditReviewer): ?>
                                            <a href="<?= $escape($baseUrl . $reviewerEditPath . '?assignment_id=' . $assignmentId) ?>"
                                               class="btn btn-sm btn-outline-primary">Sửa GVPB</a>
                                        <?php endif; ?>
                                        <?php if ($canLock): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-warning btn-confirm-result-action"
                                                    data-action="<?= $escape($baseUrl . $lockAction) ?>"
                                                    data-assignment-id="<?= $assignmentId ?>"
                                                    data-title="Xác nhận khóa điểm"
                                                    data-message="Sau khi khóa, giảng viên sẽ không thể chỉnh sửa điểm của hồ sơ này. Tiếp tục khóa điểm?">
                                                <i class="ti ti-lock me-1"></i>Khóa điểm
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canPublish): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-success btn-confirm-result-action"
                                                    data-action="<?= $escape($baseUrl . $publishAction) ?>"
                                                    data-assignment-id="<?= $assignmentId ?>"
                                                    data-title="Xác nhận công bố kết quả"
                                                    data-message="Sinh viên sẽ xem được kết quả đánh giá sau khi công bố. Bạn chắc chắn muốn công bố?">
                                                <i class="ti ti-speakerphone me-1"></i>Công bố
                                            </button>
                                        <?php endif; ?>
                                        <?php if (!$canEditSupervisor && !$canEditReviewer && !$canLock && !$canPublish): ?>
                                            <span class="text-secondary small"><?= $isLocked ? 'Chỉ xem' : '—' ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\Pager::footer($pager ?? ['total'=>0], $baseUrl . '/rubrics/results') ?>
    </div>
</div>

<!-- Modal xác nhận thao tác khóa / công bố -->
<div class="modal modal-blur fade" id="modalResultConfirm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="result-confirm-title">Xác nhận thao tác</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <p id="result-confirm-message" class="mb-0"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <form id="form-result-confirm" method="post" action="" class="m-0">
                    <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                    <input type="hidden" name="assignment_id" id="result-confirm-assignment-id" value="">
                    <button type="submit" class="btn btn-primary">Xác nhận</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(() => {
    const modalEl = document.getElementById('modalResultConfirm');
    const form = document.getElementById('form-result-confirm');
    const titleEl = document.getElementById('result-confirm-title');
    const messageEl = document.getElementById('result-confirm-message');
    const assignmentInput = document.getElementById('result-confirm-assignment-id');

    document.querySelectorAll('.btn-confirm-result-action').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!form || !modalEl) return;
            form.action = btn.dataset.action || '';
            if (assignmentInput) assignmentInput.value = btn.dataset.assignmentId || '';
            if (titleEl) titleEl.textContent = btn.dataset.title || 'Xác nhận thao tác';
            if (messageEl) messageEl.textContent = btn.dataset.message || '';

            if (typeof bootstrap !== 'undefined') {
                const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                modal.show();
            }
        });
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
