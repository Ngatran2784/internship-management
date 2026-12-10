<?php
$assignments = is_array($assignments ?? null) ? $assignments : [];
$unassigned = is_array($unassigned ?? null) ? $unassigned : [];
$statusLabels = is_array($statusLabels ?? null) ? $statusLabels : [];
$statusBadges = is_array($statusBadges ?? null) ? $statusBadges : [];
$methodLabels = is_array($methodLabels ?? null) ? $methodLabels : [];
$methodBadges = is_array($methodBadges ?? null) ? $methodBadges : [];
$selectedPeriod = is_array($selectedPeriod ?? null) ? $selectedPeriod : [];
$escape = $escape ?? static fn(mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);
?>
<section id="assignment-results" aria-labelledby="assignment-results-heading">
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h3 class="card-title mb-0" id="assignment-results-heading">Kết quả đối sánh nguyện vọng NV1–NV3</h3>
            <span class="badge bg-blue-lt text-blue"><?= count($assignments) ?> phân công</span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table assignment-table" data-assignment-table="assigned">
                <thead>
                    <tr>
                        <th>Mã sinh viên</th>
                        <th>Sinh viên</th>
                        <th>Đợt thực tập / đồ án</th>
                        <th>Nguyện vọng được đáp ứng</th>
                        <th>Đề tài được phân công</th>
                        <th>Giảng viên hướng dẫn</th>
                        <th>Giảng viên phản biện</th>
                        <th>Phương thức</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignments as $assignment): ?>
                        <?php
                        $priority = (int)($assignment['matched_wish_priority'] ?? 0);
                        $status = (string)($assignment['status'] ?? '');
                        $method = (string)($assignment['assignment_method'] ?? '');
                        $searchText = implode(' ', [
                            $assignment['student_code'] ?? '',
                            $assignment['student_name'] ?? '',
                        ]);
                        ?>
                        <tr class="assignment-filter-row"
                            data-search="<?= $escape(mb_strtolower($searchText, 'UTF-8')) ?>"
                            data-status="<?= $escape($status) ?>">
                            <td class="text-nowrap fw-semibold"><?= $escape($assignment['student_code'] ?? '') ?></td>
                            <td>
                                <div class="fw-semibold"><?= $escape($assignment['student_name'] ?? '') ?></div>
                                <div class="text-secondary small"><?= $escape($assignment['student_email'] ?? '') ?></div>
                            </td>
                            <td>
                                <div><?= $escape($selectedPeriod['name'] ?? '') ?></div>
                                <div class="text-secondary small"><?= $escape($selectedPeriod['code'] ?? '') ?></div>
                            </td>
                            <td>
                                <?php if ($priority >= 1 && $priority <= 3): ?>
                                    <span class="badge bg-<?= $priority === 1 ? 'success' : ($priority === 2 ? 'blue' : 'orange') ?>-lt text-<?= $priority === 1 ? 'success' : ($priority === 2 ? 'blue' : 'orange') ?>">
                                        NV<?= $priority ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-secondary">Không ghi nhận</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= $escape($assignment['topic_name'] ?? '') ?></div>
                                <div class="text-secondary small"><?= $escape($assignment['topic_code'] ?? '') ?></div>
                            </td>
                            <td><?= $escape($assignment['lecturer_name'] ?? '') ?></td>
                            <td>
                                <?= $escape($assignment['reviewer_name'] ?? 'Chưa chỉ định') ?>
                                <?php $reviewerForm = $reviewerForms[(int)$assignment['id']] ?? null; ?>
                                <?php if (!empty($assignment['reviewer_id']) && $reviewerForm !== null): ?>
                                    <div class="text-secondary small"><i class="ti ti-lock me-1"></i>Đã lập phiếu phản biện</div>
                                <?php elseif (($canEdit ?? true) && in_array($status, ['draft', 'published'], true)): ?>
                                    <form method="post" action="<?= $escape($baseUrl) ?>/assignments/reviewer" class="d-flex gap-1">
                                        <input type="hidden" name="_csrf" value="<?= $escape($csrf_token ?? '') ?>">
                                        <input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>">
                                        <input type="hidden" name="period_id" value="<?= (int)$assignment['period_id'] ?>">
                                        <select class="form-select form-select-sm" name="reviewer_id" required aria-label="Giảng viên phản biện">
                                            <option value="">Chọn giảng viên</option>
                                            <?php foreach ($lecturers ?? [] as $lecturer): ?>
                                                <?php if ((int)$lecturer['id'] === (int)$assignment['lecturer_id']) continue; ?>
                                                <option value="<?= (int)$lecturer['id'] ?>" <?= (int)($assignment['reviewer_id'] ?? 0) === (int)$lecturer['id'] ? 'selected' : '' ?>><?= $escape($lecturer['full_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="btn btn-sm btn-outline-primary">Lưu</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="<?= $escape($methodBadges[$method] ?? 'badge bg-secondary-lt text-secondary') ?>">
                                    <?= $escape($methodLabels[$method] ?? $method) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $escape($statusBadges[$status] ?? 'bg-secondary-lt text-secondary') ?>">
                                    <?= $escape($statusLabels[$status] ?? $status) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if (($canEdit ?? true) && $status === 'published' && !empty($assignment['student_id'])): ?>
                                    <a class="btn btn-sm btn-outline-primary" href="<?= $escape($baseUrl) ?>/assignments/progress?period_id=<?= (int)$assignment['period_id'] ?>&amp;student_id=<?= (int)$assignment['student_id'] ?>">Tiến độ</a>
                                <?php endif; ?>
                                <?php if (!($canEdit ?? true)): ?>
                                    <span class="text-muted small">Chỉ xem</span>
                                <?php elseif ($status !== 'cancelled'): ?>
                                    <form method="post" action="<?= $escape($baseUrl) ?>/assignments/cancel" class="d-inline"
                                          onsubmit="return confirm('Bạn có chắc chắn muốn hủy phân công này?');">
                                        <input type="hidden" name="_csrf" value="<?= $escape($csrf_token ?? '') ?>">
                                        <input type="hidden" name="assignment_id" value="<?= (int)($assignment['id'] ?? 0) ?>">
                                        <input type="hidden" name="period_id" value="<?= (int)($assignment['period_id'] ?? 0) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger py-1 px-2" title="Hủy phân công">
                                            <i class="ti ti-x me-1"></i>Hủy
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">Đã hủy</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="assignment-empty-filter" <?= $assignments ? 'hidden' : '' ?>>
                        <td colspan="10" class="text-center text-secondary py-4">
                            <?= $assignments ? 'Không có kết quả phù hợp bộ lọc.' : 'Đợt này chưa có sinh viên được phân công.' ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2"
             data-assignment-pagination="assigned" hidden>
            <span class="text-secondary small" data-page-summary aria-live="polite"></span>
            <nav aria-label="Phân trang kết quả phân công" class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" data-page-previous>
                    <i class="ti ti-chevron-left me-1" aria-hidden="true"></i>Trước
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-page-next>
                    Sau<i class="ti ti-chevron-right ms-1" aria-hidden="true"></i>
                </button>
            </nav>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h3 class="card-title mb-0">Sinh viên chưa được phân công</h3>
            <span class="badge bg-warning-lt text-warning"><?= count($unassigned) ?> sinh viên</span>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table assignment-table" data-assignment-table="unassigned">
                <thead>
                    <tr>
                        <th>Mã sinh viên</th>
                        <th>Họ và tên</th>
                        <th>Đợt thực tập / đồ án</th>
                        <th>Số nguyện vọng</th>
                        <th>Trạng thái</th>
                        <th>Nguyên nhân và đề xuất</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($unassigned as $student): ?>
                        <?php
                        $studentSearch = mb_strtolower(
                            (string)($student['student_code'] ?? '') . ' ' . (string)($student['student_name'] ?? ''),
                            'UTF-8'
                        );
                        ?>
                        <tr class="assignment-filter-row" data-search="<?= $escape($studentSearch) ?>" data-status="unassigned">
                            <td class="fw-semibold"><?= $escape($student['student_code'] ?? '') ?></td>
                            <td><?= $escape($student['student_name'] ?? '') ?></td>
                            <td>
                                <div><?= $escape($selectedPeriod['name'] ?? '') ?></div>
                                <div class="text-secondary small"><?= $escape($selectedPeriod['code'] ?? '') ?></div>
                            </td>
                            <td><?= (int)($student['wishes_count'] ?? 0) ?></td>
                            <td><span class="badge bg-warning-lt text-warning">Chưa phân công</span></td>
                            <td>
                                <?php $diag = $student['diagnosis'] ?? null; ?>
                                <?php if ($diag): ?>
                                    <div class="fw-semibold"><?= $escape($diag['primary_reason']['label'] ?? '') ?></div>
                                    <?php if (!empty($diag['related_reasons'])): ?>
                                        <div class="text-secondary small">Liên quan: <?= $escape(implode('; ', array_column($diag['related_reasons'], 'label'))) ?></div>
                                    <?php endif; ?>
                                    <?php foreach ($diag['suggestions'] ?? [] as $hint): ?>
                                        <div class="small">Đề xuất: <?= $escape(($hint['topic_code'] ?? '') . ' - ' . ($hint['topic_name'] ?? '') . ' · ' . ($hint['lecturer_name'] ?? '')) ?></div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-secondary">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="unassigned-empty-filter" <?= $unassigned ? 'hidden' : '' ?>>
                        <td colspan="6" class="text-center text-secondary py-4">
                            <?= $unassigned ? 'Không có sinh viên phù hợp bộ lọc.' : 'Không có sinh viên chưa được phân công.' ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2"
             data-assignment-pagination="unassigned" hidden>
            <span class="text-secondary small" data-page-summary aria-live="polite"></span>
            <nav aria-label="Phân trang danh sách chưa phân công" class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" data-page-previous>
                    <i class="ti ti-chevron-left me-1" aria-hidden="true"></i>Trước
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-page-next>
                    Sau<i class="ti ti-chevron-right ms-1" aria-hidden="true"></i>
                </button>
            </nav>
        </div>
    </div>
</section>
