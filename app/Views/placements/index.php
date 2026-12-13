<?php
/**
 * Giao diện Tiếp nhận sinh viên thực tập vào vị trí doanh nghiệp.
 * Khớp contract App\Models\PositionPlacement (place, end, move, history, assignableForPosition).
 */

$pageTitle = 'Tiếp nhận sinh viên thực tập';
$pageHeading = 'Tiếp nhận sinh viên thực tập';
$activePage = 'placements';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$positions = is_array($positions ?? null) ? $positions : [];
$selectedPosition = is_array($selectedPosition ?? null) ? $selectedPosition : null;
$selectedPositionId = (int)($selectedPosition['id'] ?? ($_GET['position_id'] ?? 0));
$assignableStudents = is_array($assignableStudents ?? null) ? $assignableStudents : [];
$history = is_array($history ?? null) ? $history : [];
$moveTargets = is_array($moveTargets ?? null) ? $moveTargets : [];
$csrf = (string)($csrf ?? ($csrfToken ?? ''));

$canPlace = !empty($canPlace);
$canManagePlacement = !empty($canManagePlacement);
$selectPath = isset($selectPath) && is_string($selectPath) && $selectPath !== '' ? $selectPath : null;
$placeAction = isset($placeAction) && is_string($placeAction) && $placeAction !== '' ? $placeAction : null;
$endAction = isset($endAction) && is_string($endAction) && $endAction !== '' ? $endAction : null;
$moveAction = isset($moveAction) && is_string($moveAction) && $moveAction !== '' ? $moveAction : null;

$placementStatusLabels = [
    'active'    => 'Đang thực tập',
    'completed' => 'Hoàn thành',
    'withdrawn' => 'Đã rút / chuyển vị trí',
    'cancelled' => 'Đã hủy',
];
$placementStatusBadges = [
    'active'    => 'bg-success-lt text-success',
    'completed' => 'bg-blue-lt text-blue',
    'withdrawn' => 'bg-warning-lt text-warning',
    'cancelled' => 'bg-secondary-lt text-secondary',
];

$posCapacity = (int)($selectedPosition['capacity'] ?? 0);
$posOccupied = (int)($selectedPosition['occupied'] ?? 0);
$posRemaining = max(0, (int)($selectedPosition['remaining'] ?? ($posCapacity - $posOccupied)));
$posOpenForPlace = $selectedPosition
    && ($selectedPosition['status'] ?? '') === 'open'
    && ($selectedPosition['enterprise_status'] ?? '') === 'active'
    && $posRemaining > 0;
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h2 mb-1"><i class="ti ti-user-check text-primary me-2"></i><?= $escape($pageHeading) ?></h1>
            <p class="text-secondary mb-0">
                Chọn doanh nghiệp, vị trí thực tập, kiểm tra chỉ tiêu còn trống và quản lý lịch sử tiếp nhận sinh viên.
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

    <!-- Chọn vị trí & Tiếp nhận sinh viên -->
    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header py-3">
                    <h2 class="card-title h4 mb-0">Chọn vị trí thực tập</h2>
                </div>
                <div class="card-body">
                    <?php if ($selectPath !== null): ?>
                        <form method="get" action="<?= $escape($baseUrl . $selectPath) ?>" class="mb-3">
                            <label class="form-label required" for="placement-position-select">Doanh nghiệp &amp; Vị trí thực tập</label>
                            <select class="form-select" id="placement-position-select" name="position_id" onchange="this.form.submit()">
                                <option value="">Chọn vị trí thực tập...</option>
                                <?php foreach ($positions as $pos): ?>
                                    <?php $pid = (int)($pos['id'] ?? 0); ?>
                                    <option value="<?= $pid ?>" <?= $selectedPositionId === $pid ? 'selected' : '' ?>>
                                        [<?= $escape($pos['enterprise_name'] ?? '') ?>] <?= $escape($pos['title'] ?? '') ?> (Còn <?= max(0, (int)($pos['remaining'] ?? 0)) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    <?php endif; ?>

                    <?php if ($selectedPosition): ?>
                        <div class="p-3 bg-light rounded">
                            <div class="fw-semibold text-dark mb-1"><?= $escape($selectedPosition['title'] ?? '') ?></div>
                            <div class="small text-secondary mb-2">
                                Doanh nghiệp: <strong><?= $escape($selectedPosition['enterprise_name'] ?? '') ?></strong><br>
                                Đợt: <?= $escape($selectedPosition['period_name'] ?? '') ?>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="badge bg-blue-lt text-blue">Chỉ tiêu: <?= $posCapacity ?></span>
                                <span class="badge bg-azure-lt text-azure">Đã nhận: <?= $posOccupied ?></span>
                                <span class="badge <?= $posRemaining > 0 ? 'bg-success-lt text-success' : 'bg-danger-lt text-danger' ?>">
                                    Còn trống: <?= $posRemaining ?>
                                </span>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="text-secondary mb-0">Vui lòng chọn một vị trí thực tập để xem chỉ tiêu và tiếp nhận sinh viên.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header py-3">
                    <h2 class="card-title h4 mb-0">Thực hiện tiếp nhận sinh viên</h2>
                </div>
                <div class="card-body">
                    <?php if (!$selectedPosition): ?>
                        <div class="text-secondary">Chọn vị trí thực tập ở bên trái để hiển thị danh sách sinh viên đủ điều kiện tiếp nhận.</div>
                    <?php elseif (!$posOpenForPlace): ?>
                        <div class="alert alert-warning mb-0" role="status">
                            <i class="ti ti-alert-triangle me-2"></i>
                            Không thể tiếp nhận thêm sinh viên vào vị trí này vì
                            <?= $posRemaining <= 0
                                ? 'vị trí đã đủ chỉ tiêu tiếp nhận.'
                                : (($selectedPosition['enterprise_status'] ?? '') !== 'active'
                                    ? 'doanh nghiệp đã ngừng hợp tác.'
                                    : 'vị trí không ở trạng thái đang tiếp nhận (open).') ?>
                        </div>
                    <?php elseif (!$canPlace || $placeAction === null): ?>
                        <div class="alert alert-info mb-0" role="status">
                            Bạn không có quyền tiếp nhận sinh viên vào vị trí này.
                        </div>
                    <?php elseif ($assignableStudents === []): ?>
                        <div class="alert alert-info mb-0" role="status">
                            Hiện không còn sinh viên nào trong đợt chưa có vị trí đang hoạt động và phù hợp với vị trí này.
                        </div>
                    <?php else: ?>
                        <form id="placement-create-form" method="post" action="<?= $escape($baseUrl . $placeAction) ?>" novalidate>
                            <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                            <input type="hidden" name="position_id" value="<?= $selectedPositionId ?>">
                            <div class="mb-3">
                                <label class="form-label required" for="placement-assignment-id">Sinh viên được phân công</label>
                                <select class="form-select" id="placement-assignment-id" name="assignment_id" required>
                                    <option value="">Chọn sinh viên đủ điều kiện...</option>
                                    <?php foreach ($assignableStudents as $st): ?>
                                        <option value="<?= (int)$st['assignment_id'] ?>">
                                            [<?= $escape($st['student_code'] ?? '') ?>] <?= $escape($st['student_name'] ?? '') ?> — <?= $escape($st['topic_name'] ?? '') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback" id="err-placement-student">Vui lòng chọn sinh viên cần tiếp nhận.</div>
                                <div class="form-hint">Chỉ hiển thị sinh viên chưa có vị trí đang hoạt động để tránh tiếp nhận trùng.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="placement-note">Ghi chú tiếp nhận</label>
                                <input type="text" class="form-control" id="placement-note" name="note" maxlength="255" placeholder="Ghi chú khi tiếp nhận (tùy chọn)">
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="ti ti-check me-1"></i>Xác nhận tiếp nhận sinh viên
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Lịch sử tiếp nhận -->
    <div class="card border-0 shadow-sm">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h2 class="card-title h4 mb-0">Lịch sử tiếp nhận sinh viên</h2>
            <span class="badge bg-blue-lt text-blue"><?= (int)($pager['total'] ?? count($history)) ?> lượt tiếp nhận</span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter table-hover card-table">
                <thead>
                    <tr>
                        <th>Sinh viên</th>
                        <th>Doanh nghiệp</th>
                        <th>Vị trí thực tập</th>
                        <th>Thời gian</th>
                        <th>Trạng thái</th>
                        <th>Ghi chú / Lý do</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($history === []): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-secondary">
                                Chưa có lịch sử tiếp nhận sinh viên nào.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($history as $item): ?>
                            <?php
                            $placementId = (int)($item['id'] ?? 0);
                            $st = (string)($item['status'] ?? '');
                            $isActive = $st === 'active';
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= $escape($item['student_name'] ?? '') ?></div>
                                    <div class="text-secondary small"><?= $escape($item['student_code'] ?? '') ?></div>
                                </td>
                                <td><?= $escape($item['enterprise_name'] ?? '') ?></td>
                                <td>
                                    <div class="fw-medium"><?= $escape($item['position_title'] ?? '') ?></div>
                                    <div class="text-secondary small"><code><?= $escape($item['position_code'] ?? '') ?></code></div>
                                </td>
                                <td class="small text-secondary">
                                    <div>Bắt đầu: <?= !empty($item['started_at']) ? $escape(date('d/m/Y', strtotime((string)$item['started_at']))) : '—' ?></div>
                                    <?php if (!empty($item['ended_at'])): ?>
                                        <div>Kết thúc: <?= $escape(date('d/m/Y', strtotime((string)$item['ended_at']))) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $escape($placementStatusBadges[$st] ?? 'bg-secondary-lt text-secondary') ?>">
                                        <?= $escape($placementStatusLabels[$st] ?? $st) ?>
                                    </span>
                                </td>
                                <td class="small text-secondary">
                                    <?= $escape($item['end_reason'] ?: ($item['note'] ?: '—')) ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <?php if ($isActive && $canManagePlacement && $endAction !== null && $placementId > 0): ?>
                                        <div class="d-inline-flex gap-1">
                                            <form method="post" action="<?= $escape($baseUrl . $endAction) ?>" class="d-inline"
                                                  onsubmit="return confirm('Xác nhận sinh viên đã hoàn thành thực tập tại vị trí này?');">
                                                <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                                                <input type="hidden" name="placement_id" value="<?= $placementId ?>">
                                                <input type="hidden" name="status" value="completed">
                                                <button type="submit" class="btn btn-sm btn-outline-success">Hoàn thành</button>
                                            </form>
                                            <form method="post" action="<?= $escape($baseUrl . $endAction) ?>" class="d-inline"
                                                  onsubmit="return confirm('Rút sinh viên khỏi vị trí này để giải phóng chỉ tiêu?');">
                                                <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                                                <input type="hidden" name="placement_id" value="<?= $placementId ?>">
                                                <input type="hidden" name="status" value="withdrawn">
                                                <button type="submit" class="btn btn-sm btn-outline-warning">Rút vị trí</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-secondary small">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\Pager::footer($pager ?? ['total'=>0], $baseUrl . '/placements') ?>
    </div>
</div>

<script>
(() => {
    const form = document.getElementById('placement-create-form');
    const select = document.getElementById('placement-assignment-id');
    if (!form || !select) return;
    form.addEventListener('submit', (event) => {
        if (!select.value) {
            event.preventDefault();
            select.classList.add('is-invalid');
            select.focus();
        } else {
            select.classList.remove('is-invalid');
        }
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
