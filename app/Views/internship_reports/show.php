<?php
$pageTitle = 'Chi tiết báo cáo';
$pageHeading = $pageTitle;
$activePage = 'internship-reports';
$hidePageHeader = true;
require dirname(__DIR__) . '/layouts/header.php';
$escape = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$report = is_array($report ?? null) ? $report : [];
$status = (string)($report['status'] ?? '');
$submissions = is_array($report['submissions'] ?? null) ? $report['submissions'] : [];
$reviews = is_array($report['reviews'] ?? null) ? $report['reviews'] : [];
?>

<div class="container-xl my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <a href="<?= $escape($baseUrl) ?>/internship-reports" class="btn btn-outline-secondary btn-sm mb-3" data-back-to-list><i class="ti ti-arrow-left me-1"></i>Danh sách báo cáo</a>
            <h2 class="h2 mb-1"><i class="ti ti-file-report text-primary me-2"></i><?= $escape($report['title'] ?? '') ?></h2>
            <div class="text-secondary"><?= $escape($report['milestone_title'] ?? '') ?> · <?= $escape($report['period_name'] ?? '') ?></div>
        </div>
        <span class="badge <?= $escape($statusBadges[$status] ?? 'bg-secondary-lt text-secondary') ?> fs-3"><?= $escape($statusLabels[$status] ?? $status) ?></span>
    </div>
    <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $escape($error) ?></div><?php endif; ?>
    <?php if (!empty($success)): ?><div class="alert alert-success" role="status"><?= $escape($success) ?></div><?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-8">
            <section class="card mb-3">
                <div class="card-header"><h3 class="card-title">Thông tin nộp</h3></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <?php if (!empty($report['student_name'])): ?><dt class="col-sm-3">Sinh viên</dt><dd class="col-sm-9"><?= $escape($report['student_name']) ?> (<?= $escape($report['student_code'] ?? '') ?>)</dd><?php endif; ?>
                        <dt class="col-sm-3">Hạn nộp</dt><dd class="col-sm-9"><?= !empty($report['milestone_due_date']) ? $escape(date('d/m/Y H:i', strtotime($report['milestone_due_date']))) : '—' ?></dd>
                        <dt class="col-sm-3">Phiên bản hiện tại</dt><dd class="col-sm-9">v<?= (int)($report['current_version'] ?? 0) ?></dd>
                        <dt class="col-sm-3">Ngày nộp gần nhất</dt><dd class="col-sm-9"><?= !empty($report['submitted_at']) ? $escape(date('d/m/Y H:i', strtotime($report['submitted_at']))) : '—' ?></dd>
                        <?php if ($report['grade'] !== null): ?><dt class="col-sm-3">Điểm</dt><dd class="col-sm-9"><?= $escape(number_format((float)$report['grade'], 2)) ?>/10</dd><?php endif; ?>
                    </dl>
                </div>
                <?php if (!empty($canResubmit)): ?>
                    <div class="card-footer"><a class="btn btn-primary" href="<?= $escape($baseUrl) ?>/internship-reports/create?milestone_id=<?= (int)$report['milestone_id'] ?>">Nộp phiên bản mới</a></div>
                <?php elseif (!empty($canReview)): ?>
                    <div class="card-footer"><a class="btn btn-primary" href="#review-form"><i class="ti ti-message-dots me-1" aria-hidden="true"></i>Nhận xét / duyệt</a></div>
                <?php endif; ?>
            </section>
            <?php
            $latest = null;
            foreach ($submissions as $item) {
                if ((int)$item['version'] === (int)($report['current_version'] ?? 0)) { $latest = $item; }
            }
            $old = is_array($reviewOldInput ?? null) ? $reviewOldInput : [];
            ?>
            <?php if (!empty($canReview) && $latest): ?>
            <section class="card mb-3" id="review-form" aria-labelledby="review-form-title">
                <div class="card-header"><div><h3 class="card-title" id="review-form-title">Nhận xét phiên bản v<?= (int)$latest['version'] ?></h3>
                    <div class="text-secondary small"><?= $escape($latest['file_name'] ?? '') ?> · <a href="<?= $escape($baseUrl) ?>/internship-reports/download?submission_id=<?= (int)$latest['id'] ?>">Tải tệp để xem</a></div></div></div>
                <form method="post" action="<?= $escape($baseUrl) ?>/report-reviews/store" id="review-form-body">
                    <div class="card-body">
                        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken ?? '') ?>">
                        <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                        <input type="hidden" name="submission_id" value="<?= (int)$latest['id'] ?>">
                        <input type="hidden" name="return" value="detail">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label" for="decision">Quyết định <span class="text-danger">*</span></label>
                                <select class="form-select" id="decision" name="decision" required>
                                    <?php foreach (($decisionLabels ?? []) as $key => $label): ?>
                                        <option value="<?= $escape($key) ?>" <?= ($old['decision'] ?? 'comment_only') === $key ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                    <?php endforeach; ?>
                                </select></div>
                            <div class="col-md-6"><label class="form-label" for="score">Điểm (không bắt buộc, thang 10)</label>
                                <input class="form-control" type="number" id="score" name="score" min="0" max="10" step="0.01" value="<?= $escape($old['score'] ?? '') ?>"></div>
                            <div class="col-12"><label class="form-label" for="comments">Nhận xét <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="comments" name="comments" rows="4" required><?= $escape($old['comments'] ?? '') ?></textarea></div>
                            <div class="col-12"><label class="form-label" for="edit-requirements">Yêu cầu chỉnh sửa khi nộp lại</label>
                                <textarea class="form-control" id="edit-requirements" name="edit_requirements" rows="3"><?= $escape($old['edit_requirements'] ?? '') ?></textarea>
                                <div class="form-hint">Bắt buộc khi chọn “Yêu cầu nộp lại”.</div></div>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" type="submit"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Lưu nhận xét</button></div>
                </form>
            </section>
            <?php endif; ?>

            <section class="card">
                <div class="card-header"><h3 class="card-title">Lịch sử phiên bản</h3></div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>Phiên bản</th><th>Tệp</th><th>Nộp lúc</th><th>Ghi chú</th><th>Trạng thái hạn</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($submissions as $submission): ?>
                            <tr>
                                <td>v<?= (int)$submission['version'] ?><?= (int)$submission['version'] === (int)$report['current_version'] ? ' · hiện tại' : '' ?></td>
                                <td><div class="text-truncate" style="max-width:16rem"><?= $escape($submission['file_name'] ?? '') ?></div><div class="text-secondary small"><?= number_format(((int)($submission['file_size'] ?? 0)) / 1048576, 2) ?> MB</div></td>
                                <td><?= !empty($submission['submitted_at']) ? $escape(date('d/m/Y H:i', strtotime($submission['submitted_at']))) : '—' ?></td>
                                <td><?= $escape($submission['student_note'] ?? '—') ?></td>
                                <td><?= !empty($submission['is_late']) ? '<span class="badge bg-danger-lt text-danger">Nộp trễ</span>' : '<span class="badge bg-success-lt text-success">Đúng hạn</span>' ?></td>
                                <td><a class="btn btn-sm btn-outline-primary" href="<?= $escape($baseUrl) ?>/internship-reports/download?submission_id=<?= (int)$submission['id'] ?>">Tải tệp</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($submissions === []): ?><tr><td colspan="6" class="text-center text-secondary py-4">Chưa có phiên bản tệp.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-lg-4">
            <section class="card">
                <div class="card-header"><h3 class="card-title">Nhận xét và phản hồi</h3></div>
                <div class="card-body">
                    <?php foreach ($reviews as $review): ?>
                        <article class="border-bottom pb-3 mb-3">
                            <div class="d-flex justify-content-between gap-2 mb-2">
                                <span><strong><?= $escape($review['reviewer_name'] ?? 'Người hướng dẫn') ?></strong>
                                    <?php if (!empty($review['submission_version'])): ?><small class="text-secondary d-block">Phiên bản v<?= (int)$review['submission_version'] ?><?= (int)$review['submission_version'] !== (int)($report['current_version'] ?? 0) ? ' (bản cũ)' : '' ?></small><?php endif; ?></span>
                                <span class="badge <?= $escape($decisionBadges[$review['decision'] ?? ''] ?? 'bg-secondary-lt text-secondary') ?>"><?= $escape($decisionLabels[$review['decision'] ?? ''] ?? ($review['decision'] ?? '')) ?></span>
                            </div>
                            <div class="text-body" style="white-space:pre-line"><?= $escape($review['comments'] ?? '') ?></div>
                            <?php if (!empty($review['edit_requirements'])): ?><div class="alert alert-warning mt-2 mb-0"><strong>Cần chỉnh sửa:</strong><div style="white-space:pre-line"><?= $escape($review['edit_requirements']) ?></div></div><?php endif; ?>
                            <?php if ($review['score'] !== null): ?><div class="text-secondary small mt-2">Điểm: <?= $escape(number_format((float)$review['score'], 2)) ?>/10</div><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    <?php if ($reviews === []): ?><p class="text-secondary mb-0">Chưa có nhận xét.</p><?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
