<?php
/**
 * Chi tiết hồ sơ phản biện.
 *
 * Biến kỳ vọng từ Backend Controller:
 * - array|null $dossier      Thông tin hồ sơ (assignment_id, student_code, student_name, student_email,
 *                            topic_code, topic_name, topic_description, period_code, period_name,
 *                            lecturer_name, lecturer_email, status, status_label)
 * - array $reports           Danh sách báo cáo / tệp đính kèm hợp lệ (mỗi dòng có title, version, file_name,
 *                            submitted_at, status_label, download_url/view_url chỉ khi có route hợp lệ)
 * - array|null $evaluation   Thông tin đánh giá phản biện đã có theo quyền (total_score, status, general_comment, updated_at)
 * - bool $canEvaluate        Quyền chấm điểm phản biện
 * - string|null $evaluateUrl Route chấm điểm phản biện hợp lệ (null nếu chưa có)
 * - string $backPath         Route quay lại danh sách
 * - string|null $error, $success
 */

$pageTitle = 'Chi tiết hồ sơ phản biện';
$pageHeading = 'Chi tiết hồ sơ phản biện';
$activePage = 'reviewer-dossiers';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$dossier = is_array($dossier ?? null) ? $dossier : null;
$reports = is_array($reports ?? null) ? $reports : [];
$evaluation = is_array($evaluation ?? null) ? $evaluation : null;
$canEvaluate = !empty($canEvaluate);
$evaluateUrl = isset($evaluateUrl) && is_string($evaluateUrl) && $evaluateUrl !== '' ? $evaluateUrl : null;
$backPath = isset($backPath) && is_string($backPath) && $backPath !== '' ? $backPath : '/assignments/my-students';

$evalStatus = (string)($evaluation['status'] ?? '');
$evalMeta = match ($evalStatus) {
    'draft'     => ['Bản nháp', 'bg-secondary-lt text-secondary'],
    'submitted' => ['Đã lưu điểm', 'bg-blue-lt text-blue'],
    'locked'    => ['Đã khóa phiếu', 'bg-warning-lt text-warning'],
    'published' => ['Đã công bố', 'bg-success-lt text-success'],
    default     => ['Chưa chấm phản biện', 'bg-yellow-lt text-yellow'],
};
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <a href="<?= $escape($baseUrl . $backPath) ?>" data-back-to-list class="btn btn-outline-secondary btn-sm">
            <i class="ti ti-arrow-left me-1"></i>Quay lại danh sách
        </a>
        <?php if ($dossier && $canEvaluate && $evaluateUrl !== null && in_array($evalStatus, ['', 'draft', 'submitted'], true)): ?>
            <a href="<?= $escape($baseUrl . $evaluateUrl) ?>" class="btn btn-primary btn-sm">
                <i class="ti ti-clipboard-check me-1"></i>Chấm điểm phản biện
            </a>
        <?php endif; ?>
    </div>

    <div class="mb-4">
        <h1 class="h2 mb-1">
            <i class="ti ti-folder-open text-primary me-2"></i>Chi tiết hồ sơ phản biện
        </h1>
        <p class="text-secondary mb-0">Thông tin sinh viên, đề tài, báo cáo thực tập và đánh giá phản biện.</p>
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

    <?php if (!$dossier): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5">
                <span class="empty-state-icon mb-3"><i class="ti ti-folder-off fs-2"></i></span>
                <h2 class="h4 mb-1">Không tìm thấy hồ sơ phản biện</h2>
                <p class="text-secondary mb-3">Hồ sơ không tồn tại hoặc nằm ngoài phạm vi phân công phản biện của bạn.</p>
                <a href="<?= $escape($baseUrl . $backPath) ?>" data-back-to-list class="btn btn-outline-primary">
                    <i class="ti ti-arrow-left me-1"></i>Quay lại danh sách
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <!-- Thông tin sinh viên & đề tài -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h2 class="card-title h4 mb-0">Thông tin sinh viên &amp; đề tài</h2>
                        <span class="badge bg-blue-lt text-blue">
                            <?= $escape($dossier['status_label'] ?? ($dossier['status'] ?? 'Đang thực hiện')) ?>
                        </span>
                    </div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4 text-secondary">Sinh viên</dt>
                            <dd class="col-sm-8 fw-semibold">
                                <?= $escape($dossier['student_name'] ?? '—') ?>
                                <?php if (!empty($dossier['student_code'])): ?>
                                    <span class="text-secondary fw-normal">(<?= $escape($dossier['student_code']) ?>)</span>
                                <?php endif; ?>
                            </dd>

                            <dt class="col-sm-4 text-secondary">Đợt thực tập / đồ án</dt>
                            <dd class="col-sm-8">
                                <?php if (!empty($dossier['period_code'])): ?>
                                    <span class="badge bg-azure-lt text-azure me-1"><?= $escape($dossier['period_code']) ?></span>
                                <?php endif; ?>
                                <?= $escape($dossier['period_name'] ?? '—') ?>
                            </dd>

                            <dt class="col-sm-4 text-secondary">Đề tài</dt>
                            <dd class="col-sm-8 fw-semibold text-primary">
                                <?php if (!empty($dossier['topic_code'])): ?>
                                    <code><?= $escape($dossier['topic_code']) ?></code> —
                                <?php endif; ?>
                                <?= $escape($dossier['topic_name'] ?? '—') ?>
                            </dd>

                            <dt class="col-sm-4 text-secondary">Giảng viên hướng dẫn</dt>
                            <dd class="col-sm-8">
                                <?= $escape($dossier['lecturer_name'] ?? '—') ?>
                                <?php if (!empty($dossier['lecturer_email'])): ?>
                                    <span class="text-secondary small">(<?= $escape($dossier['lecturer_email']) ?>)</span>
                                <?php endif; ?>
                            </dd>

                            <?php if (!empty($dossier['topic_description'])): ?>
                                <dt class="col-sm-4 text-secondary">Mô tả đề tài</dt>
                                <dd class="col-sm-8 text-secondary" style="white-space: pre-line;"><?= $escape($dossier['topic_description']) ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                </div>

                <!-- Báo cáo thực tập -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header py-3">
                        <h2 class="card-title h4 mb-0">
                            <i class="ti ti-file-description text-primary me-2"></i>Báo cáo thực tập đã nộp
                        </h2>
                    </div>
                    <?php if ($reports === []): ?>
                        <div class="card-body text-center py-4 text-secondary">
                            Chưa có tệp báo cáo thực tập nào trong hồ sơ này.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead>
                                    <tr>
                                        <th>Tiêu đề báo cáo</th>
                                        <th>Phiên bản / Tệp</th>
                                        <th>Ngày nộp</th>
                                        <th>Trạng thái</th>
                                        <th class="text-end">Thao tác</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($reports as $rep): ?>
                                        <tr>
                                            <td class="fw-medium"><?= $escape($rep['title'] ?? 'Báo cáo') ?></td>
                                            <td>
                                                <div><?= $escape($rep['file_name'] ?? '—') ?></div>
                                                <?php if (!empty($rep['version'])): ?>
                                                    <div class="text-secondary small">Phiên bản v<?= (int)$rep['version'] ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-secondary small">
                                                <?= !empty($rep['submitted_at']) ? $escape(date('d/m/Y H:i', strtotime((string)$rep['submitted_at']))) : '—' ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-info-lt text-info">
                                                    <?= $escape($rep['status_label'] ?? ($rep['status'] ?? 'Đã nộp')) ?>
                                                </span>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <?php if (!empty($rep['view_url'])): ?>
                                                    <a href="<?= $escape($baseUrl . $rep['view_url']) ?>" class="btn btn-sm btn-outline-info">
                                                        <i class="ti ti-eye me-1"></i>Xem
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (!empty($rep['download_url'])): ?>
                                                    <a href="<?= $escape($baseUrl . $rep['download_url']) ?>" class="btn btn-sm btn-outline-primary">
                                                        <i class="ti ti-download me-1"></i>Tải tệp
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (empty($rep['view_url']) && empty($rep['download_url'])): ?>
                                                    <span class="text-secondary small">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Cột đánh giá phản biện -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header py-3 d-flex align-items-center justify-content-between">
                        <h2 class="card-title h4 mb-0">Đánh giá phản biện</h2>
                        <span class="badge <?= $escape($evalMeta[1]) ?>"><?= $escape($evalMeta[0]) ?></span>
                    </div>
                    <div class="card-body">
                        <?php if ($evaluation): ?>
                            <div class="mb-3">
                                <div class="text-secondary small">Điểm phản biện</div>
                                <div class="h2 text-primary mb-0">
                                    <?= $evaluation['total_score'] !== null ? $escape(number_format((float)$evaluation['total_score'], 2)) : '—' ?>
                                </div>
                            </div>
                            <?php if (!empty($evaluation['general_comment'])): ?>
                                <div class="mb-3">
                                    <div class="text-secondary small mb-1">Nhận xét chung</div>
                                    <div class="p-2 bg-light rounded small" style="white-space: pre-line;">
                                        <?= $escape($evaluation['general_comment']) ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($evaluation['updated_at'])): ?>
                                <div class="text-secondary small">
                                    Cập nhật: <?= $escape(date('d/m/Y H:i', strtotime((string)$evaluation['updated_at']))) ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-secondary mb-0">Chưa có phiếu chấm phản biện cho hồ sơ này.</p>
                        <?php endif; ?>
                    </div>
                    <?php if ($canEvaluate && $evaluateUrl !== null && in_array($evalStatus, ['', 'draft', 'submitted'], true)): ?>
                        <div class="card-footer">
                            <a href="<?= $escape($baseUrl . $evaluateUrl) ?>" class="btn btn-primary w-100">
                                <i class="ti ti-clipboard-check me-1"></i>
                                <?= $evaluation ? 'Cập nhật phiếu chấm phản biện' : 'Bắt đầu chấm phản biện' ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
