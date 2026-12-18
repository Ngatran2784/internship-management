<?php
/**
 * Giao diện xem kết quả đánh giá của Sinh viên.
 *
 * Nguyên tắc bảo mật dữ liệu:
 * - Chỉ hiển thị điểm GVHD, điểm GVPB, điểm tổng hợp và nhận xét công khai khi $isPublished === true.
 * - Khi chưa công bố ($isPublished === false), tuyệt đối KHÔNG in điểm hay nhận xét ra HTML, attribute hoặc JavaScript.
 * - Phân biệt rõ điểm 0 (hiển thị 0.00) và chưa có điểm (hiển thị —).
 */

$pageTitle = 'Kết quả đánh giá thực tập & đồ án';
$pageHeading = 'Kết quả đánh giá thực tập & đồ án';
$activePage = 'student-evaluation-result';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$periods = is_array($periods ?? null) ? $periods : [];
$selectedPeriodId = filter_var($selectedPeriodId ?? ($_GET['period_id'] ?? null), FILTER_VALIDATE_INT) ?: null;
$assignment = is_array($assignment ?? null) ? $assignment : null;
$isPublished = !empty($isPublished);
$publishedResult = $isPublished && is_array($publishedResult ?? null) ? $publishedResult : null;
$filterPath = isset($filterPath) && is_string($filterPath) && $filterPath !== '' ? $filterPath : null;

$formatScore = static function (mixed $score): string {
    if ($score === null || $score === '') {
        return '—';
    }
    if (is_numeric($score)) {
        return number_format((float)$score, 2, '.', '');
    }
    return (string)$score;
};
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h2 mb-1"><i class="ti ti-certificate text-primary me-2"></i><?= $escape($pageHeading) ?></h1>
            <p class="text-secondary mb-0">
                Tra cứu điểm đánh giá chính thức của giảng viên hướng dẫn, phản biện và nhận xét đã được công bố.
            </p>
        </div>
        <a href="<?= $escape($baseUrl) ?>/assignments/my-result" class="btn btn-outline-primary btn-sm">
            <i class="ti ti-award me-1"></i>Kết quả phân công
        </a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger mb-4" role="alert"><?= $escape($error) ?></div>
    <?php endif; ?>

    <?php if ($periods !== [] && $filterPath !== null): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body py-3">
                <form method="get" action="<?= $escape($baseUrl . $filterPath) ?>" class="row g-2 align-items-center">
                    <div class="col-auto">
                        <label class="col-form-label fw-semibold text-secondary" for="eval-period-select">Chọn đợt:</label>
                    </div>
                    <div class="col-md-6 col-lg-5">
                        <select class="form-select" id="eval-period-select" name="period_id" onchange="this.form.submit()">
                            <?php foreach ($periods as $p): ?>
                                <?php $pid = (int)($p['id'] ?? 0); ?>
                                <option value="<?= $pid ?>" <?= $selectedPeriodId === $pid ? 'selected' : '' ?>>
                                    [<?= $escape($p['code'] ?? '') ?>] <?= $escape($p['name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isPublished || !$publishedResult): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-status-top bg-warning"></div>
            <div class="card-body text-center py-5">
                <span class="avatar avatar-lg bg-warning-lt text-warning mb-3">
                    <i class="ti ti-lock-clock fs-1"></i>
                </span>
                <h2 class="h3 text-dark mb-2">Kết quả đánh giá chưa được công bố</h2>
                <p class="text-secondary mb-0">
                    Điểm đánh giá và nhận xét chính thức chỉ hiển thị tại đây sau khi Khoa/Bộ môn hoàn tất khóa phiếu và công bố kết quả.
                </p>
            </div>
        </div>
    <?php else: ?>
        <?php if ($assignment): ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="text-secondary small">Sinh viên</div>
                            <div class="fw-semibold"><?= $escape($assignment['student_name'] ?? '') ?></div>
                            <?php if (!empty($assignment['student_code'])): ?>
                                <div class="text-secondary small"><?= $escape($assignment['student_code']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-5">
                            <div class="text-secondary small">Đề tài</div>
                            <div class="fw-semibold text-primary"><?= $escape($assignment['topic_name'] ?? '') ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-secondary small">Đợt thực hiện</div>
                            <div class="fw-medium"><?= $escape($assignment['period_name'] ?? '') ?></div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Các thẻ điểm công khai -->
        <div class="row row-deck row-cards mb-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="subheader text-secondary">Điểm giảng viên hướng dẫn</div>
                        <div class="h1 text-primary my-2">
                            <?= $escape($formatScore($publishedResult['supervisor_score'] ?? null)) ?>
                        </div>
                        <div class="small text-secondary">Phiếu đánh giá hướng dẫn đã công bố</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="subheader text-secondary">Điểm giảng viên phản biện</div>
                        <div class="h1 text-azure my-2">
                            <?= $escape($formatScore($publishedResult['reviewer_score'] ?? null)) ?>
                        </div>
                        <div class="small text-secondary">Phiếu đánh giá phản biện đã công bố</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm bg-primary-lt">
                    <div class="card-body">
                        <div class="subheader text-primary">Điểm tổng hợp</div>
                        <div class="h1 text-dark my-2">
                            <?= $escape($formatScore($publishedResult['final_score'] ?? null)) ?>
                        </div>
                        <div class="small text-secondary">
                            <?= isset($publishedResult['final_score']) && $publishedResult['final_score'] !== null
                                ? \App\Models\RubricEvaluation::FINAL_SCORE_RULE
                                : 'Chưa chốt công thức/điểm tổng hợp' ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Nhận xét công khai -->
        <div class="row g-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header py-3">
                        <h3 class="card-title h4 mb-0">Nhận xét giảng viên hướng dẫn</h3>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($publishedResult['supervisor_comment'])): ?>
                            <div style="white-space: pre-line;"><?= $escape($publishedResult['supervisor_comment']) ?></div>
                        <?php else: ?>
                            <span class="text-secondary">Không có nhận xét chung.</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header py-3">
                        <h3 class="card-title h4 mb-0">Nhận xét giảng viên phản biện</h3>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($publishedResult['reviewer_comment'])): ?>
                            <div style="white-space: pre-line;"><?= $escape($publishedResult['reviewer_comment']) ?></div>
                        <?php else: ?>
                            <span class="text-secondary">Không có nhận xét chung.</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if (($publishedResult['enterprise_score'] ?? null) !== null): ?>
            <div class="col-12" data-enterprise-result>
                <div class="card border-0 shadow-sm">
                    <div class="card-header py-3">
                        <h3 class="card-title h4 mb-0">Đánh giá của doanh nghiệp tiếp nhận: <?= $escape($formatScore($publishedResult['enterprise_score'])) ?></h3>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($publishedResult['enterprise_comment'])): ?>
                            <div style="white-space: pre-line;"><?= $escape($publishedResult['enterprise_comment']) ?></div>
                        <?php else: ?>
                            <span class="text-secondary">Không có nhận xét chung.</span>
                        <?php endif; ?>
                        <div class="small text-secondary mt-2">Điểm doanh nghiệp được công bố cùng kết quả, dùng để tham khảo; điểm tổng hợp vẫn theo quy định 50% GVHD + 50% GVPB.</div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
