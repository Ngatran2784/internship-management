<?php
use App\Models\SystemSetting;

$pageTitle = $pageHeading = 'Cấu hình hệ thống';
require dirname(__DIR__) . '/layouts/header.php';
?>
<?php if ($success): ?><div class="alert alert-success"><?= $escape($success) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
<form class="card" method="post" action="<?= $escape($baseUrl) ?>/admin/settings">
    <div class="card-body">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <label class="form-label" for="site_name">Tên hiển thị trên sidebar</label>
        <input class="form-control mb-3" name="site_name" id="site_name" required maxlength="100" value="<?= $escape($values['site_name']) ?>">
        <label class="form-label" for="audit_page_size">Số dòng mỗi trang nhật ký</label>
        <select class="form-select" name="audit_page_size" id="audit_page_size" required>
            <?php foreach (SystemSetting::PAGE_SIZES as $size): ?>
                <option value="<?= $escape($size) ?>" <?= $values['audit_page_size'] === $size ? 'selected' : '' ?>><?= $escape($size) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="card-footer"><button class="btn btn-primary">Lưu cấu hình</button></div>
</form>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
