<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\InternshipPeriod;
use App\Models\Topic;
use App\Models\TopicApproval;
use InvalidArgumentException;
use Throwable;

/**
 * TopicApprovalController - Gửi duyệt, xét duyệt (duyệt / từ chối) đề tài và xem lịch sử xét duyệt
 *
 * - Gửi duyệt: người đề xuất chuyển đề tài draft/rejected sang pending.
 * - Xét duyệt: chỉ Trưởng bộ môn. Từ chối bắt buộc có lý do.
 * - Mọi thao tác ghi dữ liệu đều kiểm tra CSRF. View chưa có thì tự trả JSON như TopicController.
 */
class TopicApprovalController extends Controller
{
    /**
     * GET /topics/pending - Danh sách đề tài chờ duyệt (chỉ vai trò được xét duyệt)
     */
    public function pending(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        if (!TopicApproval::canReview(AuthController::roles())) {
            $this->fail('Bạn không có quyền xét duyệt đề tài.', 403, '/topics');
            return;
        }

        $filters = [
            'period_id' => filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: null,
            'type'      => is_string($_GET['type'] ?? null) ? trim($_GET['type']) : null,
            'keyword'   => is_string($_GET['keyword'] ?? null) ? trim($_GET['keyword']) : null,
            'status'    => Topic::STATUS_PENDING,
        ];

        try {
            $topics  = Topic::all($filters);
            $periods = InternshipPeriod::visibleTo(AuthController::roles());
        } catch (Throwable $e) {
            error_log('TopicApprovalController pending error: ' . $e->getMessage());
            $topics  = [];
            $periods = [];
            AuthController::setFlash('error', 'Không thể tải danh sách chờ duyệt. Vui lòng thử lại sau.');
        }

        $supervisors = new \App\Models\TopicSupervisor();
        $needsSupervisor = [];
        foreach ($topics as $t) {
            if ($supervisors->needsAssignedSupervisor($t) && $supervisors->current((int)$t['id']) === null) {
                $needsSupervisor[(int)$t['id']] = true;
            }
        }

        $this->respond('topics/pending', [
            'topics'       => $topics,
            'currentUserId' => (int)($_SESSION['user_id'] ?? 0),
            'needsSupervisor' => $needsSupervisor,
            'lecturers'    => $needsSupervisor ? \App\Models\User::all('lecturer', null, 1) : [],
            'periods'      => $periods,
            'filters'      => $filters,
            'statusLabels' => Topic::STATUS_LABELS,
            'typeLabels'   => Topic::TYPE_LABELS,
            'statusBadges' => Topic::STATUS_BADGES,
            'typeBadges'   => Topic::TYPE_BADGES,
            'success'      => AuthController::pullFlash('success'),
            'error'        => AuthController::pullFlash('error'),
            'csrfToken'    => AuthController::csrfToken(),
        ]);
    }

    /**
     * GET /topics/history?id={id} - Lịch sử xét duyệt của một đề tài
     * Xem được: người đề xuất và Trưởng bộ môn.
     */
    public function history(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $id    = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $topic = ($id !== false && $id !== null && $id > 0) ? Topic::findById($id) : null;

        if ($topic === null) {
            $this->fail('Đề tài không tồn tại trong hệ thống.', 404, '/topics');
            return;
        }

        $userId    = (int)($_SESSION['user_id'] ?? 0);
        $userRoles = AuthController::roles();

        if (!((int)$topic['proposer_id'] === $userId && in_array('lecturer', $userRoles, true)) && !TopicApproval::canReview($userRoles)) {
            $this->fail('Bạn không có quyền xem lịch sử xét duyệt của đề tài này.', 403, '/topics');
            return;
        }

        $this->respond('topics/history', [
            'topic'          => $topic,
            'approvals'      => TopicApproval::history((int)$topic['id']),
            'decisionLabels' => TopicApproval::DECISION_LABELS,
            'statusLabels'   => Topic::STATUS_LABELS,
            'statusBadges'   => Topic::STATUS_BADGES,
            'success'        => AuthController::pullFlash('success'),
            'error'          => AuthController::pullFlash('error'),
            'csrfToken'      => AuthController::csrfToken(),
        ]);
    }

    /**
     * POST /topics/submit - Gửi duyệt đề tài (draft/rejected -> pending)
     * Tham số: id
     */
    public function submit(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        if (!$this->checkPostAndCsrf('/topics')) {
            return;
        }

        $topic = $this->findTopicFromPost('/topics');
        if ($topic === null) {
            return;
        }

        $id   = (int)$topic['id'];
        $back = "/topics/detail?id={$id}";

        if (!TopicApproval::canSubmit($topic, (int)($_SESSION['user_id'] ?? 0), AuthController::roles())) {
            $this->fail('Bạn không thể gửi duyệt đề tài này (không đủ quyền hoặc sai trạng thái).', 403, $back);
            return;
        }

        try {
            TopicApproval::submit($id);
        } catch (InvalidArgumentException $e) {
            $this->fail($e->getMessage(), 422, $back);
            return;
        } catch (Throwable $e) {
            error_log('TopicApprovalController submit error: ' . $e->getMessage());
            $this->fail('Lỗi hệ thống khi gửi duyệt đề tài.', 500, $back);
            return;
        }

        $this->succeed('Đã gửi đề tài đi xét duyệt.', $back, ['id' => $id, 'status' => Topic::STATUS_PENDING]);
    }

    /**
     * POST /topics/approve - Duyệt đề tài (pending -> approved)
     * Tham số: id, comments (tùy chọn)
     */
    public function approve(): void
    {
        $this->review(TopicApproval::DECISION_APPROVED);
    }

    /**
     * POST /topics/reject - Từ chối đề tài (pending -> rejected)
     * Tham số: id, comments (bắt buộc: lý do từ chối)
     */
    public function reject(): void
    {
        $this->review(TopicApproval::DECISION_REJECTED);
    }

    // ------------------------------------------------------------------
    // Hàm hỗ trợ nội bộ
    // ------------------------------------------------------------------

    private function review(string $decision): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $redirectBack = is_string($_POST['redirect_to'] ?? null) && str_starts_with($_POST['redirect_to'], '/topics')
            ? $_POST['redirect_to']
            : '/topics/pending';

        if (!$this->checkPostAndCsrf($redirectBack)) {
            return;
        }

        if (!TopicApproval::canReview(AuthController::roles())) {
            $this->fail('Bạn không có quyền xét duyệt đề tài.', 403, '/topics');
            return;
        }

        $topic = $this->findTopicFromPost($redirectBack);
        if ($topic === null) {
            return;
        }

        $id       = (int)$topic['id'];
        $rawComments = is_string($_POST['comments'] ?? null) ? trim($_POST['comments']) : '';
        $comments = $rawComments === '' ? null : $rawComments;

        if ($decision === TopicApproval::DECISION_REJECTED && $comments === null) {
            $this->fail('Vui lòng nhập lý do từ chối.', 422, $redirectBack);
            return;
        }

        try {
            $supervisorId = filter_var($_POST['supervisor_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
            TopicApproval::review($id, (int)($_SESSION['user_id'] ?? 0), $decision, $comments, $supervisorId);
        } catch (InvalidArgumentException $e) {
            \App\Models\AuditLog::event($decision === TopicApproval::DECISION_APPROVED ? 'approve' : 'reject', 'topic', $id, false, 'Xét duyệt không hợp lệ: ' . $e->getMessage(), 'department_head');
            $this->fail($e->getMessage(), 422, $redirectBack);
            return;
        } catch (Throwable $e) {
            error_log('TopicApprovalController review error: ' . $e->getMessage());
            \App\Models\AuditLog::event($decision === TopicApproval::DECISION_APPROVED ? 'approve' : 'reject', 'topic', $id, false, 'Lỗi hệ thống khi xét duyệt đề tài.', 'department_head');
            $this->fail('Lỗi hệ thống khi xét duyệt đề tài.', 500, $redirectBack);
            return;
        }
        \App\Models\AuditLog::event($decision === TopicApproval::DECISION_APPROVED ? 'approve' : 'reject', 'topic', $id, true, 'Đề tài ' . (string)($topic['code'] ?? ''), 'department_head');
        \App\Models\Notification::send([(int)($topic['proposer_id'] ?? 0)], 'topic_reviewed',
            ($decision === TopicApproval::DECISION_APPROVED ? 'Đề tài đã được duyệt: ' : 'Đề tài bị từ chối: ') . (string)($topic['code'] ?? ''),
            $comments, '/topics/detail?id=' . $id);

        $message = $decision === TopicApproval::DECISION_APPROVED
            ? 'Đã duyệt đề tài.'
            : 'Đã từ chối đề tài.';

        $this->succeed($message, $redirectBack, [
            'id'     => $id,
            'status' => $decision === TopicApproval::DECISION_APPROVED ? Topic::STATUS_APPROVED : Topic::STATUS_REJECTED,
        ]);
    }

    /**
     * POST /topics/supervisor - Trưởng bộ môn chỉ định/đổi GVHD cho đề tài thực tập
     * (bắt buộc với đề tài do doanh nghiệp đề xuất). Tham số: id, supervisor_id.
     */
    public function supervisor(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();
        if (!$this->checkPostAndCsrf('/topics')) {
            return;
        }
        if (!TopicApproval::canReview(AuthController::roles())) {
            $this->fail('Chỉ Trưởng bộ môn được chỉ định giảng viên hướng dẫn.', 403, '/topics');
            return;
        }
        $topic = $this->findTopicFromPost('/topics');
        if ($topic === null) {
            return;
        }
        $id = (int)$topic['id'];
        $back = "/topics/detail?id={$id}";
        $lecturer = filter_var($_POST['supervisor_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        try {
            $moved = (new \App\Models\TopicSupervisor())->assign($id, $lecturer, (int)($_SESSION['user_id'] ?? 0));
        } catch (InvalidArgumentException $e) {
            $this->fail($e->getMessage(), 422, $back);
            return;
        } catch (Throwable $e) {
            error_log('TopicApprovalController supervisor error: ' . $e->getMessage());
            $this->fail('Lỗi hệ thống khi lưu giảng viên hướng dẫn.', 500, $back);
            return;
        }
        \App\Models\AuditLog::event('topic_supervisor', 'topic', $id, true,
            "Chỉ định giảng viên hướng dẫn #$lecturer" . ($moved ? "; chuyển $moved phân công sang giảng viên này." : '.'), 'department_head');
        $this->succeed('Đã lưu giảng viên hướng dẫn' . ($moved ? " và cập nhật $moved phân công." : '.'), $back, ['id' => $id]);
    }

    /** Yêu cầu POST và đúng CSRF; trả false nếu đã phản hồi lỗi */
    private function checkPostAndCsrf(string $backPath): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            AuthController::go($backPath);
        }

        if (!AuthController::verifyCsrf()) {
            $this->fail('Phiên làm việc hết hạn hoặc token CSRF không hợp lệ. Vui lòng thử lại.', 403, $backPath);
            return false;
        }

        return true;
    }

    /** Lấy đề tài theo `id` trong POST; trả null nếu đã phản hồi lỗi */
    private function findTopicFromPost(string $backPath): ?array
    {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id <= 0) {
            $this->fail('Mã định danh đề tài không hợp lệ.', 400, $backPath);
            return null;
        }

        $topic = Topic::findById($id);
        if ($topic === null) {
            $this->fail('Đề tài không tồn tại trong hệ thống.', 404, $backPath);
            return null;
        }

        return $topic;
    }

    /** Báo lỗi: JSON nếu client yêu cầu, ngược lại flash + chuyển hướng */
    private function fail(string $message, int $status, string $redirect): void
    {
        if ($this->wantsJson()) {
            $this->sendJson(['ok' => false, 'error' => $message], $status);
            return;
        }

        if (in_array($status, [403, 404], true)) {
            http_response_code($status);
            echo self::escape($message);
            return;
        }

        AuthController::setFlash('error', $message);
        AuthController::go($redirect);
    }

    /** Báo thành công: JSON nếu client yêu cầu, ngược lại flash + chuyển hướng */
    private function succeed(string $message, string $redirect, array $extra = []): void
    {
        if ($this->wantsJson()) {
            $this->sendJson(array_merge(['ok' => true, 'message' => $message], $extra));
            return;
        }

        AuthController::setFlash('success', $message);
        AuthController::go($redirect);
    }

    private function respond(string $view, array $data, int $statusCode = 200): void
    {
        $viewPath = dirname(__DIR__) . '/Views/' . str_replace('.', '/', $view) . '.php';

        if (file_exists($viewPath)) {
            $this->render($view, $data);
            return;
        }

        unset($data['csrfToken']);
        $this->sendJson($data, $statusCode);
    }

    private function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xReq   = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

        return str_contains($accept, 'application/json') || strtolower($xReq) === 'xmlhttprequest';
    }

    private function sendJson(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
