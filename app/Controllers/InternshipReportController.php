<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\InternshipPeriod;
use App\Models\InternshipReport;
use App\Models\Milestone;
use App\Models\ReportReview;
use App\Models\TopicAssignment;
use App\Services\ReportUploadService;
use InvalidArgumentException;
use Throwable;

/**
 * InternshipReportController - Nộp báo cáo theo mốc tiến độ, xem lịch sử phiên bản, nhận xét và duyệt
 *
 * Phân quyền:
 * - Sinh viên: nộp và nộp lại báo cáo của chính mình (phân công đã công bố), xem lịch sử.
 * - Giảng viên hướng dẫn và quản lý (admin, training_dept, department_head): xem, nhận xét, duyệt,
 *   từ chối, yêu cầu nộp lại.
 * Nộp sau hạn vẫn được chấp nhận và gắn cờ is_late. Mọi thao tác ghi dữ liệu đều kiểm tra CSRF.
 * View chưa có thì trả JSON.
 */
class InternshipReportController extends Controller
{
    /**
     * GET /reports?period_id=&status= - Danh sách theo vai trò
     * Sinh viên: các mốc kèm trạng thái báo cáo; giảng viên/quản lý: báo cáo cần xử lý.
     */
    public function index(): void
    {
        AuthController::requireLogin();
        $roles  = AuthController::roles();
        $userId = (int)AuthController::id();

        $mode = $this->resolveMode($roles);
        if ($mode === null) {
            $this->fail('Bạn không có quyền xem báo cáo thực tập.', 403, '/dashboard');
            return;
        }

        $periods  = InternshipPeriod::all();
        $periodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $status   = is_string($_GET['status'] ?? null) && in_array($_GET['status'], InternshipReport::ALLOWED_STATUSES, true)
            ? $_GET['status']
            : null;

        $assignment    = null;
        $milestones    = [];
        $reports       = [];
        $progressStats = [];

        if ($mode === 'student') {
            $assignment = TopicAssignment::getByStudent($userId, $periodId, true);
            $periodId   = $assignment ? (int)$assignment['period_id'] : $periodId;
            if ($periodId) {
                $milestones    = Milestone::getStudentMilestones($userId, $periodId);
                $progressStats = Milestone::getProgressStats($periodId, $userId);
            }
        } else {
            $periodId = $periodId ?: $this->defaultPeriodId($periods);
            if ($periodId) {
                $reports = InternshipReport::getByPeriod($periodId, $mode === 'lecturer' ? $userId : null, $status);
            }
        }

        $this->respond('reports/index', [
            'mode'           => $mode,
            'milestones'     => $milestones,
            'reports'        => $reports,
            'progressStats'  => $progressStats,
            'periods'        => $periods,
            'currentPeriod'  => $periodId,
            'assignment'     => $assignment,
            'statusFilter'   => $status,
            'statusLabels'   => InternshipReport::STATUS_LABELS,
            'statusBadges'   => InternshipReport::STATUS_BADGES,
            'success'        => AuthController::pullFlash('success'),
            'error'          => AuthController::pullFlash('error'),
            'csrfToken'      => AuthController::csrfToken(),
        ]);
    }

    /**
     * GET /reports/detail?id= hoặc /reports/history?id= - Chi tiết báo cáo, lịch sử các lần nộp và nhận xét
     */
    public function show(): void
    {
        AuthController::requireLogin();
        $roles  = AuthController::roles();
        $userId = (int)AuthController::id();

        $report = $this->findReport($_GET['id'] ?? null, '/reports', true);
        if ($report === null) {
            return;
        }

        if (!InternshipReport::canView($report, $userId, $roles)) {
            $this->fail('Bạn không có quyền xem báo cáo này.', 403, '/reports');
            return;
        }

        $isOwner   = in_array('student', $roles, true) && (int)$report['student_id'] === $userId;
        $canResubmit = $isOwner
            && InternshipReport::resubmitBlockedMessage((string)$report['status']) === null
            && ($report['milestone_status'] ?? '') !== Milestone::STATUS_CANCELLED;

        $this->respond('reports/show', [
            'report'         => $report,
            'submissions'    => $report['submissions'] ?? [],
            'reviews'        => $report['reviews'] ?? [],
            'canReview'      => ReportReview::canReview($report, $userId, $roles)
                && in_array($report['status'], ReportReview::REVIEWABLE_STATUSES, true),
            'canResubmit'    => $canResubmit,
            'statusLabels'   => InternshipReport::STATUS_LABELS,
            'statusBadges'   => InternshipReport::STATUS_BADGES,
            'decisionLabels' => ReportReview::DECISION_LABELS,
            'decisionBadges' => ReportReview::DECISION_BADGES,
            'success'        => AuthController::pullFlash('success'),
            'error'          => AuthController::pullFlash('error'),
            'csrfToken'      => AuthController::csrfToken(),
        ]);
    }

    /**
     * GET /reports/submit?milestone_id= - Form nộp hoặc nộp lại báo cáo (sinh viên)
     */
    public function submitForm(): void
    {
        AuthController::requireLogin();
        if (!in_array('student', AuthController::roles(), true)) {
            $this->fail('Chỉ sinh viên mới được nộp báo cáo.', 403, '/reports');
            return;
        }

        $userId      = (int)AuthController::id();
        $milestoneId = filter_var($_GET['milestone_id'] ?? null, FILTER_VALIDATE_INT);
        $milestone   = ($milestoneId !== false && $milestoneId > 0) ? Milestone::findById($milestoneId) : null;

        if ($milestone === null) {
            $this->fail('Mốc tiến độ không tồn tại.', 404, '/reports');
            return;
        }

        $this->renderSubmitForm($userId, $milestone, ['milestone_id' => (string)$milestone['id']], []);
    }

    /**
     * POST /reports/submit - Nộp (v1) hoặc nộp lại (v+1) báo cáo kèm tệp
     * Tham số (multipart/form-data): _csrf, milestone_id, title, student_note (tùy chọn), report_file
     */
    public function submit(): void
    {
        AuthController::requireLogin();
        if (!in_array('student', AuthController::roles(), true)) {
            $this->fail('Chỉ sinh viên mới được nộp báo cáo.', 403, '/reports');
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->fail('Phương thức không hợp lệ.', 405, '/reports');
            return;
        }

        // Tệp vượt post_max_size thì PHP bỏ trống toàn bộ $_POST và $_FILES
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->fail('Tệp tải lên vượt quá dung lượng cho phép của máy chủ.', 413, '/reports');
            return;
        }

        if (!AuthController::verifyCsrf()) {
            $this->fail('Phiên làm việc hết hạn hoặc token CSRF không hợp lệ. Vui lòng thử lại.', 403, '/reports');
            return;
        }

        $userId = (int)AuthController::id();
        $check  = InternshipReport::validateSubmission($userId, $_POST);
        $errors = $check['errors'];

        $file = is_array($_FILES['report_file'] ?? null) ? $_FILES['report_file'] : [];
        foreach (ReportUploadService::validateFile($file) as $message) {
            $errors[] = $message;
        }

        if ($errors) {
            $this->renderSubmitForm($userId, $check['milestone'], $_POST, $errors, 422);
            return;
        }

        $fileInfo = null;
        try {
            $fileInfo = ReportUploadService::processAndStore(
                $file,
                (int)$check['data']['period_id'],
                $userId,
                (int)$check['data']['milestone_id'],
                (int)$check['next_version']
            );

            $result = InternshipReport::submitChecked($userId, $_POST, $fileInfo);
        } catch (InvalidArgumentException $e) {
            $this->removeStoredFile($fileInfo);
            $this->renderSubmitForm($userId, $check['milestone'], $_POST, [$e->getMessage()], 422);
            return;
        } catch (Throwable $e) {
            $this->removeStoredFile($fileInfo);
            error_log('Submit report error: ' . $e->getMessage());
            $this->fail('Lỗi hệ thống khi nộp báo cáo. Vui lòng thử lại sau.', 500, '/reports');
            return;
        }

        $message = 'Đã nộp báo cáo phiên bản v' . $result['version'] . '.'
            . ($result['is_late'] ? ' Lưu ý: bài nộp sau hạn chót.' : '');

        $this->succeed($message, '/reports/detail?id=' . $result['report_id'], $result);
    }

    /**
     * POST /reports/review - Nhận xét, duyệt, từ chối hoặc yêu cầu nộp lại (giảng viên hướng dẫn, quản lý)
     * Tham số: _csrf, report_id, decision (approved|rejected|resubmit_required|comment_only), comments,
     *          edit_requirements (bắt buộc khi resubmit_required), score (tùy chọn, 0-10)
     */
    public function review(): void
    {
        AuthController::requireLogin();
        $roles  = AuthController::roles();
        $userId = (int)AuthController::id();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->fail('Phương thức không hợp lệ.', 405, '/reports');
            return;
        }

        if (!AuthController::verifyCsrf()) {
            $this->fail('Phiên làm việc hết hạn hoặc token CSRF không hợp lệ. Vui lòng thử lại.', 403, '/reports');
            return;
        }

        $report = $this->findReport($_POST['report_id'] ?? null, '/reports', false);
        if ($report === null) {
            return;
        }

        $back = '/reports/detail?id=' . (int)$report['id'];

        if (!ReportReview::canReview($report, $userId, $roles)) {
            $this->fail('Bạn không có quyền nhận xét báo cáo này.', 403, '/reports');
            return;
        }

        try {
            ReportReview::reviewLatest((int)$report['id'], $userId, $_POST);
        } catch (InvalidArgumentException $e) {
            $this->fail($e->getMessage(), 422, $back);
            return;
        } catch (Throwable $e) {
            error_log('Review report error: ' . $e->getMessage());
            $this->fail('Lỗi hệ thống khi lưu nhận xét báo cáo.', 500, $back);
            return;
        }

        $decision = (string)($_POST['decision'] ?? '');
        $messages = [
            ReportReview::DECISION_APPROVED          => 'Đã duyệt báo cáo.',
            ReportReview::DECISION_REJECTED          => 'Đã từ chối báo cáo.',
            ReportReview::DECISION_RESUBMIT_REQUIRED => 'Đã yêu cầu sinh viên nộp lại báo cáo.',
            ReportReview::DECISION_COMMENT_ONLY      => 'Đã lưu nhận xét.',
        ];

        $this->succeed($messages[$decision] ?? 'Đã lưu nhận xét.', $back, [
            'report_id' => (int)$report['id'],
            'decision'  => $decision,
        ]);
    }

    // ------------------------------------------------------------------
    // Hàm hỗ trợ nội bộ
    // ------------------------------------------------------------------

    /** Chế độ xem theo vai trò: manager, lecturer, student hoặc null nếu không có quyền */
    private function resolveMode(array $roles): ?string
    {
        if (count(array_intersect(InternshipReport::MANAGING_ROLES, $roles)) > 0) {
            return 'manager';
        }
        if (in_array('lecturer', $roles, true)) {
            return 'lecturer';
        }
        if (in_array('student', $roles, true)) {
            return 'student';
        }

        return null;
    }

    private function defaultPeriodId(array $periods): ?int
    {
        foreach ($periods as $p) {
            if (($p['status'] ?? '') === InternshipPeriod::STATUS_ACTIVE) {
                return (int)$p['id'];
            }
        }

        return $periods ? (int)$periods[0]['id'] : null;
    }

    private function findReport(mixed $rawId, string $backPath, bool $withDetails): ?array
    {
        $id = filter_var($rawId, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id <= 0) {
            $this->fail('Mã báo cáo không hợp lệ.', 400, $backPath);
            return null;
        }

        $report = InternshipReport::findById($id, $withDetails);
        if ($report === null) {
            $this->fail('Báo cáo không tồn tại.', 404, $backPath);
            return null;
        }

        return $report;
    }

    /** Xóa tệp đã lưu khi việc ghi cơ sở dữ liệu thất bại, tránh để lại tệp mồ côi */
    private function removeStoredFile(?array $fileInfo): void
    {
        if ($fileInfo === null || empty($fileInfo['file_path'])) {
            return;
        }

        $absolute = dirname(__DIR__, 2) . '/public/' . $fileInfo['file_path'];
        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }

    private function renderSubmitForm(int $userId, ?array $milestone, array $old, array $errors, int $status = 200): void
    {
        $assignment = null;
        $existing   = null;
        $blocked    = null;
        $isLate     = false;

        if ($milestone !== null) {
            $assignment = TopicAssignment::getByStudent($userId, (int)$milestone['period_id'], true);
            $existing   = InternshipReport::getByStudentAndMilestone($userId, (int)$milestone['id']);
            if ($existing) {
                $blocked = InternshipReport::resubmitBlockedMessage((string)$existing['status']);
            }
            $isLate = new \DateTimeImmutable() > new \DateTimeImmutable((string)$milestone['due_date']);
        }

        $keep = [];
        foreach (['milestone_id', 'title', 'student_note'] as $key) {
            $keep[$key] = is_scalar($old[$key] ?? null) ? (string)$old[$key] : '';
        }

        $this->respond('reports/submit', [
            'milestone'      => $milestone,
            'assignment'     => $assignment,
            'existingReport' => $existing,
            'blockedMessage' => $blocked,
            'isLate'         => $isLate,
            'nextVersion'    => $existing ? (int)$existing['current_version'] + 1 : 1,
            'maxFileSize'    => ReportUploadService::MAX_FILE_SIZE,
            'allowedExts'    => ReportUploadService::ALLOWED_EXTENSIONS,
            'old'            => $keep,
            'errors'         => $errors,
            'csrfToken'      => AuthController::csrfToken(),
        ], $status);
    }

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
        $viewPath = dirname(__DIR__) . '/Views/' . $view . '.php';

        if (file_exists($viewPath)) {
            http_response_code($statusCode);
            $this->render($view, $data);
            return;
        }

        unset($data['csrfToken']);
        $this->sendJson(array_merge(['ok' => $statusCode < 400], $data), $statusCode);
    }

    protected function fail(string $message, int $status, string $redirect): void
    {
        if ($this->wantsJson()) {
            $this->sendJson(['ok' => false, 'error' => $message], $status);
            return;
        }

        AuthController::setFlash('error', $message);
        AuthController::go($redirect);
    }

    protected function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xReq   = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

        return str_contains($accept, 'application/json') || strtolower($xReq) === 'xmlhttprequest';
    }

    protected function sendJson(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}
