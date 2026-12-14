<?php
$pageTitle = 'Chi tiết đề tài';
$pageHeading = 'Chi tiết đề tài';
$pageDescription = 'Thông tin chi tiết đề tài, người đề xuất và đợt áp dụng';
$activePage = 'topics';
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$statusLabels   = $statusLabels ?? [];
$typeLabels     = $typeLabels ?? [];
$statusBadges   = $statusBadges ?? [];
$typeBadges     = $typeBadges ?? [];
$decisionLabels = $decisionLabels ?? ['approved' => 'Đã duyệt', 'rejected' => 'Từ chối'];
$approvals      = $approvals ?? [];
$latestRejection = $latestRejection ?? null;
$canEdit        = !empty($canEdit);
$canSubmit      = !empty($canSubmit);
$canReview      = !empty($canReview);
$isReviewer     = !empty($isReviewer);
?>
<div class="container-xl">
    <?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><?= $escape($success) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $escape($error) ?></div><?php endif; ?>

    <!-- Thanh nút thao tác đầu trang -->
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
        <a class="btn btn-outline-secondary align-self-start" href="<?= $escape($baseUrl) ?>/topics">
            <i class="ti ti-arrow-left me-1"></i>Danh sách đề tài
        </a>
        <div class="d-flex flex-wrap gap-2">
            <?php if (!empty($registration) && $registration['reason'] === null): ?>
                <a class="btn btn-primary" href="<?= $escape($baseUrl . $registration['href']) ?>"><?= $escape($registration['label']) ?></a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
                <a class="btn btn-outline-primary" href="<?= $escape($baseUrl) ?>/topics/edit?id=<?= (int)$topic['id'] ?>">
                    <i class="ti ti-edit me-1"></i>Chỉnh sửa
                </a>
            <?php endif; ?>

            <?php if ($canSubmit): ?>
                <form action="<?= $escape($baseUrl) ?>/topics/submit" method="POST"
                      onsubmit="return confirm('<?= $topic['status'] === 'rejected' ? 'Xác nhận gửi xét duyệt lại đề tài này?' : 'Gửi đề tài này để xét duyệt?' ?>');" class="m-0">
                    <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="id" value="<?= (int)$topic['id'] ?>">
                    <button class="btn btn-primary" type="submit">
                        <i class="ti ti-send me-1"></i><?= $topic['status'] === 'rejected' ? 'Gửi xét duyệt lại' : 'Gửi xét duyệt' ?>
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($canReview): ?>
                <button class="btn btn-success" type="button" data-bs-toggle="modal" data-bs-target="#modalApproveTopicDetail">
                    <i class="ti ti-check me-1"></i>Phê duyệt
                </button>
                <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#modalRejectTopicDetail">
                    <i class="ti ti-x me-1"></i>Từ chối
                </button>
            <?php endif; ?>

            <?php if (!empty($isSelfReview) && $isReviewer && $topic['status'] === 'pending'): ?>
                <span class="badge bg-secondary-lt text-secondary align-self-center">Đề tài của bạn – chờ Trưởng bộ môn khác xét duyệt</span>
            <?php endif; ?>

            <?php if ($isReviewer && $topic['status'] === 'pending'): ?>
                <a class="btn btn-warning" href="<?= $escape($baseUrl) ?>/topics/pending">
                    <i class="ti ti-list-check me-1"></i>Danh sách chờ duyệt
                </a>
            <?php endif; ?>

            <?php if ((int)$topic['proposer_id'] === (int)($_SESSION['user_id'] ?? 0) || $isReviewer): ?>
                <a class="btn btn-outline-secondary" href="<?= $escape($baseUrl) ?>/topics/history?id=<?= (int)$topic['id'] ?>">
                    <i class="ti ti-history me-1"></i>Lịch sử xét duyệt
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($registration) && $registration['reason'] !== null): ?>
        <div class="alert alert-info"><?= $escape($registration['reason']) ?></div>
    <?php elseif (!empty($registration['limit'])): ?>
        <div class="alert alert-info">Bạn đã đạt số lượng nguyện vọng tối đa. Bạn vẫn có thể sắp xếp hoặc bỏ nguyện vọng trong biểu mẫu hiện có.</div>
    <?php endif; ?>
    <!-- Khối thông báo lý do từ chối trực tiếp khi đề tài có trạng thái Từ chối -->
    <?php if ($topic['status'] === 'rejected'): ?>
        <div class="alert alert-danger mb-3 border-danger shadow-sm" role="alert">
            <div class="d-flex align-items-start gap-3">
                <span class="avatar bg-danger text-white rounded-circle flex-shrink-0 mt-1">
                    <i class="ti ti-alert-triangle fs-2" aria-hidden="true"></i>
                </span>
                <div class="flex-grow-1">
                    <h3 class="alert-title text-danger mb-2 fs-3">Đề tài đã bị từ chối xét duyệt</h3>
                    <div class="p-3 bg-white border border-danger-subtle rounded mb-2">
                        <div class="text-secondary small fw-bold mb-1 text-uppercase">
                            <i class="ti ti-message-circle-x me-1 text-danger"></i>Lý do từ chối:
                        </div>
                        <div class="text-danger fw-semibold text-break fs-4" id="rejected-reason-text">
                            <?= !empty($latestRejection['comments']) ? nl2br($escape($latestRejection['comments'])) : 'Chưa có thông tin lý do cụ thể.' ?>
                        </div>
                    </div>
                    <?php if (!empty($latestRejection)): ?>
                        <div class="small text-secondary mb-3">
                            <span class="me-3"><i class="ti ti-user-check me-1"></i>Người xét duyệt: <strong><?= $escape($latestRejection['reviewer_name'] ?? '—') ?></strong> (<?= $escape($latestRejection['reviewer_username'] ?? '') ?>)</span>
                            <span><i class="ti ti-clock me-1"></i>Thời gian: <strong><?= $escape($latestRejection['created_at'] ?? '—') ?></strong></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($canEdit): ?>
                        <div class="d-flex flex-wrap gap-2 align-items-center pt-1 border-top border-danger-subtle">
                            <a class="btn btn-danger" href="<?= $escape($baseUrl) ?>/topics/edit?id=<?= (int)$topic['id'] ?>">
                                <i class="ti ti-edit me-1"></i>Chỉnh sửa đề tài
                            </a>
                            <?php if ($canSubmit): ?>
                                <span class="text-secondary small ms-sm-2">
                                    <i class="ti ti-info-circle me-1"></i>Sau khi chỉnh sửa xong, nhấn nút <strong>"Gửi xét duyệt lại"</strong> để gửi đến người phụ trách xét duyệt.
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row row-cards">
        <div class="col-12 col-lg-8">
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-secondary small">Mã đề tài</div>
                        <h2 class="card-title"><?= $escape($topic['code']) ?></h2>
                    </div>
                    <span class="badge <?= $escape($statusBadges[$topic['status']] ?? 'bg-secondary-lt') ?>">
                        <?= $escape($statusLabels[$topic['status']] ?? $topic['status']) ?>
                    </span>
                </div>
                <div class="card-body">
                    <h3><?= $escape($topic['name']) ?></h3>
                    <div class="mb-4">
                        <span class="badge <?= $escape($typeBadges[$topic['type']] ?? 'bg-secondary-lt') ?>">
                            <?= $escape($typeLabels[$topic['type']] ?? $topic['type']) ?>
                        </span>
                    </div>
                    <h4 class="subheader">Mô tả</h4>
                    <div class="text-secondary text-break"><?= nl2br($escape($topic['description'] ?: 'Chưa có mô tả.')) ?></div>
                    <?php if (!empty($projectDetails)): ?>
                        <dl class="mt-3">
                            <dt>Giảng viên hướng dẫn chính</dt><dd><?= $escape($projectDetails['supervisor']) ?></dd>
                            <?php foreach (['fields'=>'Lĩnh vực','keywords'=>'Từ khóa','skills'=>'Kỹ năng','requirements'=>'Yêu cầu bắt buộc','technology'=>'Công nghệ','difficulty'=>'Mức độ khó'] as $key=>$label):
                                if (empty($projectDetails['fields'][$key])) continue;
                            ?>
                                <dt><?= $label ?></dt><dd><?= $escape(implode(', ', $projectDetails['fields'][$key])) ?></dd>
                            <?php endforeach ?>
                        </dl>
                    <?php endif ?>
                    <?php if (!empty($supervisorInfo)): ?>
                        <dl class="mt-3 mb-0">
                            <dt>Giảng viên hướng dẫn</dt>
                            <dd>
                                <?php if (!empty($supervisorInfo['name'])): ?>
                                    <?= $escape($supervisorInfo['name']) ?>
                                <?php else: ?>
                                    <span class="text-danger">Chưa chỉ định – đề tài do doanh nghiệp đề xuất cần Trưởng bộ môn chọn giảng viên hướng dẫn</span>
                                <?php endif; ?>
                            </dd>
                        </dl>
                        <?php if (!empty($supervisorInfo['can_manage']) && !empty($supervisorInfo['needs_assignment'])): ?>
                            <form method="POST" action="<?= $escape($baseUrl) ?>/topics/supervisor" class="d-flex gap-2 mt-2">
                                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= (int)$topic['id'] ?>">
                                <select class="form-select form-select-sm" name="supervisor_id" required aria-label="Giảng viên hướng dẫn">
                                    <option value="">Chọn giảng viên hướng dẫn</option>
                                    <?php foreach (($lecturers ?? []) as $lecturer): ?>
                                        <option value="<?= (int)$lecturer['id'] ?>" <?= (int)($supervisorInfo['id'] ?? 0) === (int)$lecturer['id'] ? 'selected' : '' ?>><?= $escape($lecturer['full_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-sm btn-primary text-nowrap" type="submit">Lưu GVHD</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div class="card-footer text-secondary small">
                    Tạo lúc <?= $escape($topic['created_at'] ?? '') ?> · Cập nhật <?= $escape($topic['updated_at'] ?? '') ?>
                </div>
            </div>

            <!-- Lịch sử xét duyệt đề tài hiển thị trực tiếp -->
            <?php if (!empty($approvals)): ?>
                <div class="card mt-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 class="card-title mb-0">
                            <i class="ti ti-history me-2 text-primary" aria-hidden="true"></i>Lịch sử xét duyệt
                        </h3>
                        <span class="badge bg-secondary-lt"><?= count($approvals) ?> lần xét duyệt</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                                <tr>
                                    <th>Thời gian</th>
                                    <th>Trạng thái / Quyết định</th>
                                    <th>Người xét duyệt</th>
                                    <th>Lý do / Nhận xét</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($approvals as $approval): ?>
                                    <?php $decisionClass = $approval['decision'] === 'approved' ? 'bg-success-lt text-success' : 'bg-danger-lt text-danger'; ?>
                                    <tr>
                                        <td class="text-nowrap text-secondary">
                                            <i class="ti ti-clock me-1"></i><?= $escape($approval['created_at']) ?>
                                        </td>
                                        <td>
                                            <span class="badge <?= $escape($decisionClass) ?>">
                                                <i class="ti <?= $approval['decision'] === 'approved' ? 'ti-check' : 'ti-x' ?> me-1"></i>
                                                <?= $escape($decisionLabels[$approval['decision']] ?? $approval['decision']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold"><?= $escape($approval['reviewer_name']) ?></div>
                                            <div class="text-secondary small"><?= $escape($approval['reviewer_username']) ?></div>
                                        </td>
                                        <td class="text-break">
                                            <?php if (!empty($approval['comments'])): ?>
                                                <div class="<?= $approval['decision'] === 'rejected' ? 'text-danger fw-semibold' : 'text-dark' ?>">
                                                    <?= nl2br($escape($approval['comments'])) ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-secondary">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Đợt liên kết</h3></div>
                <div class="card-body">
                    <div class="fw-semibold"><?= $escape($topic['period_name']) ?></div>
                    <div class="text-secondary"><?= $escape($topic['period_code']) ?></div>
                    <div class="mt-2">Loại đợt: <?= $escape($typeLabels[$topic['period_type']] ?? $topic['period_type']) ?></div>
                    <div>Trạng thái đợt: <?= $escape(['draft' => 'Bản nháp', 'active' => 'Đang diễn ra', 'closed' => 'Đã kết thúc'][$topic['period_status']] ?? $topic['period_status']) ?></div>
                </div>
            </div>
            <div class="card mt-3">
                <div class="card-header"><h3 class="card-title">Người đề xuất</h3></div>
                <div class="card-body">
                    <div class="fw-semibold"><?= $escape($topic['proposer_name']) ?></div>
                    <div class="text-secondary"><?= $escape($topic['proposer_username']) ?></div>
                    <div class="text-secondary"><?= $escape($topic['proposer_email']) ?></div>
                    <div class="mt-3">Số sinh viên tối đa: <strong><?= (int)$topic['max_students'] ?></strong></div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($canReview): ?>
<!-- Modal Phê duyệt đề tài từ trang chi tiết -->
<div class="modal modal-blur fade" id="modalApproveTopicDetail" tabindex="-1" aria-labelledby="modalApproveTopicDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-3 text-success" id="modalApproveTopicDetailTitle">
                    <i class="ti ti-circle-check me-2" aria-hidden="true"></i>Xác nhận phê duyệt đề tài
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <form action="<?= $escape($baseUrl) ?>/topics/approve" method="POST">
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= (int)$topic['id'] ?>">
                <input type="hidden" name="redirect_to" value="/topics/detail?id=<?= (int)$topic['id'] ?>">
                <div class="modal-body">
                    <p class="mb-3">Bạn có chắc chắn muốn phê duyệt đề tài <strong><?= $escape($topic['name']) ?></strong> (Mã: <code><?= $escape($topic['code']) ?></code>)?</p>
                    <?php if (!empty($needsSupervisorOnApprove)): ?>
                        <div class="mb-3">
                            <label class="form-label required" for="approve-supervisor-detail">Giảng viên hướng dẫn (đề tài doanh nghiệp)</label>
                            <select class="form-select" id="approve-supervisor-detail" name="supervisor_id" required>
                                <option value="">Chọn giảng viên</option>
                                <?php foreach (($lecturers ?? []) as $lecturer): ?>
                                    <option value="<?= (int)$lecturer['id'] ?>"><?= $escape($lecturer['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label" for="approve-comments">Nhận xét / ghi chú thêm (không bắt buộc):</label>
                        <textarea class="form-control" id="approve-comments" name="comments" rows="3" maxlength="1000" placeholder="Nhập ghi chú hoặc nhận xét (nếu có)..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-success"><i class="ti ti-check me-1"></i>Xác nhận phê duyệt</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Từ chối đề tài từ trang chi tiết -->
<div class="modal modal-blur fade" id="modalRejectTopicDetail" tabindex="-1" aria-labelledby="modalRejectTopicDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-3 text-danger" id="modalRejectTopicDetailTitle">
                    <i class="ti ti-circle-x me-2" aria-hidden="true"></i>Từ chối đề tài
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <form id="form-reject-detail" action="<?= $escape($baseUrl) ?>/topics/reject" method="POST">
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= (int)$topic['id'] ?>">
                <input type="hidden" name="redirect_to" value="/topics/detail?id=<?= (int)$topic['id'] ?>">
                <div class="modal-body">
                    <p class="mb-2">Từ chối đề tài <strong><?= $escape($topic['name']) ?></strong> (Mã: <code><?= $escape($topic['code']) ?></code>).</p>
                    <div class="mb-3">
                        <label class="form-label required" for="reject-detail-comments">Lý do từ chối:</label>
                        <textarea class="form-control" id="reject-detail-comments" name="comments" rows="4" maxlength="1000" required placeholder="Vui lòng nhập lý do từ chối đề tài..."></textarea>
                        <div class="invalid-feedback" id="reject-detail-feedback">Vui lòng nhập lý do từ chối.</div>
                        <div class="form-hint mt-1">Lý do này sẽ được hiển thị trực tiếp cho người đề xuất để họ chỉnh sửa và nộp lại.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-danger"><i class="ti ti-x me-1"></i>Xác nhận từ chối</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var rejectForm = document.getElementById('form-reject-detail');
    var commentsTextarea = document.getElementById('reject-detail-comments');
    if (rejectForm && commentsTextarea) {
        commentsTextarea.addEventListener('input', function () {
            if (commentsTextarea.value.trim()) {
                commentsTextarea.classList.remove('is-invalid');
            }
        });
        rejectForm.addEventListener('submit', function (e) {
            if (!commentsTextarea.value.trim()) {
                e.preventDefault();
                commentsTextarea.classList.add('is-invalid');
                commentsTextarea.focus();
            }
        });
    }
});
</script>
<?php endif; ?>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
