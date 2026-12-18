<?php
/**
 * Danh sách sinh viên đủ điều kiện của đợt: kết quả hệ thống tự xét, lý do từng trường hợp,
 * xác nhận hàng loạt và ngoại lệ có lý do (Trưởng bộ môn). Quản trị viên chỉ xem.
 */
use App\Services\EligibilityEvaluator;

$pageTitle = 'Danh sách sinh viên đủ điều kiện';
$pageHeading = 'Danh sách sinh viên đủ điều kiện';
$pageDescription = 'Hệ thống tự xét theo quy định của đợt; Trưởng bộ môn xác nhận và xử lý ngoại lệ';
$activePage = 'eligibility';
require dirname(__DIR__) . '/layouts/header.php';
$escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES, 'UTF-8');
$rows = $pager['rows'];
$id = (int)$period['id'];
$badge = [EligibilityEvaluator::ELIGIBLE => ['bg-green-lt', 'Đủ điều kiện'], EligibilityEvaluator::INELIGIBLE => ['bg-red-lt', 'Chưa đủ điều kiện'], EligibilityEvaluator::MISSING => ['bg-yellow-lt', 'Thiếu dữ liệu để xét']];
$scopes = ['all' => 'Trong phạm vi đợt', 'eligible' => 'Hệ thống xét: đủ điều kiện', 'ineligible' => 'Hệ thống xét: chưa đủ', 'missing_data' => 'Thiếu dữ liệu để xét',
    'pending_confirm' => 'Đủ điều kiện, chưa xác nhận', 'confirmed' => 'Đã xác nhận', 'drift' => 'Đã xác nhận nhưng nay không còn đạt', 'registered' => 'Đã đăng ký',
    'unregistered' => 'Chưa đăng ký', 'assigned' => 'Đã phân công', 'out_of_scope' => 'Ngoài phạm vi đợt'];
$exportUrl = $baseUrl . '/periods/eligibility/export?' . http_build_query(['period_id' => $id] + array_filter($filters, static fn($v) => $v !== ''));
?>
<div class="container-xl my-4">
    <?php if (!empty($success)): ?><div class="alert alert-success"><?= $escape($success) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endif; ?>

    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end mb-3">
        <form method="get" action="<?= $escape($baseUrl) ?>/periods/eligibility" class="d-flex gap-2 align-items-end">
            <div><label class="form-label" for="elig-period">Đợt</label>
                <select class="form-select" id="elig-period" name="period_id" onchange="this.form.submit()">
                    <?php foreach ($periods as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $id ? 'selected' : '' ?>><?= $escape($p['code'] . ' · ' . $p['name']) ?></option><?php endforeach; ?>
                </select></div>
            <noscript><button class="btn btn-primary" type="submit">Xem</button></noscript>
        </form>
        <div class="text-secondary small"><?= $escape(($period['type'] === 'graduation_project' ? 'Đồ án tốt nghiệp' : 'Thực tập') . ' · ' . $period['start_date'] . ' → ' . $period['end_date']) ?></div>
    </div>

    <div class="row g-2 mb-3">
        <?php foreach (['auto_eligible' => ['Hệ thống xét: đủ điều kiện', 'text-green'], 'auto_ineligible' => ['Chưa đủ điều kiện', 'text-red'], 'auto_missing' => ['Thiếu dữ liệu để xét', 'text-yellow'],
            'pending_confirm' => ['Đủ điều kiện, chờ xác nhận', 'text-blue'], 'eligible' => ['Đã xác nhận (chính thức)', ''], 'registered' => ['Đã đăng ký', ''], 'unregistered' => ['Chưa đăng ký', ''], 'assigned' => ['Đã phân công', '']] as $key => [$label, $tone]): ?>
            <div class="col-6 col-lg-3"><div class="border rounded p-2"><div class="text-secondary small"><?= $escape($label) ?></div><strong class="fs-2 <?= $tone ?>" data-stat="<?= $key ?>"><?= (int)$summary[$key] ?></strong></div></div>
        <?php endforeach; ?>
    </div>
    <?php if ((int)$summary['drift'] > 0): ?>
        <div class="alert alert-warning">Có <strong><?= (int)$summary['drift'] ?></strong> sinh viên đã được xác nhận nhưng theo dữ liệu hiện tại không còn đạt điều kiện. Danh sách chính thức và phân công đã công bố <strong>không bị thay đổi tự động</strong>; hãy xem lại từng trường hợp.</div>
    <?php endif; ?>

    <section class="card mb-3">
        <div class="card-header"><h2 class="card-title">Điều kiện của đợt</h2></div>
        <div class="card-body small">
            <?php $has = false; foreach ([['Ngành', $rules['majors']], ['Khóa', $rules['cohorts']], ['Lớp', $rules['classes']]] as [$label, $list]): if ($list): $has = true; ?>
                <span class="badge bg-azure-lt me-1"><?= $escape($label) ?>: <?= $escape(implode(', ', $list)) ?></span>
            <?php endif; endforeach; ?>
            <?php if ($rules['min_credits'] !== null): $has = true; ?><span class="badge bg-azure-lt me-1">Tín chỉ tích lũy ≥ <?= (int)$rules['min_credits'] ?></span><?php endif; ?>
            <?php if ($rules['min_credit_ratio'] !== null): $has = true; ?><span class="badge bg-azure-lt me-1">≥ <?= $escape($rules['min_credit_ratio']) ?>% của <?= (int)$rules['program_credits'] ?> tín chỉ</span><?php endif; ?>
            <?php if ($rules['min_gpa'] !== null): $has = true; ?><span class="badge bg-azure-lt me-1">GPA ≥ <?= $escape($rules['min_gpa']) ?></span><?php endif; ?>
            <?php if ($rules['prerequisites']): $has = true; ?><span class="badge bg-azure-lt me-1">Tiên quyết: <?= $escape(implode(', ', $rules['prerequisites'])) ?></span><?php endif; ?>
            <?php if ($rules['completed_blocks']): $has = true; ?><span class="badge bg-azure-lt me-1">Chưa hoàn thành: <?= $escape(implode(', ', $rules['completed_blocks'])) ?></span><?php endif; ?>
            <span class="badge bg-azure-lt me-1">Trạng thái học tập: <?= $escape(implode(', ', array_map(static fn($c) => EligibilityEvaluator::ACADEMIC_STATUSES[$c] ?? $c, $rules['allowed_statuses']))) ?></span>
            <?php if (!$has): ?><span class="text-secondary">Đợt chưa đặt điều kiện về ngành, khóa, lớp, tín chỉ hay GPA: mọi sinh viên đang học đều được xét là đủ điều kiện.</span><?php endif; ?>
            <?php if (\App\Controllers\AuthController::hasRole('admin')): ?><div class="mt-2"><a href="<?= $escape($baseUrl) ?>/periods/edit?id=<?= $id ?>#eligibility-rules">Sửa điều kiện của đợt</a> · <a href="<?= $escape($baseUrl) ?>/academic-records">Dữ liệu học tập</a></div><?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-body border-bottom">
            <form method="get" action="<?= $escape($baseUrl) ?>/periods/eligibility" class="row g-2">
                <input type="hidden" name="period_id" value="<?= $id ?>">
                <div class="col-md-4"><label class="form-label" for="f-keyword">Mã hoặc tên sinh viên</label><input class="form-control" id="f-keyword" name="keyword" maxlength="150" value="<?= $escape($filters['keyword']) ?>"></div>
                <div class="col-md-4"><label class="form-label" for="f-scope">Hiển thị</label><select class="form-select" id="f-scope" name="scope"><?php foreach ($scopes as $v => $l): ?><option value="<?= $v ?>" <?= $filters['scope'] === $v ? 'selected' : '' ?>><?= $escape($l) ?></option><?php endforeach; ?></select></div>
                <?php foreach (['major' => 'Ngành', 'cohort' => 'Khóa', 'class' => 'Lớp'] as $key => $label): ?>
                    <div class="col-md-4 col-lg-<?= $key === 'major' ? 4 : 2 ?>"><label class="form-label" for="f-<?= $key ?>"><?= $label ?></label><select class="form-select" id="f-<?= $key ?>" name="<?= $key ?>"><option value="">Tất cả</option><?php foreach ($options[$key] as $v): ?><option value="<?= $escape($v) ?>" <?= $filters[$key] === $v ? 'selected' : '' ?>><?= $escape($v) ?></option><?php endforeach; ?></select></div>
                <?php endforeach; ?>
                <div class="col-12 d-flex gap-2 flex-wrap"><button class="btn btn-primary" type="submit"><i class="ti ti-filter me-1"></i>Tìm và lọc</button>
                    <a class="btn btn-outline-secondary" href="<?= $escape($baseUrl) ?>/periods/eligibility?period_id=<?= $id ?>">Đặt lại</a>
                    <a class="btn btn-outline-success" download href="<?= $escape($exportUrl) ?>">Xuất Excel</a></div>
            </form>
        </div>

        <form method="post" action="<?= $escape($baseUrl) ?>/periods/eligibility" id="elig-form">
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="period_id" value="<?= $id ?>">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><?php if ($canConfirm): ?><th style="width:2rem"><input class="form-check-input" type="checkbox" id="elig-all" aria-label="Chọn cả trang"></th><?php endif; ?><th>Sinh viên</th><th>Ngành / Khóa / Lớp</th><th>Tín chỉ · GPA</th><th>Kết quả xét và lý do</th><th>Danh sách chính thức</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $u): [$cls, $label] = $badge[$u['evaluation']]; ?>
                        <tr>
                            <?php if ($canConfirm): ?><td><input class="form-check-input" type="checkbox" name="student_ids[]" value="<?= (int)$u['id'] ?>" aria-label="Chọn <?= $escape($u['username']) ?>"></td><?php endif; ?>
                            <td><strong><?= $escape($u['username']) ?></strong><div><?= $escape($u['full_name']) ?></div><?php if (!$u['status']): ?><span class="badge bg-red-lt">Tài khoản khóa</span><?php endif; ?></td>
                            <td><?= $escape($u['major']) ?: '—' ?><div class="text-secondary small"><?= $escape(($u['cohort'] ?: '—') . ' / ' . ($u['class'] ?: '—')) ?></div></td>
                            <td><?= $u['credits'] === null ? '<span class="text-secondary">Chưa có dữ liệu</span>' : (int)$u['credits'] . ' tín chỉ' ?><div class="text-secondary small">GPA <?= $u['gpa'] === null ? '—' : $escape($u['gpa']) ?></div></td>
                            <td><span class="badge <?= $cls ?>"><?= $escape($label) ?></span><?php if (!$u['in_scope']): ?> <span class="badge bg-secondary-lt">Ngoài phạm vi</span><?php endif; ?>
                                <ul class="small mb-0 ps-3 mt-1"><?php foreach ($u['reasons'] as $r): ?><li><?= $escape($r) ?></li><?php endforeach; ?></ul></td>
                            <td><?php if ($u['enrolled']): ?><span class="badge bg-green-lt">Đã xác nhận</span><?php if ($u['exception_reason']): ?><div class="small">Ngoại lệ: <?= $escape($u['exception_reason']) ?></div><?php endif; ?>
                                <?php if ($u['drift']): ?><div class="small text-warning">Nay không còn đạt điều kiện</div><?php endif; ?>
                                <?php else: ?><span class="badge bg-secondary-lt">Chưa xác nhận</span><?php endif; ?>
                                <?php if ($u['registered']): ?><span class="badge bg-blue-lt">Đã đăng ký</span><?php endif; ?><?php if ($u['assigned']): ?><span class="badge bg-purple-lt">Đã phân công</span><?php endif; ?>
                                <?php if ($canConfirm && !$u['enrolled'] && $u['evaluation'] !== EligibilityEvaluator::ELIGIBLE && $u['status']): ?>
                                    <div><button type="button" class="btn btn-sm btn-outline-warning mt-1" data-exception="<?= (int)$u['id'] ?>" data-name="<?= $escape($u['username'] . ' · ' . $u['full_name']) ?>">Xác nhận ngoại lệ</button></div>
                                <?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-secondary py-4">Không có sinh viên phù hợp bộ lọc.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($canConfirm): ?>
            <div class="card-footer d-flex flex-wrap gap-2">
                <button class="btn btn-primary" name="action" value="confirm_all" type="submit" data-confirm="Xác nhận tất cả sinh viên hệ thống xét là đủ điều kiện (<?= (int)$summary['pending_confirm'] ?> sinh viên)?"><i class="ti ti-checks me-1"></i>Xác nhận tất cả sinh viên đủ điều kiện (<?= (int)$summary['pending_confirm'] ?>)</button>
                <button class="btn btn-outline-primary" name="action" value="confirm_selected" type="submit">Xác nhận các dòng đã chọn</button>
                <button class="btn btn-outline-danger" name="action" value="remove" type="submit" data-confirm="Loại các sinh viên đã chọn khỏi danh sách chính thức? Sinh viên đã có nguyện vọng, phân công hoặc dữ liệu nghiệp vụ sẽ không bị loại.">Loại khỏi danh sách</button>
            </div>
            <?php endif; ?>
        </form>
        <?= \App\Core\Pager::footer($pager, $baseUrl . '/periods/eligibility') ?>
    </section>
</div>

<?php if ($canConfirm): ?>
<div class="modal fade" id="elig-exception" tabindex="-1" aria-labelledby="elig-exception-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="<?= $escape($baseUrl) ?>/periods/eligibility">
    <div class="modal-header"><h2 class="modal-title" id="elig-exception-title">Xác nhận ngoại lệ</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
    <div class="modal-body">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="period_id" value="<?= $id ?>"><input type="hidden" name="action" value="exception"><input type="hidden" name="student_id" value="">
        <p class="mb-2">Sinh viên: <strong data-ex-name></strong></p>
        <label class="form-label" for="ex-reason">Lý do ngoại lệ (10–255 ký tự) <span class="text-danger">*</span></label>
        <textarea class="form-control" id="ex-reason" name="reason" rows="3" minlength="10" maxlength="255" required></textarea>
        <small class="text-secondary">Lý do được lưu cùng người xác nhận và thời điểm xác nhận.</small>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-warning">Xác nhận ngoại lệ</button></div>
</form></div></div>
<script>
document.getElementById('elig-all')?.addEventListener('change', function () {
    document.querySelectorAll('#elig-form input[name="student_ids[]"]').forEach(i => i.checked = this.checked);
});
document.getElementById('elig-form')?.addEventListener('submit', function (e) {
    const b = e.submitter; if (!b) return;
    if (b.dataset.confirm && !confirm(b.dataset.confirm)) { e.preventDefault(); return; }
    if (b.value !== 'confirm_all' && !this.querySelector('input[name="student_ids[]"]:checked')) { e.preventDefault(); alert('Vui lòng chọn ít nhất một sinh viên.'); }
});
document.querySelectorAll('[data-exception]').forEach(btn => btn.addEventListener('click', () => {
    const m = document.getElementById('elig-exception');
    m.querySelector('[name="student_id"]').value = btn.dataset.exception;
    m.querySelector('[data-ex-name]').textContent = btn.dataset.name;
    bootstrap.Modal.getOrCreateInstance(m).show();
}));
</script>
<?php endif; ?>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
