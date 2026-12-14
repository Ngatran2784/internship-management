<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Topic;
use App\Models\InternshipPeriod;
use App\Models\TopicApproval;
use InvalidArgumentException;
use Throwable;

/**
 * TopicController - Phụ trách nghiệp vụ Quản lý đề tài thực tập & đồ án tốt nghiệp
 *
 * Chức năng:
 * - Quản lý danh sách, chi tiết, tạo mới, lưu trữ, hiển thị form sửa, cập nhật đề tài.
 * - Kiểm tra phiên đăng nhập, phân quyền người dùng và bảo mật CSRF.
 * - Kiến trúc View-agnostic: nếu View tương ứng chưa được Frontend tạo xong,
 *   tự động phản hồi JSON UTF-8 đầy đủ dữ liệu để phục vụ kiểm thử Backend độc lập.
 *
 * Lưu ý: Nghiệp vụ phê duyệt đề tài (Trưởng bộ môn duyệt hoặc từ chối)
 * sẽ do phân hệ Phê duyệt đề tài phụ trách triển khai.
 */
class TopicController extends Controller
{
    /**
     * GET /topics - Danh sách đề tài có hỗ trợ bộ lọc và tìm kiếm
     */
    public function index(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $userId    = (int)($_SESSION['user_id'] ?? 0);
        $userRoles = AuthController::roles();

        $filters = [
            'period_id'   => filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: null,
            'status'      => is_string($_GET['status'] ?? null) ? trim($_GET['status']) : null,
            'type'        => is_string($_GET['type'] ?? null) ? trim($_GET['type']) : null,
            'keyword'     => is_string($_GET['keyword'] ?? null) ? trim($_GET['keyword']) : null,
            'proposer_id' => null,
        ];

        // Xử lý bộ lọc đề tài do tôi đề xuất (?proposer=me)
        $isMyTopics = (isset($_GET['proposer']) && $_GET['proposer'] === 'me');
        if ($isMyTopics && $userId > 0) {
            $filters['proposer_id'] = $userId;
        }

        // Phân quyền dữ liệu theo vai trò
        $isAdmin = in_array('admin', $userRoles, true);
        $isStudent         = in_array('student', $userRoles, true) && !$isAdmin;
        $isProposerRole = (bool)array_intersect(['lecturer', 'enterprise'], $userRoles);
        $isReviewer = in_array('department_head', $userRoles, true);
        $filters['exclude_draft_periods'] = !InternshipPeriod::canViewDrafts($userRoles);
        $enterpriseOnly = in_array('enterprise', $userRoles, true)
            && !array_intersect(['admin', 'department_head', 'lecturer', 'student'], $userRoles);
        if ($enterpriseOnly) {
            $filters['type'] = Topic::TYPE_INTERNSHIP;
            $filters['proposer_id'] = $userId;
        }

        if ($isStudent && !$isProposerRole && !$isReviewer) {
            $filters['status'] = Topic::STATUS_APPROVED;
            $filters['student_visible'] = true;
        } elseif (!$isAdmin && !$isReviewer) {
            if ($isProposerRole) {
                $filters['visible_to'] = $userId;
            } else {
                $filters['deny_visibility'] = true;
            }
        }

        try {
            $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
            $pagination = Topic::paginate($filters, $page && $page > 0 ? $page : 1);
            $topics = $pagination['items'];
            $periods = $isStudent && !$isProposerRole && !$isReviewer
                ? InternshipPeriod::visibleTo(AuthController::roles(), ['status' => InternshipPeriod::STATUS_ACTIVE])
                : InternshipPeriod::visibleTo(AuthController::roles());
        } catch (Throwable $e) {
            error_log('TopicController index error: ' . $e->getMessage());
            $topics  = [];
            $periods = [];
            $pagination = ['total' => 0, 'page' => 1, 'pages' => 1, 'perPage' => 15];
            AuthController::setFlash('error', 'Không thể tải danh sách đề tài. Vui lòng thử lại sau.');
        }

        $this->respond('topics/index', [
            'topics'             => $topics,
            'periods'            => $periods,
            'filters'            => $filters,
            'pagination'         => $pagination,
            'statusLabels'       => Topic::STATUS_LABELS,
            'typeLabels'         => Topic::TYPE_LABELS,
            'statusBadges'       => Topic::STATUS_BADGES,
            'typeBadges'         => Topic::TYPE_BADGES,
            'isAdmin'  => $isAdmin,
            'currentUserId'      => $userId,
            'currentUserRoles'   => $userRoles,
            'success'            => AuthController::pullFlash('success'),
            'error'              => AuthController::pullFlash('error'),
            'csrfToken'          => AuthController::csrfToken(),
        ]);
    }

    /**
     * GET /topics/detail?id={id} - Xem chi tiết đề tài
     */
    public function show(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id <= 0) {
            AuthController::setFlash('error', 'Mã định danh đề tài không hợp lệ.');
            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Mã định danh đề tài không hợp lệ.'], 400);
                return;
            }
            http_response_code(404);
            return;
        }

        $topic = Topic::findById($id);
        if ($topic === null) {
            AuthController::setFlash('error', 'Đề tài không tồn tại trong hệ thống.');
            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Đề tài không tồn tại trong hệ thống.'], 404);
                return;
            }
            http_response_code(404);
            return;
        }

        $userId    = (int)($_SESSION['user_id'] ?? 0);
        $userRoles = AuthController::roles();
        if (!Topic::canView($topic, $userId, $userRoles)) {
            AuthController::setFlash('error', 'Bạn không có quyền xem đề tài này.');
            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Bạn không có quyền xem đề tài này.'], 403);
                return;
            }
            http_response_code(403);
            echo self::escape('Bạn không có quyền xem đề tài này.');
            return;
        }
        $periodRow = InternshipPeriod::findById((int)$topic['period_id']);
        $proposalPeriodOpen = $periodRow && $periodRow['status'] !== InternshipPeriod::STATUS_CLOSED && $periodRow['end_date'] >= date('Y-m-d');
        $canEdit   = Topic::canEdit($topic, $userId, $userRoles);
        $canSubmit = TopicApproval::canSubmit($topic, $userId, $userRoles)
            && $proposalPeriodOpen;
        $isReviewer = TopicApproval::canReview($userRoles);
        $isSelfReview = TopicApproval::isSelfReview($topic, $userId);
        $canReview  = $isReviewer && !$isSelfReview
            && $topic['status'] === Topic::STATUS_PENDING
            && $proposalPeriodOpen;

        // GVHD của đề tài thực tập: chỉ định riêng hoặc người đề xuất nếu là giảng viên.
        $supervisorModel = new \App\Models\TopicSupervisor();
        $supervisorInfo = null;
        if ($topic['type'] === Topic::TYPE_INTERNSHIP) {
            $effective = $supervisorModel->effective($topic);
            $supervisorInfo = [
                'id' => $effective,
                'name' => $effective ? (\App\Models\User::findById($effective)['full_name'] ?? null) : null,
                'needs_assignment' => $supervisorModel->needsAssignedSupervisor($topic),
                'can_manage' => $isReviewer && in_array($topic['status'], [Topic::STATUS_PENDING, Topic::STATUS_APPROVED], true)
                    && ($topic['period_status'] ?? null) !== InternshipPeriod::STATUS_CLOSED,
            ];
        }

        $approvals       = TopicApproval::history((int)$topic['id']);
        $latestApproval  = $approvals[0] ?? null;
        $latestRejection = TopicApproval::latestRejection((int)$topic['id']);

        $projectDetails = [];
        if ($topic['type'] === Topic::TYPE_GRADUATION_PROJECT) {
            $stmt = Database::getConnection()->prepare('SELECT d.fields, u.full_name AS supervisor
                FROM project_topic_details d JOIN users u ON u.id=d.supervisor_id WHERE d.topic_id=?');
            $stmt->execute([$id]);
            $projectDetails = $stmt->fetch() ?: [];
            if ($projectDetails) {
                $projectDetails['fields'] = json_decode($projectDetails['fields'], true, 512, JSON_THROW_ON_ERROR);
            }
        }

        $registration = null;
        if (in_array('student', $userRoles, true)) {
            $reason = \App\Models\TopicWish::registrationTimeReason($periodRow);
            if ($topic['status'] !== Topic::STATUS_APPROVED || $topic['type'] !== ($periodRow['type'] ?? null)) {
                $reason = 'Đề tài không còn đủ điều kiện đăng ký.';
            } elseif ($reason === null && $topic['type'] === Topic::TYPE_GRADUATION_PROJECT) {
                $snapshot = (new \App\Services\ProjectMatchingService(Database::getConnection()))->snapshot((int)$topic['period_id']);
                $input = \App\Services\ProjectMatchingService::inputs($snapshot);
                $reason = \App\Services\ProjectMatchingService::registrationBlockReason($snapshot, $input, $userId);
                if ($reason === null && !isset($input['topics'][(int)$topic['id']])) $reason = 'Đề tài không còn đủ điều kiện đăng ký.';
            } elseif ($reason === null) {
                $reason = \App\Models\TopicWish::lockReason($userId, (int)$topic['period_id']);
            }
            $wishes = \App\Models\TopicWish::getByStudentAndPeriod($userId, (int)$topic['period_id']);
            $priority = null;
            foreach ($wishes as $wish) if ((int)$wish['topic_id'] === (int)$topic['id']) $priority = (int)$wish['priority'];
            $full = $priority === null && count($wishes) >= 3;
            $registration = ['reason'=>$reason, 'label'=>$priority !== null ? 'Đã đăng ký · NV'.$priority : ($full ? 'Quản lý ba nguyện vọng đã chọn' : 'Thêm nguyện vọng'),
                'href'=>($topic['type'] === Topic::TYPE_GRADUATION_PROJECT ? '/project-matching?mode=student&period_id=' : '/wishes/create?period_id=') . (int)$topic['period_id'],
                'limit'=>$full];
        }
        $this->respond('topics/show', [
            'registration' => $registration,
            'projectDetails'  => $projectDetails,
            'topic'           => $topic,
            'canEdit'         => $canEdit,
            'canSubmit'       => $canSubmit,
            'canReview'       => $canReview,
            'isSelfReview'    => $isSelfReview,
            'supervisorInfo'  => $supervisorInfo,
            'needsSupervisorOnApprove' => $supervisorInfo !== null && $supervisorInfo['needs_assignment'] && $supervisorInfo['id'] === null,
            'lecturers'       => $isReviewer && $supervisorInfo !== null ? \App\Models\User::all('lecturer', null, 1) : [],
            'isReviewer'      => $isReviewer,
            'approvals'       => $approvals,
            'latestApproval'  => $latestApproval,
            'latestRejection' => $latestRejection,
            'decisionLabels'  => TopicApproval::DECISION_LABELS,
            'statusLabels'    => Topic::STATUS_LABELS,
            'typeLabels'      => Topic::TYPE_LABELS,
            'statusBadges'    => Topic::STATUS_BADGES,
            'typeBadges'      => Topic::TYPE_BADGES,
            'success'         => AuthController::pullFlash('success'),
            'error'           => AuthController::pullFlash('error'),
            'csrfToken'       => AuthController::csrfToken(),
        ]);
    }

    /**
     * GET /topics/create - Hiển thị form đề xuất/thêm đề tài mới
     */
    public function create(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        AuthController::requireRole('lecturer', 'enterprise');

        $old    = $_SESSION['topic_old'] ?? [];
        $errors = $_SESSION['topic_errors'] ?? [];
        unset($_SESSION['topic_old'], $_SESSION['topic_errors']);

        // Lấy danh sách các đợt đang mở (active) hoặc bản nháp (nếu admin)
        $userRoles = AuthController::roles();
        $isEnterpriseOnly = in_array('enterprise', $userRoles, true) && !in_array('lecturer', $userRoles, true);

        $periods = InternshipPeriod::visibleTo(AuthController::roles(), ['status' => InternshipPeriod::STATUS_ACTIVE]);
        if (AuthController::hasRole('admin')) {
            $periods = InternshipPeriod::visibleTo(AuthController::roles());
        }
        $periods = array_values(array_filter($periods, static fn(array $p): bool =>
            $p['status'] !== InternshipPeriod::STATUS_CLOSED && $p['end_date'] >= date('Y-m-d')));
        if ($isEnterpriseOnly) {
            $periods = array_values(array_filter($periods, fn($p) => ($p['type'] ?? '') === InternshipPeriod::TYPE_INTERNSHIP));
            if (empty($old['type'])) {
                $old['type'] = Topic::TYPE_INTERNSHIP;
            }
        }

        // Hỗ trợ pre-fill period_id từ URL nếu có
        if (empty($old['period_id']) && !empty($_GET['period_id'])) {
            $reqPeriodId = filter_var($_GET['period_id'], FILTER_VALIDATE_INT);
            if ($reqPeriodId && $reqPeriodId > 0) {
                $old['period_id'] = $reqPeriodId;
            }
        }

        $this->respond('topics/create', [
            'periods'      => $periods,
            'old'          => $old,
            'errors'       => $errors,
            'statusLabels' => Topic::STATUS_LABELS,
            'typeLabels'   => Topic::TYPE_LABELS,
            'csrfToken'    => AuthController::csrfToken(),
        ]);
    }

    /**
     * POST /topics/create hoặc POST /topics - Xử lý lưu đề tài mới
     */
    public function store(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            AuthController::go('/topics/create');
        }

        AuthController::requireRole('lecturer', 'enterprise');

        if (!AuthController::verifyCsrf()) {
            AuthController::setFlash('error', 'Phiên làm việc hết hạn hoặc token CSRF không hợp lệ. Vui lòng thử lại.');
            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Token CSRF không hợp lệ.'], 403);
                return;
            }
            AuthController::go('/topics/create');
        }

        $userId    = (int)($_SESSION['user_id'] ?? 0);
        $userRoles = AuthController::roles();

        // Lấy và chuẩn hóa dữ liệu gửi lên
        $code        = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
        $name        = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        $description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
        $type        = is_string($_POST['type'] ?? null) ? trim($_POST['type']) : '';
        $periodId    = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $maxStudents = filter_var($_POST['max_students'] ?? null, FILTER_VALIDATE_INT) ?: 1;

        $isEnterpriseOnly = in_array('enterprise', $userRoles, true) && !in_array('lecturer', $userRoles, true);
        if ($isEnterpriseOnly) {
            $type = Topic::TYPE_INTERNSHIP;
        }

        // Người đề xuất mặc định là tài khoản đang đăng nhập
        $proposerId = $userId;


        $data = [
            'code'         => $code,
            'name'         => $name,
            'description'  => $description,
            'type'         => $type,
            'period_id'    => $periodId,
            'proposer_id'  => $proposerId,
            'max_students' => $maxStudents,
            'status'       => Topic::STATUS_DRAFT,
        ];

        // Kiểm tra hợp lệ dữ liệu
        $errors = Topic::validate($data, false);
        if (!empty($errors)) {
            $_SESSION['topic_old']    = $_POST;
            $_SESSION['topic_errors'] = $errors;
            AuthController::setFlash('error', reset($errors));

            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'errors' => $errors], 422);
                return;
            }

            AuthController::go('/topics/create');
        }

        try {
            $newId = Topic::create($data);
            \App\Models\AuditLog::admin('create', 'topic', $newId);
            AuthController::setFlash('success', "Thêm đề tài '{$name}' (Mã: {$code}) thành công.");

            if ($this->wantsJson()) {
                $this->sendJson([
                    'ok'      => true,
                    'message' => "Thêm đề tài '{$name}' thành công.",
                    'id'      => $newId,
                ], 201);
                return;
            }

            AuthController::go('/topics');
        } catch (InvalidArgumentException $e) {
            $_SESSION['topic_old']    = $_POST;
            $_SESSION['topic_errors'] = ['general' => $e->getMessage()];
            AuthController::setFlash('error', $e->getMessage());

            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => $e->getMessage()], 422);
                return;
            }

            AuthController::go('/topics/create');
        } catch (Throwable $e) {
            error_log('TopicController store error: ' . $e->getMessage());
            AuthController::setFlash('error', 'Lỗi hệ thống khi lưu đề tài. Vui lòng thử lại sau.');

            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Lỗi hệ thống khi lưu đề tài.'], 500);
                return;
            }

            AuthController::go('/topics/create');
        }
    }

    /**
     * GET /topics/edit?id={id} - Hiển thị form chỉnh sửa đề tài
     */
    public function edit(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id <= 0) {
            AuthController::setFlash('error', 'Mã định danh đề tài không hợp lệ.');
            AuthController::go('/topics');
        }

        $topic = Topic::findById($id);
        if ($topic === null) {
            AuthController::setFlash('error', 'Đề tài không tồn tại trong hệ thống.');
            AuthController::go('/topics');
        }

        $userId    = (int)($_SESSION['user_id'] ?? 0);
        $userRoles = AuthController::roles();

        // Kiểm tra quyền chỉnh sửa
        if (!Topic::canEdit($topic, $userId, $userRoles)) {
            AuthController::setFlash('error', 'Bạn không có quyền chỉnh sửa đề tài này hoặc đề tài đã được duyệt.');
            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Bạn không có quyền chỉnh sửa đề tài này.'], 403);
                return;
            }
            AuthController::go('/topics');
        }

        $old    = $_SESSION['topic_old'] ?? [];
        $errors = $_SESSION['topic_errors'] ?? [];
        unset($_SESSION['topic_old'], $_SESSION['topic_errors']);

        $periods = InternshipPeriod::visibleTo(AuthController::roles());

        $this->respond('topics/edit', [
            'topic'        => $topic,
            'periods'      => $periods,
            'old'          => $old,
            'errors'       => $errors,
            'statusLabels' => Topic::STATUS_LABELS,
            'typeLabels'   => Topic::TYPE_LABELS,
            'csrfToken'    => AuthController::csrfToken(),
        ]);
    }

    /**
     * POST /topics/update hoặc POST /topics/edit - Cập nhật đề tài
     */
    public function update(): void
    {
        AuthController::startSession();
        AuthController::requireLogin();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            AuthController::go('/topics');
        }

        if (!AuthController::verifyCsrf()) {
            AuthController::setFlash('error', 'Phiên làm việc hết hạn hoặc token CSRF không hợp lệ. Vui lòng thử lại.');
            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Token CSRF không hợp lệ.'], 403);
                return;
            }
            AuthController::go('/topics');
        }

        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id <= 0) {
            AuthController::setFlash('error', 'Mã định danh đề tài không hợp lệ.');
            AuthController::go('/topics');
        }

        $topic = Topic::findById($id);
        if ($topic === null) {
            AuthController::setFlash('error', 'Đề tài không tồn tại trong hệ thống.');
            AuthController::go('/topics');
        }

        $userId    = (int)($_SESSION['user_id'] ?? 0);
        $userRoles = AuthController::roles();

        // Kiểm tra quyền chỉnh sửa
        if (!Topic::canEdit($topic, $userId, $userRoles)) {
            AuthController::setFlash('error', 'Bạn không có quyền chỉnh sửa đề tài này hoặc đề tài đã được duyệt.');
            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Bạn không có quyền chỉnh sửa đề tài này.'], 403);
                return;
            }
            http_response_code(403);
            return;
        }

        $code        = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : $topic['code'];
        $name        = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : $topic['name'];
        $description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
        $type = is_string($_POST['type'] ?? null) ? trim($_POST['type']) : $topic['type'];
        if (!in_array('lecturer', $userRoles, true)) {
            $type = Topic::TYPE_INTERNSHIP;
        }
        $periodId    = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT) ?: (int)$topic['period_id'];
        $maxStudents = filter_var($_POST['max_students'] ?? null, FILTER_VALIDATE_INT) ?: (int)$topic['max_students'];
        
        $data = [
            'code'         => $code,
            'name'         => $name,
            'description'  => $description,
            'type'         => $type,
            'period_id'    => $periodId,
            'max_students' => $maxStudents,
            'status'       => $topic['status'],
        ];

        $errors = Topic::validate($data, true, $id);
        if (!empty($errors)) {
            $_SESSION['topic_old']    = $_POST;
            $_SESSION['topic_errors'] = $errors;
            AuthController::setFlash('error', reset($errors));

            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'errors' => $errors], 422);
                return;
            }

            AuthController::go("/topics/edit?id={$id}");
        }

        try {
            $operationResult = Topic::update($id, $data);
            \App\Models\AuditLog::admin('update', 'topic', $id, $operationResult);
            AuthController::setFlash('success', "Cập nhật đề tài '{$name}' thành công.");

            if ($this->wantsJson()) {
                $this->sendJson([
                    'ok'      => true,
                    'message' => "Cập nhật đề tài '{$name}' thành công.",
                    'id'      => $id,
                ]);
                return;
            }

            AuthController::go('/topics');
        } catch (InvalidArgumentException $e) {
            $_SESSION['topic_old']    = $_POST;
            $_SESSION['topic_errors'] = ['general' => $e->getMessage()];
            AuthController::setFlash('error', $e->getMessage());

            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => $e->getMessage()], 422);
                return;
            }

            AuthController::go("/topics/edit?id={$id}");
        } catch (Throwable $e) {
            error_log('TopicController update error: ' . $e->getMessage());
            AuthController::setFlash('error', 'Lỗi hệ thống khi cập nhật đề tài. Vui lòng thử lại sau.');

            if ($this->wantsJson()) {
                $this->sendJson(['ok' => false, 'error' => 'Lỗi hệ thống khi cập nhật đề tài.'], 500);
                return;
            }

            AuthController::go("/topics/edit?id={$id}");
        }
    }

    /**
     * Render View nếu tệp view đã tồn tại; nếu View chưa được tạo (Frontend đang làm song song),
     * tự động trả về phản hồi JSON để Backend có thể kiểm thử độc lập 100%.
     */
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

    /**
     * Kiểm tra client có yêu cầu JSON (API/AJAX) không
     */
    private function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xReq   = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

        return str_contains($accept, 'application/json') || strtolower($xReq) === 'xmlhttprequest';
    }

    /**
     * Xuất dữ liệu JSON có định dạng UTF-8
     */
    private function sendJson(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
