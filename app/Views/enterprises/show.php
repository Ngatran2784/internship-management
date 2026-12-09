<?php
/**
 * S7-04 A: Chi tiết hồ sơ doanh nghiệp, người đại diện và danh sách vị trí thực tập.
 */

$pageTitle = 'Chi tiết doanh nghiệp';
$pageHeading = 'Chi tiết doanh nghiệp';
$activePage = 'enterprises';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$enterprise = is_array($enterprise ?? null) ? $enterprise : null;
$representatives = is_array($representatives ?? null) ? $representatives : [];
$positions = is_array($positions ?? null) ? $positions : [];
$availableUsers = is_array($availableUsers ?? null) ? $availableUsers : [];
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$backPath = isset($backPath) && is_string($backPath) && $backPath !== '' ? $backPath : '/enterprises';
$editPath = isset($editPath) && is_string($editPath) && $editPath !== '' ? $editPath : null;
$addRepAction = isset($addRepAction) && is_string($addRepAction) && $addRepAction !== '' ? $addRepAction : null;
$endRepAction = isset($endRepAction) && is_string($endRepAction) && $endRepAction !== '' ? $endRepAction : null;
$positionDetailPath = isset($positionDetailPath) && is_string($positionDetailPath) && $positionDetailPath !== '' ? $positionDetailPath : null;
$canManage = !empty($canManage);
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <a href="<?= $escape($baseUrl . $backPath) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="ti ti-arrow-left me-1"></i>Quay lại danh sách
        </a>
        <?php if ($enterprise && $canManage && $editPath !== null): ?>
            <a href="<?= $escape($baseUrl . $editPath . '?id=' . (int)$enterprise['id']) ?>" class="btn btn-sm btn-primary">
                <i class="ti ti-pencil me-1"></i>Chỉnh sửa doanh nghiệp
            </a>
        <?php endif; ?>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger mb-4" role="alert"><?= $escape($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="alert alert-success mb-4" role="status"><?= $escape($success) ?></div>
    <?php endif; ?>

    <?php if (!$enterprise): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5">
                <span class="empty-state-icon mb-3"><i class="ti ti-building-off fs-2"></i></span>
                <h1 class="h4 mb-1">Không tìm thấy doanh nghiệp</h1>
                <p class="text-secondary mb-3">Hồ sơ doanh nghiệp không tồn tại hoặc nằm ngoài phạm vi truy cập của bạn.</p>
                <a href="<?= $escape($baseUrl . $backPath) ?>" class="btn btn-outline-primary">Quay lại danh sách</a>
            </div>
        </div>
    <?php else: ?>
        <?php $isActive = ($enterprise['status'] ?? '') === 'active'; ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <div>
                <h1 class="h2 mb-1">
                    <i class="ti ti-building text-primary me-2"></i><?= $escape($enterprise['name'] ?? '') ?>
                </h1>
                <div class="text-secondary">
                    Mã DN: <code><?= $escape($enterprise['code'] ?? '') ?></code>
                    <?php if (!empty($enterprise['tax_code'])): ?>
                        &bull; MST: <?= $escape($enterprise['tax_code']) ?>
                    <?php endif; ?>
                </div>
            </div>
            <span class="badge <?= $isActive ? 'bg-success-lt text-success' : 'bg-secondary-lt text-secondary' ?> fs-6 px-3 py-2">
                <?= $isActive ? 'Đang hợp tác' : 'Ngừng hợp tác' ?>
            </span>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header py-3">
                        <h2 class="card-title h4 mb-0">Thông tin chung</h2>
                    </div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4 text-secondary">Lĩnh vực</dt>
                            <dd class="col-sm-8"><?= !empty($enterprise['industry']) ? $escape($enterprise['industry']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Địa chỉ</dt>
                            <dd class="col-sm-8"><?= !empty($enterprise['address']) ? $escape($enterprise['address']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Email</dt>
                            <dd class="col-sm-8"><?= !empty($enterprise['contact_email']) ? $escape($enterprise['contact_email']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Số điện thoại</dt>
                            <dd class="col-sm-8"><?= !empty($enterprise['contact_phone']) ? $escape($enterprise['contact_phone']) : '—' ?></dd>
                            <dt class="col-sm-4 text-secondary">Website</dt>
                            <dd class="col-sm-8">
                                <?php if (!empty($enterprise['website'])): ?>
                                    <a href="<?= $escape($enterprise['website']) ?>" target="_blank" rel="noopener noreferrer">
                                        <?= $escape($enterprise['website']) ?>
                                    </a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </dd>
                            <dt class="col-sm-4 text-secondary">Giới thiệu</dt>
                            <dd class="col-sm-8 text-secondary" style="white-space: pre-line;">
                                <?= !empty($enterprise['description']) ? $escape($enterprise['description']) : '—' ?>
                            </dd>
                        </dl>
                    </div>
                </div>

                <!-- Danh sách vị trí thực tập của doanh nghiệp -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h2 class="card-title h4 mb-0">Vị trí thực tập của doanh nghiệp</h2>
                        <span class="badge bg-blue-lt text-blue"><?= count($positions) ?> vị trí</span>
                    </div>
                    <?php if ($positions === []): ?>
                        <div class="card-body text-center py-4 text-secondary">Chưa có vị trí thực tập nào.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead>
                                    <tr>
                                        <th>Mã / Tên vị trí</th>
                                        <th>Đợt</th>
                                        <th class="text-center">Đã nhận / Chỉ tiêu</th>
                                        <th>Trạng thái</th>
                                        <?php if ($positionDetailPath !== null): ?><th class="text-end"></th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($positions as $pos): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold"><?= $escape($pos['title'] ?? '') ?></div>
                                                <div class="text-secondary small"><code><?= $escape($pos['code'] ?? '') ?></code></div>
                                            </td>
                                            <td class="small"><?= $escape($pos['period_code'] ?? ($pos['period_name'] ?? '—')) ?></td>
                                            <td class="text-center">
                                                <?= (int)($pos['occupied'] ?? 0) ?> / <?= (int)($pos['capacity'] ?? 0) ?>
                                            </td>
                                            <td><span class="badge bg-azure-lt text-azure"><?= $escape($pos['status'] ?? '') ?></span></td>
                                            <?php if ($positionDetailPath !== null): ?>
                                                <td class="text-end">
                                                    <a href="<?= $escape($baseUrl . $positionDetailPath . '?id=' . (int)$pos['id']) ?>" class="btn btn-sm btn-outline-info">Chi tiết</a>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Cột Người đại diện -->
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h2 class="card-title h4 mb-0">Người đại diện / Liên hệ</h2>
                        <span class="badge bg-azure-lt text-azure"><?= count($representatives) ?> tài khoản</span>
                    </div>
                    <div class="card-body">
                        <?php if ($representatives === []): ?>
                            <p class="text-secondary mb-3">Chưa có tài khoản đại diện nào được gắn với doanh nghiệp.</p>
                        <?php else: ?>
                            <div class="list-group list-group-flush mb-3">
                                <?php foreach ($representatives as $rep): ?>
                                    <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <div class="fw-semibold">
                                                <?= $escape($rep['full_name'] ?? '') ?>
                                                <?php if (!empty($rep['is_primary'])): ?>
                                                    <span class="badge bg-primary-lt text-primary ms-1">Đầu mối chính</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-secondary small">
                                                <?= $escape($rep['username'] ?? '') ?>
                                                <?= !empty($rep['job_title']) ? ' · ' . $escape($rep['job_title']) : '' ?>
                                            </div>
                                            <?php if (!empty($rep['email']) || !empty($rep['phone'])): ?>
                                                <div class="text-secondary small">
                                                    <?= $escape($rep['email'] ?? '') ?>
                                                    <?= (!empty($rep['email']) && !empty($rep['phone'])) ? ' · ' : '' ?>
                                                    <?= $escape($rep['phone'] ?? '') ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($canManage && $endRepAction !== null && ($rep['status'] ?? 'active') === 'active'): ?>
                                            <form method="post" action="<?= $escape($baseUrl . $endRepAction) ?>"
                                                  onsubmit="return confirm('Kết thúc vai trò đại diện của tài khoản này?');">
                                                <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                                                <input type="hidden" name="enterprise_id" value="<?= (int)$enterprise['id'] ?>">
                                                <input type="hidden" name="user_id" value="<?= (int)$rep['user_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Kết thúc</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($canManage && $isActive && $addRepAction !== null && $availableUsers !== []): ?>
                            <hr>
                            <h3 class="h5 mb-3">Gắn tài khoản đại diện</h3>
                            <form method="post" action="<?= $escape($baseUrl . $addRepAction) ?>" class="row g-2">
                                <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                                <input type="hidden" name="enterprise_id" value="<?= (int)$enterprise['id'] ?>">
                                <div class="col-12">
                                    <label class="form-label required" for="rep-user-id">Tài khoản doanh nghiệp</label>
                                    <select class="form-select" id="rep-user-id" name="user_id" required>
                                        <option value="">Chọn tài khoản...</option>
                                        <?php foreach ($availableUsers as $u): ?>
                                            <option value="<?= (int)$u['id'] ?>">
                                                [<?= $escape($u['username'] ?? '') ?>] <?= $escape($u['full_name'] ?? '') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="rep-job-title">Chức danh</label>
                                    <input type="text" class="form-control" id="rep-job-title" name="job_title" maxlength="150" placeholder="VD: Trưởng nhóm Tuyển dụng">
                                </div>
                                <div class="col-12">
                                    <label class="form-check">
                                        <input type="checkbox" class="form-check-input" name="is_primary" value="1">
                                        <span class="form-check-label">Đặt làm người liên hệ đầu mối chính</span>
                                    </label>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-outline-primary w-100">
                                        <i class="ti ti-user-plus me-1"></i>Gắn người đại diện
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
