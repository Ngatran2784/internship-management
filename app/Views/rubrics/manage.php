<?php
/**
 * Quản lý bộ tiêu chí (Rubric) theo đợt và loại phiếu. Trưởng bộ môn soạn, kích hoạt, tạo phiên bản;
 * Quản trị viên chỉ xem. Bộ đã dùng để chấm thì khóa sửa để không thay đổi điểm lịch sử.
 */
use App\Models\Rubric;

$pageTitle = 'Bộ tiêu chí đánh giá';
$pageHeading = 'Bộ tiêu chí đánh giá (Rubric)';
$pageDescription = 'Mỗi đợt có tối đa một bộ đang áp dụng cho từng loại phiếu; tổng trọng số phải bằng 100%';
$activePage = 'rubrics';
require dirname(__DIR__) . '/layouts/header.php';
$escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES, 'UTF-8');
$pid = (int)($period['id'] ?? 0);
$statusBadge = ['draft' => 'bg-secondary-lt', 'active' => 'bg-green-lt', 'archived' => 'bg-muted-lt'];
$action = static fn(string $a, int $id, string $label, string $class, string $confirm = '') => '<form method="post" action="' . $escape($baseUrl) . '/rubrics/manage" class="d-inline"'
    . ($confirm !== '' ? ' onsubmit="return confirm(\'' . $escape($confirm) . '\')"' : '') . '>'
    . '<input type="hidden" name="_csrf" value="' . $escape($csrf) . '"><input type="hidden" name="period_id" value="' . $pid . '">'
    . '<input type="hidden" name="id" value="' . $id . '"><button class="btn btn-sm ' . $class . '" name="action" value="' . $a . '">' . $escape($label) . '</button></form>';
?>
<div class="container-xl my-4">
    <?php if (!empty($success)): ?><div class="alert alert-success"><?= $escape($success) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endif; ?>

    <form method="get" action="<?= $escape($baseUrl) ?>/rubrics" class="d-flex gap-2 align-items-end mb-3">
        <div><label class="form-label" for="rubric-period">Đợt</label>
            <select class="form-select" id="rubric-period" name="period_id" onchange="this.form.submit()">
                <?php foreach ($periods as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $pid ? 'selected' : '' ?>><?= $escape($p['code'] . ' · ' . $p['name']) ?></option><?php endforeach; ?>
            </select></div>
        <noscript><button class="btn btn-primary">Xem</button></noscript>
    </form>
    <?php if (!$canManage): ?><div class="alert alert-info">Quản trị viên chỉ xem bộ tiêu chí. Trưởng bộ môn soạn và kích hoạt bộ tiêu chí.</div><?php endif; ?>

    <?php if ($period): ?>
    <section class="card mb-3">
        <div class="table-responsive">
            <table class="table table-vcenter card-table" data-rubric-table>
                <thead><tr><th>Loại phiếu</th><th>Tên bộ tiêu chí</th><th>Thang</th><th>Số tiêu chí</th><th>Tổng trọng số</th><th>Trạng thái</th><th>Phiếu đã chấm</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rubrics as $r): $id = (int)$r['id']; $full = abs((float)$r['total_weight'] - 100) < 0.001; ?>
                    <tr data-rubric-id="<?= $id ?>">
                        <td><?= $escape($formTypes[$r['form_type']] ?? $r['form_type']) ?></td>
                        <td><a href="<?= $escape($baseUrl) ?>/rubrics?period_id=<?= $pid ?>&id=<?= $id ?>"><?= $escape($r['name']) ?></a></td>
                        <td><?= $escape($r['max_score']) ?></td>
                        <td><?= (int)$r['criteria_count'] ?></td>
                        <td class="<?= $full ? 'text-green' : 'text-red' ?>"><?= $escape(number_format((float)$r['total_weight'], 2)) ?>%</td>
                        <td><span class="badge <?= $statusBadge[$r['status']] ?? '' ?>"><?= $escape(Rubric::STATUS_LABELS[$r['status']] ?? $r['status']) ?></span></td>
                        <td><?= (int)$r['used'] ?></td>
                        <td class="text-end text-nowrap">
                            <?php if ($canManage): ?>
                                <?php if ($r['status'] !== 'active' && $r['status'] !== 'archived'): ?><?= $action('activate', $id, 'Kích hoạt', 'btn-success') ?><?php endif; ?>
                                <?= $action('duplicate', $id, 'Tạo phiên bản mới', 'btn-outline-primary') ?>
                                <?php if ($r['status'] !== 'archived'): ?><?= $action('archive', $id, 'Lưu trữ', 'btn-outline-secondary', 'Lưu trữ bộ tiêu chí này? Phiếu đã chấm vẫn giữ nguyên.') ?><?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rubrics): ?><tr><td colspan="8" class="text-secondary">Đợt chưa có bộ tiêu chí.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($canManage): ?>
    <section class="card mb-3">
        <div class="card-header"><h2 class="card-title">Tạo bộ tiêu chí mới</h2></div>
        <form method="post" action="<?= $escape($baseUrl) ?>/rubrics/manage" class="card-body row g-2 align-items-end">
            <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>"><input type="hidden" name="period_id" value="<?= $pid ?>">
            <div class="col-md-3"><label class="form-label" for="new-type">Loại phiếu</label>
                <select class="form-select" id="new-type" name="form_type">
                    <?php foreach ($formTypes as $code => $label): if ($code === 'enterprise' && $period['type'] !== 'internship') continue; ?>
                        <option value="<?= $escape($code) ?>"><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="col-md-5"><label class="form-label" for="new-name">Tên bộ tiêu chí</label><input class="form-control" id="new-name" name="name" required maxlength="255"></div>
            <div class="col-md-2"><label class="form-label" for="new-max">Thang điểm</label><input class="form-control" id="new-max" name="max_score" value="10" required></div>
            <div class="col-md-2"><button class="btn btn-primary w-100" name="action" value="create">Tạo nháp</button></div>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($editing): $locked = (int)$editing['used'] > 0 || $editing['status'] === 'archived' || !$canManage; ?>
    <section class="card" id="rubric-editor">
        <div class="card-header"><h2 class="card-title"><?= $escape(($formTypes[$editing['form_type']] ?? '') . ' · ' . $editing['name']) ?></h2></div>
        <?php if ((int)$editing['used'] > 0): ?><div class="alert alert-warning m-3">Bộ tiêu chí đã dùng cho <?= (int)$editing['used'] ?> phiếu chấm nên không sửa được (bảo toàn điểm lịch sử). Hãy "Tạo phiên bản mới", sửa và kích hoạt bản mới.</div><?php endif; ?>
        <form method="post" action="<?= $escape($baseUrl) ?>/rubrics/manage" class="card-body">
            <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>"><input type="hidden" name="period_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
            <div class="row g-2 mb-3">
                <div class="col-md-6"><label class="form-label" for="edit-name">Tên</label><input class="form-control" id="edit-name" name="name" value="<?= $escape($editing['name']) ?>" <?= $locked ? 'disabled' : '' ?>></div>
                <div class="col-md-6"><label class="form-label" for="edit-desc">Mô tả</label><input class="form-control" id="edit-desc" name="description" value="<?= $escape($editing['description']) ?>" <?= $locked ? 'disabled' : '' ?>></div>
            </div>
            <table class="table table-sm" data-criteria-table>
                <thead><tr><th style="width:8%">Mã</th><th>Tiêu chí</th><th>Mô tả</th><th style="width:10%">Trọng số (%)</th><th style="width:10%">Điểm tối đa</th></tr></thead>
                <tbody>
                <?php $rowsShown = $editing['criteria']; if (!$locked) { $rowsShown = array_merge($rowsShown, array_fill(0, 3, [])); }
                foreach ($rowsShown as $i => $c): ?>
                    <tr>
                        <td><input class="form-control form-control-sm" name="criteria[<?= $i ?>][code]" value="<?= $escape($c['code'] ?? '') ?>" <?= $locked ? 'disabled' : '' ?>></td>
                        <td><input class="form-control form-control-sm" name="criteria[<?= $i ?>][title]" value="<?= $escape($c['title'] ?? '') ?>" <?= $locked ? 'disabled' : '' ?>></td>
                        <td><input class="form-control form-control-sm" name="criteria[<?= $i ?>][description]" value="<?= $escape($c['description'] ?? '') ?>" <?= $locked ? 'disabled' : '' ?>></td>
                        <td><input class="form-control form-control-sm" data-weight name="criteria[<?= $i ?>][weight]" value="<?= $escape($c['weight'] ?? '') ?>" <?= $locked ? 'disabled' : '' ?>></td>
                        <td><input class="form-control form-control-sm" name="criteria[<?= $i ?>][max_score]" value="<?= $escape($c['max_score'] ?? '10') ?>" <?= $locked ? 'disabled' : '' ?>></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><th colspan="3" class="text-end">Tổng trọng số</th><th id="weight-total">—</th><th></th></tr></tfoot>
            </table>
            <?php if (!$locked): ?><button class="btn btn-primary" name="action" value="save">Lưu tiêu chí</button>
                <span class="text-secondary small ms-2">Để trống dòng nào thì dòng đó bị bỏ qua. Kích hoạt chỉ được khi tổng trọng số đúng 100%.</span><?php endif; ?>
        </form>
    </section>
    <script>
    (() => {
        const out = document.getElementById('weight-total');
        const update = () => {
            let sum = 0;
            document.querySelectorAll('[data-weight]').forEach((i) => { const v = parseFloat(String(i.value).replace(',', '.')); if (!Number.isNaN(v)) sum += v; });
            out.textContent = sum.toFixed(2) + '%';
            out.className = Math.abs(sum - 100) < 0.001 ? 'text-green' : 'text-red';
        };
        document.querySelectorAll('[data-weight]').forEach((i) => i.addEventListener('input', update));
        update();
    })();
    </script>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
