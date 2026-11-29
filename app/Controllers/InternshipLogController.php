<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\InternshipLog;
use App\Models\InternshipPeriod;
use App\Models\TopicAssignment;
use InvalidArgumentException;
use Throwable;

/**
 * InternshipLogController - Nhật ký thực tập hằng tuần
 *
 * Phân quyền:
 * - Sinh viên: xem, thêm, sửa nhật ký của chính mình (bản nháp hoặc bị yêu cầu viết lại),
 *   chỉ trong phân công đã được công bố.
 * - Giảng viên: xem nhật ký của sinh viên mình hướng dẫn.
 * - Quản lý (admin, training_dept, department_head): xem nhật ký của cả đợt.
 * Mọi thao tác ghi dữ liệu đều kiểm tra CSRF. View chưa có thì trả JSON.
 */
class InternshipLogController extends Controller
{
    /**
     * GET /logs?period_id=&status= - Danh sách nhật ký theo vai trò
     */
    public function index(): void
    {
        AuthController::requireLogin();
        $roles  = AuthController::roles();
        $userId = (int)AuthController::id();

        $mode = $this->resolveMode($roles);
        if ($mode === null) {
            $this->fail('Bạn không có quyền xem nhật ký thực tập.', 403, '/dashboard');
            return;
        }

        $periods  = InternshipPeriod::all();
        $periodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $status   = is_string($_GET['status'] ?? null) && in_array($_GET['status'], InternshipLog::ALLOWED_STATUSES, true)
            ? $_GET['status']
            : null;

        $assignment = null;
        $logs       = [];

        if ($mode === 'student') {
            $assignment = TopicAssignment::getByStudent($userId, $periodId, true);
            $periodId   = $assignment ? (int)$assignment['period_id'] : $periodId;
            $logs       = $periodId ? InternshipLog::getByStudent($userId, $periodId) : [];
            if ($status !== null) {
                $logs = array_values(array_filter($logs, fn($l) => $l['status'] === $status));
            }
        } else {
            $periodId = $periodId ?: $this->defaultPeriodId($periods);
            if ($periodId) {
                $logs = $mode === 'lecturer'
                    ? InternshipLog::getByLecturer($userId, $periodId, $status)
                    : InternshipLog::getByPeriod($periodId, $status);
            }
        }

        $this->respond('logs/index', [
            'mode'          => $mode,
            'logs'          => $logs,
            'periods'       => $periods,
            'currentPeriod' => $periodId,
            'assignment'    => $assignment,
            'statusFilter'  => $status,
            'canCreate'     => $mode === 'student' && $assignment !== null
                && ($assignment['period_status'] ?? '') !== 'closed',
            'statusLabels'  => InternshipLog::STATUS_LABELS,
            'statusBadges'  => InternshipLog::STATUS_BADGES,
            'success'       => AuthController::pullFlash('success'),
            'error'         => AuthController::pullFlash('error'),
            'csrfToken'     => AuthController::csrfToken(),
        ]);
    }

    /**
     * GET /logs/detail?id= - Chi tiết một nhật ký
     */
    public function show(): void
    {
        AuthController::requireLogin();
        $roles  = AuthController::roles();
        $userId = (int)AuthController::id();

        $log = $this->findLogFromRequest($_GET['id'] ?? null, '/logs');
        if ($log === null) {
            return;
        }

        if (!InternshipLog::canView($log, $userId, $roles)) {
            $this->fail('Bạn không có quyền xem nhật ký này.', 403, '/logs');
            return;
        }

        $this->respond('logs/show', [
            'log'          => $log,
            'canEdit'      => $this->canEditLog($log, $userId),
            'statusLabels' => InternshipLog::STATUS_LABELS,
            'statusBadges' => InternshipLog::STATUS_BADGES,
            'success'      => AuthController::pullFlash('success'),
            'error'        => AuthController::pullFlash('error'),
            'csrfToken'    => AuthController::csrfToken(),
        ]);
    }

    /**
     * GET /logs/create?period_id= - Form thêm nhật ký (sinh viên)
     */
    public function create(): void
    {
        AuthController::requireLogin();
        if (!$this->isStudent(AuthController::roles())) {
            $this->fail('Chỉ sinh viên mới được viết nhật ký thực tập.', 403, '/logs');
            return;
        }

        $userId     = (int)AuthController::id();
        $periodId   = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $assignment = TopicAssignment::getByStudent($userId, $periodId, true);

        if ($assignment === null) {
            $this->fail('Bạn chưa có phân công đề tài được công bố nên chưa thể viết nhật ký.', 403, '/logs');
            return;
        }

        $nextWeek = 1;
        foreach (InternshipLog::getByStudent($userId, (int)$assignment['period_id']) as $existing) {
            $nextWeek = max($nextWeek, (int)$existing['week_number'] + 1);
        }

        $this->renderForm('logs/create', $userId, $assignment, [
            'assignment_id' => (int)$assignment['id'],
            'week_number'   => min($nextWeek, InternshipLog::MAX_WEEK_NUMBER),
            'log_date'      => date('Y-m-d'),
            'status'        => InternshipLog::STATUS_DRAFT,
        ], []);
    }

    /**
     * POST /logs hoặc /logs/create - Lưu nhật ký mới
     * Tham số: _csrf, assignment_id, week_number, log_date, work_done, difficulties, plan_next_week, status (draft|submitted)
     */
    public function store(): void
    {
        AuthController::requireLogin();
        if (!$this->isStudent(AuthController::roles())) {
            $this->fail('Chỉ sinh viên mới được viết nhật ký thực tập.', 403, '/logs');
            return;
        }

        if (!$this->checkPostAndCsrf('/logs/create')) {
            return;
        }

        $userId = (int)AuthController::id();
        $result = InternshipLog::validateInput($userId, $_POST);
        $errors = $result['errors'];
        $id     = 0;

        if (!$errors) {
            try {
                $id = InternshipLog::createValidated($userId, $_POST);
            } catch (InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
            } catch (Throwable $e) {
                error_log('Create log error: ' . $e->getMessage());
                $this->fail('Lỗi hệ thống khi lưu nhật ký.', 500, '/logs/create');
                return;
            }
        }

        if ($errors) {
            $periodId   = $result['data']['period_id'] ?: null;
            $assignment = TopicAssignment::getByStudent($userId, $periodId, true);
            $this->renderForm('logs/create', $userId, $assignment, $this->oldInput($_POST), $errors, 422);
            return;
        }

        $message = $result['data']['status'] === InternshipLog::STATUS_SUBMITTED
            ? 'Đã gửi nhật ký tuần ' . $result['data']['week_number'] . '.'
            : 'Đã lưu nháp nhật ký tuần ' . $result['data']['week_number'] . '.';

        $this->succeed($message, '/logs/detail?id=' . $id, ['id' => $id, 'status' => $result['data']['status']]);
    }

    /**
     * GET /logs/edit?id= - Form sửa nhật ký (sinh viên chủ nhật ký)
     */
    public function edit(): void
    {
        AuthController::requireLogin();
        $userId = (int)AuthController::id();

        $log = $this->findLogFromRequest($_GET['id'] ?? null, '/logs');
        if ($log === null) {
            return;
        }

        if ((int)$log['student_id'] !== $userId || !$this->isStudent(AuthController::roles())) {
            $this->fail('Bạn không có quyền sửa nhật ký này.', 403, '/logs');
            return;
        }

        if (!$this->canEditLog($log, $userId)) {
            $this->fail('Chỉ sửa được nhật ký ở trạng thái Bản nháp hoặc Yêu cầu viết lại.', 422, '/logs/detail?id=' . (int)$log['id']);
            return;
        }

        $assignment = TopicAssignment::getByStudent($userId, (int)$log['period_id'], true);
        $this->renderForm('logs/edit', $userId, $assignment, $log, [], 200, $log);
    }

    /**
     * POST /logs/update hoặc /logs/edit - Lưu chỉnh sửa nhật ký
     * Tham số: _csrf, id, log_date, work_done, difficulties, plan_next_week, status (draft|submitted)
     */
    public function update(): void
    {
        AuthController::requireLogin();
        if (!$this->isStudent(AuthController::roles())) {
            $this->fail('Chỉ sinh viên mới được sửa nhật ký thực tập.', 403, '/logs');
            return;
        }

        if (!$this->checkPostAndCsrf('/logs')) {
            return;
        }

        $userId = (int)AuthController::id();
        $log    = $this->findLogFromRequest($_POST['id'] ?? null, '/logs');
        if ($log === null) {
            return;
        }

        $back = '/logs/detail?id=' . (int)$log['id'];

        if ((int)$log['student_id'] !== $userId) {
            $this->fail('Bạn không có quyền sửa nhật ký này.', 403, '/logs');
            return;
        }

        if (!in_array($log['status'], InternshipLog::STUDENT_EDITABLE_STATUSES, true)) {
            $this->fail('Chỉ sửa được nhật ký ở trạng thái Bản nháp hoặc Yêu cầu viết lại.', 422, $back);
            return;
        }

        $result = InternshipLog::validateInput($userId, $_POST, $log);
        $errors = $result['errors'];

        if (!$errors) {
            try {
                InternshipLog::updateEditable((int)$log['id'], $userId, $_POST);
            } catch (InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
            } catch (Throwable $e) {
                error_log('Update log error: ' . $e->getMessage());
                $this->fail('Lỗi hệ thống khi cập nhật nhật ký.', 500, $back);
                return;
            }
        }

        if ($errors) {
            $assignment = TopicAssignment::getByStudent($userId, (int)$log['period_id'], true);
            $this->renderForm('logs/edit', $userId, $assignment, array_merge($log, $this->oldInput($_POST)), $errors, 422, $log);
            return;
        }

        $this->succeed('Đã cập nhật nhật ký tuần ' . (int)$log['week_number'] . '.', $back, [
            'id'     => (int)$log['id'],
            'status' => $result['data']['status'],
        ]);
    }

    // ------------------------------------------------------------------
    // Hàm hỗ trợ nội bộ
    // ------------------------------------------------------------------

    private function isManager(array $roles): bool
    {
        return count(array_intersect(InternshipLog::MANAGING_ROLES, $roles)) > 0;
    }

    private function isStudent(array $roles): bool
    {
        return in_array('student', $roles, true);
    }

    /** Chế độ xem theo vai trò: manager, lecturer, student hoặc null nếu không có quyền */
    private function resolveMode(array $roles): ?string
    {
        if ($this->isManager($roles)) {
            return 'manager';
        }
        if (in_array('lecturer', $roles, true)) {
            return 'lecturer';
        }
        if ($this->isStudent($roles)) {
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

    /** Sinh viên chủ nhật ký được sửa khi nhật ký là bản nháp/bị yêu cầu viết lại và đợt chưa kết thúc */
    private function canEditLog(array $log, int $userId): bool
    {
        if ((int)$log['student_id'] !== $userId
            || !in_array($log['status'], InternshipLog::STUDENT_EDITABLE_STATUSES, true)) {
            return false;
        }

        $scope = InternshipLog::getScopeAssignment((int)$log['assignment_id']);

        return $scope !== null && $scope['period_status'] !== 'closed';
    }

    private function findLogFromRequest(mixed $rawId, string $backPath): ?array
    {
        $id = filter_var($rawId, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id <= 0) {
            $this->fail('Mã nhật ký không hợp lệ.', 400, $backPath);
            return null;
        }

        $log = InternshipLog::findById($id);
        if ($log === null) {
            $this->fail('Nhật ký không tồn tại.', 404, $backPath);
            return null;
        }

        return $log;
    }

    /** Dữ liệu người dùng vừa nhập để hiển thị lại trên form */
    private function oldInput(array $input): array
    {
        $old = [];
        foreach (['assignment_id', 'week_number', 'log_date', 'work_done', 'difficulties', 'plan_next_week', 'status'] as $key) {
            $old[$key] = is_scalar($input[$key] ?? null) ? (string)$input[$key] : '';
        }

        return $old;
    }

    private function renderForm(string $view, int $userId, ?array $assignment, array $old, array $errors, int $status = 200, ?array $log = null): void
    {
        $this->respond($view, [
            'assignment'     => $assignment,
            'log'            => $log,
            'old'            => $old,
            'errors'         => $errors,
            'maxWeekNumber'  => InternshipLog::MAX_WEEK_NUMBER,
            'saveStatuses'   => InternshipLog::STUDENT_SAVE_STATUSES,
            'statusLabels'   => InternshipLog::STATUS_LABELS,
            'csrfToken'      => AuthController::csrfToken(),
        ], $status);
    }

    private function checkPostAndCsrf(string $backPath): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->fail('Phương thức không hợp lệ.', 405, $backPath);
            return false;
        }

        if (!AuthController::verifyCsrf()) {
            $this->fail('Phiên làm việc hết hạn hoặc token CSRF không hợp lệ. Vui lòng thử lại.', 403, $backPath);
            return false;
        }

        return true;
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
