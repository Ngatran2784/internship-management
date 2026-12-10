<?php
/**
 * Test suite kiểm thử toàn bộ vòng đời xét duyệt đề tài:
 * 1. Đề xuất đề tài (Draft)
 * 2. Gửi xét duyệt (Draft -> Pending)
 * 3. Từ chối bắt buộc có lý do (không chấp nhận rỗng/khoảng trắng)
 * 4. Lưu lý do từ chối vào CSDL (bảng topic_approvals)
 * 5. Hiển thị lý do từ chối trực tiếp tại trang Chi tiết đề tài
 * 6. Lịch sử xét duyệt đầy đủ: người duyệt, thời gian, trạng thái, lý do
 * 7. Giảng viên được chỉnh sửa đề tài bị từ chối
 * 8. Giảng viên gửi xét duyệt lại đề tài bị từ chối (Rejected -> Pending)
 * 9. Giữ nguyên lịch sử xét duyệt cũ khi gửi lại và xét duyệt tiếp
 * 10. Phê duyệt đề tài (Pending -> Approved)
 * 11. Kiểm tra khắc phục cảnh báo dòng 145 TopicController (không còn Undefined variable $canReview)
 * 12. Kiểm tra phân quyền xét duyệt và gửi duyệt
 */

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Controller.php';
require_once __DIR__ . '/../app/Models/Topic.php';
require_once __DIR__ . '/../app/Models/TopicApproval.php';
require_once __DIR__ . '/../app/Models/InternshipPeriod.php';
require_once __DIR__ . '/../app/Models/User.php';
require_once __DIR__ . '/../app/Models/Role.php';
require_once __DIR__ . '/../app/Models/TopicAssignment.php';
require_once __DIR__ . '/../app/Models/TopicSupervisor.php';
require_once __DIR__ . '/../app/Controllers/AuthController.php';
require_once __DIR__ . '/../app/Controllers/TopicController.php';
require_once __DIR__ . '/../app/Controllers/TopicApprovalController.php';

use App\Core\Database;
use App\Models\Topic;
use App\Models\TopicApproval;
use App\Models\InternshipPeriod;
use App\Controllers\TopicController;

$pdo = Database::getConnection();
$passed = 0;
$failed = 0;

function t(string $desc, bool $condition): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [ PASS ] {$desc}\n";
        $passed++;
    } else {
        echo "  [ FAIL ] {$desc}\n";
        $failed++;
    }
}

echo "\n======================================================\n";
echo "   KIỂM THỬ TOÀN DIỆN PHÊ DUYỆT & TỪ CHỐI ĐỀ TÀI   \n";
echo "======================================================\n\n";

$pdo->beginTransaction();

try {
    // 1. Chuẩn bị dữ liệu mẫu: 1 đợt, 1 GV đề xuất, 1 Trưởng bộ môn xét duyệt
    $periodId = InternshipPeriod::create([
        'code'        => 'DOT-TEST-APPROVAL-2026',
        'name'        => 'Đợt Kiểm Thử Xét Duyệt 2026',
        'type'        => InternshipPeriod::TYPE_INTERNSHIP,
        'start_date'  => '2026-10-01',
        'end_date'    => '2026-12-31',
        'status'      => InternshipPeriod::STATUS_ACTIVE,
        'description' => 'Mô tả đợt kiểm thử xét duyệt',
    ]);

    $stmtGv = $pdo->prepare("INSERT INTO `users` (`username`, `email`, `password`, `full_name`, `status`) VALUES ('gv_nguyen_van_a', 'nva@vinhuni.edu.vn', 'hash123', 'TS. Nguyễn Văn A', 1)");
    $stmtGv->execute();
    $lecturerId = (int)$pdo->lastInsertId();
    // Người đề xuất là giảng viên (có vai trò lecturer) nên không cần chỉ định GVHD riêng khi duyệt.
    $pdo->prepare("INSERT INTO `user_roles` (`user_id`, `role_id`) SELECT ?, `id` FROM `roles` WHERE `name` = 'lecturer'")->execute([$lecturerId]);

    $stmtTbm = $pdo->prepare("INSERT INTO `users` (`username`, `email`, `password`, `full_name`, `status`) VALUES ('tbm_tran_thi_b', 'ttb@vinhuni.edu.vn', 'hash123', 'PGS.TS. Trần Thị B', 1)");
    $stmtTbm->execute();
    $reviewerId = (int)$pdo->lastInsertId();

    // Bước 1: Giảng viên tạo đề tài mới (trạng thái ban đầu: DRAFT)
    $topicId = Topic::create([
        'code'         => 'DT-TEST-LIFECYCLE-001',
        'name'         => 'Hệ thống Quản lý Thực tập & Tốt nghiệp Thông minh',
        'description'  => 'Mô tả ban đầu của đề tài thực tập tốt nghiệp',
        'type'         => Topic::TYPE_INTERNSHIP,
        'period_id'    => $periodId,
        'proposer_id'  => $lecturerId,
        'max_students' => 2,
        'status'       => Topic::STATUS_DRAFT,
    ]);
    $topic = Topic::findById($topicId);
    t('Tạo đề tài thành công ở trạng thái Draft (Bản nháp)', $topic !== null && $topic['status'] === Topic::STATUS_DRAFT);

    // Bước 2: Giảng viên gửi xét duyệt đề tài (DRAFT -> PENDING)
    t('Người đề xuất có quyền gửi duyệt đề tài bản nháp', TopicApproval::canSubmit($topic, $lecturerId, ['lecturer']));
    TopicApproval::submit($topicId);
    $topicPending = Topic::findById($topicId);
    t('Sau khi gửi duyệt, trạng thái đề tài chuyển thành Pending (Chờ duyệt)', $topicPending['status'] === Topic::STATUS_PENDING);

    // Bước 3: Kiểm tra từ chối BẮT BUỘC có lý do (không chấp nhận rỗng hoặc khoảng trắng)
    $rejectEmptyThrew = false;
    try {
        TopicApproval::review($topicId, $reviewerId, TopicApproval::DECISION_REJECTED, '');
    } catch (InvalidArgumentException $e) {
        $rejectEmptyThrew = ($e->getMessage() === 'Vui lòng nhập lý do từ chối.');
    }
    t('Từ chối với lý do rỗng bị từ chối với thông báo "Vui lòng nhập lý do từ chối."', $rejectEmptyThrew);

    $rejectWhitespaceThrew = false;
    try {
        TopicApproval::review($topicId, $reviewerId, TopicApproval::DECISION_REJECTED, "   \t \n  ");
    } catch (InvalidArgumentException $e) {
        $rejectWhitespaceThrew = ($e->getMessage() === 'Vui lòng nhập lý do từ chối.');
    }
    t('Từ chối với lý do chỉ chứa khoảng trắng bị từ chối với thông báo chuẩn', $rejectWhitespaceThrew);

    // Xác nhận đề tài vẫn ở trạng thái pending sau khi từ chối lỗi
    $topicStillPending = Topic::findById($topicId);
    t('Đề tài vẫn giữ nguyên trạng thái Pending khi dữ liệu từ chối không hợp lệ', $topicStillPending['status'] === Topic::STATUS_PENDING);

    // Bước 4: Trưởng bộ môn từ chối đề tài với lý do cụ thể hợp lệ
    $rejectionReason1 = 'Mục tiêu đề tài chưa rõ ràng, cần bổ sung công nghệ cụ thể và phân rã các mốc đánh giá.';
    TopicApproval::review($topicId, $reviewerId, TopicApproval::DECISION_REJECTED, $rejectionReason1);

    $topicRejected = Topic::findById($topicId);
    t('Từ chối thành công: Đề tài chuyển sang trạng thái Rejected (Từ chối)', $topicRejected['status'] === Topic::STATUS_REJECTED);

    // Bước 5: Kiểm tra lý do từ chối được lưu vào CSDL và truy vấn được
    $history1 = TopicApproval::history($topicId);
    t('Lịch sử xét duyệt ghi nhận 1 bản ghi', count($history1) === 1);
    t('Bản ghi lưu đúng quyết định rejected', $history1[0]['decision'] === TopicApproval::DECISION_REJECTED);
    t('Bản ghi lưu đúng lý do từ chối trong CSDL', $history1[0]['comments'] === $rejectionReason1);
    t('Bản ghi lưu đúng thông tin người xét duyệt', (int)$history1[0]['reviewer_id'] === $reviewerId && $history1[0]['reviewer_name'] === 'PGS.TS. Trần Thị B');
    t('Bản ghi lưu thời gian xét duyệt hợp lệ', !empty($history1[0]['created_at']));

    $latestRejection = TopicApproval::latestRejection($topicId);
    t('TopicApproval::latestRejection truy vấn chính xác bản ghi từ chối gần nhất', $latestRejection !== null && $latestRejection['comments'] === $rejectionReason1);

    // Bước 6: Giảng viên được phép chỉnh sửa đề tài bị từ chối
    t('Giảng viên (người đề xuất) có quyền chỉnh sửa đề tài bị từ chối', Topic::canEdit($topicRejected, $lecturerId, ['lecturer']));
    
    $updatedName = 'Hệ thống Quản lý Thực tập & Tốt nghiệp Thông minh (Đã cập nhật theo góp ý)';
    $updatedDesc = 'Mô tả chi tiết bổ sung công nghệ PHP 8.2, MySQL và quy trình đánh giá 4 mốc tiến độ.';
    $editOk = Topic::update($topicId, [
        'name'        => $updatedName,
        'description' => $updatedDesc,
    ]);
    t('Giảng viên thực hiện chỉnh sửa đề tài bị từ chối thành công', $editOk);
    $topicAfterEdit = Topic::findById($topicId);
    t('Tên đề tài đã được cập nhật chính xác trong CSDL', $topicAfterEdit['name'] === $updatedName);
    t('Mô tả đề tài đã được cập nhật chính xác trong CSDL', $topicAfterEdit['description'] === $updatedDesc);

    // Bước 7: Giảng viên gửi xét duyệt lại đề tài bị từ chối (REJECTED -> PENDING)
    t('Giảng viên có quyền gửi xét duyệt lại đề tài bị từ chối', TopicApproval::canSubmit($topicAfterEdit, $lecturerId, ['lecturer']));
    TopicApproval::submit($topicId);
    $topicReSubmitted = Topic::findById($topicId);
    t('Sau khi gửi duyệt lại, đề tài chuyển từ Rejected sang Pending', $topicReSubmitted['status'] === Topic::STATUS_PENDING);

    // Bước 8: Kiểm tra lịch sử cũ vẫn được GIỮ NGUYÊN sau khi gửi duyệt lại
    $historyAfterResubmit = TopicApproval::history($topicId);
    t('Lịch sử xét duyệt cũ vẫn được bảo toàn nguyên vẹn sau khi gửi duyệt lại', count($historyAfterResubmit) === 1 && $historyAfterResubmit[0]['comments'] === $rejectionReason1);

    // Bước 9: Trưởng bộ môn phê duyệt đề tài (PENDING -> APPROVED)
    $approvalComment = 'Đề tài đã hoàn thiện nội dung theo yêu cầu, đồng ý phê duyệt.';
    TopicApproval::review($topicId, $reviewerId, TopicApproval::DECISION_APPROVED, $approvalComment);
    $topicApproved = Topic::findById($topicId);
    t('Phê duyệt thành công: Đề tài chuyển sang trạng thái Approved (Đã duyệt)', $topicApproved['status'] === Topic::STATUS_APPROVED);

    // Bước 10: Kiểm tra lịch sử xét duyệt đầy đủ cả 2 lần (lần 1 từ chối, lần 2 phê duyệt)
    $fullHistory = TopicApproval::history($topicId);
    t('Lịch sử xét duyệt lưu đủ cả 2 lần xử lý (không bị mất lần cũ)', count($fullHistory) === 2);
    t('Bản ghi mới nhất là Phê duyệt (approved)', $fullHistory[0]['decision'] === TopicApproval::DECISION_APPROVED && $fullHistory[0]['comments'] === $approvalComment);
    t('Bản ghi trước đó là Từ chối (rejected) với lý do cũ', $fullHistory[1]['decision'] === TopicApproval::DECISION_REJECTED && $fullHistory[1]['comments'] === $rejectionReason1);

    // Bước 11: Kiểm tra đề tài đã duyệt không được phép sửa và không được gửi duyệt lại
    t('Đề tài đã duyệt: Giảng viên KHÔNG được chỉnh sửa', !Topic::canEdit($topicApproved, $lecturerId, ['lecturer']));
    t('Đề tài đã duyệt: Giảng viên KHÔNG được gửi duyệt lại', !TopicApproval::canSubmit($topicApproved, $lecturerId, ['lecturer']));

} finally {
    $pdo->rollBack();
}

// Bước 12: Kiểm tra khắc phục cảnh báo dòng 145 và kiểm tra view show.php
echo "\n--- Kiểm tra mã nguồn Controller & Views ---\n";

$controllerSource = file_get_contents(__DIR__ . '/../app/Controllers/TopicController.php');
$showViewSource   = file_get_contents(__DIR__ . '/../app/Views/topics/show.php');
$pendingViewSource = file_get_contents(__DIR__ . '/../app/Views/topics/pending.php');
$historyViewSource = file_get_contents(__DIR__ . '/../app/Views/topics/history.php');

t('TopicController: $canReview được định nghĩa rõ ràng trước khi truyền vào view', str_contains($controllerSource, '$canReview  = $isReviewer') || str_contains($controllerSource, '$canReview = $isReviewer'));
t('TopicController: Truyền $approvals và $latestRejection cho view topics/show', str_contains($controllerSource, "'latestRejection' => \$latestRejection") && str_contains($controllerSource, "'approvals'       => \$approvals"));

t('show.php: Có khối hiển thị trực tiếp lý do từ chối khi status === rejected', str_contains($showViewSource, "topic['status'] === 'rejected'") && str_contains($showViewSource, 'rejected-reason-text'));
t('show.php: Hiển thị tên người xét duyệt và thời gian từ chối', str_contains($showViewSource, 'reviewer_name') && str_contains($showViewSource, 'created_at'));
t('show.php: Nút gửi xét duyệt lại hiển thị đúng text khi đề tài bị từ chối', str_contains($showViewSource, 'Gửi xét duyệt lại'));
t('show.php: Hiển thị bảng lịch sử xét duyệt đầy đủ cột người duyệt, thời gian, trạng thái, lý do', str_contains($showViewSource, 'Lịch sử xét duyệt') && str_contains($showViewSource, 'Người xét duyệt') && str_contains($showViewSource, 'Lý do / Nhận xét'));
t('show.php: Có modal phê duyệt và từ chối trực tiếp trên trang chi tiết cho người xét duyệt', str_contains($showViewSource, 'modalApproveTopicDetail') && str_contains($showViewSource, 'modalRejectTopicDetail'));
t('show.php: Có JavaScript kiểm tra bắt buộc lý do từ chối (không rỗng/khoảng trắng)', str_contains($showViewSource, 'commentsTextarea.value.trim()'));

t('pending.php: Có JavaScript kiểm tra bắt buộc lý do từ chối', str_contains($pendingViewSource, 'js-reject-comments') && str_contains($pendingViewSource, 'textarea.value.trim()'));

t('history.php: Bảng lịch sử hiển thị đầy đủ Thời gian, Trạng thái xét duyệt, Người xét duyệt, Lý do / Nhận xét', str_contains($historyViewSource, 'Trạng thái xét duyệt') && str_contains($historyViewSource, 'Người xét duyệt') && str_contains($historyViewSource, 'Lý do / Nhận xét'));

echo "\n------------------------------------------------------\n";
echo "KẾT QUẢ: {$passed} PASS, {$failed} FAIL.\n";
echo "======================================================\n\n";

if ($failed > 0) {
    exit(1);
}
