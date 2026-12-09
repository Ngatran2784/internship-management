<?php
/**
 * Form dùng chung cho Thêm / Sửa Doanh nghiệp (S7-04 A).
 * Trường khớp 100% bảng `enterprises` trong create_enterprise_positions.sql và Enterprise::validate().
 */

$pageTitle = $formTitle ?? 'Thông tin doanh nghiệp';
$pageHeading = $formTitle ?? 'Thông tin doanh nghiệp';
$activePage = 'enterprises';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$isEdit = !empty($isEdit);
$enterprise = is_array($enterprise ?? null) ? $enterprise : [];
$old = is_array($old ?? null) ? $old : $enterprise;
$errors = is_array($errors ?? null) ? $errors : [];
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$actionPath = isset($actionPath) && is_string($actionPath) && $actionPath !== '' ? $actionPath : null;
$backPath = isset($backPath) && is_string($backPath) && $backPath !== '' ? $backPath : '/enterprises';
$canSubmit = !empty($canSubmit) && $actionPath !== null;

$val = static fn (string $field): string => (string)($old[$field] ?? ($enterprise[$field] ?? ''));
$err = static fn (string $field): ?string => isset($errors[$field]) && $errors[$field] !== '' ? (string)$errors[$field] : null;
?>

<div class="container-xl my-4">
    <div class="mb-3">
        <a href="<?= $escape($baseUrl . $backPath) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="ti ti-arrow-left me-1"></i>Quay lại danh sách
        </a>
    </div>

    <div class="mb-4">
        <h1 class="h2 mb-1">
            <i class="ti <?= $isEdit ? 'ti-building-cog' : 'ti-building-plus' ?> text-primary me-2"></i><?= $escape($formTitle) ?>
        </h1>
        <p class="text-secondary mb-0">Khai báo đầy đủ thông tin hồ sơ doanh nghiệp theo chuẩn tiếp nhận thực tập.</p>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger mb-4" role="alert">
            <i class="ti ti-alert-circle me-2"></i><?= $escape($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="alert alert-danger mb-4" role="alert">
            <div class="fw-semibold mb-1">Vui lòng kiểm tra lại thông tin đã nhập:</div>
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $message): ?>
                    <li><?= $escape($message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form id="enterprise-form"
          class="card border-0 shadow-sm"
          method="post"
          action="<?= $actionPath !== null ? $escape($baseUrl . $actionPath) : '#' ?>"
          novalidate>
        <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
        <?php if ($isEdit && !empty($enterprise['id'])): ?>
            <input type="hidden" name="id" value="<?= (int)$enterprise['id'] ?>">
        <?php endif; ?>

        <div class="card-header py-3">
            <h2 class="card-title h4 mb-0">Hồ sơ doanh nghiệp</h2>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label required" for="ent-code">Mã doanh nghiệp</label>
                    <input type="text"
                           class="form-control<?= $err('code') ? ' is-invalid' : '' ?>"
                           id="ent-code"
                           name="code"
                           maxlength="50"
                           pattern="[A-Za-z0-9._-]+"
                           value="<?= $escape($val('code')) ?>"
                           placeholder="VD: DN-FPT"
                           required>
                    <div class="invalid-feedback" id="err-code"><?= $escape($err('code') ?? '') ?></div>
                    <div class="form-hint">Chỉ gồm chữ, số, dấu chấm (.), gạch ngang (-), gạch dưới (_).</div>
                </div>
                <div class="col-md-8">
                    <label class="form-label required" for="ent-name">Tên doanh nghiệp</label>
                    <input type="text"
                           class="form-control<?= $err('name') ? ' is-invalid' : '' ?>"
                           id="ent-name"
                           name="name"
                           maxlength="255"
                           value="<?= $escape($val('name')) ?>"
                           placeholder="VD: Công ty TNHH Phần mềm FPT"
                           required>
                    <div class="invalid-feedback" id="err-name"><?= $escape($err('name') ?? '') ?></div>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="ent-tax-code">Mã số thuế</label>
                    <input type="text"
                           class="form-control<?= $err('tax_code') ? ' is-invalid' : '' ?>"
                           id="ent-tax-code"
                           name="tax_code"
                           maxlength="20"
                           value="<?= $escape($val('tax_code')) ?>"
                           placeholder="10 chữ số hoặc 10 chữ số -XXX">
                    <div class="invalid-feedback" id="err-tax-code"><?= $escape($err('tax_code') ?? '') ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="ent-industry">Lĩnh vực hoạt động</label>
                    <input type="text"
                           class="form-control<?= $err('industry') ? ' is-invalid' : '' ?>"
                           id="ent-industry"
                           name="industry"
                           maxlength="150"
                           value="<?= $escape($val('industry')) ?>"
                           placeholder="VD: Công nghệ thông tin">
                    <div class="invalid-feedback"><?= $escape($err('industry') ?? '') ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="ent-website">Website</label>
                    <input type="url"
                           class="form-control<?= $err('website') ? ' is-invalid' : '' ?>"
                           id="ent-website"
                           name="website"
                           maxlength="255"
                           value="<?= $escape($val('website')) ?>"
                           placeholder="https://example.com">
                    <div class="invalid-feedback" id="err-website"><?= $escape($err('website') ?? '') ?></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="ent-email">Email liên hệ</label>
                    <input type="email"
                           class="form-control<?= $err('contact_email') ? ' is-invalid' : '' ?>"
                           id="ent-email"
                           name="contact_email"
                           maxlength="100"
                           value="<?= $escape($val('contact_email')) ?>"
                           placeholder="contact@company.vn">
                    <div class="invalid-feedback" id="err-email"><?= $escape($err('contact_email') ?? '') ?></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="ent-phone">Số điện thoại liên hệ</label>
                    <input type="text"
                           class="form-control<?= $err('contact_phone') ? ' is-invalid' : '' ?>"
                           id="ent-phone"
                           name="contact_phone"
                           maxlength="20"
                           value="<?= $escape($val('contact_phone')) ?>"
                           placeholder="VD: 02437689048">
                    <div class="invalid-feedback" id="err-phone"><?= $escape($err('contact_phone') ?? '') ?></div>
                </div>

                <div class="col-12">
                    <label class="form-label" for="ent-address">Địa chỉ trụ sở / nơi thực tập chính</label>
                    <input type="text"
                           class="form-control<?= $err('address') ? ' is-invalid' : '' ?>"
                           id="ent-address"
                           name="address"
                           maxlength="255"
                           value="<?= $escape($val('address')) ?>"
                           placeholder="Số nhà, đường, quận/huyện, tỉnh/thành phố">
                    <div class="invalid-feedback"><?= $escape($err('address') ?? '') ?></div>
                </div>

                <div class="col-12">
                    <label class="form-label" for="ent-description">Giới thiệu doanh nghiệp</label>
                    <textarea class="form-control<?= $err('description') ? ' is-invalid' : '' ?>"
                              id="ent-description"
                              name="description"
                              rows="4"
                              placeholder="Mô tả ngắn gọn về lĩnh vực, môi trường và định hướng tiếp nhận sinh viên..."><?= $escape($val('description')) ?></textarea>
                    <div class="invalid-feedback"><?= $escape($err('description') ?? '') ?></div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <a href="<?= $escape($baseUrl . $backPath) ?>" class="btn btn-outline-secondary">
                <i class="ti ti-arrow-left me-1"></i>Quay lại danh sách
            </a>
            <?php if ($canSubmit): ?>
                <button type="submit" class="btn btn-primary">
                    <i class="ti ti-device-floppy me-1"></i><?= $isEdit ? 'Cập nhật doanh nghiệp' : 'Lưu doanh nghiệp' ?>
                </button>
            <?php else: ?>
                <span class="text-secondary small">Chờ tích hợp route lưu doanh nghiệp từ Backend.</span>
            <?php endif; ?>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.getElementById('enterprise-form');
    if (!form) return;

    const codeEl = document.getElementById('ent-code');
    const nameEl = document.getElementById('ent-name');
    const taxEl = document.getElementById('ent-tax-code');
    const emailEl = document.getElementById('ent-email');
    const phoneEl = document.getElementById('ent-phone');
    const webEl = document.getElementById('ent-website');

    const setErr = (el, errId, msg) => {
        if (!el) return true;
        const errEl = document.getElementById(errId);
        if (msg) {
            el.classList.add('is-invalid');
            if (errEl) errEl.textContent = msg;
            return false;
        }
        el.classList.remove('is-invalid');
        return true;
    };

    form.addEventListener('submit', (event) => {
        let ok = true;
        const code = (codeEl?.value || '').trim();
        if (!code) ok = setErr(codeEl, 'err-code', 'Mã doanh nghiệp là bắt buộc.') && ok;
        else if (!/^[A-Za-z0-9._-]+$/.test(code)) ok = setErr(codeEl, 'err-code', 'Mã chỉ gồm chữ, số, dấu chấm, gạch ngang, gạch dưới.') && ok;
        else setErr(codeEl, 'err-code', '');

        const name = (nameEl?.value || '').trim();
        if (!name) ok = setErr(nameEl, 'err-name', 'Tên doanh nghiệp là bắt buộc.') && ok;
        else setErr(nameEl, 'err-name', '');

        const tax = (taxEl?.value || '').trim();
        if (tax && !/^\d{10}(-\d{3})?$/.test(tax)) ok = setErr(taxEl, 'err-tax-code', 'Mã số thuế gồm 10 chữ số hoặc 10 chữ số kèm -XXX.') && ok;
        else setErr(taxEl, 'err-tax-code', '');

        const email = (emailEl?.value || '').trim();
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) ok = setErr(emailEl, 'err-email', 'Email không hợp lệ.') && ok;
        else setErr(emailEl, 'err-email', '');

        const phone = (phoneEl?.value || '').trim();
        if (phone && !/^[0-9+().\s-]{8,20}$/.test(phone)) ok = setErr(phoneEl, 'err-phone', 'Số điện thoại không hợp lệ.') && ok;
        else setErr(phoneEl, 'err-phone', '');

        const web = (webEl?.value || '').trim();
        if (web && !/^https?:\/\/[^\s]+$/i.test(web)) ok = setErr(webEl, 'err-website', 'Website phải bắt đầu bằng http:// hoặc https://.') && ok;
        else setErr(webEl, 'err-website', '');

        if (!ok) event.preventDefault();
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
