<?php
/**
 * Hộp "Phân công phản biện" (Trưởng bộ môn). Dùng chung cho kết quả thực tập và đồ án.
 * Biến cần: $reviewerCsrf, $h, $baseUrl. Danh sách giảng viên được tải từ /assignments/reviewer-suggestions
 * (xếp theo mức phù hợp). Máy chủ (TopicAssignmentController::assignReviewer) vẫn kiểm tra: đúng đợt,
 * giảng viên đang hoạt động, khác GVHD, không xung đột lợi ích, còn chỉ tiêu, không đổi khi đã lập phiếu phản biện.
 */
$selfId = (int)\App\Controllers\AuthController::id();
?>
<div class="modal fade" id="ah-reviewer" tabindex="-1" aria-labelledby="ah-reviewer-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" action="<?= $h($baseUrl) ?>/assignments/reviewer" id="ah-reviewer-form" data-csrf="<?= $h($reviewerCsrf) ?>" data-suggest-url="<?= $h($baseUrl) ?>/assignments/reviewer-suggestions" data-quota-url="<?= $h($baseUrl) ?>/assignments/reviewer-quota">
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
                <div class="d-flex align-items-center gap-2 mb-3 small" data-rv="default-quota-box">
                    <label class="mb-0 text-nowrap" for="ah-reviewer-default-quota">Chỉ tiêu mặc định của đợt</label>
                    <input class="form-control form-control-sm" style="width:5rem" id="ah-reviewer-default-quota" type="number" min="0" max="50" placeholder="Hệ thống">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-rv="default-quota-save">Lưu</button>
                    <span class="text-secondary">Áp dụng cho giảng viên chưa đặt chỉ tiêu riêng; để trống = theo cấu hình hệ thống.</span>
                </div>
                <div class="d-flex justify-content-between align-items-end gap-2 mb-2">
                    <label class="form-label mb-0" for="ah-reviewer-filter">Giảng viên phản biện <span class="text-danger">*</span></label>
                    <input class="form-control form-control-sm w-50" id="ah-reviewer-filter" type="search" placeholder="Lọc theo tên hoặc chuyên môn" autocomplete="off">
                </div>
                <div id="ah-reviewer-list" class="list-group" role="radiogroup" aria-label="Giảng viên phản biện" aria-live="polite" data-self-id="<?= $selfId ?>">
                    <div class="list-group-item text-secondary">Đang tải gợi ý…</div>
                </div>
                <small class="ui-field-hint">Điểm phù hợp (0–100) = 40% lĩnh vực chuyên môn + 25% hướng nghiên cứu + 20% công nghệ/kỹ năng (đo bằng Jaccard) + 15% khối lượng phản biện còn lại. Gợi ý chỉ để tham khảo; Trưởng bộ môn chọn và xác nhận. Không chọn được giảng viên hướng dẫn, người đề xuất đề tài, tài khoản bị khóa hoặc đã hết chỉ tiêu. Sau khi đã lập phiếu phản biện sẽ không đổi được người phản biện.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary"><i class="ti ti-user-check me-1" aria-hidden="true"></i>Xác nhận phân công</button>
            </div>
        </form>
    </div>
</div>
