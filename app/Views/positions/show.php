<?php
/**
 * Chi tiết vị trí thực tập.
 */

$pageTitle = 'Chi tiết vị trí thực tập';
$pageHeading = 'Chi tiết vị trí thực tập';
$activePage = 'positions';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$position = is_array($position ?? null) ? $position : null;
$placements = is_array($placements ?? null) ? $placements : [];
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$backPath = isset($backPath) && is_string($backPath) && $backPath !== '' ? $backPath : '/positions';
$editPath = isset($editPath) && is_string($editPath) && $editPath !== '' ? $editPath : null;
$placementPath = isset($placementPath) && is_string($placementPath) && $placementPath !== '' ? $placementPath : null;
$transitionAction = isset($transitionAction) && is_string($transitionAction) && $transitionAction !== '' ? $transitionAction : null;
$canManage = !empty($canManage);

$statusLabels = ['draft' => 'Chờ nhà trường duyệt', 'open' => 'Đang tiếp nhận', 'closed' => 'Đã đóng nhận', 'inactive' => 'Ngừng hoạt động'];
$workModeLabels = ['onsite' => 'Trực tiếp (Onsite)', 'hybrid' => 'Kết hợp (Hybrid)', 'remote' => 'Từ xa (Remote)'];
$transitions = ['draft' => ['open', 'inactive'], 'open' => ['closed', 'inactive'], 'closed' => ['open', 'inactive'], 'inactive' => []];
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <a href="<?= $escape($baseUrl . $backPath) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="ti ti-arrow-left me-1"></i>Quay lại danh sách
        </a>
        <?php if ($position && $canManage && $editPath !== null && ($position['status'] ?? '') !== 'inactive'): ?>
            <a href="<?= $escape($baseUrl . $editPath . '?id=' . (int)$position['id']) ?>" class="btn btn-sm btn-primary">
                <i class="ti ti-pencil me-1"></i>Chỉnh sửa vị trí
            </a>
        <?php endif; ?>
    </div>

    <?php if (!empty($error)): ?><div class="alert alert-danger mb-4" role="alert"><?= $escape($error) ?></div><?php endif; ?>
    <?php if (!empty($success)): ?><div class="alert alert-success mb-4" role="status"><?= $escape($success) ?></div><?php endif; ?>

    <?php if (!$position): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5">
                <span class="empty-state-icon mb-3"><i class="ti ti-briefcase-off fs-2"></i></span>
                <h1 class="h4 mb-1">Không tìm thấy vị trí thực tập</h1>
                <a href="<?= $escape($baseUrl . $backPath) ?>" class="btn btn-outline-primary mt-2">Quay lại danh sách</a>
            </div>
        </div>
    <?php else: ?>
        <?php
        $status = (string)($position['status'] ?? 'draft');
        $capacity = (int)($position['capacity'] ?? 0);
        $occupied = (int)($position['occupied'] ?? 0);
        $remaining = max(0, (int)($position['remaining'] ?? ($capacity - $occupied)));
        $percent = $capacity > 0 ? min(100, (int)round($occupied * 100 / $capacity)) : 0;
        ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <div>
                <h1 class="h2 mb-1"><?= $escape($position['title'] ?? '') ?></h1>
                <div class="text-secondary">
                    <code><?= $escape($position['code'] ?? '') ?></code> ·
                    <?= $escape($position['enterprise_name'] ?? '') ?> ·
                    <?= $escape($position['period_name'] ?? '') ?>
                </div>
            </div>
            <span class="badge bg-blue-lt text-blue fs-6 px-3 py-2"><?= $escape($statusLabels[$status] ?? $status) ?></span>
        </div>

        <?php if ($remaining <= 0): ?>
            <div class="alert alert-warning mb-4" role="status">
                <i class="ti ti-alert-triangle me-2"></i>Vị trí này hiện đã hết chỉ tiêu tiếp nhận (<?= $occupied ?>/<?= $capacity ?>).
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header py-3"><h2 class="card-title h4 mb-0">Thông tin chi tiết vị trí</h2></div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4 text-secondary">Doanh nghiệp</dt>
                            <dd class="col-sm-8 fw-semibold"><?= $escape($position['enterprise_name'] ?? '—') ?></dd>
                            <dt class="col-sm-4 text-secondary">Đợt thực tập</dt>
                            <dd class="col-sm-8"><?= $escape($position['period_name'] ?? '—') ?></dd>
                            <dt class="col-sm-4 text-secondary">Hình thức làm việc</dt>
                            <dd class="col-sm-8"><?= $escape($workModeLabels[$position['work_mode'] ?? 'onsite'] ?? ($position['work_mode'] ?? '')) ?></dd>
                            <dt class="col-sm-4 text-secondary">Địa điểm</dt>
                            <dd class="col-sm-8"><?= !empty($position['work_location']) ? $escape($position['work_location']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Đề tài gắn kèm</dt>
                            <dd class="col-sm-8"><?= !empty($position['topic_name']) ? $escape($position['topic_name']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Người hướng dẫn DN</dt>
                            <dd class="col-sm-8"><?= !empty($position['mentor_name']) ? $escape($position['mentor_name']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Yêu cầu sinh viên</dt>
                            <dd class="col-sm-8" style="white-space: pre-line;"><?= !empty($position['requirements']) ? $escape($position['requirements']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Mô tả công việc</dt>
                            <dd class="col-sm-8" style="white-space: pre-line;"><?= !empty($position['description']) ? $escape($position['description']) : '—' ?></dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header py-3"><h2 class="card-title h4 mb-0">Chỉ tiêu tiếp nhận</h2></div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Đã tiếp nhận</span>
                            <strong><?= $occupied ?> / <?= $capacity ?></strong>
                        </div>
                        <div class="progress progress-sm mb-3">
                            <div class="progress-bar <?= $remaining > 0 ? 'bg-primary' : 'bg-danger' ?>" style="width: <?= $percent ?>%"></div>
                        </div>
                        <div class="d-flex justify-content-between text-secondary small">
                            <span>Còn trống: <strong class="text-dark"><?= $remaining ?></strong></span>
                            <span>Đang thực tập: <strong><?= (int)($position['active_count'] ?? 0) ?></strong></span>
                        </div>
                    </div>
                    <div class="card-footer d-flex flex-column gap-2">
                        <?php if ($placementPath !== null && $status === 'open' && ($position['enterprise_status'] ?? 'active') === 'active' && $remaining > 0): ?>
                            <a href="<?= $escape($baseUrl . $placementPath . '?position_id=' . (int)$position['id']) ?>" class="btn btn-primary">
                                <i class="ti ti-user-plus me-1"></i>Tiếp nhận sinh viên vào vị trí
                            </a>
                        <?php endif; ?>
                        <?php if ($canManage && $transitionAction !== null): ?>
                            <?php foreach ($transitions[$status] ?? [] as $next): ?>
                                <?php if ($next === 'open' && (($position['enterprise_status'] ?? 'active') !== 'active' || ($position['period_status'] ?? 'active') === 'closed'
                                    || (empty($position['opened_at']) && !\App\Controllers\AuthController::hasRole('admin', 'department_head')))) continue; ?>
                                <form method="post" action="<?= $escape($baseUrl . $transitionAction) ?>" class="m-0">
                                    <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$position['id'] ?>">
                                    <input type="hidden" name="status" value="<?= $escape($next) ?>">
                                    <button type="submit" class="btn btn-outline-secondary w-100">
                                        Chuyển sang <?= $escape($statusLabels[$next] ?? $next) ?>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
