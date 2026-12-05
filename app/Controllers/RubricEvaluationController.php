<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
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

    private function model(): RubricEvaluation
    {
        return new RubricEvaluation(Database::getConnection());
    }

    private function positiveId(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }
}
