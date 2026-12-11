<?php
/**
 * Tab "Kết quả phân công" — đợt thực tập (TopicMatchingService).
 * Trưởng bộ môn: tạo phương án tự động, phân công thủ công, công bố / rút lại, hủy, giao phản biện (POST /assignments/*).
 * Quản trị viên: chỉ xem, tìm kiếm, lọc, xem chi tiết.
 */
$assignments = is_array($assignments ?? null) ? $assignments : [];
$unassigned = is_array($unassigned ?? null) ? $unassigned : [];
$st = is_array($statistics ?? null) ? $statistics : [];
$csrfValue = $csrf_token ?? '';
$methodLabels = ['auto' => 'Tự động', 'manual' => 'Thủ công'];
$initialStatus = (string)($filters['status'] ?? '');
?>
<?php if ($canEdit): ?>
    <section class="ah-card ah-actions">
        <div class="ah-card-head">
            <div>
                <h2 class="ah-card-title"><i class="ti ti-adjustments" aria-hidden="true"></i>Thao tác phân công</h2>
                <p class="ah-card-desc">Tạo phương án phân công theo nguyện vọng; kết quả được lưu ở trạng thái bản nháp. Sinh viên chỉ thấy kết quả sau khi công bố.</p>
            </div>
        </div>
        <div class="ah-action-row">
            <form method="post" action="<?= $h($baseUrl) ?>/assignments/auto-match" onsubmit="return confirm('Tạo phương án phân công cho đợt này? Kết quả được lưu ở trạng thái bản nháp.');">
                <input type="hidden" name="_csrf" value="<?= $h($csrfValue) ?>">
                <input type="hidden" name="period_id" value="<?= $currentPeriod ?>">
                <button type="submit" class="btn btn-primary"><i class="ti ti-arrows-shuffle me-1" aria-hidden="true"></i>Tạo phương án và lưu bản nháp</button>
            </form>
            <a class="btn btn-outline-primary" href="<?= $h($baseUrl) ?>/assignments/create?period_id=<?= $currentPeriod ?>"><i class="ti ti-user-plus me-1" aria-hidden="true"></i>Phân công thủ công</a>
            <?php if ((int)($st['draft_count'] ?? 0) > 0): ?>
                <form method="post" action="<?= $h($baseUrl) ?>/assignments/publish" onsubmit="return confirm('Công bố kết quả phân công cho toàn bộ sinh viên trong đợt này?');">
                    <input type="hidden" name="_csrf" value="<?= $h($csrfValue) ?>">
                    <input type="hidden" name="period_id" value="<?= $currentPeriod ?>">
                    <button type="submit" class="btn btn-success"><i class="ti ti-speakerphone me-1" aria-hidden="true"></i>Công bố kết quả</button>
                </form>
            <?php elseif ((int)($st['published_count'] ?? 0) > 0): ?>
                <form method="post" action="<?= $h($baseUrl) ?>/assignments/unpublish" onsubmit="return confirm('Rút lại công bố kết quả phân công về trạng thái dự thảo?');">
                    <input type="hidden" name="_csrf" value="<?= $h($csrfValue) ?>">
                    <input type="hidden" name="period_id" value="<?= $currentPeriod ?>">
                    <button type="submit" class="btn btn-warning"><i class="ti ti-arrow-back-up me-1" aria-hidden="true"></i>Rút lại công bố</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="ah-card" data-ah-filter-scope id="assignment-results">
    <div class="ah-card-head">
        <h2 class="ah-card-title"><i class="ti ti-stack-2" aria-hidden="true"></i>Kết quả phân công</h2>
        <span class="ah-badge ah-badge-blue"><?= count($assignments) + count($unassigned) ?> sinh viên</span>
    </div>
    <div class="ah-toolbar">
        <label class="ah-search"><i class="ti ti-search" aria-hidden="true"></i><span class="visually-hidden">Tìm sinh viên, đề tài hoặc giảng viên</span>
            <input type="search" class="form-control" id="assignment-search" placeholder="Tìm sinh viên, đề tài hoặc giảng viên" data-ah-search value="<?= $h($filters['keyword'] ?? '') ?>"></label>
        <label class="ah-select"><span class="visually-hidden">Lọc theo trạng thái</span>
            <select class="form-select" id="assignment-status" data-ah-status>
                <option value="">Tất cả trạng thái</option>
                <?php foreach ($assignmentStatus as $key => [$label]): ?>
                    <option value="<?= $h($key) ?>" <?= $initialStatus === $key ? 'selected' : '' ?>><?= $h($label) ?></option>
                <?php endforeach; ?>
            </select></label>
        <span class="ah-count" data-ah-count aria-live="polite"></span>
    </div>
    <div class="ah-table-wrap" tabindex="0" aria-label="Bảng kết quả phân công, cuộn ngang khi màn hình hẹp">
        <table class="table ah-table" data-ah-table>
            <thead><tr><th>Sinh viên</th><th>Đề tài</th><th>GV hướng dẫn</th><th>GV phản biện</th><th>Nguyện vọng</th><th>Hình thức</th><th>Trạng thái</th><th class="text-end"><?= $canEdit ? 'Thao tác' : 'Chi tiết' ?></th></tr></thead>
            <tbody>
            <?php foreach ($assignments as $a): ?>
                <?php
                $status = (string)$a['status'];
                $priority = (int)($a['matched_wish_priority'] ?? 0);
                $priorityLabel = $priority >= 1 && $priority <= 3 ? 'NV' . $priority : 'Không theo nguyện vọng';
                $method = $methodLabels[$a['assignment_method']] ?? $a['assignment_method'];
                $reviewerForm = $reviewerForms[(int)$a['id']] ?? null;
                $search = mb_strtolower(implode(' ', [$a['student_code'], $a['student_name'], $a['topic_code'], $a['topic_name'], $a['lecturer_name'], $a['reviewer_name'] ?? '']), 'UTF-8');
                $detail = ['title' => 'Phân công của ' . $a['student_name'], 'rows' => [
                    ['Mã sinh viên', $a['student_code']], ['Họ và tên', $a['student_name']], ['Email', $a['student_email'] ?? ''],
                    ['Đề tài', $a['topic_code'] . ' — ' . $a['topic_name']], ['GV hướng dẫn', $a['lecturer_name']],
                    ['GV phản biện', $a['reviewer_name'] ?: 'Chưa chỉ định'], ['Nguyện vọng được đáp ứng', $priorityLabel],
                    ['Hình thức', $method], ['Trạng thái', $assignmentStatus[$status][0] ?? $status],
                ]];
                ?>
                <tr id="ah-row-<?= (int)$a['id'] ?>" data-ah-row data-search="<?= $h($search) ?>" data-status="<?= $h($status) ?>">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($a['student_code']) ?></strong><small><?= $h($a['student_name']) ?></small></div></div></td>
                    <td><div class="ah-cell-title"><?= $h($a['topic_name']) ?></div><div class="ah-cell-sub"><?= $h($a['topic_code']) ?></div></td>
                    <td><?= $h($a['lecturer_name']) ?></td>
                    <td class="ah-reviewer-cell">
                        <?= $h($a['reviewer_name'] ?: 'Chưa chỉ định') ?>
                        <?php if (!empty($a['reviewer_id']) && $reviewerForm !== null): ?>
                            <div class="ah-cell-sub"><i class="ti ti-lock" aria-hidden="true"></i> Đã lập phiếu phản biện</div>
                        <?php elseif ($canEdit && $status === 'draft'): ?>
                            <div class="ah-cell-sub"><i class="ti ti-info-circle" aria-hidden="true"></i> Công bố phân công đề tài trước khi giao phản biện</div>
                        <?php elseif ($canEdit && $status === 'published'): ?>
                            <div><button type="button" class="btn btn-sm btn-outline-primary mt-1 text-nowrap" data-bs-toggle="modal" data-bs-target="#ah-reviewer"
                                    data-rv-assignment="<?= (int)$a['id'] ?>" data-rv-period="<?= (int)$a['period_id'] ?>" data-rv-row="ah-row-<?= (int)$a['id'] ?>"
                                    data-rv-student="<?= $h($a['student_code'] . ' — ' . $a['student_name']) ?>" data-rv-topic="<?= $h($a['topic_name']) ?>"
                                    data-rv-supervisor="<?= $h($a['lecturer_name']) ?>" data-rv-supervisor-id="<?= (int)$a['lecturer_id'] ?>"
                                    data-rv-current="<?= $h($a['reviewer_name'] ?: 'Chưa chỉ định') ?>" data-rv-current-id="<?= (int)($a['reviewer_id'] ?? 0) ?>">
                                <i class="ti ti-user-check me-1" aria-hidden="true"></i><?= empty($a['reviewer_id']) ? 'Phân công phản biện' : 'Đổi phản biện' ?></button></div>
                        <?php endif; ?>
                    </td>
                    <td><?= $h($priorityLabel) ?></td>
                    <td><?= $h($method) ?></td>
                    <td><span class="ah-badge <?= $h($assignmentStatus[$status][1] ?? 'ah-badge-gray') ?>"><?= $h($assignmentStatus[$status][0] ?? $status) ?></span></td>
                    <td class="text-end">
                        <div class="ah-row-actions">
                            <?php if ($canEdit && $status === 'published'): ?>
                                <a class="btn btn-sm btn-outline-primary" href="<?= $h($baseUrl) ?>/assignments/progress?period_id=<?= (int)$a['period_id'] ?>&amp;student_id=<?= (int)$a['student_id'] ?>">Tiến độ</a>
                            <?php endif; ?>
                            <?php if ($canEdit && $status !== 'cancelled'): ?>
                                <form method="post" action="<?= $h($baseUrl) ?>/assignments/cancel" onsubmit="return confirm('Bạn có chắc chắn muốn hủy phân công này?');">
                                    <input type="hidden" name="_csrf" value="<?= $h($csrfValue) ?>">
                                    <input type="hidden" name="assignment_id" value="<?= (int)$a['id'] ?>">
                                    <input type="hidden" name="period_id" value="<?= (int)$a['period_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="ti ti-x" aria-hidden="true"></i>Hủy</button>
                                </form>
                            <?php endif; ?>
                            <button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                                    data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem chi tiết phân công của <?= $h($a['student_name']) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php foreach ($unassigned as $student): ?>
                <?php
                $diag = $student['diagnosis'] ?? null;
                $detail = ['title' => 'Sinh viên chưa được phân công', 'rows' => [
                    ['Mã sinh viên', $student['student_code']], ['Họ và tên', $student['student_name']], ['Email', $student['student_email'] ?? ''],
                    ['Số nguyện vọng đã đăng ký', (string)(int)($student['wishes_count'] ?? 0)],
                ]];
                if ($diag) {
                    $detail['rows'][] = ['Nguyên nhân chính', $diag['primary_reason']['label'] ?? ''];
                    if (!empty($diag['related_reasons'])) {
                        $detail['rows'][] = ['Nguyên nhân liên quan', implode('; ', array_column($diag['related_reasons'], 'label'))];
                    }
                    foreach ($diag['suggestions'] ?? [] as $hint) {
                        $detail['rows'][] = ['Đề xuất', ($hint['topic_code'] ?? '') . ' — ' . ($hint['topic_name'] ?? '') . ' · ' . ($hint['lecturer_name'] ?? '')];
                    }
                }
                ?>
                <tr data-ah-row data-search="<?= $h(mb_strtolower($student['student_code'] . ' ' . $student['student_name'], 'UTF-8')) ?>" data-status="unassigned">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($student['student_code']) ?></strong><small><?= $h($student['student_name']) ?></small></div></div></td>
                    <td><span class="ah-muted">Chưa có đề tài</span><?php if ($diag): ?><div class="ah-cell-sub"><?= $h($diag['primary_reason']['label'] ?? '') ?></div><?php endif; ?></td>
                    <td class="ah-muted">—</td><td class="ah-muted">—</td>
                    <td><?= (int)($student['wishes_count'] ?? 0) ?> nguyện vọng</td>
                    <td class="ah-muted">—</td>
                    <td><span class="ah-badge ah-badge-red">Chưa phân công</span></td>
                    <td class="text-end"><button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                            data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem chi tiết của <?= $h($student['student_name']) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button></td>
                </tr>
            <?php endforeach; ?>
            <tr data-ah-empty <?= ($assignments || $unassigned) ? 'hidden' : '' ?>><td colspan="8" class="ah-empty-cell"><?= ($assignments || $unassigned) ? 'Không có kết quả phù hợp bộ lọc.' : 'Đợt này chưa có sinh viên đăng ký nguyện vọng hoặc được phân công.' ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php require __DIR__ . '/_pagination.php'; ?>
    <?php if ($unassigned): ?>
        <div class="ah-alert-warning"><i class="ti ti-alert-circle" aria-hidden="true"></i><?= count($unassigned) ?> sinh viên đã đăng ký nhưng chưa được phân công.</div>
    <?php endif; ?>
</section>
<?php if ($canEdit):
    $reviewerCandidates = array_column($lecturers ?? [], 'full_name', 'id');
    $reviewerCsrf = $csrfValue;
    require __DIR__ . '/_reviewer_modal.php';
endif; ?>
