<?php
/**
 * Form dùng chung Thêm / Sửa Vị trí thực tập.
 * Khớp contract App\Models\InternshipPosition::validate().
 */

$pageTitle = $formTitle ?? 'Thông tin vị trí thực tập';
$pageHeading = $formTitle ?? 'Thông tin vị trí thực tập';
$activePage = 'positions';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$isEdit = !empty($isEdit);
$position = is_array($position ?? null) ? $position : [];
$old = is_array($old ?? null) ? $old : $position;
$errors = is_array($errors ?? null) ? $errors : [];
$enterprises = is_array($enterprises ?? null) ? $enterprises : [];
$periods = is_array($periods ?? null) ? $periods : [];
$topics = is_array($topics ?? null) ? $topics : [];
$mentors = is_array($mentors ?? null) ? $mentors : [];
$occupied = (int)($position['occupied'] ?? 0);
$isInactive = $isEdit && (($position['status'] ?? '') === 'inactive');
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$actionPath = isset($actionPath) && is_string($actionPath) && $actionPath !== '' ? $actionPath : null;
$backPath = isset($backPath) && is_string($backPath) && $backPath !== '' ? $backPath : '/positions';
$canSubmit = !empty($canSubmit) && !$isInactive && $actionPath !== null;

$val = static fn (string $field, mixed $default = ''): string => (string)($old[$field] ?? ($position[$field] ?? $default));
$err = static fn (string $field): ?string => isset($errors[$field]) && $errors[$field] !== '' ? (string)$errors[$field] : null;
$workModes = ['onsite' => 'Trực tiếp tại doanh nghiệp (Onsite)', 'hybrid' => 'Kết hợp (Hybrid)', 'remote' => 'Từ xa (Remote)'];
?>

<div class="container-xl my-4">
    <div class="mb-3">
        <a href="<?= $escape($baseUrl . $backPath) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="ti ti-arrow-left me-1"></i>Quay lại danh sách
        </a>
    </div>

    <div class="mb-4">
        <h1 class="h2 mb-1">
            <i class="ti ti-briefcase text-primary me-2"></i><?= $escape($formTitle) ?>
        </h1>
        <p class="text-secondary mb-0">Thiết lập vị trí tiếp nhận thực tập, chỉ tiêu và yêu cầu đối với sinh viên.</p>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger mb-4" role="alert"><?= $escape($error) ?></div>
    <?php endif; ?>

    <?php if ($isInactive): ?>
        <div class="alert alert-warning mb-4" role="status">
            Vị trí đã ngừng hoạt động (inactive), chỉ được xem để bảo toàn lịch sử tiếp nhận.
        </div>
    <?php endif; ?>

    <form id="position-form"
          class="card border-0 shadow-sm"
          method="post"
          action="<?= $actionPath !== null ? $escape($baseUrl . $actionPath) : '#' ?>"
          novalidate>
        <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
        <?php if ($isEdit && !empty($position['id'])): ?>
            <input type="hidden" name="id" value="<?= (int)$position['id'] ?>">
        <?php endif; ?>

        <div class="card-header py-3">
            <h2 class="card-title h4 mb-0">Thông tin vị trí thực tập</h2>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label required" for="pos-code">Mã vị trí</label>
                    <input type="text"
                           class="form-control<?= $err('code') ? ' is-invalid' : '' ?>"
                           id="pos-code"
                           name="code"
                           maxlength="50"
                           value="<?= $escape($val('code')) ?>"
                           placeholder="VD: VT-PHP-01"
                           <?= $isInactive ? 'readonly' : 'required' ?>>
                    <div class="invalid-feedback" id="err-pos-code"><?= $escape($err('code') ?? '') ?></div>
                </div>
                <div class="col-md-8">
                    <label class="form-label required" for="pos-title">Tên vị trí thực tập</label>
                    <input type="text"
                           class="form-control<?= $err('title') ? ' is-invalid' : '' ?>"
                           id="pos-title"
                           name="title"
                           maxlength="255"
                           value="<?= $escape($val('title')) ?>"
                           placeholder="VD: Thực tập sinh Lập trình PHP / Laravel"
                           <?= $isInactive ? 'readonly' : 'required' ?>>
                    <div class="invalid-feedback" id="err-pos-title"><?= $escape($err('title') ?? '') ?></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label required" for="pos-enterprise">Doanh nghiệp</label>
                    <select class="form-select<?= $err('enterprise_id') ? ' is-invalid' : '' ?>"
                            id="pos-enterprise"
                            name="enterprise_id"
                            <?= ($isEdit || $isInactive) ? 'disabled' : 'required' ?>>
                        <option value="">Chọn doanh nghiệp...</option>
                        <?php foreach ($enterprises as $e): ?>
                            <?php $eid = (int)($e['id'] ?? 0); ?>
                            <option value="<?= $eid ?>" <?= (string)$val('enterprise_id') === (string)$eid ? 'selected' : '' ?>>
                                [<?= $escape($e['code'] ?? '') ?>] <?= $escape($e['name'] ?? '') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback" id="err-pos-enterprise"><?= $escape($err('enterprise_id') ?? '') ?></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label required" for="pos-period">Đợt thực tập</label>
                    <select class="form-select<?= $err('period_id') ? ' is-invalid' : '' ?>"
                            id="pos-period"
                            name="period_id"
                            <?= ($isEdit || $isInactive) ? 'disabled' : 'required' ?>>
                        <option value="">Chọn đợt thực tập (loại Thực tập)...</option>
                        <?php foreach ($periods as $p): ?>
                            <?php $pid = (int)($p['id'] ?? 0); ?>
                            <option value="<?= $pid ?>" <?= (string)$val('period_id') === (string)$pid ? 'selected' : '' ?>>
                                [<?= $escape($p['code'] ?? '') ?>] <?= $escape($p['name'] ?? '') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback" id="err-pos-period"><?= $escape($err('period_id') ?? '') ?></div>
                </div>

                <div class="col-md-4">
                    <label class="form-label required" for="pos-capacity">Chỉ tiêu tiếp nhận</label>
                    <input type="number"
                           class="form-control<?= $err('capacity') ? ' is-invalid' : '' ?>"
                           id="pos-capacity"
                           name="capacity"
                           min="<?= max(1, $occupied) ?>"
                           max="500"
                           step="1"
                           data-occupied="<?= $occupied ?>"
                           value="<?= $escape($val('capacity', 1)) ?>"
                           <?= $isInactive ? 'readonly' : 'required' ?>>
                    <div class="invalid-feedback" id="err-pos-capacity"><?= $escape($err('capacity') ?? '') ?></div>
                    <?php if ($isEdit): ?>
                        <div class="form-hint">Đã tiếp nhận <?= $occupied ?> sinh viên. Chỉ tiêu tối thiểu là <?= max(1, $occupied) ?> (tối đa 500).</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label required" for="pos-work-mode">Hình thức làm việc</label>
                    <select class="form-select<?= $err('work_mode') ? ' is-invalid' : '' ?>"
                            id="pos-work-mode"
                            name="work_mode"
                            <?= $isInactive ? 'disabled' : 'required' ?>>
                        <?php foreach ($workModes as $key => $label): ?>
                            <option value="<?= $escape($key) ?>" <?= $val('work_mode', 'onsite') === $key ? 'selected' : '' ?>>
                                <?= $escape($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback"><?= $escape($err('work_mode') ?? '') ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="pos-work-location">Địa điểm làm việc</label>
                    <input type="text"
                           class="form-control<?= $err('work_location') ? ' is-invalid' : '' ?>"
                           id="pos-work-location"
                           name="work_location"
                           maxlength="255"
                           value="<?= $escape($val('work_location')) ?>"
                           placeholder="Địa chỉ văn phòng / cơ sở"
                           <?= $isInactive ? 'readonly' : '' ?>>
                    <div class="invalid-feedback"><?= $escape($err('work_location') ?? '') ?></div>
                </div>

                <?php if ($topics !== [] || !$isEdit): ?>
                    <div class="col-md-6">
                        <label class="form-label" for="pos-topic">Đề tài thực tập gắn kèm (tùy chọn)</label>
                        <select class="form-select<?= $err('topic_id') ? ' is-invalid' : '' ?>" id="pos-topic" name="topic_id" <?= $isInactive ? 'disabled' : '' ?>>
                            <option value="">Không gắn riêng một đề tài</option>
                            <?php foreach ($topics as $t): ?>
                                <?php $tid = (int)($t['id'] ?? 0); ?>
                                <option value="<?= $tid ?>" data-period-id="<?= (int)($t['period_id'] ?? 0) ?>" <?= (string)$val('topic_id') === (string)$tid ? 'selected' : '' ?>>
                                    [<?= $escape($t['code'] ?? '') ?>] <?= $escape($t['name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= $escape($err('topic_id') ?? '') ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($mentors !== [] || !$isEdit): ?>
                    <div class="col-md-6">
                        <label class="form-label" for="pos-mentor">Người hướng dẫn tại doanh nghiệp (tùy chọn)</label>
                        <select class="form-select<?= $err('mentor_user_id') ? ' is-invalid' : '' ?>" id="pos-mentor" name="mentor_user_id" <?= $isInactive ? 'disabled' : '' ?>>
                            <option value="">Chưa chỉ định</option>
                            <?php foreach ($mentors as $m): ?>
                                <?php $mid = (int)($m['user_id'] ?? ($m['id'] ?? 0)); ?>
                                <option value="<?= $mid ?>" data-enterprise-id="<?= (int)($m['enterprise_id'] ?? 0) ?>" <?= (string)$val('mentor_user_id') === (string)$mid ? 'selected' : '' ?>>
                                    <?= $escape($m['full_name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= $escape($err('mentor_user_id') ?? '') ?></div>
                    </div>
                <?php endif; ?>

                <div class="col-12">
                    <label class="form-label" for="pos-requirements">Yêu cầu đối với sinh viên</label>
                    <textarea class="form-control<?= $err('requirements') ? ' is-invalid' : '' ?>"
                              id="pos-requirements"
                              name="requirements"
                              rows="3"
                              placeholder="Kiến thức, kỹ năng chuyên môn hoặc ngoại ngữ yêu cầu..."
                              <?= $isInactive ? 'readonly' : '' ?>><?= $escape($val('requirements')) ?></textarea>
                    <div class="invalid-feedback"><?= $escape($err('requirements') ?? '') ?></div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="pos-description">Mô tả công việc</label>
                    <textarea class="form-control<?= $err('description') ? ' is-invalid' : '' ?>"
                              id="pos-description"
                              name="description"
                              rows="3"
                              placeholder="Nội dung công việc dự kiến khi sinh viên thực tập tại vị trí..."
                              <?= $isInactive ? 'readonly' : '' ?>><?= $escape($val('description')) ?></textarea>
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
                    <i class="ti ti-device-floppy me-1"></i><?= $isEdit ? 'Cập nhật vị trí' : 'Lưu vị trí' ?>
                </button>
            <?php else: ?>
                <span class="text-secondary small"><?= $isInactive ? 'Chế độ chỉ xem' : 'Không có quyền lưu vị trí.' ?></span>
            <?php endif; ?>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.getElementById('position-form');
    if (!form) return;
    const capEl = document.getElementById('pos-capacity');
    const codeEl = document.getElementById('pos-code');
    const titleEl = document.getElementById('pos-title');

    const setErr = (el, id, msg) => {
        if (!el) return true;
        const err = document.getElementById(id);
        if (msg) {
            el.classList.add('is-invalid');
            if (err) err.textContent = msg;
            return false;
        }
        el.classList.remove('is-invalid');
        return true;
    };

    // Chỉ hiện đề tài cùng đợt và người hướng dẫn thuộc doanh nghiệp đang chọn.
    const bindDependent = (sourceId, targetId, attr) => {
        const source = document.getElementById(sourceId);
        const target = document.getElementById(targetId);
        if (!source || !target || source.disabled) return;
        const sync = () => {
            const key = source.value;
            for (const option of target.options) {
                if (!option.value) continue;
                const match = key !== '' && option.getAttribute(attr) === key;
                option.hidden = !match;
                option.disabled = !match;
                if (!match && option.selected) target.value = '';
            }
        };
        source.addEventListener('change', sync);
        sync();
    };
    bindDependent('pos-period', 'pos-topic', 'data-period-id');
    bindDependent('pos-enterprise', 'pos-mentor', 'data-enterprise-id');

    form.addEventListener('submit', (event) => {
        let ok = true;
        const code = (codeEl?.value || '').trim();
        if (!code || !/^[A-Za-z0-9._-]+$/.test(code)) {
            ok = setErr(codeEl, 'err-pos-code', 'Mã vị trí bắt buộc và chỉ gồm chữ, số, ".", "-", "_".') && ok;
        } else setErr(codeEl, 'err-pos-code', '');

        if (!(titleEl?.value || '').trim()) {
            ok = setErr(titleEl, 'err-pos-title', 'Tên vị trí là bắt buộc.') && ok;
        } else setErr(titleEl, 'err-pos-title', '');

        if (capEl) {
            const occupied = parseInt(capEl.dataset.occupied || '0', 10);
            const val = Number(capEl.value);
            if (!Number.isInteger(val) || val < 1 || val > 500) {
                ok = setErr(capEl, 'err-pos-capacity', 'Chỉ tiêu phải là số nguyên từ 1 đến 500.') && ok;
            } else if (val < occupied) {
                ok = setErr(capEl, 'err-pos-capacity', `Chỉ tiêu không được nhỏ hơn số sinh viên đã tiếp nhận (${occupied}).`) && ok;
            } else setErr(capEl, 'err-pos-capacity', '');
        }
        if (!ok) event.preventDefault();
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
