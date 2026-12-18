<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Enterprise;
use App\Models\InternshipPeriod;
use App\Models\InternshipPosition;
use App\Models\PositionPlacement;
use DomainException;

final class PositionPlacementController extends Controller
{
    public function index(): void
    {
        $this->requireAccess();
        $scope = $this->enterpriseScope();
        $filters = [];
        $periodId = $this->positiveId($_GET['period_id'] ?? null);
        if ($periodId) {
            $filters['period_id'] = $periodId;
        }
        if ($scope !== null) {
            $filters['enterprise_ids'] = $scope;
        }
        $positionFilters = ['status' => 'open'];
        if ($scope !== null) {
            $positionFilters['enterprise_ids'] = $scope;
        }
        $positions = (new InternshipPosition(Database::getConnection()))->list($positionFilters);
        $positionId = $this->positiveId($_GET['position_id'] ?? null);
        $selectedPosition = null;
        if ($positionId) {
            foreach ($positions as $position) {
                if ((int)$position['id'] === $positionId) {
                    $selectedPosition = $position;
                    break;
                }
            }
            if ($selectedPosition === null) {
                $allScoped = (new InternshipPosition(Database::getConnection()))->list(
                    $scope === null ? ['id' => $positionId] : ['id' => $positionId, 'enterprise_ids' => $scope]
                );
                $selectedPosition = $allScoped[0] ?? null;
                if ($selectedPosition === null) {
                    http_response_code(404);
                }
            }
        }

        $placementModel = new PositionPlacement(Database::getConnection());
        $assignable = $selectedPosition
            ? array_values(array_filter(
                $placementModel->assignableForPosition($positionId, $scope !== null),
                static fn(array $assignment): bool => ($assignment['status'] ?? '') === 'published'
            ))
            : [];
        $pager = \App\Core\Pager::slice($placementModel->history($filters));
        $this->render('placements/index', [
            'positions' => $positions,
            'selectedPosition' => $selectedPosition,
            'assignableStudents' => $assignable,
            'history' => $pager['rows'],
            'pager' => $pager,
            'moveTargets' => [],
            'periods' => InternshipPeriod::visibleTo(AuthController::roles(), ['type' => 'internship']),
            'csrf' => AuthController::csrfToken(),
            'canPlace' => true,
            'canManagePlacement' => true,
            'selectPath' => '/placements',
            'placeAction' => '/placements/place',
            'endAction' => '/placements/end',
            'moveAction' => null,
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function place(): void
    {
        $this->requireAccess();
        if (!$this->checkCsrf()) {
            return;
        }
        $positionId = $this->positiveId($_POST['position_id'] ?? null);
        $assignmentId = $this->positiveId($_POST['assignment_id'] ?? null);
        $position = $this->findPositionInScope($positionId);
        if (!$position) {
            http_response_code(404);
            return;
        }
        $enterpriseTopicsOnly = $this->enterpriseScope() !== null;
        $placements = new PositionPlacement(Database::getConnection());
        $eligible = array_filter(
            $placements->assignableForPosition($positionId, $enterpriseTopicsOnly),
            static fn(array $assignment): bool => (int)$assignment['assignment_id'] === $assignmentId
                && ($assignment['status'] ?? '') === 'published'
        );
        if ($assignmentId <= 0 || $eligible === []) {
            AuthController::setFlash('error', $enterpriseTopicsOnly
                ? 'Doanh nghiệp chỉ được tiếp nhận sinh viên đã được nhà trường công bố phân công trong đợt và chưa thuộc vị trí của doanh nghiệp khác.'
                : 'Sinh viên không thuộc danh sách đã công bố đủ điều kiện tiếp nhận.');
            $this->redirect('/placements?position_id=' . $positionId);
        }
        try {
            $placements->place(
                $positionId,
                $assignmentId,
                AuthController::id(),
                is_string($_POST['note'] ?? null) ? $_POST['note'] : null,
                $enterpriseTopicsOnly
            );
            AuthController::setFlash('success', 'Đã tiếp nhận sinh viên vào vị trí thực tập.');
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/placements?position_id=' . $positionId);
    }

    public function end(): void
    {
        $this->requireAccess();
        if (!$this->checkCsrf()) {
            return;
        }
        $placementId = $this->positiveId($_POST['placement_id'] ?? null);
        $status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
        $scope = $this->enterpriseScope();
        $historyFilters = $scope === null ? [] : ['enterprise_ids' => $scope];
        $placement = null;
        foreach ((new PositionPlacement(Database::getConnection()))->history($historyFilters) as $item) {
            if ((int)$item['id'] === $placementId) {
                $placement = $item;
                break;
            }
        }
        if (!$placement) {
            http_response_code(404);
            return;
        }
        if (!in_array($status, ['completed', 'withdrawn'], true)) {
            http_response_code(422);
            echo 'Trạng thái kết thúc không hợp lệ.';
            return;
        }
        try {
            (new PositionPlacement(Database::getConnection()))->end(
                $placementId,
                $status,
                AuthController::id(),
                $status === 'withdrawn' ? 'Sinh viên được rút khỏi vị trí thực tập.' : 'Đã hoàn thành thực tập.'
            );
            AuthController::setFlash(
                'success',
                $status === 'withdrawn' ? 'Đã rút sinh viên khỏi vị trí.' : 'Đã ghi nhận hoàn thành thực tập.'
            );
        } catch (DomainException $exception) {
            AuthController::setFlash('error', $exception->getMessage());
        }
        $this->redirect('/placements');
    }

    private function findPositionInScope(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $filters = ['id' => $id];
        $scope = $this->enterpriseScope();
        if ($scope !== null) {
            $filters['enterprise_ids'] = $scope;
        }
        return (new InternshipPosition(Database::getConnection()))->list($filters)[0] ?? null;
    }

    private function enterpriseScope(): ?array
    {
        if (AuthController::hasRole('admin', 'department_head')) {
            return null;
        }
        return (new Enterprise(Database::getConnection()))
            ->enterpriseIdsForUser((int)AuthController::id());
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
