<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Enterprise;
use App\Models\InternshipPeriod;
use App\Models\InternshipPosition;
use App\Models\PositionPlacement;
use App\Models\Topic;
use DomainException;

final class InternshipPositionController extends Controller
{
    public function index(): void
    {
        $this->requireAccess();
        $filters = [
            'period_id' => $this->positiveId($_GET['period_id'] ?? null),
            'enterprise_id' => $this->positiveId($_GET['enterprise_id'] ?? null),
            'status' => is_string($_GET['status'] ?? null) ? $_GET['status'] : '',
            'keyword' => is_string($_GET['keyword'] ?? null) ? trim($_GET['keyword']) : '',
        ];
        $scope = $this->enterpriseScope();
        $query = $filters;
        if ($scope !== null) {
            $query['enterprise_ids'] = $scope;
        }
        $enterpriseFilter = $scope === null ? [] : ['ids' => $scope];
        $this->render('positions/index', [
            'positions' => $this->model()->list($query),
            'periods' => InternshipPeriod::visibleTo(AuthController::roles(), ['type' => 'internship']),
            'enterprises' => (new Enterprise(Database::getConnection()))->list($enterpriseFilter),
            'filters' => $filters,
            'csrf' => AuthController::csrfToken(),
            'canCreate' => $scope === null || $scope !== [],
            'canManage' => true,
            'listPath' => '/positions',
            'createPath' => '/positions/create',
            'detailPath' => '/positions/detail',
            'editPath' => '/positions/edit',
            'transitionAction' => '/positions/status',
            'placementPath' => '/placements',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function create(): void
    {
        $this->requireAccess();
        $this->renderForm(false);
    }

    public function store(): void
    {
        $this->requireAccess();
        if (!$this->checkCsrf()) {
            return;
        }
        $enterpriseId = $this->positiveId($_POST['enterprise_id'] ?? null);
        if (!$this->inEnterpriseScope($enterpriseId)) {
            http_response_code(403);
            return;
        }
        try {
            $id = $this->model()->create($_POST, AuthController::id());
            AuthController::setFlash('success', 'Đã tạo vị trí thực tập ở trạng thái bản nháp.');
            $this->redirect('/positions/detail?id=' . $id);
        } catch (DomainException $exception) {
            $this->renderForm(false, $exception->getMessage(), $_POST);
        }
    }

    public function show(): void
    {
        $this->requireAccess();
        $id = $this->positiveId($_GET['id'] ?? null);
        $position = $this->findInScope($id);
        if (!$position) {
            http_response_code(404);
        }
        $this->render('positions/show', [
            'position' => $position,
            'placements' => $position ? (new PositionPlacement(Database::getConnection()))
                ->history(['position_id' => $id]) : [],
            'csrf' => AuthController::csrfToken(),
            'canManage' => true,
            'backPath' => '/positions',
            'editPath' => '/positions/edit',
            'placementPath' => '/placements',
            'transitionAction' => '/positions/status',
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function edit(): void
    {
        $this->requireAccess();
        $position = $this->findInScope($this->positiveId($_GET['id'] ?? null));
        if (!$position) {
            http_response_code(404);
            return;
        }
        $this->renderForm(true, null, [], $position);
    }

    public function update(): void
    {
        $this->requireAccess();
        if (!$this->checkCsrf()) {
            return;
        }
        $id = $this->positiveId($_POST['id'] ?? null);
        $position = $this->findInScope($id);
        if (!$position) {
            http_response_code(404);
            return;
        }
        try {
            $this->model()->update($id, $_POST);
            AuthController::setFlash('success', 'Đã cập nhật vị trí thực tập.');
            $this->redirect('/positions/detail?id=' . $id);
        } catch (DomainException $exception) {
            $this->renderForm(true, $exception->getMessage(), $_POST, $position);
        }
    }

    public function setStatus(): void
    {
        $this->requireAccess();
        if (!$this->checkCsrf()) {
            return;
        }
        $id = $this->positiveId($_POST['id'] ?? null);
        if (!$this->findInScope($id)) {
            http_response_code(404);
            return;
        }
        try {
            $to = (string)($_POST['status'] ?? '');
            $this->model()->transition($id, $to, AuthController::hasRole('admin', 'department_head'));
            \App\Models\AuditLog::event('position_status', 'position', $id, true, 'Chuyển vị trí sang ' . $to . '.');
            if ($to === 'open' && AuthController::hasRole('admin', 'department_head')) {
                \App\Models\Notification::send(\App\Models\Notification::representativesOfPosition($id), 'position_opened',
                    'Nhà trường đã duyệt và mở tiếp nhận vị trí thực tập', null, '/positions/detail?id=' . $id);
            }
            AuthController::setFlash('success', 'Đã cập nhật trạng thái vị trí.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/positions/detail?id=' . $id);
    }

    private function renderForm(bool $edit, ?string $error = null, array $old = [], array $position = []): void
    {
        $pdo = Database::getConnection();
        $scope = $this->enterpriseScope();
        $enterpriseFilters = ['status' => 'active'];
        if ($scope !== null) {
            $enterpriseFilters['ids'] = $scope;
        }
        $enterprises = (new Enterprise($pdo))->list($enterpriseFilters);
        if ($edit && $position && !in_array((int)$position['enterprise_id'], array_map('intval', array_column($enterprises, 'id')), true)) {
            $current = (new Enterprise($pdo))->find((int)$position['enterprise_id']);
            if ($current) {
                $enterprises[] = $current;
            }
        }
        $periods = InternshipPeriod::visibleTo(AuthController::roles(), ['type' => 'internship']);
        if ($edit && $position) {
            $topics = Topic::all(['type' => 'internship', 'status' => 'approved', 'period_id' => (int)$position['period_id']]);
            $mentors = (new Enterprise($pdo))->representatives((int)$position['enterprise_id']);
        } else {
            // Form tạo mới: nạp đề tài của các đợt thực tập và đại diện của các doanh nghiệp được chọn;
            // giao diện lọc theo đợt/doanh nghiệp đang chọn, backend vẫn kiểm tra lại khi lưu.
            $periodIds = array_map('intval', array_column($periods, 'id'));
            $topics = array_values(array_filter(
                Topic::all(['type' => 'internship', 'status' => 'approved']),
                static fn (array $topic): bool => in_array((int)$topic['period_id'], $periodIds, true)
            ));
            $mentors = [];
            foreach ($enterprises as $enterprise) {
                array_push($mentors, ...(new Enterprise($pdo))->representatives((int)$enterprise['id']));
            }
        }

        $this->render($edit ? 'positions/edit' : 'positions/create', [
            'position' => $position,
            'old' => $old,
            'errors' => $error === null ? [] : ['form' => $error],
            'error' => $error,
            'enterprises' => $enterprises,
            'periods' => $periods,
            'topics' => $topics,
            'mentors' => $mentors,
            'csrf' => AuthController::csrfToken(),
            'canSubmit' => true,
            'actionPath' => $edit ? '/positions/update' : '/positions/create',
            'backPath' => '/positions',
        ]);
    }

    private function model(): InternshipPosition
    {
        return new InternshipPosition(Database::getConnection());
    }

    private function findInScope(int $id): ?array
    {
        $scope = $this->enterpriseScope();
        $position = $this->model()->find($id);
        if (!$position || ($scope !== null && !in_array((int)$position['enterprise_id'], $scope, true))) {
            return null;
        }
        return $position;
    }

    private function enterpriseScope(): ?array
    {
        if (AuthController::hasRole('admin', 'department_head')) {
            return null;
        }
        return (new Enterprise(Database::getConnection()))
            ->enterpriseIdsForUser((int)AuthController::id());
    }

    private function inEnterpriseScope(int $enterpriseId): bool
    {
        $scope = $this->enterpriseScope();
        return $enterpriseId > 0 && ($scope === null || in_array($enterpriseId, $scope, true));
    }

    private function requireAccess(): void
    {
        AuthController::requireRole('admin', 'department_head', 'enterprise');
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
