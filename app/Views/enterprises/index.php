<?php
/**
 * Danh sách doanh nghiệp hợp tác thực tập.
 * Tích hợp theo contract App\Models\Enterprise (list, setStatus).
 */

$pageTitle = 'Quản lý doanh nghiệp';
$pageHeading = 'Quản lý doanh nghiệp';
$activePage = 'enterprises';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$enterprises = is_array($enterprises ?? null) ? $enterprises : [];
$filters = is_array($filters ?? null) ? $filters : [
    'keyword' => $_GET['keyword'] ?? '',
    'status' => $_GET['status'] ?? '',
];
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$canCreate = !empty($canCreate);
$canEdit = !empty($canEdit);
$canToggleStatus = !empty($canToggleStatus);
$listPath = isset($listPath) && is_string($listPath) && $listPath !== '' ? $listPath : null;
$createPath = isset($createPath) && is_string($createPath) && $createPath !== '' ? $createPath : null;
$detailPath = isset($detailPath) && is_string($detailPath) && $detailPath !== '' ? $detailPath : null;
$editPath = isset($editPath) && is_string($editPath) && $editPath !== '' ? $editPath : null;
$statusAction = isset($statusAction) && is_string($statusAction) && $statusAction !== '' ? $statusAction : null;
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h2 mb-1">
                <i class="ti ti-building-skyscraper text-primary me-2"></i><?= $escape($pageHeading) ?>
            </h1>
            <p class="text-secondary mb-0">Danh sách hồ sơ doanh nghiệp tiếp nhận sinh viên thực tập và trạng thái hợp tác.</p>
        </div>
        <?php if ($canCreate && $createPath !== null): ?>
            <a href="<?= $escape($baseUrl . $createPath) ?>" class="btn btn-primary">
                <i class="ti ti-plus me-1"></i>Thêm doanh nghiệp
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
                    <div class="col-md-6">
                        <label class="form-label" for="ent-keyword">Tìm theo mã, tên doanh nghiệp hoặc mã số thuế</label>
                        <input type="search" class="form-control" id="ent-keyword" name="keyword"
                               value="<?= $escape($filters['keyword'] ?? '') ?>"
                               placeholder="Nhập mã doanh nghiệp, tên hoặc MST...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="ent-status">Trạng thái hợp tác</label>
                        <select class="form-select" id="ent-status" name="status">
                            <option value="">Tất cả trạng thái</option>
                            <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Đang hợp tác</option>
                            <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Ngừng hợp tác</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">
                            <i class="ti ti-filter me-1"></i>Lọc
                        </button>
                        <a href="<?= $escape($baseUrl . $listPath) ?>" class="btn btn-outline-secondary">Đặt lại</a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="card-title h4 mb-0">Danh sách doanh nghiệp</h2>
            <span class="badge bg-blue-lt text-blue"><?= (int)($pager['total'] ?? count($enterprises)) ?> doanh nghiệp</span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter table-hover card-table">
                <thead>
                    <tr>
                        <th>Mã DN</th>
                        <th>Tên doanh nghiệp</th>
                        <th>Địa chỉ</th>
                        <th>Liên hệ</th>
                        <th>Đại diện hoạt động</th>
                        <th class="text-center">Số vị trí</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($enterprises === []): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-secondary">
                                <span class="empty-state-icon mb-2"><i class="ti ti-building-off fs-2"></i></span>
                                <div class="fw-medium">Chưa có doanh nghiệp nào phù hợp bộ lọc.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($enterprises as $ent): ?>
                            <?php
                            $id = (int)($ent['id'] ?? 0);
                            $isActive = ($ent['status'] ?? '') === 'active';
                            ?>
                            <tr>
                                <td class="text-nowrap fw-semibold"><code><?= $escape($ent['code'] ?? '') ?></code></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= $escape($ent['name'] ?? '') ?></div>
                                    <?php if (!empty($ent['industry']) || !empty($ent['tax_code'])): ?>
                                        <div class="text-secondary small">
                                            <?= !empty($ent['industry']) ? $escape($ent['industry']) : '' ?>
                                            <?= (!empty($ent['industry']) && !empty($ent['tax_code'])) ? ' · ' : '' ?>
                                            <?= !empty($ent['tax_code']) ? 'MST: ' . $escape($ent['tax_code']) : '' ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-secondary small"><?= !empty($ent['address']) ? $escape($ent['address']) : '—' ?></td>
                                <td class="small">
                                    <?php if (!empty($ent['contact_email'])): ?>
                                        <div><i class="ti ti-mail me-1 text-secondary"></i><?= $escape($ent['contact_email']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($ent['contact_phone'])): ?>
                                        <div><i class="ti ti-phone me-1 text-secondary"></i><?= $escape($ent['contact_phone']) ?></div>
                                    <?php endif; ?>
                                    <?php if (empty($ent['contact_email']) && empty($ent['contact_phone'])): ?>
                                        <span class="text-secondary">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-azure-lt text-azure">
                                        <?= (int)($ent['active_representative_count'] ?? 0) ?> đại diện
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-blue-lt text-blue"><?= (int)($ent['position_count'] ?? 0) ?></span>
                                </td>
                                <td>
                                    <?php if ($isActive): ?>
                                        <span class="badge bg-success-lt text-success">Đang hợp tác</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-lt text-secondary">Ngừng hợp tác</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <?php if ($detailPath !== null && $id > 0): ?>
                                            <a href="<?= $escape($baseUrl . $detailPath . '?id=' . $id) ?>" class="btn btn-sm btn-outline-info">
                                                <i class="ti ti-eye me-1"></i>Chi tiết
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($canEdit && $editPath !== null && $id > 0): ?>
                                            <a href="<?= $escape($baseUrl . $editPath . '?id=' . $id) ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="ti ti-pencil me-1"></i>Sửa
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($canToggleStatus && $statusAction !== null && $id > 0): ?>
                                            <form method="post" action="<?= $escape($baseUrl . $statusAction) ?>" class="d-inline"
                                                  onsubmit="return confirm('<?= $isActive ? 'Ngừng hợp tác với doanh nghiệp này? Các tiếp nhận hiện có vẫn được giữ nguyên.' : 'Khôi phục trạng thái đang hợp tác cho doanh nghiệp này?' ?>');">
                                                <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                                                <input type="hidden" name="id" value="<?= $id ?>">
                                                <input type="hidden" name="status" value="<?= $isActive ? 'inactive' : 'active' ?>">
                                                <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                    <?= $isActive ? 'Ngừng hợp tác' : 'Kích hoạt' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\Pager::footer($pager ?? ['total'=>0], $baseUrl . '/enterprises') ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
