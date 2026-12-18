<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\AuditLog;
use App\Models\PositionApplication;
use DomainException;

/**
 * Ứng tuyển vị trí thực tập.
 *  - Sinh viên: xem vị trí đang tiếp nhận trong đợt mình đã được phân công, ứng tuyển, rút đơn.
 *  - Đại diện doanh nghiệp: xét đơn vào vị trí của doanh nghiệp mình (tiếp nhận / từ chối có lý do).
 *  - Quản trị viên, Trưởng bộ môn: chỉ theo dõi (không tiếp nhận thay doanh nghiệp qua đơn).
 */
final class PositionApplicationController extends Controller
{
    public function index(): void
    {
        AuthController::requireRole('student', 'enterprise', 'admin', 'department_head');
        $model = $this->model();
        $userId = (int)AuthController::id();
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $isStudent = AuthController::hasRole('student');
        $isEnterprise = AuthController::hasRole('enterprise');
        $isSchool = AuthController::hasRole('admin', 'department_head');
        $mode = (string)($_GET['mode'] ?? '');
        if (!in_array($mode, ['student', 'enterprise', 'school'], true)) {
            $mode = $isEnterprise ? 'enterprise' : ($isStudent ? 'student' : 'school');
        }
        if (($mode === 'student' && !$isStudent) || ($mode === 'enterprise' && !$isEnterprise) || ($mode === 'school' && !$isSchool)) {
            http_response_code(403);
            return;
        }
        $filters = ['status' => $status];
        if ($mode === 'student') {
            $filters['student_id'] = $userId;
        } elseif ($mode === 'enterprise') {
            $filters['enterprise_user'] = $userId;
        }
        $pager = \App\Core\Pager::slice($model->list($filters));
        $this->render('applications/index', [
            'mode' => $mode,
            'applications' => $pager['rows'],
            'pager' => $pager,
            'positions' => $mode === 'student' ? $model->openPositionsForStudent($userId) : [],
            'status' => $status,
            'csrf' => AuthController::csrfToken(),
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function apply(): void
    {
        AuthController::requireRole('student');
        if (!$this->csrf()) {
            return;
        }
        try {
            $id = $this->model()->apply((int)AuthController::id(), (int)($_POST['position_id'] ?? 0), is_string($_POST['motivation'] ?? null) ? $_POST['motivation'] : null);
            AuditLog::event('apply', 'application', $id, true, 'Ứng tuyển vị trí thực tập.', 'student');
            \App\Models\Notification::send(\App\Models\Notification::representativesOfPosition((int)($_POST['position_id'] ?? 0)), 'application_new',
                'Có đơn ứng tuyển mới vào vị trí thực tập', null, '/applications?mode=enterprise&status=pending');
            AuthController::setFlash('success', 'Đã gửi đơn ứng tuyển; doanh nghiệp sẽ xét và phản hồi.');
        } catch (DomainException $e) {
            AuthController::setFlash('error', $e->getMessage());
        }
        $this->redirect('/applications?mode=student');
    }

    public function withdraw(): void
    {
        AuthController::requireRole('student');
        if (!$this->csrf()) {
            return;
        }
        try {
            $this->model()->withdraw((int)($_POST['id'] ?? 0), (int)AuthController::id());
            AuthController::setFlash('success', 'Đã rút đơn ứng tuyển.');
        } catch (DomainException $e) {
            AuthController::setFlash('error', $e->getMessage());
        }
        $this->redirect('/applications?mode=student');
    }

    public function decide(): void
    {
        AuthController::requireRole('enterprise');
        if (!$this->csrf()) {
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $accept = ($_POST['decision'] ?? '') === 'accept';
        try {
            $this->model()->decide($id, (int)AuthController::id(), $accept, is_string($_POST['note'] ?? null) ? $_POST['note'] : null);
            AuditLog::event('application', 'application', $id, true, $accept ? 'Tiếp nhận sinh viên từ đơn ứng tuyển.' : 'Từ chối đơn ứng tuyển.', 'enterprise');
            $student = Database::getConnection()->prepare('SELECT student_id FROM position_applications WHERE id = ?');
            $student->execute([$id]);
            \App\Models\Notification::send([(int)$student->fetchColumn()], 'application_decided',
                $accept ? 'Doanh nghiệp đã tiếp nhận bạn vào vị trí thực tập' : 'Đơn ứng tuyển của bạn bị từ chối', null, '/applications?mode=student');
            AuthController::setFlash('success', $accept ? 'Đã tiếp nhận sinh viên vào vị trí.' : 'Đã từ chối đơn ứng tuyển.');
        } catch (DomainException $e) {
            AuthController::setFlash('error', $e->getMessage());
        }
        $this->redirect('/applications?mode=enterprise');
    }

    private function csrf(): bool
    {
        if (AuthController::verifyCsrf()) {
            return true;
        }
        http_response_code(403);
        echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
        return false;
    }

    private function model(): PositionApplication
    {
        return new PositionApplication(Database::getConnection());
    }
}
