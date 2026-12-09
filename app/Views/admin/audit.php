<?php
use App\Models\AuditLog;

$url = $baseUrl ?? '';
$pageTitle = 'Nhật ký hệ thống';
$pageHeading = 'Nhật ký hệ thống';
$pageDescription = 'Theo dõi và giám sát các hoạt động của người dùng trên hệ thống';
$activePage = 'audit-logs';
$requestQuery = is_string($_SERVER['QUERY_STRING'] ?? null) ? $_SERVER['QUERY_STRING'] : '';
$pageActions = '<a class="btn btn-outline-primary" href="' . htmlspecialchars(
    rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\') . '/admin/audit-logs' . ($requestQuery !== '' ? '?' . $requestQuery : ''),
    ENT_QUOTES, 'UTF-8') . '"><i class="ti ti-refresh me-1"></i>Làm mới</a>';
require dirname(__DIR__) . '/layouts/header.php';

$url = $baseUrl . '/admin/audit-logs';
$roleLabels = AuditLog::ROLE_LABELS;
$roleBadges = [
    'admin' => 'bg-primary-lt text-primary', 'department_head' => 'bg-orange-lt text-orange',
    'lecturer' => 'bg-blue-lt text-blue', 'student' => 'bg-green-lt text-green',
    'enterprise' => 'bg-teal-lt text-teal', 'guest' => 'bg-secondary-lt text-secondary',
];
$activeFilters = array_filter($filters, static fn($v): bool => $v !== '');
$pageUrl = static fn(int $p): string => $url . '?' . http_build_query($activeFilters + ['page' => $p]);
$formatTime = static fn(string $t): string => date('d/m/Y H:i:s', strtotime($t) ?: 0);
$targetLabel = static function (array $row): string {
    $label = AuditLog::TARGETS[$row['target_type']] ?? $row['target_type'];
    return $label . ($row['target_id'] !== null ? ' #' . $row['target_id'] : '');
};
$cards = [
    ['Tổng số hoạt động', $summary['total'] ?? null, 'ti-activity', 'bg-primary-lt text-primary'],
    ['Hoạt động hôm nay', $summary['today'] ?? null, 'ti-calendar-event', 'bg-azure-lt text-azure'],
    ['Thao tác thành công', $summary['success'] ?? null, 'ti-circle-check', 'bg-green-lt text-green'],
    ['Thao tác thất bại', $summary['failure'] ?? null, 'ti-alert-triangle', 'bg-red-lt text-red'],
];
$from = $total > 0 ? ($page - 1) * $limit + 1 : 0;
$to = min($total, $page * $limit);
?>
<div class="container-xl admin-audit">
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
            <i class="ti ti-alert-circle fs-3"></i><div><?= $escape($error) ?></div>
        </div>
    <?php endforeach; ?>

    <div class="row row-deck row-cards mb-3">
        <?php foreach ($cards as [$label, $value, $icon, $tone]): ?>
            <div class="col-sm-6 col-lg-3">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto"><span class="avatar <?= $tone ?>"><i class="ti <?= $icon ?> fs-2"></i></span></div>
                            <div class="col">
                                <div class="subheader"><?= $escape($label) ?></div>
                                <div class="h3 mb-0"><?= $value === null ? '—' : number_format((int)$value, 0, ',', '.') ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <form class="card mb-3" method="get" action="<?= $escape($url) ?>" id="audit-filter" novalidate>
        <div class="card-header">
            <h3 class="card-title"><i class="ti ti-filter me-2 text-primary"></i>Bộ lọc nhật ký</h3>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="f-q">Tìm theo nội dung</label>
                    <div class="input-icon">
                        <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                        <input class="form-control" id="f-q" name="q" maxlength="100" placeholder="Người thực hiện, đối tượng, nội dung"
                               value="<?= $escape($filters['q']) ?>">
                    </div>
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="f-actor">Tên đăng nhập</label>
                    <input class="form-control" id="f-actor" name="actor" maxlength="50" placeholder="Ví dụ: admin" value="<?= $escape($filters['actor']) ?>">
                </div>
                <div class="col-md-4 col-xl-4">
                    <label class="form-label" for="f-role">Vai trò</label>
                    <select class="form-select" id="f-role" name="role">
                        <option value="">Tất cả vai trò</option>
                        <?php foreach ($roleLabels as $key => $label): ?>
                            <option value="<?= $escape($key) ?>" <?= $filters['role'] === $key ? 'selected' : '' ?>><?= $escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 col-xl-3">
                    <label class="form-label" for="f-action">Loại hành động</label>
                    <select class="form-select" id="f-action" name="action">
                        <option value="">Tất cả hành động</option>
                        <?php foreach (AuditLog::ACTIONS as $key => $label): ?>
                            <option value="<?= $escape($key) ?>" <?= $filters['action'] === $key ? 'selected' : '' ?>><?= $escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 col-xl-3">
                    <label class="form-label" for="f-result">Kết quả</label>
                    <select class="form-select" id="f-result" name="result">
                        <option value="">Tất cả kết quả</option>
                        <option value="success" <?= $filters['result'] === 'success' ? 'selected' : '' ?>>Thành công</option>
                        <option value="failure" <?= $filters['result'] === 'failure' ? 'selected' : '' ?>>Thất bại</option>
                    </select>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <label class="form-label" for="f-from">Từ ngày</label>
                    <input class="form-control" type="date" id="f-from" name="from" value="<?= $escape($filters['from']) ?>">
                </div>
                <div class="col-sm-6 col-xl-3">
                    <label class="form-label" for="f-to">Đến ngày</label>
                    <input class="form-control" type="date" id="f-to" name="to" value="<?= $escape($filters['to']) ?>">
                    <div class="invalid-feedback">Đến ngày phải sau hoặc bằng Từ ngày.</div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex flex-wrap justify-content-end gap-2">
            <a class="btn btn-outline-secondary" href="<?= $escape($url) ?>"><i class="ti ti-rotate me-1"></i>Đặt lại</a>
            <button class="btn btn-primary" type="submit"><i class="ti ti-adjustments-horizontal me-1"></i>Áp dụng bộ lọc</button>
        </div>
    </form>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="ti ti-list-details me-2 text-primary"></i>Danh sách hoạt động</h3>
            <span class="ms-auto text-secondary small">Tổng <?= number_format($total, 0, ',', '.') ?> bản ghi</span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-hover">
                <thead>
                <tr>
                    <th class="w-1">STT</th><th>Người thực hiện</th><th>Vai trò</th><th>Hành động</th>
                    <th>Đối tượng tác động</th><th>Thời gian</th><th>Kết quả</th><th class="w-1 text-end">Thao tác</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $row):
                    $detail = [
                        'actor' => trim(($row['actor_full_name'] ?? '') !== '' ? $row['actor_full_name'] . ' (' . $row['actor_name'] . ')' : $row['actor_name']),
                        'role' => $roleLabels[$row['actor_role']] ?? $row['actor_role'],
                        'action' => AuditLog::ACTIONS[$row['action']] ?? $row['action'],
                        'target' => $targetLabel($row),
                        'description' => $row['description'] ?? '',
                        'time' => $formatTime($row['created_at']),
                        'ip' => $row['ip_address'] ?? '',
                        'result' => $row['result'] === 'success' ? 'Thành công' : 'Thất bại',
                        'success' => $row['result'] === 'success',
                    ]; ?>
                    <tr>
                        <td class="text-secondary"><?= $from + $i ?></td>
                        <td>
                            <div class="fw-medium"><?= $escape($row['actor_name']) ?></div>
                            <?php if (!empty($row['actor_full_name'])): ?><div class="small text-secondary"><?= $escape($row['actor_full_name']) ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge <?= $roleBadges[$row['actor_role']] ?? 'bg-secondary-lt text-secondary' ?>"><?= $escape($detail['role']) ?></span></td>
                        <td><?= $escape($detail['action']) ?></td>
                        <td><?= $escape($detail['target']) ?></td>
                        <td class="text-nowrap"><?= $escape($detail['time']) ?></td>
                        <td>
                            <?php if ($detail['success']): ?>
                                <span class="badge bg-success-lt text-success"><i class="ti ti-check me-1"></i>Thành công</span>
                            <?php else: ?>
                                <span class="badge bg-danger-lt text-danger"><i class="ti ti-x me-1"></i>Thất bại</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#audit-detail"
                                    data-log="<?= $escape(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"
                                    aria-label="Xem chi tiết nhật ký">
                                <i class="ti ti-eye me-1"></i>Chi tiết
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows && !$errors): ?>
                    <tr><td colspan="8">
                        <div class="empty py-4">
                            <div class="empty-icon"><i class="ti ti-file-search fs-1 text-secondary"></i></div>
                            <p class="empty-title">Không có nhật ký phù hợp</p>
                            <p class="empty-subtitle text-secondary"><?= $activeFilters ? 'Thử thay đổi hoặc đặt lại bộ lọc.' : 'Chưa có hoạt động nào được ghi nhận.' ?></p>
                        </div>
                    </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($total > 0): ?>
            <div class="card-footer d-flex flex-wrap align-items-center gap-2">
                <p class="m-0 text-secondary">Hiển thị <span class="fw-medium"><?= $from ?></span>–<span class="fw-medium"><?= $to ?></span>
                    trong <span class="fw-medium"><?= number_format($total, 0, ',', '.') ?></span> bản ghi</p>
                <?php if ($pages > 1): ?>
                    <ul class="pagination m-0 ms-auto" aria-label="Phân trang nhật ký">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $escape($pageUrl(max(1, $page - 1))) ?>" aria-label="Trang trước"><i class="ti ti-chevron-left"></i></a>
                        </li>
                        <?php
                        $window = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages],
                            static fn(int $p): bool => $p >= 1 && $p <= $pages));
                        sort($window);
                        $previous = 0;
                        foreach ($window as $p):
                            if ($p - $previous > 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= $escape($pageUrl($p)) ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $p ?></a>
                            </li>
                        <?php $previous = $p; endforeach; ?>
                        <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $escape($pageUrl(min($pages, $page + 1))) ?>" aria-label="Trang sau"><i class="ti ti-chevron-right"></i></a>
                        </li>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="audit-detail" tabindex="-1" aria-labelledby="audit-detail-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="audit-detail-title"><i class="ti ti-file-info me-2 text-primary"></i>Chi tiết nhật ký</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0 audit-detail-list">
                    <?php foreach (['actor' => 'Người thực hiện', 'role' => 'Vai trò', 'action' => 'Hành động', 'target' => 'Đối tượng',
                                    'description' => 'Nội dung hoạt động', 'time' => 'Thời gian', 'ip' => 'Địa chỉ IP', 'result' => 'Kết quả'] as $key => $label): ?>
                        <dt class="col-sm-4 text-secondary fw-normal"><?= $escape($label) ?></dt>
                        <dd class="col-sm-8 fw-medium" data-field="<?= $key ?>">—</dd>
                    <?php endforeach; ?>
                </dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('audit-detail');
    modal.addEventListener('show.bs.modal', function (event) {
        const data = JSON.parse(event.relatedTarget.getAttribute('data-log') || '{}');
        modal.querySelectorAll('[data-field]').forEach(function (cell) {
            const key = cell.getAttribute('data-field');
            const value = data[key];
            cell.textContent = value === undefined || value === null || value === '' ? 'Không ghi nhận' : String(value);
            cell.classList.toggle('text-success', key === 'result' && data.success === true);
            cell.classList.toggle('text-danger', key === 'result' && data.success === false);
        });
    });
    const form = document.getElementById('audit-filter');
    const from = document.getElementById('f-from');
    const to = document.getElementById('f-to');
    const sync = function () {
        to.min = from.value || '';
        const invalid = from.value !== '' && to.value !== '' && to.value < from.value;
        to.classList.toggle('is-invalid', invalid);
        return !invalid;
    };
    from.addEventListener('change', sync);
    to.addEventListener('change', sync);
    sync();
    form.addEventListener('submit', function (event) {
        if (!sync()) { event.preventDefault(); to.focus(); }
    });
})();
</script>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
