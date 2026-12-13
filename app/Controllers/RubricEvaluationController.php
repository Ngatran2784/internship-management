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
    public function showSupervisor(): void
    {
        AuthController::requireRole('lecturer');
        $assignmentId = $this->positiveId($_GET['assignment_id'] ?? null);
        $this->renderSupervisor($assignmentId);
    }

    public function saveSupervisor(): void
    {
        AuthController::requireRole('lecturer');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }

        $assignmentId = $this->positiveId($_POST['assignment_id'] ?? null);
        $rubricId = $this->positiveId($_POST['rubric_id'] ?? null);
        $scores = $_POST['scores'] ?? null;
        $comments = $_POST['criterion_comments'] ?? [];
        if (!$assignmentId || !$rubricId || !is_array($scores) || !is_array($comments)) {
            http_response_code(422);
            echo 'Dữ liệu phiếu chấm không hợp lệ.';
            return;
        }

        try {
            $saved = $this->model()->saveSupervisor(
                $assignmentId, (int)AuthController::id(), $rubricId, $scores,
                $_POST['general_comment'] ?? null, $comments
            );
            if (!$saved) {
                http_response_code(404);
                return;
            }
        } catch (DomainException $exception) {
            http_response_code(422);
            $this->renderSupervisor($assignmentId, $exception->getMessage());
            return;
        }
        AuthController::setFlash('success', 'Đã lưu phiếu chấm hướng dẫn.');
        $this->redirect('/rubrics/supervisor?assignment_id=' . $assignmentId);
    }

    private function renderSupervisor(int $assignmentId, ?string $error = null): void
    {
        try {
            $form = $this->model()->supervisorForm($assignmentId, (int)AuthController::id());
        } catch (DomainException $exception) {
            http_response_code(422);
            $form = [];
            $error ??= $exception->getMessage();
        }
        if ($form === null) {
            http_response_code(404);
            return;
        }
        $this->render('rubrics/supervisor', $form + [
            'error' => $error,
            'success' => AuthController::pullFlash('success'),
            'csrf' => AuthController::csrfToken(),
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
            'lockAction' => '/rubrics/results/lock',
            'publishAction' => '/rubrics/results/publish',
            'supervisorEditPath' => '/rubrics/supervisor',
            'reviewerEditPath' => '/rubrics/reviewer',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function lockResult(): void
    {
        AuthController::requireRole('admin', 'department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        $assignmentId = $this->positiveId($_POST['assignment_id'] ?? null);
        try {
            $this->model()->lockResult($assignmentId, (int)AuthController::id());
            AuthController::setFlash('success', 'Đã khóa điểm GVHD và GVPB.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/rubrics/results');
    }

    public function publishResult(): void
    {
        AuthController::requireRole('admin', 'department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        $assignmentId = $this->positiveId($_POST['assignment_id'] ?? null);
        try {
            $this->model()->publishResult($assignmentId);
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

    public function showReviewer(): void
    {
        AuthController::requireRole('lecturer');
        $this->renderReviewer($this->positiveId($_GET['assignment_id'] ?? null));
    }

    public function saveReviewer(): void
    {
        AuthController::requireRole('lecturer');
        $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
        $id = $this->positiveId($_POST['assignment_id'] ?? null);
        $rubric = $this->positiveId($_POST['rubric_id'] ?? null);
        $scores = $_POST['scores'] ?? null;
        $comments = $_POST['criterion_comments'] ?? [];
        $status = 200;
        $message = 'Đã lưu phiếu chấm phản biện.';
        if (!AuthController::verifyCsrf()) {
            $status = 403;
            $message = 'CSRF không hợp lệ.';
        } elseif (!$id || !$rubric || !is_array($scores) || !is_array($comments)) {
            $status = 422;
            $message = 'Dữ liệu phiếu chấm không hợp lệ.';
        } else {
            try {
                if (!$this->model()->saveReviewer($id, (int)AuthController::id(), $rubric, $scores,
                    $_POST['general_comment'] ?? null, $comments)) {
                    $status = 404;
                    $message = 'Không tìm thấy hồ sơ được phân công.';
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
            $this->renderReviewer($id, $message);
            return;
        }
        AuthController::setFlash('success', $message);
        $this->redirect('/rubrics/reviewer?assignment_id=' . $id);
    }

    private function renderReviewer(int $id, ?string $error = null): void
    {
        $error ??= AuthController::pullFlash('error');
        try {
            $form = $this->model()->reviewerForm($id, (int)AuthController::id());
        } catch (DomainException $exception) {
            http_response_code(422);
            $form = [];
            $error = $exception->getMessage();
        }
        if ($form === null) {
            http_response_code(404);
            return;
        }
        $this->render('rubrics/reviewer', $form + [
            'error' => $error,
            'success' => AuthController::pullFlash('success'),
            'csrf' => AuthController::csrfToken(),
            'actionPath' => '/rubrics/reviewer',
            'backPath' => '/rubrics/reviewer-dossiers',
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
