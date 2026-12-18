<?php
use App\Models\AuditLog;
use App\Models\SystemSetting;

$pageTitle = 'Cấu hình hệ thống';
$pageHeading = 'Cấu hình hệ thống';
$pageDescription = 'Thiết lập nhận diện, hiển thị, bảo mật đăng nhập và ghi nhật ký của hệ thống';
$activePage = 'settings';
require dirname(__DIR__) . '/layouts/header.php';

$schema = SystemSetting::SCHEMA;
$fieldError = static fn(string $key): ?string => $errors[$key] ?? null;
$invalid = static fn(string $key): string => isset($errors[$key]) ? ' is-invalid' : '';
$default = static fn(string $key): string => SystemSetting::DEFAULTS[$key];
$numberField = static function (string $key, string $unit) use ($schema, $values, $escape, $invalid, $fieldError, $default): string {
    $rule = $schema[$key];
    $html = '<label class="form-label required" for="' . $key . '">' . $escape($rule['label']) . '</label>'
        . '<div class="input-group settings-input">'
        . '<input class="form-control' . $invalid($key) . '" type="number" inputmode="numeric" id="' . $key . '" name="' . $key . '"'
        . ' min="' . $rule['min'] . '" max="' . $rule['max'] . '" step="1" required value="' . $escape($values[$key]) . '">'
        . '<span class="input-group-text">' . $escape($unit) . '</span>'
        . '<div class="invalid-feedback">' . $escape($fieldError($key) ?? "Nhập số nguyên từ {$rule['min']} đến {$rule['max']}.") . '</div>'
        . '</div><div class="form-hint">Từ ' . $rule['min'] . ' đến ' . $rule['max'] . '. Mặc định: ' . $escape($default($key)) . '.</div>';
    return $html;
};
?>
<style>.admin-settings .settings-input{max-width:20rem}.admin-settings .card-header{gap:.25rem}</style>
<div class="container-xl admin-settings">
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible d-flex align-items-center gap-2" role="status">
            <i class="ti ti-circle-check fs-3"></i><div><?= $escape($success) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
            <i class="ti ti-alert-circle fs-3"></i>
            <div>
                <div class="fw-medium">Chưa lưu được cấu hình.</div>
                <?php foreach ($errors as $error): ?><div><?= $escape($error) ?></div><?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if (!$tableReady): ?>
        <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
            <i class="ti ti-database-exclamation fs-3"></i>
            <div>Cơ sở dữ liệu chưa có bảng cấu hình. Hệ thống đang dùng giá trị mặc định; chạy php database/migrations/upgrade_database.php --apply để lưu được cấu hình.</div>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= $escape($baseUrl) ?>/admin/settings" id="settings-form" novalidate>
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <div class="row row-cards">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <span class="avatar avatar-sm bg-primary-lt text-primary me-2"><i class="ti ti-building-community"></i></span>
                        <div>
                            <h3 class="card-title">Cấu hình chung</h3>
                            <div class="card-subtitle">Thông tin nhận diện hiển thị cho người dùng</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label required" for="system_name"><?= $escape($schema['system_name']['label']) ?></label>
                            <input class="form-control<?= $invalid('system_name') ?>" id="system_name" name="system_name" required
                                   maxlength="<?= $schema['system_name']['max'] ?>" pattern="[^<>]+" value="<?= $escape($values['system_name']) ?>">
                            <div class="invalid-feedback"><?= $escape($fieldError('system_name') ?? 'Nhập từ 1 đến 150 ký tự, không chứa dấu < >.') ?></div>
                            <div class="form-hint">Hiển thị trên tiêu đề trang đăng nhập và tab trình duyệt.</div>
                        </div>
                        <div>
                            <label class="form-label required" for="site_name"><?= $escape($schema['site_name']['label']) ?></label>
                            <input class="form-control<?= $invalid('site_name') ?>" id="site_name" name="site_name" required
                                   maxlength="<?= $schema['site_name']['max'] ?>" pattern="[^<>]+" value="<?= $escape($values['site_name']) ?>">
                            <div class="invalid-feedback"><?= $escape($fieldError('site_name') ?? 'Nhập từ 1 đến 100 ký tự, không chứa dấu < >.') ?></div>
                            <div class="form-hint">Hiển thị cạnh logo ở đầu thanh điều hướng.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <span class="avatar avatar-sm bg-azure-lt text-azure me-2"><i class="ti ti-layout-list"></i></span>
                        <div>
                            <h3 class="card-title">Cấu hình hiển thị</h3>
                            <div class="card-subtitle">Cách trình bày dữ liệu dạng bảng</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <label class="form-label required" for="audit_page_size"><?= $escape($schema['audit_page_size']['label']) ?></label>
                        <select class="form-select settings-input<?= $invalid('audit_page_size') ?>" name="audit_page_size" id="audit_page_size" required>
                            <?php foreach ($schema['audit_page_size']['options'] as $size): ?>
                                <option value="<?= $escape($size) ?>" <?= $values['audit_page_size'] === $size ? 'selected' : '' ?>><?= $escape($size) ?> dòng</option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= $escape($fieldError('audit_page_size') ?? 'Chọn số dòng hợp lệ.') ?></div>
                        <div class="form-hint">Áp dụng cho bảng Nhật ký hệ thống. Mặc định: <?= $escape($default('audit_page_size')) ?> dòng.</div>
                        <div class="mt-3"><?= $numberField('reviewer_default_quota', 'hồ sơ') ?></div>
                        <div class="form-hint">Áp dụng khi Trưởng bộ môn chưa đặt chỉ tiêu mặc định cho đợt hoặc chỉ tiêu riêng cho giảng viên.</div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <span class="avatar avatar-sm bg-orange-lt text-orange me-2"><i class="ti ti-shield-lock"></i></span>
                        <div>
                            <h3 class="card-title">Cấu hình bảo mật</h3>
                            <div class="card-subtitle">Phiên đăng nhập và chống dò mật khẩu</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="mb-3"><?= $numberField('session_timeout_minutes', 'phút') ?></div>
                        <div class="row g-3">
                            <div class="col-sm-6"><?= $numberField('login_max_attempts', 'lần') ?></div>
                            <div class="col-sm-6"><?= $numberField('login_lock_minutes', 'phút') ?></div>
                        </div>
                        <div class="form-hint mt-3">
                            <i class="ti ti-info-circle me-1"></i>Phiên bị đăng xuất khi không thao tác quá thời gian hết hạn.
                            Nhập sai liên tiếp đủ số lần tối đa thì tên đăng nhập đó bị khóa tạm thời.
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <span class="avatar avatar-sm bg-green-lt text-green me-2"><i class="ti ti-history"></i></span>
                        <div>
                            <h3 class="card-title">Cấu hình nhật ký</h3>
                            <div class="card-subtitle">Các hoạt động được ghi nhận</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <input type="hidden" name="audit_business_events" value="0">
                        <label class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" name="audit_business_events" value="1" <?= $values['audit_business_events'] === '1' ? 'checked' : '' ?>>
                            <span class="form-check-label">Ghi nhật ký nghiệp vụ</span>
                        </label>
                        <div class="form-hint mb-3">Duyệt/từ chối đề tài, phân công, công bố, hủy phân công, gán phản biện.</div>
                        <div class="subheader mb-2">Nhật ký bảo mật luôn được ghi</div>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach (AuditLog::SECURITY_ACTIONS as $action): ?>
                                <span class="badge bg-primary-lt text-primary"><i class="ti ti-lock me-1"></i><?= $escape(AuditLog::ACTIONS[$action]) ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="form-hint mt-2">Không ghi mật khẩu, token hay tên đăng nhập đã nhập ở lần đăng nhập thất bại.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-body d-flex flex-wrap align-items-center gap-2">
                <div class="text-secondary small me-auto"><i class="ti ti-info-circle me-1"></i>Cấu hình được áp dụng ngay sau khi lưu.</div>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#reset-confirm">
                    <i class="ti ti-restore me-1"></i>Khôi phục mặc định
                </button>
                <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Lưu thay đổi</button>
            </div>
        </div>
    </form>
</div>

<div class="modal fade" id="reset-confirm" tabindex="-1" aria-labelledby="reset-confirm-title" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <form class="modal-content" method="post" action="<?= $escape($baseUrl) ?>/admin/settings/reset">
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <div class="modal-status bg-danger"></div>
            <div class="modal-body text-center py-4">
                <i class="ti ti-alert-triangle text-danger mb-2" style="font-size: 2.5rem"></i>
                <h3 id="reset-confirm-title">Khôi phục mặc định?</h3>
                <div class="text-secondary">Mọi cấu hình sẽ trở về giá trị mặc định và được áp dụng ngay. Thao tác được ghi vào nhật ký.</div>
            </div>
            <div class="modal-footer">
                <div class="w-100 d-flex gap-2">
                    <button type="button" class="btn w-100" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-danger w-100">Khôi phục</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('settings-form');
    form.addEventListener('submit', function (event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
            const first = form.querySelector(':invalid');
            if (first) { first.focus(); }
        }
        form.classList.add('was-validated');
    });
})();
</script>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
