<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Enterprise;
use App\Models\InternshipPosition;
use DomainException;

final class EnterpriseController extends Controller
{
    public function index(): void
    {
        $this->requireManager();
        $filters = [
            'keyword' => is_string($_GET['keyword'] ?? null) ? trim($_GET['keyword']) : '',
            'status' => is_string($_GET['status'] ?? null) ? $_GET['status'] : '',
        ];
        $pager = \App\Core\Pager::slice($this->model()->list($filters));
        $this->render('enterprises/index', [
            'enterprises' => $pager['rows'],
            'pager' => $pager,
            'filters' => $filters,
            'csrf' => AuthController::csrfToken(),
            'canCreate' => true,
            'canEdit' => true,
            'canToggleStatus' => true,
            'listPath' => '/enterprises',
            'createPath' => '/enterprises/create',
            'detailPath' => '/enterprises/detail',
            'editPath' => '/enterprises/edit',
            'statusAction' => '/enterprises/status',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function create(): void
    {
        $this->requireManager();
        $this->renderForm(false);
    }

    public function store(): void
    {
        $this->requireManager();
        if (!$this->checkCsrf()) {
            return;
        }
        try {
            $id = $this->model()->create($_POST, AuthController::id());
            AuthController::setFlash('success', 'Đã tạo hồ sơ doanh nghiệp.');
            $this->redirect('/enterprises/detail?id=' . $id);
        } catch (DomainException $exception) {
            $this->renderForm(false, $exception->getMessage(), $_POST);
        }
    }

    public function edit(): void
    {
        $this->requireManager();
        $id = $this->positiveId($_GET['id'] ?? null);
        $enterprise = $this->model()->find($id);
        if (!$enterprise) {
            http_response_code(404);
            return;
        }
        $this->renderForm(true, null, [], $enterprise);
    }

    public function update(): void
    {
        $this->requireManager();
        if (!$this->checkCsrf()) {
            return;
        }
        $id = $this->positiveId($_POST['id'] ?? null);
        $enterprise = $this->model()->find($id);
        if (!$enterprise) {
            http_response_code(404);
            return;
        }
        try {
            $this->model()->update($id, $_POST);
            AuthController::setFlash('success', 'Đã cập nhật hồ sơ doanh nghiệp.');
            $this->redirect('/enterprises/detail?id=' . $id);
        } catch (DomainException $exception) {
            $this->renderForm(true, $exception->getMessage(), $_POST, $enterprise);
        }
    }

    public function show(): void
    {
        $this->requireManager();
        $id = $this->positiveId($_GET['id'] ?? null);
        $enterprise = $this->model()->find($id);
        if (!$enterprise) {
            http_response_code(404);
        }
        $pdo = Database::getConnection();
        $users = $pdo->prepare(
            "SELECT u.id, u.username, u.full_name
             FROM users u
             JOIN user_roles ur ON ur.user_id = u.id
             JOIN roles r ON r.id = ur.role_id AND r.name = 'enterprise'
             WHERE u.status = 1
               AND NOT EXISTS (
                   SELECT 1 FROM enterprise_representatives er
                   WHERE er.user_id = u.id AND er.status = 'active'
               )
             ORDER BY u.full_name"
        );
        $users->execute();
        $this->render('enterprises/show', [
            'enterprise' => $enterprise,
            'representatives' => $enterprise ? $this->model()->representatives($id, true) : [],
            'positions' => $enterprise ? (new InternshipPosition($pdo))->list(['enterprise_id' => $id]) : [],
            'availableUsers' => $users->fetchAll(\PDO::FETCH_ASSOC),
            'csrf' => AuthController::csrfToken(),
            'canManage' => true,
            'backPath' => '/enterprises',
            'editPath' => '/enterprises/edit',
            'addRepAction' => '/enterprises/representatives/add',
            'endRepAction' => '/enterprises/representatives/end',
            'positionDetailPath' => '/positions/detail',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function setStatus(): void
    {
        $this->requireManager();
        if (!$this->checkCsrf()) {
            return;
        }
        $id = $this->positiveId($_POST['id'] ?? null);
        try {
            $this->model()->setStatus($id, (string)($_POST['status'] ?? ''));
            AuthController::setFlash('success', 'Đã cập nhật trạng thái hợp tác.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/enterprises');
    }

    public function addRepresentative(): void
    {
        $this->requireManager();
        if (!$this->checkCsrf()) {
            return;
        }
        $enterpriseId = $this->positiveId($_POST['enterprise_id'] ?? null);
        try {
            $this->model()->addRepresentative(
                $enterpriseId,
                $this->positiveId($_POST['user_id'] ?? null),
                is_string($_POST['job_title'] ?? null) ? $_POST['job_title'] : null,
                !empty($_POST['is_primary'])
            );
            AuthController::setFlash('success', 'Đã gắn tài khoản đại diện.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/enterprises/detail?id=' . $enterpriseId);
    }

    public function endRepresentative(): void
    {
        $this->requireManager();
        if (!$this->checkCsrf()) {
            return;
        }
        $enterpriseId = $this->positiveId($_POST['enterprise_id'] ?? null);
        $userId = $this->positiveId($_POST['user_id'] ?? null);
        try {
            if (!$this->model()->find($enterpriseId)) {
                throw new DomainException('Không tìm thấy doanh nghiệp.');
            }
            $this->model()->endRepresentative($enterpriseId, $userId);
            AuthController::setFlash('success', 'Đã kết thúc liên kết đại diện.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/enterprises/detail?id=' . $enterpriseId);
    }

    private function renderForm(bool $edit, ?string $error = null, array $old = [], array $enterprise = []): void
    {
        $this->render($edit ? 'enterprises/edit' : 'enterprises/create', [
            'enterprise' => $enterprise,
            'old' => $old,
            'errors' => $error === null ? [] : ['form' => $error],
            'error' => $error,
            'csrf' => AuthController::csrfToken(),
            'canSubmit' => true,
            'actionPath' => $edit ? '/enterprises/update' : '/enterprises/create',
            'backPath' => '/enterprises',
        ]);
    }

    private function model(): Enterprise
    {
        return new Enterprise(Database::getConnection());
    }

    private function requireManager(): void
    {
        AuthController::requireRole('admin', 'department_head');
    }

    private function checkCsrf(): bool
    {
        if (AuthController::verifyCsrf()) {
            return true;
        }
        http_response_code(403);
        echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
        return false;
    }

    private function positiveId(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }
}
