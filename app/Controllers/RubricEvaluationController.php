<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\InternshipPeriod;
use App\Models\RubricEvaluation;
use DomainException;

final class RubricEvaluationController extends Controller
{
    /** Cấu hình hiển thị của ba loại phiếu: vai trò được chấm, đường dẫn, view và trang quay lại. */
    private const FORMS = [
        'supervisor' => ['role' => 'lecturer', 'path' => '/rubrics/supervisor', 'view' => 'rubrics/supervisor', 'back' => '/assignments/my-students', 'label' => 'phiếu chấm hướng dẫn'],
        'reviewer' => ['role' => 'lecturer', 'path' => '/rubrics/reviewer', 'view' => 'rubrics/reviewer', 'back' => '/rubrics/reviewer-dossiers', 'label' => 'phiếu chấm phản biện'],
        'enterprise' => ['role' => 'enterprise', 'path' => '/rubrics/enterprise', 'view' => 'rubrics/enterprise', 'back' => '/assignments/enterprise-students', 'label' => 'phiếu đánh giá thực tập'],
    ];

    public function showSupervisor(): void
    {
        $this->showForm('supervisor');
    }

    public function saveSupervisor(): void
    {
        $this->saveForm('supervisor');
    }

    public function showReviewer(): void
    {
        $this->showForm('reviewer');
    }

    public function saveReviewer(): void
    {
        $this->saveForm('reviewer');
    }

    public function showEnterprise(): void
    {
        $this->showForm('enterprise');
    }

    public function saveEnterprise(): void
    {
        $this->saveForm('enterprise');
    }

    private function showForm(string $type): void
    {
        AuthController::requireRole(self::FORMS[$type]['role']);
        $this->renderForm($type, $this->positiveId($_GET['assignment_id'] ?? null));
    }

    /** Lưu nháp (action=draft) hoặc hoàn thành (mặc định). Trả JSON nếu client yêu cầu. */
    private function saveForm(string $type): void
    {
        $meta = self::FORMS[$type];
        AuthController::requireRole($meta['role']);
        $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
        $id = $this->positiveId($_POST['assignment_id'] ?? null);
        $rubric = $this->positiveId($_POST['rubric_id'] ?? null);
        $scores = $_POST['scores'] ?? null;
        $comments = $_POST['criterion_comments'] ?? [];
        $complete = ($_POST['action'] ?? 'complete') !== 'draft';
        $status = 200;
        $message = $complete ? 'Đã hoàn thành ' . $meta['label'] . '; chờ Trưởng bộ môn khóa điểm.' : 'Đã lưu nháp ' . $meta['label'] . '.';
        if (!AuthController::verifyCsrf()) {
            $status = 403;
            $message = 'CSRF không hợp lệ.';
        } elseif (!$id || !$rubric || !is_array($scores) || !is_array($comments)) {
            $status = 422;
            $message = 'Dữ liệu phiếu chấm không hợp lệ.';
        } else {
            try {
                if (!$this->model()->save($type, $id, (int)AuthController::id(), $rubric, $scores, $_POST['general_comment'] ?? null, $comments, $complete)) {
                    $status = 404;
                    $message = 'Không tìm thấy hồ sơ được phân công.';
                } else {
                    \App\Models\AuditLog::event($complete ? 'submit' : 'update', 'rubric_evaluation', $id, true, ucfirst($message));
                }
            } catch (DomainException $exception) {
                $status = 422;
                $message = $exception->getMessage();
            }
        }
        if ($json) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => $status === 200, $status === 200 ? 'message' : 'error' => $message], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (in_array($status, [403, 404], true) || !$id) {
            http_response_code($status);
            echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
            return;
        }
        if ($status !== 200) {
            // Hiển thị lại phiếu ngay trong yêu cầu POST để giữ điểm và nhận xét vừa nhập.
            http_response_code($status);
            $this->renderForm($type, $id, $message);
            return;
        }
        AuthController::setFlash('success', $message);
        $this->redirect($meta['path'] . '?assignment_id=' . $id);
    }

    private function renderForm(string $type, int $id, ?string $error = null): void
    {
        $meta = self::FORMS[$type];
        $error ??= AuthController::pullFlash('error');
        try {
            $form = $this->model()->form($type, $id, (int)AuthController::id());
        } catch (DomainException $exception) {
            http_response_code(422);
            $form = [];
            $error = $exception->getMessage();
        }
        if ($form === null) {
            http_response_code(404);
            echo 'Không tìm thấy hồ sơ thuộc phạm vi chấm của bạn.';
            return;
        }
        $this->render($meta['view'], $form + [
            'error' => $error,
            'success' => AuthController::pullFlash('success'),
            'csrf' => AuthController::csrfToken(),
            'actionPath' => $meta['path'],
            'backPath' => $meta['back'],
        ]);
    }

    public function reviewerDossiers(): void
    {
        AuthController::requireRole('lecturer');

        $filters = [
            'period_id' => $this->positiveId(
                $_GET['period_id'] ?? null
            ),
            'status' => is_string($_GET['status'] ?? null)
                ? $_GET['status'] : '',
            'keyword' => is_string($_GET['keyword'] ?? null)
                ? trim($_GET['keyword']) : '',
        ];

        $page = max(1, $this->positiveId(
            $_GET['page'] ?? null
        ));

        $data = $this->model()->reviewerDossiers(
            (int)AuthController::id(),
            $filters,
            $page
        );

        $this->render('rubrics/reviewer_dossiers', $data + [
            'filters' => $filters,
            'listPath' => '/rubrics/reviewer-dossiers',
            'detailPath' => '/rubrics/reviewer-dossier',
            'evaluatePath' => '/rubrics/reviewer',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function reviewerDossier(): void
    {
        AuthController::requireRole('lecturer');

        $id = $this->positiveId(
            $_GET['assignment_id'] ?? null
        );

        $data = $this->model()->reviewerDossier(
            $id,
            (int)AuthController::id()
        );

        if (!$data) {
            http_response_code(404);
            echo 'Không tìm thấy hồ sơ được phân công.';
            return;
        }

        $this->render('rubrics/reviewer_dossier_detail', $data + [
            'evaluateUrl' => '/rubrics/reviewer?assignment_id=' . $id,
            'backPath' => '/rubrics/reviewer-dossiers',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function results(): void
    {
        AuthController::requireRole('admin', 'department_head');
        $filters = [
            'period_id' => $this->positiveId($_GET['period_id'] ?? null),
            'keyword' => is_string($_GET['keyword'] ?? null) ? trim($_GET['keyword']) : '',
        ];
        $userId = (int)AuthController::id();
        $results = $this->model()->results($filters);
        foreach ($results as &$result) {
            $result['can_edit_supervisor'] = AuthController::hasRole('lecturer')
                && (int)($result['supervisor_evaluator_actual'] ?? 0) === $userId
                && in_array($result['supervisor_status'] ?? null, ['draft', 'submitted'], true);
            $result['can_edit_reviewer'] = AuthController::hasRole('lecturer')
                && (int)($result['reviewer_evaluator_id'] ?? 0) === $userId
                && in_array($result['reviewer_status'] ?? null, ['draft', 'submitted'], true);
        }
        unset($result);

        $pager = \App\Core\Pager::slice($results);
        $this->render('rubrics/results', [
            'results' => $pager['rows'],
            'pager' => $pager,
            'periods' => InternshipPeriod::visibleTo(AuthController::roles()),
            'filters' => $filters,
            'csrf' => AuthController::csrfToken(),
            'filterPath' => '/rubrics/results',
            // Quản trị viên chỉ xem; chỉ Trưởng bộ môn được khóa và công bố.
            'lockAction' => AuthController::hasRole('department_head') ? '/rubrics/results/lock' : null,
            'publishAction' => AuthController::hasRole('department_head') ? '/rubrics/results/publish' : null,
            'supervisorEditPath' => '/rubrics/supervisor',
            'reviewerEditPath' => '/rubrics/reviewer',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function lockResult(): void
    {
        // Khóa/công bố điểm là nghiệp vụ của Trưởng bộ môn; Quản trị viên chỉ xem.
        AuthController::requireRole('department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        $assignmentId = $this->positiveId($_POST['assignment_id'] ?? null);
        try {
            $this->model()->lockResult($assignmentId, (int)AuthController::id());
            \App\Models\AuditLog::event('lock', 'assignment', $assignmentId, true, 'Khóa điểm hồ sơ.', 'department_head');
            AuthController::setFlash('success', 'Đã khóa các phiếu điểm của hồ sơ.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/rubrics/results');
    }

    public function publishResult(): void
    {
        AuthController::requireRole('department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        $assignmentId = $this->positiveId($_POST['assignment_id'] ?? null);
        try {
            $this->model()->publishResult($assignmentId);
            \App\Models\AuditLog::event('publish_result', 'assignment', $assignmentId, true, 'Công bố kết quả đánh giá.', 'department_head');
            $student = Database::getConnection()->prepare('SELECT student_id FROM topic_assignments WHERE id = ?');
            $student->execute([$assignmentId]);
            \App\Models\Notification::send([(int)$student->fetchColumn()], 'result_published', 'Kết quả đánh giá đã được công bố', null, '/rubrics/student-result');
            AuthController::setFlash('success', 'Đã công bố kết quả đánh giá.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/rubrics/results');
    }

    public function studentResult(): void
    {
        AuthController::requireRole('student');
        $data = $this->model()->studentResult(
            (int)AuthController::id(),
            $this->positiveId($_GET['period_id'] ?? null) ?: null
        );
        $this->render('rubrics/student_result', $data + [
            'filterPath' => '/rubrics/student-result',
            'error' => AuthController::pullFlash('error'),
        ]);
    }

    private function model(): RubricEvaluation
    {
        return new RubricEvaluation(Database::getConnection());
    }

    private function positiveId(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }
}
