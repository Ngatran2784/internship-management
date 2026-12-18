<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\InternshipPeriod;
use App\Models\Milestone;
use App\Models\InternshipLog;
use App\Models\Topic;
use App\Models\TopicAssignment;
use App\Models\TopicWish;
use App\Models\User;
use App\Services\ReviewerSuggestionService;
use App\Services\TopicMatchingService;
use InvalidArgumentException;
use Throwable;

/**
 * TopicAssignmentController - Điều khiển phân công đề tài và giảng viên
 *
 * Nhiệm vụ thuộc phạm vi:
 * - POST /assignments/auto-match : Chạy thuật toán đối sánh tự động theo nguyện vọng sinh viên (dự thảo)
 * - GET  /assignments/preview    : Xem trước kết quả mô phỏng (dry-run) mà không ghi CSDL
 * - GET  /assignments            : Danh sách phân công theo đợt
 */
class TopicAssignmentController extends Controller
{
    /**
     * Kiểm tra quyền quản lý / phân công đề tài (Trưởng bộ môn)
     */
    /** Các tab của trang gộp "Phân công đề tài". */
    public const HUB_TABS = ['overview', 'wishes', 'lecturers', 'results'];

    /** Thông báo cho sinh viên và giảng viên hướng dẫn khi kết quả phân công của đợt được công bố (dùng chung cho thực tập và đồ án). */
    public static function notifyPublished(int $periodId): void
    {
        $s = \App\Core\Database::getConnection()->prepare("SELECT student_id, lecturer_id FROM topic_assignments WHERE period_id = ? AND status = 'published'");
        $s->execute([$periodId]);
        $rows = $s->fetchAll(\PDO::FETCH_ASSOC);
        \App\Models\Notification::send(array_column($rows, 'student_id'), 'assignment_published', 'Kết quả phân công đã được công bố',
            'Xem đề tài và giảng viên hướng dẫn của bạn.', '/assignments/my-result');
        \App\Models\Notification::send(array_column($rows, 'lecturer_id'), 'assignment_published', 'Danh sách sinh viên hướng dẫn đã được công bố',
            null, '/assignments/my-students');
    }

    private function redirectProject(int $period, string $tab = 'results'): bool
    {
        if (!$period || (InternshipPeriod::findById($period)['type'] ?? '') !== 'graduation_project') {
            return false;
        }
        if ($this->wantsJson()) {
            $this->sendJson(['ok' => false, 'error' => 'Sử dụng quy trình phân công đồ án.'], 409);
            return true;
        }
        // Đợt đồ án dùng quy trình riêng (ProjectMatchingService), hiển thị trong tab tương ứng của trang gộp.
        AuthController::go('/assignments?period_id=' . $period . '&tab=' . $tab);
    }

    public static function canManage(array $roles): bool
    {
        $allowed = ['department_head'];
        foreach ($roles as $r) {
            if (in_array($r, $allowed, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * POST /assignments/auto-match - Kích hoạt thuật toán đối sánh nguyện vọng tự động
     */
    public function autoMatch(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $roles = AuthController::roles();
        if (!self::canManage($roles)) {
            $this->fail('Bạn không có quyền thực hiện phân công đề tài.', 403, '/dashboard');
            return;
        }

        // Kiểm tra CSRF token
        $csrfToken = $_POST['_csrf'] ?? '';
        if (!AuthController::verifyCsrf($csrfToken)) {
            $this->fail('Mã bảo mật (CSRF) không hợp lệ hoặc phiên làm việc đã hết hạn.', 403, '/dashboard');
            return;
        }

        $periodId = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$periodId) {
            $this->fail('Vui lòng chọn đợt thực tập / đồ án cần phân công.', 422, '/dashboard');
            return;
        }

        if ($this->redirectProject((int)$periodId)) {
            return;
        }

        $maxPerLecturer = filter_var($_POST['max_per_lecturer'] ?? 5, FILTER_VALIDATE_INT);
        $dryRun = !empty($_POST['dry_run']);
        $assignedBy = (int)($_SESSION['user_id'] ?? 0);

        try {
            $matchingService = new TopicMatchingService();
            $result = $matchingService->matchPeriod((int)$periodId, [
                'max_per_lecturer' => $maxPerLecturer ?: TopicMatchingService::DEFAULT_MAX_STUDENTS_PER_LECTURER,
                'dry_run'          => $dryRun,
                'assigned_by'      => $assignedBy,
            ]);

            $message = sprintf(
                'Đã tạo phương án phân công: %d sinh viên được phân công (bản nháp), %d sinh viên chưa phân công.',
                $result['total_assigned'],
                $result['total_unassigned']
            );

            if ($this->wantsJson()) {
                $this->sendJson([
                    'ok'      => true,
                    'message' => $message,
                    'data'    => $result,
                ], 200);
                return;
            }

            if (!$dryRun) {
                \App\Models\AuditLog::event('assign', 'period', (int)$periodId, true, sprintf('Phân công tự động: %d sinh viên được phân công, %d chưa phân công.',
                    $result['total_assigned'], $result['total_unassigned']), 'department_head');
            }
            AuthController::setFlash('success', $message);
            AuthController::go('/assignments?period_id=' . $periodId . '&tab=results');
        } catch (InvalidArgumentException $e) {
            \App\Models\AuditLog::event('assign', 'period', (int)$periodId, false, 'Phân công tự động không hợp lệ.', 'department_head');
            $this->fail($e->getMessage(), 422, '/dashboard');
        } catch (Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getCode() === 409) {
                \App\Models\AuditLog::event('assign', 'period', (int)$periodId, false, 'Từ chối chạy tự động trên đợt đã công bố.', 'department_head');
                $this->fail($e->getMessage(), 409, '/assignments?period_id=' . $periodId . '&tab=results');
                return;
            }
            error_log('AutoMatch error: ' . $e->getMessage());
            \App\Models\AuditLog::event('assign', 'period', (int)$periodId, false, 'Lỗi hệ thống khi phân công tự động.', 'department_head');
            $this->fail('Không thể thực hiện phân công tự động: ' . $this->userMessage($e), 500, '/dashboard');
        }
    }

    /**
     * GET /assignments/preview - Mô phỏng thuật toán đối sánh tự động (Dry-Run, không ghi DB)
     */
    public function preview(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $roles = AuthController::roles();
        if (!self::canManage($roles)) {
            $this->fail('Bạn không có quyền xem mô phỏng phân công.', 403, '/dashboard');
            return;
        }

        $periodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$periodId) {
            $this->fail('Vui lòng chọn đợt thực tập / đồ án.', 422, '/dashboard');
            return;
        }

        if ($this->redirectProject((int)$periodId)) {
            return;
        }

        $maxPerLecturer = filter_var($_GET['max_per_lecturer'] ?? 5, FILTER_VALIDATE_INT);

        try {
            $matchingService = new TopicMatchingService();
            $result = $matchingService->matchPeriod((int)$periodId, [
                'max_per_lecturer' => $maxPerLecturer ?: TopicMatchingService::DEFAULT_MAX_STUDENTS_PER_LECTURER,
                'dry_run'          => true,
            ]);

            $this->sendJson([
                'ok'   => true,
                'data' => $result,
            ], 200);
        } catch (Throwable $e) {
            $this->fail('Lỗi mô phỏng: ' . $this->userMessage($e), 500, '/dashboard');
        }
    }

    /**
     * GET /assignments - Trang gộp "Phân công đề tài" (Quản trị viên: chỉ xem; Trưởng bộ môn: thao tác).
     *
     * Chọn loại đợt (thực tập / đồ án) và đợt; nội dung chia 4 tab: tổng quan, nguyện vọng sinh viên,
     * giảng viên & chỉ tiêu, kết quả phân công. Thực tập dùng TopicMatchingService, đồ án dùng
     * ProjectMatchingService như trước; trang này chỉ gom điều hướng và hiển thị.
     */
    public function index(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        // Trưởng bộ môn quản lý; Quản trị viên chỉ xem (không có nút/biểu mẫu thao tác, các POST vẫn yêu cầu TBM).
        AuthController::requireRole('department_head', 'admin');
        $isManager = true;
        $canEdit = AuthController::hasRole('department_head');

        $allPeriods = InternshipPeriod::visibleTo(AuthController::roles());
        $periodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $tab = is_string($_GET['tab'] ?? null) && in_array($_GET['tab'], self::HUB_TABS, true) ? $_GET['tab'] : 'overview';
        $requestedType = is_string($_GET['type'] ?? null) && in_array($_GET['type'], InternshipPeriod::ALLOWED_TYPES, true)
            ? $_GET['type'] : null;

        $selectedPeriod = null;
        $invalidPeriod = false;
        if ($periodId) {
            foreach ($allPeriods as $p) {
                if ((int)$p['id'] === $periodId) {
                    $selectedPeriod = $p;
                    break;
                }
            }
            $invalidPeriod = $selectedPeriod === null;
        } else {
            // Mặc định: đợt đang mở đầu tiên (đúng loại nếu có chọn loại), nếu không có thì đợt mới nhất.
            $candidates = $requestedType === null ? $allPeriods
                : array_values(array_filter($allPeriods, static fn(array $p): bool => $p['type'] === $requestedType));
            foreach ($candidates as $p) {
                if ($p['status'] === InternshipPeriod::STATUS_ACTIVE) {
                    $selectedPeriod = $p;
                    break;
                }
            }
            $selectedPeriod ??= $candidates[0] ?? null;
        }
        $periodId = $selectedPeriod ? (int)$selectedPeriod['id'] : 0;
        $type = $selectedPeriod['type'] ?? $requestedType ?? InternshipPeriod::TYPE_INTERNSHIP;
        $isProject = $type === InternshipPeriod::TYPE_GRADUATION_PROJECT;

        // Thu nhận và kiểm tra tính hợp lệ của các bộ lọc đầu vào
        $rawStatus     = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
        $rawKeyword    = isset($_GET['keyword']) && is_string($_GET['keyword']) ? trim($_GET['keyword']) : '';
        $rawLecturerId = filter_var($_GET['lecturer_id'] ?? null, FILTER_VALIDATE_INT);

        $filters = [];
        $validatedStatus = null;
        if ($rawStatus !== '' && in_array($rawStatus, TopicAssignment::ALLOWED_STATUSES, true)) {
            $filters['status'] = $rawStatus;
            $validatedStatus = $rawStatus;
        }

        $validatedKeyword = null;
        if ($rawKeyword !== '') {
            $validatedKeyword = mb_substr($rawKeyword, 0, 100);
            $filters['keyword'] = $validatedKeyword;
        }

        $validatedLecturerId = null;
        if ($rawLecturerId && $rawLecturerId > 0) {
            $filters['lecturer_id'] = (int)$rawLecturerId;
            $validatedLecturerId = (int)$rawLecturerId;
        }

        if ($this->wantsJson()) {
            if ($canEdit && $this->redirectProject($periodId)) {
                return;
            }
            // API JSON giữ nguyên dạng dữ liệu cũ (lọc phía máy chủ).
            $this->sendJson(array_merge(['ok' => true], [
                'periods'        => $allPeriods,
                'currentPeriod'  => $periodId,
                'assignments'    => $periodId ? TopicAssignment::getByPeriod($periodId, $filters) : [],
                'unassigned'     => $periodId ? TopicAssignment::getUnassignedStudents($periodId) : [],
                'wishes'         => $periodId ? TopicWish::getByPeriod($periodId) : [],
                'statistics'     => $periodId ? TopicAssignment::getStatistics($periodId) : [],
                'approvedTopics' => $periodId ? TopicAssignment::getApprovedTopicsWithSlots($periodId) : [],
                'filters'        => ['status' => $validatedStatus, 'keyword' => $validatedKeyword, 'lecturer_id' => $validatedLecturerId],
                'isManager'      => $isManager,
                'canEdit'        => $canEdit,
            ]), 200);
            return;
        }

        $typeCounts = array_count_values(array_column($allPeriods, 'type'));
        $viewData = [
            'periods'       => array_values(array_filter($allPeriods, static fn(array $p): bool => $p['type'] === $type)),
            'typeCounts'    => $typeCounts,
            'periodType'    => $type,
            'isProject'     => $isProject,
            'tab'           => $tab,
            'currentPeriod' => $periodId,
            'selectedPeriod'=> $selectedPeriod,
            'invalidPeriod' => $invalidPeriod,
            'filters'       => [
                // Bộ lọc của URL cũ được giữ và áp dụng làm giá trị ban đầu cho ô tìm kiếm / trạng thái.
                'status'      => $rawStatus === 'unassigned' ? 'unassigned' : $validatedStatus,
                'keyword'     => $validatedKeyword,
                'lecturer_id' => $validatedLecturerId,
            ],
            'isManager'     => $isManager,
            'canEdit'       => $canEdit,
            'statusLabels'  => TopicAssignment::STATUS_LABELS,
            'statusBadges'  => TopicAssignment::STATUS_BADGES,
            'methodLabels'  => TopicAssignment::METHOD_LABELS,
            'methodBadges'  => TopicAssignment::METHOD_BADGES,
            'csrf_token'    => AuthController::csrfToken(),
            'success'       => AuthController::pullFlash('success'),
            'error'         => AuthController::pullFlash('error'),
        ];

        if ($periodId && $isProject) {
            $viewData += ProjectMatchingController::hubData($periodId, $canEdit);
        } elseif ($periodId) {
            $unassigned = $this->withDiagnosis($periodId, TopicAssignment::getUnassignedStudents($periodId));
            $viewData += [
                'assignments'    => TopicAssignment::getByPeriod($periodId),
                'unassigned'     => $unassigned,
                'wishes'         => TopicWish::getByPeriod($periodId),
                'statistics'     => TopicAssignment::getStatistics($periodId),
                'approvedTopics' => TopicAssignment::getApprovedTopicsWithSlots($periodId),
                'lecturers'      => User::all('lecturer', null, 1),
                'reviewerForms'  => TopicAssignment::reviewerEvaluationStatuses(Database::getConnection(), $periodId),
            ];
        }

        $this->respond('assignments/index', $viewData);
    }

    /**
     * GET /assignments/create - Màn hình tạo phân công thủ công
     */
    public function create(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $roles = AuthController::roles();
        if (!self::canManage($roles)) {
            $this->fail('Bạn không có quyền quản lý phân công đề tài.', 403, '/dashboard');
            return;
        }

        $periods = InternshipPeriod::visibleTo(AuthController::roles());
        $selectedPeriodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$selectedPeriodId && !empty($periods)) {
            foreach ($periods as $p) {
                if (($p['status'] ?? '') === 'active') {
                    $selectedPeriodId = (int)$p['id'];
                    break;
                }
            }
            if (!$selectedPeriodId) {
                $selectedPeriodId = (int)$periods[0]['id'];
            }
        }

        if ($this->redirectProject((int)$selectedPeriodId)) {
            return;
        }

        $students = $selectedPeriodId ? TopicAssignment::getUnassignedStudents($selectedPeriodId) : [];

        $topics = $selectedPeriodId ? Topic::all(['period_id' => $selectedPeriodId, 'status' => 'approved']) : [];
        $lecturers = User::all('lecturer');

        $this->render('assignments/create', [
            'periods'   => $periods,
            'students'  => $students,
            'topics'    => $topics,
            'lecturers' => $lecturers,
            'old'       => ['period_id' => $selectedPeriodId],
            'errors'    => [],
            'csrfToken' => AuthController::csrfToken(),
            // Ghép theo thư mục chạy thực tế (XAMPP thư mục con hoặc VirtualHost trỏ vào public).
            'submitUrl' => AuthController::url('/assignments/create'),
            'canSubmit' => true,
            'success'   => AuthController::pullFlash('success'),
            'error'     => AuthController::pullFlash('error'),
        ]);
    }

    /**
     * POST /assignments/create & POST /assignments/manual - Lưu phân công thủ công
     */
    public function store(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $roles = AuthController::roles();
        if (!self::canManage($roles)) {
            $this->fail('Bạn không có quyền phân công đề tài.', 403, '/dashboard');
            return;
        }

        $csrfToken = $_POST['_csrf'] ?? '';
        if (!AuthController::verifyCsrf($csrfToken)) {
            $this->fail('Mã bảo mật (CSRF) không hợp lệ.', 403, '/assignments');
            return;
        }

        $periodId   = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT);
        $studentId  = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
        $topicId    = filter_var($_POST['topic_id'] ?? null, FILTER_VALIDATE_INT);
        $lecturerId = filter_var($_POST['lecturer_id'] ?? null, FILTER_VALIDATE_INT);
        $notes      = trim((string)($_POST['notes'] ?? ''));

        if (!$periodId || !$studentId || !$topicId || !$lecturerId) {
            $this->fail('Vui lòng điền đầy đủ thông tin phân công.', 422, '/assignments' . ($periodId ? '?period_id=' . $periodId : ''));
            return;
        }

        if ($this->redirectProject((int)$periodId)) {
            return;
        }

        if (!in_array('student', User::getRoles($studentId), true)
            || !in_array('lecturer', User::getRoles($lecturerId), true)
            || (int)(User::findById($studentId)['status'] ?? 0) !== 1
            || (int)(User::findById($lecturerId)['status'] ?? 0) !== 1) {
            $this->fail('Cần chọn tài khoản sinh viên và giảng viên đang hoạt động.', 422, '/assignments/create?period_id=' . $periodId);
            return;
        }

        $userId = (int)AuthController::id();
        try {
            TopicAssignment::assignManual($periodId, $studentId, $topicId, $lecturerId, $userId, $notes ?: null);
            \App\Models\AuditLog::event('assign', 'period', (int)$periodId, true, "Phân công thủ công sinh viên #$studentId vào đề tài #$topicId.", 'department_head');
            AuthController::setFlash('success', 'Phân công đề tài thủ công thành công.');
            AuthController::go('/assignments?period_id=' . $periodId . '&tab=results');
        } catch (Throwable $e) {
            \App\Models\AuditLog::event('assign', 'period', (int)$periodId, false, "Phân công thủ công sinh viên #$studentId không thành công.", 'department_head');
            $this->fail('Lỗi phân công: ' . $this->userMessage($e), 422, '/assignments?period_id=' . $periodId . '&tab=results');
        }
    }

    /**
     * Gắn nguyên nhân chưa phân công và gợi ý từ một lần mô phỏng (không ghi CSDL) cho người quản lý.
     */
    private function withDiagnosis(int $periodId, array $unassigned): array
    {
        if (!$unassigned || !self::canManage(AuthController::roles())) {
            return $unassigned;
        }
        try {
            $result = (new TopicMatchingService())->matchPeriod($periodId, ['dry_run' => true]);
        } catch (Throwable $e) {
            error_log('Assignment diagnosis error: ' . $e->getMessage());
            return $unassigned;
        }
        $byStudent = array_column($result['unassigned'], null, 'student_id');
        $placeable = array_column($result['assigned'], null, 'student_id');
        foreach ($unassigned as &$student) {
            $id = (int)$student['student_id'];
            if (isset($byStudent[$id])) {
                $student['diagnosis'] = $byStudent[$id];
            } elseif (isset($placeable[$id])) {
                $student['diagnosis'] = ['primary_reason' => ['code' => 'placeable', 'label' => 'Có thể xếp khi chạy lại phân công tự động'],
                    'related_reasons' => [], 'suggestions' => [[
                        'topic_code' => $placeable[$id]['topic_code'], 'topic_name' => $placeable[$id]['topic_name'],
                        'lecturer_name' => $placeable[$id]['lecturer_name'], 'free' => 1]]];
            }
        }
        unset($student);
        return $unassigned;
    }

    /**
     * POST /assignments/publish - Công bố kết quả phân công cho toàn đợt
     */
    public function publish(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $roles = AuthController::roles();
        if (!self::canManage($roles)) {
            $this->fail('Bạn không có quyền công bố kết quả phân công.', 403, '/dashboard');
            return;
        }

        $csrfToken = $_POST['_csrf'] ?? '';
        if (!AuthController::verifyCsrf($csrfToken)) {
            $this->fail('Mã bảo mật (CSRF) không hợp lệ.', 403, '/assignments');
            return;
        }

        $periodId = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$periodId) {
            $this->fail('Vui lòng chọn đợt thực tập / đồ án.', 422, '/assignments');
            return;
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($this->redirectProject((int)$periodId)) {
            return;
        }

        try {
            $count = TopicAssignment::publishPeriodAssignments((int)$periodId, $userId);
            \App\Models\AuditLog::event('publish', 'period', (int)$periodId, true, "Công bố phân công cho $count sinh viên.", 'department_head');
            self::notifyPublished((int)$periodId);
            AuthController::setFlash('success', "Công bố kết quả phân công thành công cho {$count} sinh viên.");
            AuthController::go('/assignments?period_id=' . $periodId . '&tab=results');
        } catch (Throwable $e) {
            \App\Models\AuditLog::event('publish', 'period', (int)$periodId, false, 'Công bố phân công không thành công.', 'department_head');
            $this->fail('Lỗi công bố kết quả: ' . $this->userMessage($e), 500, '/assignments?period_id=' . $periodId . '&tab=results');
        }
    }

    /**
     * POST /assignments/unpublish - Rút lại công bố kết quả phân công về trạng thái dự thảo
     */
    public function unpublish(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $roles = AuthController::roles();
        if (!self::canManage($roles)) {
            $this->fail('Bạn không có quyền rút lại công bố kết quả.', 403, '/dashboard');
            return;
        }

        $csrfToken = $_POST['_csrf'] ?? '';
        if (!AuthController::verifyCsrf($csrfToken)) {
            $this->fail('Mã bảo mật (CSRF) không hợp lệ.', 403, '/assignments');
            return;
        }

        $periodId = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$periodId) {
            $this->fail('Vui lòng chọn đợt thực tập / đồ án.', 422, '/assignments');
            return;
        }

        if ($this->redirectProject((int)$periodId)) {
            return;
        }

        try {
            $count = TopicAssignment::unpublishPeriodAssignments((int)$periodId);
            \App\Models\AuditLog::event('unpublish', 'period', (int)$periodId, true, "Rút lại công bố phân công của $count sinh viên.", 'department_head');
            AuthController::setFlash('success', "Đã rút lại công bố kết quả phân công về bản dự thảo cho {$count} sinh viên. Các phân công đã có nhật ký, báo cáo, phiếu chấm hoặc lịch sử tiếp nhận được giữ nguyên.");
            AuthController::go('/assignments?period_id=' . $periodId . '&tab=results');
        } catch (Throwable $e) {
            \App\Models\AuditLog::event('unpublish', 'period', (int)$periodId, false, 'Rút lại công bố không thành công.', 'department_head');
            $this->fail('Lỗi rút lại công bố: ' . $this->userMessage($e), 500, '/assignments?period_id=' . $periodId . '&tab=results');
        }
    }

    /**
     * POST /assignments/cancel - Hủy một bản ghi phân công
     */
    public function cancel(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $roles = AuthController::roles();
        if (!self::canManage($roles)) {
            $this->fail('Bạn không có quyền hủy phân công.', 403, '/dashboard');
            return;
        }

        $csrfToken = $_POST['_csrf'] ?? '';
        if (!AuthController::verifyCsrf($csrfToken)) {
            $this->fail('Mã bảo mật (CSRF) không hợp lệ.', 403, '/assignments');
            return;
        }

        $assignmentId = filter_var($_POST['assignment_id'] ?? null, FILTER_VALIDATE_INT);
        $periodId     = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT);
        $reason       = trim((string)($_POST['reason'] ?? ''));

        if (!$assignmentId || !$periodId) {
            $this->fail('Mã phân công không hợp lệ.', 422, '/assignments' . ($periodId ? '?period_id=' . $periodId : ''));
            return;
        }

        try {
            $stmt = Database::getConnection()->prepare('SELECT period_id FROM topic_assignments WHERE id = ?');
            $stmt->execute([$assignmentId]);
            if ((int)$stmt->fetchColumn() === $periodId && $this->redirectProject($periodId)) {
                return;
            }
            if (!TopicAssignment::cancelAssignment($assignmentId, $reason ?: 'Hủy bởi người quản lý', $periodId)) {
                $this->fail('Phân công không thuộc đợt đã chọn hoặc đã hủy.', 422, '/assignments?period_id=' . $periodId . '&tab=results');
                return;
            }
            \App\Models\AuditLog::event('cancel', 'assignment', (int)$assignmentId, true, 'Hủy phân công.', 'department_head');
            AuthController::setFlash('success', 'Đã hủy phân công thành công.');
            AuthController::go('/assignments?period_id=' . ($periodId ?: '') . '&tab=results');
        } catch (InvalidArgumentException $e) {
            \App\Models\AuditLog::event('cancel', 'assignment', (int)$assignmentId, false, 'Từ chối hủy phân công đã có lịch sử.', 'department_head');
            $this->fail($e->getMessage(), 422, '/assignments?period_id=' . ($periodId ?: '') . '&tab=results');
        } catch (Throwable $e) {
            $this->fail('Lỗi hủy phân công: ' . $this->userMessage($e), 500, '/assignments?period_id=' . ($periodId ?: '') . '&tab=results');
        }
    }

    /** POST /assignments/reviewer */
    /**
     * Giao hoặc đổi giảng viên phản biện (chỉ Trưởng bộ môn).
     * - Giảng viên phản biện phải có vai trò giảng viên, đang hoạt động và khác giảng viên hướng dẫn.
     * - Chỉ giao/đổi khi phân công đề tài đã công bố (bản nháp hoặc đã hủy bị từ chối).
     * - Khi phiếu phản biện đã được lập (bất kỳ trạng thái nào) thì không đổi sang người khác,
     *   để không làm thay đổi điểm hoặc phiếu đã khóa/công bố.
     */
    public function assignReviewer(): void
    {
        AuthController::requireRole('department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }

        $assignment = (int)(filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT) ?: 0);
        $lecturer = (int)(filter_input(INPUT_POST, 'reviewer_id', FILTER_VALIDATE_INT) ?: 0);
        $periodId = (int)(filter_input(INPUT_POST, 'period_id', FILTER_VALIDATE_INT) ?: 0);
        $valid = false;
        try {
            $current = (new ReviewerSuggestionService(Database::getConnection()))->assign($assignment, $lecturer, $periodId, (int)AuthController::id());
            $valid = true;
            \App\Models\Notification::send([$lecturer], 'reviewer_assigned', 'Bạn được phân công phản biện một hồ sơ',
                'Hồ sơ đã có trong mục Hồ sơ phản biện.', '/rubrics/reviewer-dossier?assignment_id=' . $assignment);
            \App\Models\AuditLog::event('assign_reviewer', 'assignment', $assignment, true,
                ($current === null ? 'Gán' : "Đổi từ #$current sang") . " giảng viên phản biện #$lecturer (phân công đã công bố).", 'department_head');
            AuthController::setFlash('success', 'Đã phân công giảng viên phản biện. Hồ sơ đã có trong mục Phản biện của giảng viên.');
        } catch (\InvalidArgumentException $error) {
            $valid = !str_starts_with($error->getMessage(), 'Phân công không tồn tại');
            AuthController::setFlash('error', $error->getMessage());
        }
        // Cả thực tập và đồ án đều quay lại tab "Kết quả phân công" của trang gộp.
        $this->redirect('/assignments' . ($valid && $periodId > 0 ? '?period_id=' . $periodId . '&tab=results' : ''));
    }

    /** GET /assignments/reviewer-suggestions?assignment_id= : danh sách giảng viên phản biện xếp theo mức phù hợp (JSON). */
    public function reviewerSuggestions(): void
    {
        AuthController::requireRole('department_head');
        $assignment = filter_input(INPUT_GET, 'assignment_id', FILTER_VALIDATE_INT) ?: 0;
        $result = $assignment > 0
            ? (new ReviewerSuggestionService(Database::getConnection()))->suggest($assignment, (int)AuthController::id())
            : null;
        if ($result === null) {
            $this->sendJson(['ok' => false, 'error' => 'Phân công không tồn tại.'], 404);
            return;
        }
        $this->sendJson(['ok' => true, 'weights' => ['fields' => ReviewerSuggestionService::WEIGHT_FIELDS,
            'research' => ReviewerSuggestionService::WEIGHT_RESEARCH, 'technology' => ReviewerSuggestionService::WEIGHT_TECHNOLOGY,
            'load' => ReviewerSuggestionService::WEIGHT_LOAD], 'candidates' => $result['candidates'], 'default_quota' => $result['default_quota']]);
    }

    /**
     * POST /assignments/reviewer-quota : Trưởng bộ môn đặt chỉ tiêu phản biện trong đợt.
     *  - scope=period: chỉ tiêu mặc định của đợt cho mọi giảng viên chưa đặt riêng (slots rỗng = dùng cấu hình hệ thống);
     *  - còn lại: chỉ tiêu riêng của một giảng viên (reset=1 = bỏ chỉ tiêu riêng, quay về mặc định của đợt).
     * Không giảm dưới số hồ sơ giảng viên đang phản biện (dữ liệu đã gán được giữ nguyên, chỉ chặn gán thêm).
     */
    public function saveReviewerQuota(): void
    {
        AuthController::requireRole('department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }
        $periodId = filter_input(INPUT_POST, 'period_id', FILTER_VALIDATE_INT) ?: 0;
        $lecturer = filter_input(INPUT_POST, 'lecturer_id', FILTER_VALIDATE_INT) ?: 0;
        $slots = filter_input(INPUT_POST, 'slots', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 50]]);
        $pdo = Database::getConnection();
        if (($_POST['scope'] ?? '') === 'period') {
            try {
                $raw = trim((string)($_POST['slots'] ?? ''));
                if (!InternshipPeriod::findById($periodId) || ($raw !== '' && ($slots === false || $slots === null))) {
                    throw new \InvalidArgumentException('Chỉ tiêu mặc định phải là số từ 0 đến 50 (để trống = dùng cấu hình hệ thống).');
                }
                $value = $raw === '' ? null : $slots;
                $pdo->prepare('UPDATE internship_periods SET reviewer_default_quota = ? WHERE id = ?')->execute([$value, $periodId]);
                \App\Models\AuditLog::event('update_reviewer_quota', 'period', $periodId, true,
                    'Chỉ tiêu phản biện mặc định của đợt: ' . ($value === null ? 'theo cấu hình hệ thống' : $value) . '.', 'department_head');
                AuthController::setFlash('success', 'Đã cập nhật chỉ tiêu phản biện mặc định của đợt.');
            } catch (\InvalidArgumentException $error) {
                AuthController::setFlash('error', $error->getMessage());
            }
            $this->redirect('/assignments' . ($periodId > 0 ? '?period_id=' . $periodId . '&tab=results' : ''));
            return;
        }
        try {
            if (($_POST['reset'] ?? '') === '1' && $lecturer > 0 && InternshipPeriod::findById($periodId)) {
                $pdo->prepare('DELETE FROM reviewer_quotas WHERE period_id = ? AND lecturer_id = ?')->execute([$periodId, $lecturer]);
                \App\Models\AuditLog::event('update_reviewer_quota', 'period', $periodId, true,
                    "Bỏ chỉ tiêu riêng của giảng viên #$lecturer, dùng mặc định của đợt.", 'department_head');
                AuthController::setFlash('success', 'Đã đưa chỉ tiêu của giảng viên về mặc định của đợt.');
                $this->redirect('/assignments?period_id=' . $periodId . '&tab=results');
                return;
            }
            if ($slots === false || $slots === null || $lecturer <= 0 || !InternshipPeriod::findById($periodId)) {
                throw new \InvalidArgumentException('Chỉ tiêu phản biện phải là số từ 0 đến 50 và đúng đợt, đúng giảng viên.');
            }
            if (!in_array('lecturer', User::getRoles($lecturer), true) || (int)(User::findById($lecturer)['status'] ?? 0) !== 1) {
                throw new \InvalidArgumentException('Chỉ đặt chỉ tiêu cho giảng viên đang hoạt động.');
            }
            $pdo->prepare('INSERT INTO reviewer_quotas (period_id, lecturer_id, slots, updated_by) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE slots = VALUES(slots), updated_by = VALUES(updated_by)')
                ->execute([$periodId, $lecturer, $slots, (int)AuthController::id()]);
            \App\Models\AuditLog::event('update_reviewer_quota', 'period', $periodId, true,
                "Chỉ tiêu phản biện của giảng viên #$lecturer: $slots.", 'department_head');
            AuthController::setFlash('success', 'Đã cập nhật chỉ tiêu phản biện.');
        } catch (\InvalidArgumentException $error) {
            AuthController::setFlash('error', $error->getMessage());
        }
        $this->redirect('/assignments' . ($periodId > 0 ? '?period_id=' . $periodId . '&tab=results' : ''));
    }

    /**
     * Theo dõi tiến độ một sinh viên (chỉ đọc). Quản trị viên và Trưởng bộ môn xem toàn trường;
     * giảng viên chỉ xem sinh viên mình hướng dẫn/phản biện; doanh nghiệp chỉ xem sinh viên thuộc phạm vi tiếp nhận.
     */
    public function progress(): void
    {
        AuthController::requireRole('admin', 'department_head', 'lecturer', 'enterprise');
        $periodId = filter_input(INPUT_GET, 'period_id', FILTER_VALIDATE_INT);
        $studentId = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
        if (!$periodId || !$studentId) {
            http_response_code(404);
            return;
        }
        $assignment = TopicAssignment::getByStudent($studentId, $periodId, true);
        $id = (int)AuthController::id();
        $inScope = AuthController::hasRole('admin', 'department_head');
        if ($assignment && AuthController::hasRole('lecturer')) {
            $inScope = $inScope || in_array($id, [(int)$assignment['lecturer_id'], (int)$assignment['reviewer_id']], true);
        }
        if ($assignment && AuthController::hasRole('enterprise')) {
            foreach (TopicAssignment::getByEnterprise($id, $periodId, true) as $candidate) {
                if ((int)$candidate['id'] === (int)$assignment['id']) {
                    $inScope = true;
                    break;
                }
            }
        }
        if (!$inScope || !$assignment) {
            $this->fail('Sinh viên nằm ngoài phạm vi theo dõi.', 403, '/dashboard');
            return;
        }

        $this->render('assignments/progress', [
            'readOnlyView' => AuthController::hasRole('admin') && !AuthController::hasRole('department_head'),
            'student' => User::findById($studentId),
            'assignment' => $assignment,
            'milestones' => Milestone::getStudentMilestones($studentId, $periodId),
            'logs' => array_filter(InternshipLog::getByStudent($studentId, $periodId),
                static fn(array $log): bool => (int)$log['assignment_id'] === (int)$assignment['id'] && $log['status'] !== 'draft'),
        ]);
    }

    /** Danh sách sinh viên theo nhiệm vụ hướng dẫn hoặc phản biện. */
    public function supervisorStudents(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        AuthController::requireRole('lecturer');

        $lecturerId = (int)($_SESSION['user_id'] ?? 0);
        $periods    = InternshipPeriod::visibleTo(AuthController::roles());
        $selectedPeriodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT);

        if ($selectedPeriodId && !in_array((int)$selectedPeriodId, array_map('intval', array_column($periods, 'id')), true)) {
            http_response_code(404);
            return;
        }
        if (!$selectedPeriodId) {
            $selected = InternshipPeriod::defaultFor($periods, $lecturerId, AuthController::roles());
            $selectedPeriodId = $selected ? (int)$selected['id'] : null;
        }

        $students = [];
        if ($selectedPeriodId) {
            $students = TopicAssignment::getByLecturer($lecturerId, $selectedPeriodId, false);
        }

        $this->render('assignments/supervisor_students', [
            'periods'        => $periods,
            'selectedPeriod' => $selectedPeriodId,
            'students'       => $students,
            'error'          => AuthController::pullFlash('error'),
            'success'        => AuthController::pullFlash('success'),
        ]);
    }

    /**
     * GET /assignments/enterprise-students
     * Danh sách sinh viên thực tập được giao cho Doanh nghiệp
     */
    public function enterpriseStudents(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        AuthController::requireRole('enterprise');

        $enterpriseId = (int)($_SESSION['user_id'] ?? 0);
        $periods      = InternshipPeriod::visibleTo(AuthController::roles(), ['type' => InternshipPeriod::TYPE_INTERNSHIP]);
        $selectedPeriodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT);
        if ($selectedPeriodId && !in_array((int)$selectedPeriodId, array_map('intval', array_column($periods, 'id')), true)) {
            http_response_code(404);
            return;
        }

        if (!$selectedPeriodId && !empty($periods)) {
            foreach ($periods as $p) {
                if (($p['status'] ?? '') === 'active' && ($p['type'] ?? '') === 'internship') {
                    $selectedPeriodId = (int)$p['id'];
                    break;
                }
            }
            if (!$selectedPeriodId) {
                $selectedPeriodId = (int)$periods[0]['id'];
            }
        }

        $students = TopicAssignment::getByEnterprise($enterpriseId, $selectedPeriodId, true);

        $this->render('assignments/enterprise_students', [
            'periods'        => $periods,
            'selectedPeriod' => $selectedPeriodId,
            'students'       => $students,
            'error'          => AuthController::pullFlash('error'),
            'success'        => AuthController::pullFlash('success'),
        ]);
    }

    /**
     * GET /assignments/my-result (và /assignments/result)
     * Kết quả phân công đề tài & Giảng viên hướng dẫn dành cho Sinh viên
     */
    public function myResult(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        AuthController::requireRole('student');

        $studentId = (int)AuthController::id();
        $allPeriods = InternshipPeriod::visibleTo(AuthController::roles());
        $isStudentOnly = !AuthController::hasRole('admin');

        if ($isStudentOnly) {
            $allPeriods = array_values(array_filter($allPeriods, static fn(array $p): bool => ($p['status'] ?? '') !== InternshipPeriod::STATUS_DRAFT));
        }

        $selectedPeriodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT);
        $selectedPeriod = null;

        if ($selectedPeriodId) {
            foreach ($allPeriods as $p) {
                if ((int)$p['id'] === $selectedPeriodId) {
                    $selectedPeriod = $p;
                    break;
                }
            }
        }

        if (!$selectedPeriod && !empty($allPeriods)) {
            foreach ($allPeriods as $p) {
                if (($p['status'] ?? '') === InternshipPeriod::STATUS_ACTIVE) {
                    $selectedPeriod = $p;
                    $selectedPeriodId = (int)$p['id'];
                    break;
                }
            }
            if (!$selectedPeriod) {
                $selectedPeriod = $allPeriods[0];
                $selectedPeriodId = (int)$allPeriods[0]['id'];
            }
        }

        $isPublished = false;
        $assignment = null;
        $wishes = [];

        if ($selectedPeriodId) {
            $isPublished = TopicAssignment::hasPublishedAssignments($selectedPeriodId);
            $assignment = TopicAssignment::getByStudent($studentId, $selectedPeriodId, true);
            $wishes = TopicWish::getByStudentAndPeriod($studentId, $selectedPeriodId);
        }

        $this->render('assignments/my_result', [
            'allPeriods'       => $allPeriods,
            'selectedPeriod'   => $selectedPeriod,
            'selectedPeriodId' => $selectedPeriodId,
            'isPublished'      => $isPublished,
            'assignment'       => $assignment,
            'wishes'           => $wishes,
            'statusLabels'     => InternshipPeriod::STATUS_LABELS,
            'typeLabels'       => InternshipPeriod::TYPE_LABELS,
            'error'            => AuthController::pullFlash('error'),
            'success'          => AuthController::pullFlash('success'),
        ]);
    }

    // =========================================================================
    // CÁC HÀM HELPER ĐIỀU HƯỚNG VÀ PHẢN HỒI (CHUẨN HÓA THEO KIẾN TRÚC MVC DỰ ÁN)
    // =========================================================================

    /**
     * Thông báo lỗi an toàn để hiển thị: giữ thông báo nghiệp vụ (vượt chỉ tiêu, đã công bố...),
     * nhưng không đưa lỗi SQL hay lỗi PHP nội bộ (có thể chứa câu lệnh, đường dẫn tệp) ra giao diện.
     */
    private function userMessage(Throwable $e): string
    {
        if ($e instanceof \PDOException || $e instanceof \Error || str_contains($e->getMessage(), 'SQLSTATE')) {
            error_log('TopicAssignmentController: ' . $e::class . ': ' . $e->getMessage());
            return 'Hệ thống gặp sự cố khi xử lý dữ liệu. Vui lòng thử lại sau.';
        }

        return $e->getMessage();
    }

    /**
     * Phản hồi HTML chuẩn với mã trạng thái HTTP.
     */
    protected function respond(string $view, array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        $this->render($view, $data);
    }

    /**
     * Báo lỗi chuẩn: Đặt mã HTTP thực sự, trả JSON nếu client yêu cầu hoặc Flash + Chuyển hướng
     */
    protected function fail(string $message, int $status, string $redirect): void
    {
        http_response_code($status);

        if ($this->wantsJson()) {
            $this->sendJson(['ok' => false, 'error' => $message], $status);
            return;
        }

        if ($status === 403) {
            echo self::escape($message);
            return;
        }
        AuthController::startSession();
        AuthController::setFlash('error', $message);
        AuthController::go($redirect);
    }

    /**
     * Kiểm tra xem client có yêu cầu phản hồi dạng JSON hay không (API / AJAX / Fetch)
     */
    protected function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xReq   = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

        return str_contains($accept, 'application/json') || strtolower($xReq) === 'xmlhttprequest';
    }

    /**
     * Gửi phản hồi JSON chuẩn hóa UTF-8 kèm mã trạng thái HTTP
     */
    protected function sendJson(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
