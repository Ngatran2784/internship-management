<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AuditLog;
use App\Models\InternshipPeriod;
use App\Models\Rubric;
use App\Models\RubricEvaluation;
use DomainException;

/**
 * Quản lý bộ tiêu chí (Rubric) theo đợt: Trưởng bộ môn soạn/kích hoạt; Quản trị viên chỉ xem.
 * Bộ đã dùng để chấm không sửa được (bảo toàn điểm lịch sử) — tạo phiên bản mới rồi kích hoạt.
 */
final class RubricController extends Controller
{
    public function index(): void
    {
        AuthController::requireRole('admin', 'department_head');
        $periods = InternshipPeriod::visibleTo(AuthController::roles());
        $periodId = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            ?: (int)($periods[0]['id'] ?? 0);
        $period = null;
        foreach ($periods as $p) {
            if ((int)$p['id'] === $periodId) {
                $period = $p;
            }
        }
        $editId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $editing = $editId ? Rubric::find($editId) : null;
        if ($editing && (int)$editing['period_id'] !== $periodId) {
            $editing = null;
        }
        $this->render('rubrics/manage', [
            'periods' => $periods,
            'period' => $period,
            'rubrics' => $period ? Rubric::forPeriod((int)$period['id']) : [],
            'editing' => $editing,
            'canManage' => AuthController::hasRole('department_head'),
            'formTypes' => RubricEvaluation::FORM_TYPES,
            'csrf' => AuthController::csrfToken(),
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    /** POST /rubrics/manage — action: create | save | activate | duplicate | archive. */
    public function manage(): void
    {
        AuthController::requireRole('department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        $periodId = (int)($_POST['period_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $action = (string)($_POST['action'] ?? '');
        $actor = (int)AuthController::id();
        $back = '/rubrics?period_id=' . $periodId;
        try {
            if ($id && (!($rubric = Rubric::find($id)) || (int)$rubric['period_id'] !== $periodId)) {
                throw new DomainException('Bộ tiêu chí không thuộc đợt đã chọn.');
            }
            switch ($action) {
                case 'create':
                    $id = Rubric::create($periodId, (string)($_POST['form_type'] ?? ''), (string)($_POST['name'] ?? ''), (string)($_POST['max_score'] ?? '10'), $actor);
                    $message = 'Đã tạo bộ tiêu chí nháp; hãy nhập tiêu chí và kích hoạt.';
                    break;
                case 'save':
                    Rubric::saveCriteria($id, (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? ''), is_array($_POST['criteria'] ?? null) ? $_POST['criteria'] : []);
                    $message = 'Đã lưu tiêu chí.';
                    break;
                case 'activate':
                    Rubric::activate($id);
                    $message = 'Đã kích hoạt bộ tiêu chí; bộ cũ cùng loại chuyển sang lưu trữ.';
                    break;
                case 'duplicate':
                    $id = Rubric::duplicate($id, $actor);
                    $message = 'Đã tạo phiên bản mới (nháp) từ bộ tiêu chí.';
                    break;
                case 'archive':
                    Rubric::archive($id);
                    $message = 'Đã lưu trữ bộ tiêu chí.';
                    $id = 0;
                    break;
                default:
                    throw new DomainException('Thao tác không hợp lệ.');
            }
            AuditLog::event('rubric', 'rubric', $id ?: null, true, $message, 'department_head');
            AuthController::setFlash('success', $message);
        } catch (DomainException $e) {
            AuthController::setFlash('error', $e->getMessage());
        }
        $this->redirect($back . ($id ? '&id=' . $id : ''));
    }
}
