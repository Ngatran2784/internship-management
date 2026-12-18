<?php
/**
 * Danh sách vị trí thực tập doanh nghiệp theo đợt.
 * Khớp contract App\Models\InternshipPosition (list, transition, capacity/occupied/remaining).
 */

$pageTitle = 'Vị trí thực tập';
$pageHeading = 'Vị trí thực tập doanh nghiệp';
$activePage = 'positions';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$positions = is_array($positions ?? null) ? $positions : [];
$periods = is_array($periods ?? null) ? $periods : [];
$enterprises = is_array($enterprises ?? null) ? $enterprises : [];
$filters = is_array($filters ?? null) ? $filters : [
    'period_id' => $_GET['period_id'] ?? '',
    'enterprise_id' => $_GET['enterprise_id'] ?? '',
    'status' => $_GET['status'] ?? '',
    'keyword' => $_GET['keyword'] ?? '',
];
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$canCreate = !empty($canCreate);
$canManage = !empty($canManage);
$listPath = isset($listPath) && is_string($listPath) && $listPath !== '' ? $listPath : null;
$createPath = isset($createPath) && is_string($createPath) && $createPath !== '' ? $createPath : null;
$detailPath = isset($detailPath) && is_string($detailPath) && $detailPath !== '' ? $detailPath : null;
$editPath = isset($editPath) && is_string($editPath) && $editPath !== '' ? $editPath : null;
$transitionAction = isset($transitionAction) && is_string($transitionAction) && $transitionAction !== '' ? $transitionAction : null;
$placementPath = isset($placementPath) && is_string($placementPath) && $placementPath !== '' ? $placementPath : null;

$statusLabels = [
    'draft'    => 'Chờ nhà trường duyệt',
    'open'     => 'Đang tiếp nhận',
    'closed'   => 'Đã đóng nhận',
    'inactive' => 'Ngừng hoạt động',
];
$statusBadges = [
    'draft'    => 'bg-secondary-lt text-secondary',
    'open'     => 'bg-success-lt text-success',
    'closed'   => 'bg-warning-lt text-warning',
    'inactive' => 'bg-danger-lt text-danger',
];
$transitions = [
    'draft'    => ['open', 'inactive'],
    'open'     => ['closed', 'inactive'],
    'closed'   => ['open', 'inactive'],
    'inactive' => [],
];
$transitionLabels = [
    'open'     => ['Mở tiếp nhận', 'btn-outline-success'],
    'closed'   => ['Đóng nhận thêm', 'btn-outline-warning'],
    'inactive' => ['Ngừng hoạt động', 'btn-outline-danger'],
];
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h2 mb-1"><i class="ti ti-briefcase text-primary me-2"></i><?= $escape($pageHeading) ?></h1>
            <p class="text-secondary mb-0">
                Theo dõi vị trí tiếp nhận của doanh nghiệp theo đợt, yêu cầu sinh viên, chỉ tiêu và số lượng còn trống.
            </p>
        </div>
        <?php if ($canCreate && $createPath !== null): ?>
            <a href="<?= $escape($baseUrl . $createPath) ?>" class="btn btn-primary">
                <i class="ti ti-plus me-1"></i>Thêm vị trí thực tập
            </a>
        <?php endif; ?>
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

    <?php if ($listPath !== null): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="get" action="<?= $escape($baseUrl . $listPath) ?>" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label" for="pos-keyword">Tìm mã hoặc tên vị trí</label>
                        <input type="search" class="form-control" id="pos-keyword" name="keyword"
                               value="<?= $escape($filters['keyword'] ?? '') ?>" placeholder="Mã hoặc tên vị trí...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="pos-period">Đợt thực tập</label>
                        <select class="form-select" id="pos-period" name="period_id">
                            <option value="">Tất cả đợt thực tập</option>
                            <?php foreach ($periods as $p): ?>
                                <?php $pid = (int)($p['id'] ?? 0); ?>
                                <option value="<?= $pid ?>" <?= (string)($filters['period_id'] ?? '') === (string)$pid ? 'selected' : '' ?>>
                                    [<?= $escape($p['code'] ?? '') ?>] <?= $escape($p['name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($enterprises !== []): ?>
                        <div class="col-md-2">
                            <label class="form-label" for="pos-enterprise">Doanh nghiệp</label>
                            <select class="form-select" id="pos-enterprise" name="enterprise_id">
                                <option value="">Tất cả DN</option>
                                <?php foreach ($enterprises as $e): ?>
                                    <?php $eid = (int)($e['id'] ?? 0); ?>
                                    <option value="<?= $eid ?>" <?= (string)($filters['enterprise_id'] ?? '') === (string)$eid ? 'selected' : '' ?>>
                                        <?= $escape($e['name'] ?? '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-2">
                        <label class="form-label" for="pos-status">Trạng thái</label>
                        <select class="form-select" id="pos-status" name="status">
                            <option value="">Tất cả</option>
                            <?php foreach ($statusLabels as $key => $label): ?>
                                <option value="<?= $escape($key) ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>>
                                    <?= $escape($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">Lọc</button>
                        <a href="<?= $escape($baseUrl . $listPath) ?>" class="btn btn-outline-secondary">Đặt lại</a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="card-title h4 mb-0">Danh sách vị trí thực tập</h2>
            <span class="badge bg-blue-lt text-blue"><?= count($positions) ?> vị trí</span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter table-hover card-table">
                <thead>
                    <tr>
                        <th>Tên vị trí</th>
                        <th>Doanh nghiệp</th>
                        <th>Đợt thực tập</th>
                        <th>Yêu cầu sinh viên</th>
                        <th class="text-center">Chỉ tiêu</th>
                        <th class="text-center">Đã nhận</th>
                        <th class="text-center">Còn trống</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($positions === []): ?>
                        <tr>
                            <td colspan="9" class="text-center py-5 text-secondary">
                                <span class="empty-state-icon mb-2"><i class="ti ti-briefcase-off fs-2"></i></span>
                                <div class="fw-medium">Chưa có vị trí thực tập nào phù hợp bộ lọc.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($positions as $pos): ?>
                            <?php
                            $id = (int)($pos['id'] ?? 0);
                            $status = (string)($pos['status'] ?? 'draft');
                            $capacity = (int)($pos['capacity'] ?? 0);
                            $occupied = (int)($pos['occupied'] ?? 0);
                            $remaining = max(0, (int)($pos['remaining'] ?? ($capacity - $occupied)));
                            $canPlace = $placementPath !== null && $status === 'open' && ($pos['enterprise_status'] ?? 'active') === 'active' && $remaining > 0;
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark"><?= $escape($pos['title'] ?? '') ?></div>
                                    <div class="text-secondary small"><code><?= $escape($pos['code'] ?? '') ?></code></div>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= $escape($pos['enterprise_name'] ?? '—') ?></div>
                                    <?php if (($pos['enterprise_status'] ?? 'active') !== 'active'): ?>
                                        <span class="badge bg-secondary-lt text-secondary">DN ngừng hợp tác</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?= $escape($pos['period_name'] ?? '—') ?></div>
                                    <?php if (!empty($pos['period_code'])): ?>
                                        <div class="text-secondary small"><?= $escape($pos['period_code']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-secondary" style="max-width: 16rem;">
                                    <?= !empty($pos['requirements']) ? $escape(mb_substr((string)$pos['requirements'], 0, 90)) . (mb_strlen((string)$pos['requirements']) > 90 ? '…' : '') : '—' ?>
                                </td>
                                <td class="text-center fw-semibold"><?= $capacity ?></td>
                                <td class="text-center"><?= $occupied ?></td>
                                <td class="text-center">
                                    <?php if ($remaining > 0): ?>
                                        <span class="badge bg-success-lt text-success"><?= $remaining ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-lt text-danger" title="Đã hết chỉ tiêu tiếp nhận">0 (Hết chỗ)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $escape($statusBadges[$status] ?? 'bg-secondary-lt text-secondary') ?>">
                                        <?= $escape($statusLabels[$status] ?? $status) ?>
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                        <?php if ($detailPath !== null && $id > 0): ?>
                                            <a href="<?= $escape($baseUrl . $detailPath . '?id=' . $id) ?>" class="btn btn-sm btn-outline-info">Chi tiết</a>
                                        <?php endif; ?>
                                        <?php if ($canManage && $editPath !== null && $status !== 'inactive' && $id > 0): ?>
                                            <a href="<?= $escape($baseUrl . $editPath . '?id=' . $id) ?>" class="btn btn-sm btn-outline-primary">Sửa</a>
                                        <?php endif; ?>
                                        <?php if ($canPlace && $id > 0): ?>
                                            <a href="<?= $escape($baseUrl . $placementPath . '?position_id=' . $id) ?>" class="btn btn-sm btn-primary">Tiếp nhận SV</a>
                                        <?php endif; ?>
                                        <?php if ($canManage && $transitionAction !== null && $id > 0): ?>
                                            <?php foreach ($transitions[$status] ?? [] as $next): ?>
                                                <?php
                                                if ($next === 'open' && (($pos['enterprise_status'] ?? 'active') !== 'active' || ($pos['period_status'] ?? 'active') === 'closed'
                                                    || (empty($pos['opened_at']) && !\App\Controllers\AuthController::hasRole('admin', 'department_head')))) {
                                                    continue;
                                                }
                                                [$btnText, $btnClass] = $transitionLabels[$next] ?? [$next, 'btn-outline-secondary'];
                                                ?>
                                                <form method="post" action="<?= $escape($baseUrl . $transitionAction) ?>" class="d-inline"
                                                      onsubmit="return confirm('Chuyển trạng thái vị trí này sang <?= $escape($statusLabels[$next] ?? $next) ?>?');">
                                                    <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                                                    <input type="hidden" name="id" value="<?= $id ?>">
                                                    <input type="hidden" name="status" value="<?= $escape($next) ?>">
                                                    <button type="submit" class="btn btn-sm <?= $escape($btnClass) ?>"><?= $escape($btnText) ?></button>
                                                </form>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
