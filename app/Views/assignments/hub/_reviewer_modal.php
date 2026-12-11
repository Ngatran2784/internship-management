<?php
/**
 * Hộp "Phân công phản biện" (Trưởng bộ môn). Dùng chung cho kết quả thực tập và đồ án.
 * Biến cần: $reviewerCandidates [id => họ tên] (giảng viên đang hoạt động), $reviewerCsrf, $h, $baseUrl.
 * Máy chủ (TopicAssignmentController::assignReviewer) vẫn kiểm tra: đúng đợt, giảng viên đang hoạt động,
 * khác GVHD, không tự phân công, không đổi khi đã lập phiếu phản biện.
 */
$selfId = (int)\App\Controllers\AuthController::id();
?>
<div class="modal fade" id="ah-reviewer" tabindex="-1" aria-labelledby="ah-reviewer-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="<?= $h($baseUrl) ?>/assignments/reviewer" id="ah-reviewer-form">
            <div class="modal-header">
                <h2 class="modal-title" id="ah-reviewer-title">Phân công phản biện</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="_csrf" value="<?= $h($reviewerCsrf) ?>">
                <input type="hidden" name="assignment_id" value="">
                <input type="hidden" name="period_id" value="">
                <dl class="ah-detail-list mb-3">
                    <dt>Sinh viên</dt><dd data-rv="student"></dd>
                    <dt>Đề tài</dt><dd data-rv="topic"></dd>
                    <dt>GV hướng dẫn</dt><dd data-rv="supervisor"></dd>
                    <dt>GV phản biện hiện tại</dt><dd data-rv="current"></dd>
                </dl>
                <label class="form-label" for="ah-reviewer-select">Giảng viên phản biện <span class="text-danger">*</span></label>
                <select class="form-select" id="ah-reviewer-select" name="reviewer_id" required data-searchable-select>
                    <option value="">Chọn giảng viên</option>
                    <?php foreach ($reviewerCandidates as $id => $fullName): if ((int)$id === $selfId) continue; ?>
                        <option value="<?= (int)$id ?>"><?= $h($fullName) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="ui-field-hint">Chỉ áp dụng cho phân công đề tài đã công bố. Chỉ giảng viên đang hoạt động, khác giảng viên hướng dẫn. Sau khi đã lập phiếu phản biện sẽ không đổi được người phản biện.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary"><i class="ti ti-user-check me-1" aria-hidden="true"></i>Xác nhận phân công</button>
            </div>
        </form>
    </div>
</div>
