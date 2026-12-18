<?php
/**
 * Biểu mẫu chấm điểm Rubric dùng chung cho Phiếu chấm GVHD và Phiếu chấm GVPB.
 *
 * Biến kỳ vọng từ View cha:
 * - string $formType          'supervisor' | 'reviewer'
 * - string $formTitle         Tiêu đề trang
 * - string $actionPath        Đường dẫn POST (vd: '/rubrics/supervisor', '/rubrics/reviewer')
 * - string $backPath          Đường dẫn quay lại (vd: '/assignments/my-students')
 * - string $backLabel         Nhãn nút quay lại
 * - string $evaluatorLabel    Nhãn vai trò người chấm ('Giảng viên hướng dẫn' | 'Giảng viên phản biện')
 * - array|null $assignment    Thông tin phân công (id, period_id, student_id, student_name, topic_name, [student_code, period_code, period_name, lecturer_name, reviewer_name])
 * - array|null $rubric        Bộ tiêu chí (id, name, description, max_score, form_type)
 * - array $criteria           Danh sách tiêu chí (id, code, title, description, weight, max_score, score, comment)
 * - array|null $evaluation    Phiếu đã lưu (id, total_score, general_comment, status, locked_at, published_at)
 * - bool $editable            Có cho phép chỉnh sửa không
 * - string $csrf              CSRF token
 * - string|null $error        Thông báo lỗi từ Backend
 * - string|null $success      Thông báo thành công từ Backend
 */

$pageTitle = $formTitle ?? 'Phiếu chấm điểm theo tiêu chí';
$pageHeading = $formTitle ?? 'Phiếu chấm điểm theo tiêu chí';
$activePage = $activePage ?? 'rubrics';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$formType = in_array($formType ?? 'supervisor', ['supervisor', 'reviewer', 'enterprise'], true) ? $formType : 'supervisor';
$actionPath = isset($actionPath) && is_string($actionPath) && $actionPath !== ''
    ? $actionPath
    : ($formType === 'supervisor' ? '/rubrics/supervisor' : null);
$backPath = $backPath ?? '/assignments/my-students';
$backLabel = $backLabel ?? 'Quay lại danh sách';
$evaluatorLabel = $evaluatorLabel ?? ['reviewer' => 'Giảng viên phản biện', 'enterprise' => 'Đại diện doanh nghiệp'][$formType] ?? 'Giảng viên hướng dẫn';

$assignment = is_array($assignment ?? null) ? $assignment : null;
$rubric = is_array($rubric ?? null) ? $rubric : null;
$criteria = is_array($criteria ?? null) ? $criteria : [];
$evaluation = is_array($evaluation ?? null) ? $evaluation : null;
$editable = !empty($editable) && $actionPath !== null;
$formAction = $actionPath !== null ? $baseUrl . $actionPath : '#';
$csrf = (string)($csrf ?? ($csrfToken ?? ''));
$error = isset($error) && $error !== '' ? (string)$error : null;
$success = isset($success) && $success !== '' ? (string)$success : null;

$isPostRetry = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && $error !== null;
$isDraftRetry = $isPostRetry && ($_POST['action'] ?? '') === 'draft';
$postedScores = $isPostRetry && is_array($_POST['scores'] ?? null) ? $_POST['scores'] : [];
$postedComments = $isPostRetry && is_array($_POST['criterion_comments'] ?? null) ? $_POST['criterion_comments'] : [];
$postedGeneralComment = $isPostRetry && is_string($_POST['general_comment'] ?? null) ? $_POST['general_comment'] : null;

$evalStatus = (string)($evaluation['status'] ?? '');
$statusMeta = match ($evalStatus) {
    'draft'     => ['Bản nháp', 'bg-secondary-lt text-secondary', 'ti-edit'],
    'submitted' => ['Đã hoàn thành, chờ khóa', 'bg-blue-lt text-blue', 'ti-check'],
    'locked'    => ['Đã khóa phiếu', 'bg-warning-lt text-warning', 'ti-lock'],
    'published' => ['Đã công bố', 'bg-success-lt text-success', 'ti-speakerphone'],
    default     => ['Chưa chấm điểm', 'bg-yellow-lt text-yellow', 'ti-clock'],
};

$evaluatorName = $formType !== 'supervisor'
    ? ($assignment['reviewer_name'] ?? ($_SESSION['full_name'] ?? '—'))
    : ($assignment['lecturer_name'] ?? ($_SESSION['full_name'] ?? '—'));

$periodDisplay = '';
if ($assignment) {
    $pCode = trim((string)($assignment['period_code'] ?? ''));
    $pName = trim((string)($assignment['period_name'] ?? ''));
    if ($pCode !== '' || $pName !== '') {
        $periodDisplay = trim(($pCode !== '' ? "[$pCode] " : '') . $pName);
    } elseif (!empty($assignment['period_id'])) {
        $periodDisplay = 'Đợt #' . (int)$assignment['period_id'];
    }
}

$rubricMaxScore = $rubric ? (float)($rubric['max_score'] ?? 10) : 10.0;
$totalWeight = 0.0;
foreach ($criteria as $c) {
    $totalWeight += (float)($c['weight'] ?? 0);
}

$parseHundredths = static function (mixed $raw): ?int {
    if (!is_string($raw) && !is_int($raw)) {
        return null;
    }
    $trimmed = trim((string)$raw);
    if (!preg_match('/\A([0-9]{1,3})(?:[.,]([0-9]{1,2}))?\z/', $trimmed, $m)) {
        return null;
    }
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
};

$fieldErrors = [];
if ($isPostRetry) {
    foreach ($criteria as $criterion) {
        $cid = (int)$criterion['id'];
        $rawScore = $postedScores[$cid] ?? '';
        $maxHundredths = $parseHundredths($criterion['max_score'] ?? '10.00') ?? 1000;
        if (!is_scalar($rawScore) || trim((string)$rawScore) === '') {
            if (!$isDraftRetry) {
                $fieldErrors['score_' . $cid] = 'Vui lòng nhập điểm cho tiêu chí này.';
            }
        } else {
            $trimmedScore = trim((string)$rawScore);
            if (is_numeric($trimmedScore) && (float)$trimmedScore < 0) {
                $fieldErrors['score_' . $cid] = 'Điểm không được nhỏ hơn 0.';
            } else {
                $scoreHundredths = $parseHundredths($trimmedScore);
                if ($scoreHundredths === null) {
                    $fieldErrors['score_' . $cid] = 'Điểm phải là số hợp lệ (tối đa 2 chữ số thập phân).';
                } elseif ($scoreHundredths > $maxHundredths) {
                    $fieldErrors['score_' . $cid] = 'Điểm không được vượt quá ' . $escape($criterion['max_score']) . '.';
                }
            }
        }
        $rawComment = $postedComments[$cid] ?? '';
        if (is_string($rawComment) && mb_strlen(trim($rawComment), 'UTF-8') > 500) {
            $fieldErrors['comment_' . $cid] = 'Nhận xét tiêu chí không được vượt quá 500 ký tự.';
        }
    }
    if ($postedGeneralComment !== null && mb_strlen(trim($postedGeneralComment), 'UTF-8') > 5000) {
        $fieldErrors['general_comment'] = 'Nhận xét chung không được vượt quá 5000 ký tự.';
    }
}
?>

<div class="container-xl my-4 rubric-page">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <a href="<?= $escape($baseUrl . $backPath) ?>" data-back-to-list class="btn btn-outline-secondary btn-sm">
            <i class="ti ti-arrow-left me-1"></i><?= $escape($backLabel) ?>
        </a>
        <?php if ($assignment): ?>
            <span class="badge <?= $escape($statusMeta[1]) ?> px-3 py-2 fs-6">
                <i class="ti <?= $escape($statusMeta[2]) ?> me-1"></i><?= $escape($statusMeta[0]) ?>
            </span>
        <?php endif; ?>
    </div>

    <div class="mb-4">
        <h1 class="h2 mb-1">
            <i class="ti <?= ['reviewer' => 'ti-clipboard-check', 'enterprise' => 'ti-building'][$formType] ?? 'ti-award' ?> text-primary me-2"></i><?= $escape($formTitle) ?>
        </h1>
        <p class="text-secondary mb-0">
            Đánh giá kết quả thực hiện theo bộ tiêu chí và trọng số chính thức của đợt.
        </p>
    </div>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="ti ti-alert-circle fs-3 me-2 flex-shrink-0"></i>
                <div><?= $escape($error) ?></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <?php if ($success !== null): ?>
        <div class="alert alert-success alert-dismissible fade show mb-4" role="status">
            <div class="d-flex align-items-center">
                <i class="ti ti-circle-check fs-3 me-2 flex-shrink-0"></i>
                <div><?= $escape($success) ?></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <?php if (!$assignment || !$rubric): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5">
                <span class="empty-state-icon mb-3"><i class="ti ti-clipboard-off fs-2"></i></span>
                <h2 class="h4 mb-1">Chưa thể mở phiếu chấm</h2>
                <p class="text-secondary mb-3">
                    <?= $error !== null
                        ? $escape($error)
                        : 'Chưa có đủ thông tin phân công hoặc bộ tiêu chí đang áp dụng cho loại phiếu này.' ?>
                </p>
                <a href="<?= $escape($baseUrl . $backPath) ?>" data-back-to-list class="btn btn-outline-primary">
                    <i class="ti ti-arrow-left me-1"></i><?= $escape($backLabel) ?>
                </a>
            </div>
        </div>
    <?php else: ?>
        <?php if (!$editable): ?>
            <div class="alert alert-warning mb-4" role="status">
                <div class="d-flex align-items-center gap-2">
                    <i class="ti ti-lock fs-3 flex-shrink-0"></i>
                    <div>
                        <strong>Phiếu chấm đang ở chế độ chỉ xem.</strong>
                        Phiếu đã được <?= $evalStatus === 'published' ? 'công bố' : 'khóa' ?>, không thể chỉnh sửa điểm hoặc nhận xét.
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Thông tin sinh viên, đề tài và giảng viên -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h2 class="card-title h4 mb-0">
                    <i class="ti ti-id-badge-2 text-primary me-2"></i>Thông tin hồ sơ chấm điểm
                </h2>
                <span class="badge bg-blue-lt text-blue">Mã phân công #<?= (int)$assignment['id'] ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6 col-lg-3">
                        <div class="text-secondary small">Sinh viên</div>
                        <div class="fw-semibold text-dark"><?= $escape($assignment['student_name'] ?? '—') ?></div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="text-secondary small">Mã sinh viên</div>
                        <div class="fw-semibold text-dark">
                            <?= !empty($assignment['student_code']) ? $escape($assignment['student_code']) : '<span class="text-secondary">—</span>' ?>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="text-secondary small">Đợt thực tập / đồ án</div>
                        <div class="fw-medium text-dark"><?= $escape($periodDisplay ?: '—') ?></div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="text-secondary small"><?= $escape($evaluatorLabel) ?></div>
                        <div class="fw-semibold text-dark"><?= $escape($evaluatorName) ?></div>
                    </div>
                    <div class="col-12">
                        <div class="text-secondary small">Tên đề tài</div>
                        <div class="fw-semibold text-primary">
                            <?php if (!empty($assignment['topic_code'])): ?>
                                <span class="badge bg-azure-lt text-azure me-1"><?= $escape($assignment['topic_code']) ?></span>
                            <?php endif; ?>
                            <?= $escape($assignment['topic_name'] ?? '—') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Biểu mẫu chấm điểm theo tiêu chí -->
        <form id="rubric-evaluation-form"
              class="card border-0 shadow-sm"
              method="post"
              action="<?= $escape($formAction) ?>"
              novalidate>
            <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
            <input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>">
            <input type="hidden" name="rubric_id" value="<?= (int)$rubric['id'] ?>">

            <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h2 class="card-title h4 mb-1"><?= $escape($rubric['name'] ?? '') ?></h2>
                    <?php if (!empty($rubric['description'])): ?>
                        <div class="text-secondary small"><?= $escape($rubric['description']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge bg-azure-lt text-azure">Tổng trọng số: <?= $escape(number_format($totalWeight, 2)) ?>%</span>
                    <span class="badge bg-primary-lt text-primary">Thang điểm: <?= $escape($rubric['max_score'] ?? '10.00') ?></span>
                </div>
            </div>

            <div class="card-body">
                <?php if ($criteria === []): ?>
                    <div class="alert alert-warning mb-0" role="alert">
                        Bộ tiêu chí chưa có danh sách tiêu chí đánh giá hợp lệ.
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3 mb-4">
                        <?php foreach ($criteria as $index => $criterion): ?>
                            <?php
                            $id = (int)$criterion['id'];
                            $scoreValue = array_key_exists($id, $postedScores)
                                ? (is_scalar($postedScores[$id]) ? (string)$postedScores[$id] : '')
                                : ($criterion['score'] ?? '');
                            $commentValue = array_key_exists($id, $postedComments)
                                ? (is_scalar($postedComments[$id]) ? (string)$postedComments[$id] : '')
                                : ($criterion['comment'] ?? '');
                            $scoreErr = $fieldErrors['score_' . $id] ?? null;
                            $commentErr = $fieldErrors['comment_' . $id] ?? null;
                            ?>
                            <div class="card border shadow-none rubric-criterion-card" data-criterion-id="<?= $id ?>">
                                <div class="card-body">
                                    <div class="row g-3 align-items-start">
                                        <div class="col-lg-7">
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                <span class="badge bg-primary text-white">
                                                    <?= !empty($criterion['code']) ? $escape($criterion['code']) : 'TC' . ($index + 1) ?>
                                                </span>
                                                <label class="form-label fw-bold mb-0 <?= $editable ? 'required' : '' ?>" for="score-<?= $id ?>">
                                                    <?= $escape($criterion['title'] ?? '') ?>
                                                </label>
                                            </div>
                                            <?php if (!empty($criterion['description'])): ?>
                                                <p class="text-secondary small mb-2"><?= $escape($criterion['description']) ?></p>
                                            <?php endif; ?>
                                            <div class="d-flex flex-wrap gap-2 small">
                                                <span class="badge bg-blue-lt text-blue">
                                                    Trọng số: <strong><?= $escape($criterion['weight']) ?>%</strong>
                                                </span>
                                                <span class="badge bg-teal-lt text-teal">
                                                    Thang điểm tối đa: <strong><?= $escape($criterion['max_score']) ?></strong>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="col-sm-6 col-lg-2">
                                            <label class="form-label <?= $editable ? 'required' : '' ?>" for="score-<?= $id ?>">Điểm</label>
                                            <input class="form-control rubric-score-input<?= $scoreErr ? ' is-invalid' : '' ?>"
                                                   id="score-<?= $id ?>"
                                                   name="scores[<?= $id ?>]"
                                                   type="number"
                                                   min="0"
                                                   max="<?= $escape($criterion['max_score']) ?>"
                                                   step="0.01"
                                                   inputmode="decimal"
                                                   data-weight="<?= $escape($criterion['weight']) ?>"
                                                   data-max-score="<?= $escape($criterion['max_score']) ?>"
                                                   value="<?= $escape($scoreValue) ?>"
                                                   placeholder="0.00"
                                                   required
                                                   <?= $editable ? '' : 'readonly' ?>>
                                            <div class="invalid-feedback" id="score-error-<?= $id ?>"><?= $escape($scoreErr ?? '') ?></div>
                                        </div>
                                        <div class="col-sm-6 col-lg-3">
                                            <label class="form-label" for="comment-<?= $id ?>">Nhận xét tiêu chí</label>
                                            <input class="form-control rubric-comment-input<?= $commentErr ? ' is-invalid' : '' ?>"
                                                   id="comment-<?= $id ?>"
                                                   name="criterion_comments[<?= $id ?>]"
                                                   type="text"
                                                   maxlength="500"
                                                   value="<?= $escape($commentValue) ?>"
                                                   placeholder="Nhận xét riêng (tùy chọn)"
                                                   <?= $editable ? '' : 'readonly' ?>>
                                            <div class="invalid-feedback" id="comment-error-<?= $id ?>"><?= $escape($commentErr ?? '') ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="general-comment">Nhận xét chung</label>
                        <?php $generalCommentVal = $postedGeneralComment ?? ($evaluation['general_comment'] ?? ''); ?>
                        <textarea class="form-control<?= !empty($fieldErrors['general_comment']) ? ' is-invalid' : '' ?>"
                                  id="general-comment"
                                  name="general_comment"
                                  rows="3"
                                  maxlength="5000"
                                  placeholder="Nhận xét tổng quát về quá trình thực hiện, báo cáo và thái độ của sinh viên..."
                                  <?= $editable ? '' : 'readonly' ?>><?= $escape($generalCommentVal) ?></textarea>
                        <div class="invalid-feedback" id="general-comment-error"><?= $escape($fieldErrors['general_comment'] ?? '') ?></div>
                    </div>

                    <!-- Tổng kết điểm -->
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="card card-sm bg-light border">
                                <div class="card-body">
                                    <div class="subheader text-secondary">Tổng điểm chính thức</div>
                                    <div class="h2 mb-1 text-primary">
                                        <?= $evaluation !== null && $evaluation['total_score'] !== null
                                            ? $escape($evaluation['total_score']) . ' / ' . $escape($rubric['max_score'])
                                            : '—' ?>
                                    </div>
                                    <div class="small text-secondary">
                                        <?= $evaluation !== null
                                            ? 'Đã tính theo công thức Σ(điểm × trọng số) / 100 từ máy chủ.'
                                            : 'Chưa lưu phiếu chấm lên hệ thống.' ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card card-sm bg-primary-lt border-0">
                                <div class="card-body">
                                    <div class="subheader text-primary">Điểm tạm tính (xem trước trên trình duyệt)</div>
                                    <div class="h2 mb-1 text-dark">
                                        <span id="rubric-preview-score">—</span>
                                        <span class="fs-4 text-secondary fw-normal">/ <?= $escape($rubric['max_score']) ?></span>
                                    </div>
                                    <div class="small text-secondary">
                                        Chỉ mang tính chất tham khảo khi nhập; điểm chính thức được xác nhận sau khi lưu.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                <a href="<?= $escape($baseUrl . $backPath) ?>" data-back-to-list class="btn btn-outline-secondary">
                    <i class="ti ti-arrow-left me-1"></i><?= $escape($backLabel) ?>
                </a>
                <?php if ($editable && $criteria !== []): ?>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-outline-primary" type="submit" name="action" value="draft" id="btn-draft-rubric" formnovalidate>
                            <i class="ti ti-file-pencil me-1"></i>Lưu nháp
                        </button>
                        <button class="btn btn-primary" type="submit" name="action" value="complete" id="btn-save-rubric">
                            <i class="ti ti-device-floppy me-1"></i>Hoàn thành phiếu
                        </button>
                    </div>
                <?php elseif (!$editable): ?>
                    <span class="text-secondary small">
                        <i class="ti ti-lock me-1"></i>Phiếu đã khóa hoặc đã công bố, chỉ được xem.
                    </span>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php if ($assignment && $rubric && $criteria !== []): ?>
<script>
(() => {
    const form = document.getElementById('rubric-evaluation-form');
    if (!form) return;

    const scoreInputs = [...form.querySelectorAll('.rubric-score-input')];
    const commentInputs = [...form.querySelectorAll('.rubric-comment-input')];
    const generalComment = document.getElementById('general-comment');
    const previewEl = document.getElementById('rubric-preview-score');
    const editable = <?= $editable ? 'true' : 'false' ?>;

    const toHundredths = (raw) => {
        const text = String(raw ?? '').trim();
        if (text === '') return { ok: false, reason: 'empty', value: null };
        const match = /^([0-9]{1,3})(?:[.,]([0-9]{1,2}))?$/.exec(text);
        if (!match) {
            const num = Number(text.replace(',', '.'));
            if (!Number.isNaN(num) && num < 0) {
                return { ok: false, reason: 'negative', value: null };
            }
            return { ok: false, reason: 'format', value: null };
        }
        const whole = parseInt(match[1], 10);
        const frac = (match[2] || '').padEnd(2, '0');
        return { ok: true, reason: null, value: whole * 100 + parseInt(frac, 10) };
    };

    const validateScoreInput = (input, showEmptyError) => {
        const id = input.id.replace('score-', '');
        const errEl = document.getElementById('score-error-' + id);
        const maxRaw = input.dataset.maxScore || '10.00';
        const maxParsed = toHundredths(maxRaw);
        const maxH = maxParsed.ok ? maxParsed.value : 1000;
        const parsed = toHundredths(input.value);

        let message = '';
        if (!parsed.ok) {
            if (parsed.reason === 'empty') {
                if (showEmptyError) message = 'Vui lòng nhập điểm cho tiêu chí này.';
            } else if (parsed.reason === 'negative') {
                message = 'Điểm không được nhỏ hơn 0.';
            } else {
                message = 'Điểm phải là số >= 0, tối đa 2 chữ số thập phân.';
            }
        } else if (parsed.value > maxH) {
            message = 'Điểm không được vượt quá thang điểm tối đa (' + maxRaw + ').';
        }

        if (message) {
            input.classList.add('is-invalid');
            if (errEl) errEl.textContent = message;
            return { valid: false, value: null };
        }

        input.classList.remove('is-invalid');
        if (errEl && !showEmptyError && input.value.trim() === '') {
            errEl.textContent = '';
        }
        return { valid: parsed.ok, value: parsed.value };
    };

    const updatePreview = () => {
        let sum = 0;
        let allValid = scoreInputs.length > 0;
        for (const input of scoreInputs) {
            const parsed = toHundredths(input.value);
            const weightParsed = toHundredths(input.dataset.weight || '0');
            const maxParsed = toHundredths(input.dataset.maxScore || '10.00');
            if (!parsed.ok || !weightParsed.ok || !maxParsed.ok || parsed.value > maxParsed.value) {
                allValid = false;
                continue;
            }
            sum += parsed.value * weightParsed.value;
        }
        if (previewEl) {
            if (allValid) {
                const totalHundredths = Math.floor((sum + 5000) / 10000);
                previewEl.textContent = (totalHundredths / 100).toFixed(2);
            } else {
                previewEl.textContent = '—';
            }
        }
    };

    scoreInputs.forEach((input) => {
        input.addEventListener('input', () => {
            validateScoreInput(input, false);
            updatePreview();
        });
        input.addEventListener('blur', () => {
            validateScoreInput(input, editable);
            updatePreview();
        });
    });

    if (editable) {
        form.addEventListener('submit', (event) => {
            let firstInvalid = null;
            // Lưu nháp cho phép bỏ trống điểm; hoàn thành bắt buộc nhập đủ.
            const isDraft = event.submitter && event.submitter.value === 'draft';

            for (const input of scoreInputs) {
                if (isDraft && input.value.trim() === '') { input.classList.remove('is-invalid'); continue; }
                const res = validateScoreInput(input, true);
                if (!res.valid && !firstInvalid) {
                    firstInvalid = input;
                }
            }

            for (const comment of commentInputs) {
                const id = comment.id.replace('comment-', '');
                const errEl = document.getElementById('comment-error-' + id);
                if (comment.value.trim().length > 500) {
                    comment.classList.add('is-invalid');
                    if (errEl) errEl.textContent = 'Nhận xét tiêu chí không được vượt quá 500 ký tự.';
                    if (!firstInvalid) firstInvalid = comment;
                } else {
                    comment.classList.remove('is-invalid');
                }
            }

            if (generalComment) {
                const gErr = document.getElementById('general-comment-error');
                if (generalComment.value.trim().length > 5000) {
                    generalComment.classList.add('is-invalid');
                    if (gErr) gErr.textContent = 'Nhận xét chung không được vượt quá 5000 ký tự.';
                    if (!firstInvalid) firstInvalid = generalComment;
                } else {
                    generalComment.classList.remove('is-invalid');
                }
            }

            if (firstInvalid) {
                event.preventDefault();
                firstInvalid.focus();
            }
        });
    }

    updatePreview();
})();
</script>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
