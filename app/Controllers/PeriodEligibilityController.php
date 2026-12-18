<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Pager;
use App\Models\{AuditLog, InternshipPeriod, PeriodEligibility};
use App\Services\{EligibilityEvaluator, XlsxWriter};
use InvalidArgumentException;
use Throwable;

/**
 * Danh sách sinh viên đủ điều kiện của đợt: hệ thống tự xét theo quy định của đợt (Quản trị viên cấu hình),
 * Trưởng bộ môn xem, lọc, xác nhận hàng loạt và xử lý ngoại lệ có lý do. Quản trị viên chỉ xem.
 */
final class PeriodEligibilityController extends Controller
{
    private const SCOPES = ['all', 'eligible', 'ineligible', 'missing_data', 'pending_confirm', 'confirmed', 'drift', 'registered', 'unregistered', 'assigned', 'out_of_scope'];

    public static function filters(array $source): array
    {
        $f = [];
        foreach (['keyword', 'major', 'cohort', 'class', 'scope'] as $k) {
            $f[$k] = is_string($source[$k] ?? null) ? mb_substr(trim($source[$k]), 0, 150) : '';
        }
        if (!in_array($f['scope'], self::SCOPES, true)) {
            $f['scope'] = 'all';
        }
        return $f;
    }

    private function period(): array
    {
        $id = filter_var($_GET['period_id'] ?? ($_POST['period_id'] ?? null), FILTER_VALIDATE_INT) ?: 0;
        if ($id <= 0) {
            $visible = InternshipPeriod::visibleTo(AuthController::roles(), ['status' => InternshipPeriod::STATUS_ACTIVE]);
            $id = (int)($visible[0]['id'] ?? 0);
        }
        $period = $id > 0 ? InternshipPeriod::findById($id) : null;
        if ($period === null) {
            AuthController::setFlash('error', 'Chọn một đợt thực tập/đồ án để xem danh sách đủ điều kiện.');
            AuthController::go(AuthController::hasRole('admin') ? '/periods' : '/dashboard');
        }
        return $period;
    }

    public function index(): void
    {
        AuthController::requireRole('admin', 'department_head');
        $period = $this->period();
        $filters = self::filters($_GET);
        $all = PeriodEligibility::evaluate((int)$period['id']);
        $pager = Pager::slice(PeriodEligibility::evaluate((int)$period['id'], $filters));
        $periods = InternshipPeriod::visibleTo(AuthController::roles());
        $this->render('periods/eligibility', [
            'period' => $period, 'periods' => $periods, 'filters' => $filters, 'pager' => $pager,
            'summary' => PeriodEligibility::summary($all), 'rules' => PeriodEligibility::rules((int)$period['id']),
            'options' => [
                'major' => self::distinct($all, 'major'), 'cohort' => self::distinct($all, 'cohort'), 'class' => self::distinct($all, 'class'),
            ],
            'canConfirm' => AuthController::hasRole('department_head') && $period['status'] !== InternshipPeriod::STATUS_CLOSED,
            'csrfToken' => AuthController::csrfToken(),
            'success' => AuthController::pullFlash('success'), 'error' => AuthController::pullFlash('error'),
        ]);
    }

    private static function distinct(array $rows, string $key): array
    {
        $values = array_values(array_unique(array_filter(array_column($rows, $key))));
        sort($values);
        return $values;
    }

    public function store(): void
    {
        AuthController::requireRole('department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }
        $period = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $actor = (int)AuthController::id();
        try {
            if ($period <= 0 || !InternshipPeriod::findById($period)) {
                throw new InvalidArgumentException('Đợt thực tập/đồ án không tồn tại.');
            }
            $action = $_POST['action'] ?? '';
            $ids = $_POST['student_ids'] ?? [];
            $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0))) : [];
            if ($action === 'confirm_all') {
                $r = PeriodEligibility::confirmEligible($period, null, $actor);
                $message = 'Đã xác nhận ' . $r['confirmed'] . ' sinh viên đủ điều kiện.';
            } elseif ($action === 'confirm_selected') {
                if (!$ids) throw new InvalidArgumentException('Chọn ít nhất một sinh viên.');
                $r = PeriodEligibility::confirmEligible($period, $ids, $actor);
                $message = 'Đã xác nhận ' . $r['confirmed'] . ' sinh viên; ' . $r['skipped'] . ' sinh viên không đủ điều kiện hoặc đã có trong danh sách.';
            } elseif ($action === 'exception') {
                $student = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                PeriodEligibility::confirmException($period, $student, (string)($_POST['reason'] ?? ''), $actor);
                $message = 'Đã xác nhận ngoại lệ và lưu lý do.';
            } elseif ($action === 'remove') {
                if (!$ids) throw new InvalidArgumentException('Chọn ít nhất một sinh viên.');
                $r = PeriodEligibility::change($period, $ids, true);
                $message = 'Đã loại ' . $r['changed'] . ' sinh viên khỏi danh sách.';
            } else {
                throw new InvalidArgumentException('Thao tác danh sách không hợp lệ.');
            }
            AuditLog::event('confirm_eligibility', 'period', $period, true, $message, 'department_head');
            AuthController::setFlash('success', $message);
        } catch (InvalidArgumentException $e) {
            AuthController::setFlash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Period eligibility: ' . $e->getMessage());
            AuthController::setFlash('error', 'Không thể cập nhật danh sách. Vui lòng thử lại.');
        }
        AuthController::go('/periods/eligibility?period_id=' . max(0, $period));
    }

    public function export(): void
    {
        AuthController::requireRole('admin', 'department_head');
        $period = $this->period();
        $labels = [EligibilityEvaluator::ELIGIBLE => 'Đủ điều kiện', EligibilityEvaluator::INELIGIBLE => 'Chưa đủ điều kiện', EligibilityEvaluator::MISSING => 'Thiếu dữ liệu để xét'];
        $rows = [['cells' => ['Mã sinh viên', 'Họ tên', 'Ngành', 'Khóa', 'Lớp', 'Tín chỉ', 'GPA', 'Kết quả xét', 'Lý do', 'Đã xác nhận', 'Lý do ngoại lệ', 'Đã đăng ký', 'Đã phân công'], 'style' => 'header']];
        foreach (PeriodEligibility::evaluate((int)$period['id'], self::filters($_GET)) as $u) {
            $rows[] = ['cells' => [$u['username'], $u['full_name'], $u['major'], $u['cohort'], $u['class'], $u['credits'] === null ? '' : (string)$u['credits'],
                $u['gpa'] === null ? '' : (string)$u['gpa'], $labels[$u['evaluation']] ?? $u['evaluation'], implode(' ', $u['reasons']),
                $u['enrolled'] ? 'Có' : 'Chưa', (string)$u['exception_reason'], $u['registered'] ? 'Có' : 'Chưa', $u['assigned'] ? 'Có' : 'Chưa']];
        }
        $writer = new XlsxWriter();
        $writer->addSheet('Xét điều kiện', $rows, [16, 28, 28, 10, 16, 8, 8, 20, 60, 12, 40, 12, 12]);
        $bytes = $writer->toString();
        header('Content-Type: ' . XlsxWriter::MIME);
        header('Content-Disposition: attachment; filename="eligibility-' . (int)$period['id'] . '.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
    }
}
