<?php
use App\Models\AuditLog;

$pageTitle = $pageHeading = 'Nhật ký hệ thống';
require dirname(__DIR__) . '/layouts/header.php';
$url = $baseUrl . '/admin/audit-logs';
$roleLabels = \App\Models\Role::LABELS + ['guest' => 'Chưa xác thực', 'unknown' => 'Chưa xác định'];
$targets = ['user' => 'Tài khoản', 'period' => 'Đợt thực tập / đồ án', 'milestone' => 'Mốc tiến độ',
            'topic' => 'Đề tài', 'system_settings' => 'Cấu hình hệ thống'];
?>
<div class="card mb-3">
    <form class="card-body row g-3" method="get" action="<?= $escape($url) ?>">
        <label class="col-sm form-label">Tìm kiếm
            <input class="form-control" name="q" value="<?= $escape($filters['q']) ?>">
        </label>
        <label class="col-sm form-label">Tên đăng nhập
            <input class="form-control" name="actor" value="<?= $escape($filters['actor']) ?>">
        </label>
        <label class="col-sm form-label">Hành động
            <select class="form-select" name="action">
                <option value="">Tất cả</option>
                <?php foreach (AuditLog::ACTIONS as $key => $label): ?>
                    <option value="<?= $escape($key) ?>" <?= $filters['action'] === $key ? 'selected' : '' ?>><?= $escape($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="col-sm form-label">Từ ngày
            <input class="form-control" type="date" name="from" value="<?= $escape($filters['from']) ?>">
        </label>
        <label class="col-sm form-label">Đến ngày
            <input class="form-control" type="date" name="to" value="<?= $escape($filters['to']) ?>">
        </label>
        <div><button class="btn btn-primary">Lọc</button> <a class="btn" href="<?= $escape($url) ?>">Đặt lại</a></div>
    </form>
</div>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>Người thực hiện</th><th>Vai trò</th><th>Hành động</th><th>Đối tượng</th><th>Thời gian</th><th>Kết quả</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= $escape($row['actor_name']) ?></td>
                        <td><?= $escape($roleLabels[$row['actor_role']] ?? $row['actor_role']) ?></td>
                        <td><?= $escape(AuditLog::ACTIONS[$row['action']] ?? $row['action']) ?></td>
                        <td><?= $escape(($targets[$row['target_type']] ?? $row['target_type']) . ($row['target_id'] !== null ? ' #' . $row['target_id'] : '')) ?></td>
                        <td><?= $escape($row['created_at']) ?></td>
                        <td><?= $row['result'] === 'success' ? 'Thành công' : 'Thất bại' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows && !$errors): ?><tr><td colspan="6" class="text-secondary">Không có nhật ký phù hợp.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="card-footer d-flex gap-2 align-items-center" aria-label="Phân trang nhật ký">
            <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= $escape($url . '?' . http_build_query($filters + ['page' => $page - 1])) ?>">Trang trước</a><?php endif; ?>
            <span>Trang <?= $page ?> / <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= $escape($url . '?' . http_build_query($filters + ['page' => $page + 1])) ?>">Trang sau</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
