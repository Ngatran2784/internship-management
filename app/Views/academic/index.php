<?php
/** Dữ liệu học tập chính thức của sinh viên (Quản trị viên). Sinh viên chỉ xem, không sửa. */
$pageTitle = 'Dữ liệu học tập sinh viên';
$pageHeading = 'Dữ liệu học tập sinh viên';
$pageDescription = 'Tín chỉ tích lũy, GPA, trạng thái và học phần đã hoàn thành dùng để tự động xét điều kiện tham gia đợt';
$activePage = 'academic-records';
require dirname(__DIR__) . '/layouts/header.php';
$escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES, 'UTF-8');
$rows = $pager['rows'] ?? [];
$query = http_build_query(array_filter($filters, static fn($v) => $v !== ''));
?>
<div class="container-xl my-4">
    <?php if (!empty($success)): ?><div class="alert alert-success"><?= $escape($success) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endif; ?>

    <section class="card mb-4">
        <div class="card-header"><h2 class="card-title">Nhập từ Excel</h2></div>
        <div class="card-body">
            <form method="post" action="<?= $escape($baseUrl) ?>/academic-records/import" enctype="multipart/form-data" class="row g-2 align-items-end">
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <div class="col-md-6"><label class="form-label" for="records-file">Tệp .xlsx (cột: <?= $escape(implode(' · ', $columns)) ?>)</label>
                    <input class="form-control" id="records-file" name="records" type="file" accept=".xlsx" required></div>
                <div class="col-md-6 d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary" type="submit"><i class="ti ti-upload me-1"></i>Nhập Excel</button>
                    <a class="btn btn-outline-secondary" download href="<?= $escape($baseUrl) ?>/academic-records/template">Tải mẫu</a>
                    <a class="btn btn-outline-secondary" download href="<?= $escape($baseUrl) ?>/academic-records/template?data=1&amp;<?= $escape($query) ?>">Xuất dữ liệu hiện có</a>
                </div>
            </form>
            <p class="text-secondary small mt-2 mb-0">Một dòng sai thì không nhập dòng nào. Dữ liệu chỉ do Quản trị viên cập nhật; sinh viên chỉ được xem.</p>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="card-title">Danh sách sinh viên (<?= (int)$pager['total'] ?>)</h2></div>
        <div class="card-body border-bottom">
            <form method="get" action="<?= $escape($baseUrl) ?>/academic-records" class="row g-2">
                <div class="col-md-4"><input class="form-control" name="keyword" placeholder="Mã hoặc tên sinh viên" value="<?= $escape($filters['keyword']) ?>"></div>
                <div class="col-md-2"><input class="form-control" name="major" placeholder="Ngành" value="<?= $escape($filters['major']) ?>"></div>
                <div class="col-md-2"><input class="form-control" name="cohort" placeholder="Khóa" value="<?= $escape($filters['cohort']) ?>"></div>
                <div class="col-md-2"><input class="form-control" name="class" placeholder="Lớp" value="<?= $escape($filters['class']) ?>"></div>
                <div class="col-md-2"><select class="form-select" name="data" aria-label="Dữ liệu">
                    <option value="">Tất cả</option><option value="missing" <?= $filters['data'] === 'missing' ? 'selected' : '' ?>>Chưa có dữ liệu</option>
                    <option value="present" <?= $filters['data'] === 'present' ? 'selected' : '' ?>>Đã có dữ liệu</option></select></div>
                <div class="col-12"><button class="btn btn-primary" type="submit">Tìm</button> <a class="btn btn-outline-secondary" href="<?= $escape($baseUrl) ?>/academic-records">Đặt lại</a></div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead><tr><th>Sinh viên</th><th>Ngành / Khóa / Lớp</th><th>Tín chỉ</th><th>GPA</th><th>Trạng thái</th><th>Học phần hoàn thành</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): $has = $r['has_record'] !== null; $form = 'f' . (int)$r['id']; ?>
                    <tr>
                        <td><strong><?= $escape($r['username']) ?></strong><div><?= $escape($r['full_name']) ?></div></td>
                        <?php if ($has || true): ?>
                        <td>
                            <input form="<?= $form ?>" class="form-control form-control-sm mb-1" name="major" placeholder="Ngành" value="<?= $escape($r['major'] ?? '') ?>" aria-label="Ngành của <?= $escape($r['username']) ?>">
                            <div class="d-flex gap-1"><input form="<?= $form ?>" class="form-control form-control-sm" name="cohort" placeholder="Khóa" value="<?= $escape($r['cohort'] ?? '') ?>" aria-label="Khóa"><input form="<?= $form ?>" class="form-control form-control-sm" name="class_name" placeholder="Lớp" value="<?= $escape($r['class_name'] ?? '') ?>" aria-label="Lớp"></div>
                        </td>
                        <td style="width:6rem"><input form="<?= $form ?>" class="form-control form-control-sm" name="credits_earned" type="number" min="0" max="400" required value="<?= $escape($r['credits_earned'] ?? '') ?>" aria-label="Tín chỉ tích lũy của <?= $escape($r['username']) ?>"></td>
                        <td style="width:6rem"><input form="<?= $form ?>" class="form-control form-control-sm" name="gpa" type="number" step="0.01" min="0" max="4" value="<?= $escape($r['gpa'] ?? '') ?>" aria-label="GPA"></td>
                        <td><select form="<?= $form ?>" class="form-select form-select-sm" name="academic_status" aria-label="Trạng thái học tập"><?php foreach ($statuses as $code => $label): ?><option value="<?= $code ?>" <?= ($r['academic_status'] ?? 'studying') === $code ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select></td>
                        <td><input form="<?= $form ?>" class="form-control form-control-sm" name="completed_courses" placeholder="Mã học phần, cách nhau dấu phẩy" value="<?= $escape(implode(', ', json_decode($r['completed_courses'] ?? '[]', true) ?: [])) ?>" aria-label="Học phần đã hoàn thành"></td>
                        <td class="text-nowrap">
                            <form id="<?= $form ?>" method="post" action="<?= $escape($baseUrl) ?>/academic-records/save"><input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="student_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-primary" type="submit">Lưu</button></form>
                            <?php if (!$has): ?><span class="badge bg-yellow-lt d-block mt-1">Chưa có dữ liệu</span><?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4">Không có sinh viên phù hợp.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\Pager::footer($pager, $baseUrl . '/academic-records') ?>
    </section>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
