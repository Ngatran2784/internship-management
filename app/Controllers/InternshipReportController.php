<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\InternshipPeriod;
use App\Models\InternshipReport;
use App\Models\Milestone;
use App\Models\TopicAssignment;
use App\Services\ReportUploadService;
use InvalidArgumentException;
use Throwable;

class InternshipReportController extends Controller
{
    public function index(): void
    {
        AuthController::requireRole('student', 'lecturer', 'enterprise', 'admin');

        $userId = (int)AuthController::id();
        $reportsById = [];
        $assignment = null;
        $submissionMilestones = [];
        $reviewTasksByRole = [];

        try {
            if (AuthController::hasRole('student')) {
                foreach (InternshipReport::getByStudent($userId) as $report) {
                    $reportsById[(int)$report['id']] = $report;
                }

                $assignment = TopicAssignment::getByStudent($userId, null, true);
                if ($assignment) {
                    foreach (Milestone::getStudentMilestones($userId, (int)$assignment['period_id']) as $milestone) {
                        if (($milestone['status'] ?? '') === Milestone::STATUS_CANCELLED) {
                            continue;
                        }
                        $milestone['report_id'] = !empty($milestone['report_id']) ? (int)$milestone['report_id'] : null;
                        $milestone['report_status'] = $milestone['report_status'] ?? null;
                        $milestone['can_submit'] = empty($milestone['report_id']) || in_array(
                            $milestone['report_status'],
                            [InternshipReport::STATUS_REJECTED, InternshipReport::STATUS_RESUBMIT_REQUIRED],
                            true
                        );
                        $submissionMilestones[] = $milestone;
                    }
                }
            }

            $rank = ['none' => 0, 'reviewed' => 1, 'needed' => 2];
            foreach (['lecturer', 'enterprise', 'admin'] as $role) {
                if (!AuthController::hasRole($role)) {
                    continue;
                }
                // Lecturer/doanh nghiệp: kèm nhiệm vụ nhận xét của CHÍNH tài khoản (không dựa vào nhận xét của người khác).
                $rows = $role === 'admin' ? InternshipReport::getByReviewer($userId, $role) : InternshipReport::reviewTasks($userId, $role);
                if ($role !== 'admin') {
                    $reviewTasksByRole[$role] = $rows; // sidebar dùng lại để đếm "cần nhận xét"
                }
                foreach ($rows as $report) {
                    $id = (int)$report['id'];
                    $task = $report['review_task'] ?? 'none';
                    // reviewTasks đã kiểm tra trạng thái và phạm vi ngay trong truy vấn theo từng vai trò.
                    // Không truy vấn lại EnterpriseAccess cho từng dòng (N+1 với đại diện qua vị trí).
                    $report['review_task'] = max($rank[$task], $rank[$reportsById[$id]['review_task'] ?? 'none']) === $rank[$task]
                        ? $task : $reportsById[$id]['review_task'];
                    $reportsById[$id] = $report;
                }
            }
        } catch (Throwable $e) {
            error_log('InternshipReportController index error: ' . $e->getMessage());
            $this->fail('Không thể tải danh sách báo cáo. Vui lòng thử lại sau.', '/dashboard');
            return;
        }

        $reports = array_values($reportsById);
        usort($reports, static fn(array $a, array $b): int => strcmp((string)$b['submitted_at'], (string)$a['submitted_at']));

        // Tab cho người nhận xét (giảng viên/doanh nghiệp): Tất cả / Cần nhận xét / Đã nhận xét. Chỉ lọc trên danh sách đã giới hạn phạm vi.
        // Cần nhận xét: phiên bản mới nhất chưa được CHÍNH tài khoản nhận xét, thuộc nhiệm vụ (GVHD hoặc doanh nghiệp).
        // Đã nhận xét: tài khoản đã nhận xét và không còn phiên bản mới chờ. Sinh viên nộp bản mới → quay lại "Cần nhận xét".
        $hasReviewTabs = AuthController::hasRole('lecturer', 'enterprise');
        $tab = is_string($_GET['tab'] ?? null) && in_array($_GET['tab'], ['all', 'review', 'reviewed'], true) ? $_GET['tab'] : 'all';
        $periodOptions = [];
        foreach ($reports as $r) {
            $periodOptions[(int)$r['period_id']] = (string)($r['period_name'] ?? ('#' . $r['period_id']));
        }
        $periodFilter = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ($periodFilter && !isset($periodOptions[$periodFilter])) {
            $periodFilter = 0; // Đợt không có báo cáo trong phạm vi: bỏ lọc, không lộ thông tin đợt khác.
        }
        if ($periodFilter) {
            $reports = array_values(array_filter($reports, static fn(array $r): bool => (int)$r['period_id'] === $periodFilter));
        }
        $tabCounts = [
            'all' => count($reports),
            'review' => count(array_filter($reports, static fn(array $r): bool => ($r['review_task'] ?? '') === 'needed')),
            'reviewed' => count(array_filter($reports, static fn(array $r): bool => ($r['review_task'] ?? '') === 'reviewed')),
        ];
        if ($hasReviewTabs && $tab === 'review') {
            $reports = array_values(array_filter($reports, static fn(array $r): bool => ($r['review_task'] ?? '') === 'needed'));
        } elseif ($hasReviewTabs && $tab === 'reviewed') {
            $reports = array_values(array_filter($reports, static fn(array $r): bool => ($r['review_task'] ?? '') === 'reviewed'));
        }

        $pager = \App\Core\Pager::slice($reports);
        $this->render('internship_reports/index', [
            'reports' => $pager['rows'],
            'pager' => $pager,
            'submissionMilestones' => $submissionMilestones,
            'assignment' => $assignment,
            'isStudent' => AuthController::hasRole('student'),
            'hasReviewTabs' => $hasReviewTabs,
            'tab' => $hasReviewTabs ? $tab : 'all',
            'tabCounts' => $tabCounts,
            'periodOptions' => $periodOptions,
            'periodFilter' => $periodFilter,
            // Ở trang danh sách, cờ này chỉ dùng để hiện cột Sinh viên (Admin xem chỉ đọc cũng cần cột này).
            'canReview' => AuthController::hasRole('lecturer', 'enterprise', 'admin'),
            'statusLabels' => InternshipReport::STATUS_LABELS,
            'statusBadges' => InternshipReport::STATUS_BADGES,
            'success' => AuthController::pullFlash('success'),
            'error' => AuthController::pullFlash('error'),
            'reviewTasksByRole' => $reviewTasksByRole,
        ]);
    }

    public function create(): void
    {
        AuthController::requireRole('student');
        $milestone = $this->studentMilestoneFromQuery();
        if (!$milestone) {
            return;
        }

        $studentId = (int)AuthController::id();
        $existing = InternshipReport::getByStudentAndMilestone($studentId, (int)$milestone['id']);
        if ($existing && !in_array(
            $existing['status'],
            [InternshipReport::STATUS_REJECTED, InternshipReport::STATUS_RESUBMIT_REQUIRED],
            true
        )) {
            $this->fail('Báo cáo này hiện không ở trạng thái cho phép nộp lại.', '/internship-reports/detail?id=' . (int)$existing['id']);
            return;
        }

        $this->render('internship_reports/form', [
            'milestone' => $milestone,
            'existingReport' => $existing,
            'oldInput' => $this->oldInput(),
            'error' => AuthController::pullFlash('error'),
            'csrfToken' => AuthController::csrfToken(),
        ]);
    }

    public function submit(): void
    {
        AuthController::requireRole('student');
        if (!$this->checkCsrf('/internship-reports')) {
            return;
        }

        $milestoneId = filter_var($_POST['milestone_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$milestoneId || $milestoneId < 1) {
            $this->fail('Mã mốc tiến độ không hợp lệ.', '/internship-reports', 400);
            return;
        }
        $milestone = $this->studentMilestone((int)$milestoneId);
        if (!$milestone) {
            return;
        }

        $title = trim((string)($_POST['title'] ?? ''));
        $studentNote = trim((string)($_POST['student_note'] ?? ''));
        $errors = [];
        if ($title === '' || mb_strlen($title) > 255) {
            $errors[] = 'Tiêu đề báo cáo là bắt buộc và không được vượt quá 255 ký tự.';
        }
        $file = $_FILES['report_file'] ?? [];
        $fileErrors = ReportUploadService::validateFile($file);
        if ($fileErrors !== []) {
            $errors[] = reset($fileErrors);
        }
        if ($errors !== []) {
            $this->preserveInput();
            $this->fail(implode(' ', $errors), '/internship-reports/create?milestone_id=' . (int)$milestone['id']);
            return;
        }

        $studentId = (int)AuthController::id();
        $existing = InternshipReport::getByStudentAndMilestone($studentId, (int)$milestone['id']);
        if ($existing && !in_array(
            $existing['status'],
            [InternshipReport::STATUS_REJECTED, InternshipReport::STATUS_RESUBMIT_REQUIRED],
            true
        )) {
            $this->fail('Báo cáo này hiện không ở trạng thái cho phép nộp lại.', '/internship-reports/detail?id=' . (int)$existing['id']);
            return;
        }

        $version = $existing ? (int)$existing['current_version'] + 1 : 1;
        $fileInfo = null;
        try {
            $fileInfo = ReportUploadService::processAndStore(
                $file,
                (int)$milestone['period_id'],
                $studentId,
                (int)$milestone['id'],
                $version
            );
            $result = InternshipReport::submit([
                'milestone_id' => (int)$milestone['id'],
                'assignment_id' => (int)$milestone['assignment_id'],
                'student_id' => $studentId,
                'period_id' => (int)$milestone['period_id'],
                'title' => $title,
                'student_note' => $studentNote,
                'expected_version' => $existing ? (int)$existing['current_version'] : 0,
            ], $fileInfo);

            AuthController::setFlash('success', 'Đã nộp báo cáo phiên bản ' . (int)$result['version'] . '.');
            AuthController::go('/internship-reports/detail?id=' . (int)$result['report_id']);
        } catch (InvalidArgumentException $e) {
            $this->removeStoredFile($fileInfo);
            $this->preserveInput();
            $this->fail($e->getMessage(), '/internship-reports/create?milestone_id=' . (int)$milestone['id']);
        } catch (Throwable $e) {
            $this->removeStoredFile($fileInfo);
            error_log('InternshipReportController submit error: ' . $e->getMessage());
            $this->preserveInput();
            $this->fail('Không thể nộp báo cáo. Vui lòng thử lại sau.', '/internship-reports/create?milestone_id=' . (int)$milestone['id']);
        }
    }

    public function show(): void
    {
        AuthController::requireRole('student', 'lecturer', 'enterprise', 'admin');
        $reportId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$reportId || $reportId < 1) {
            $this->fail('Mã báo cáo không hợp lệ.', '/internship-reports', 400);
            return;
        }

        $report = InternshipReport::findById((int)$reportId);
        if (!$report) {
            $this->fail('Báo cáo không tồn tại.', '/internship-reports', 404);
            return;
        }
        if (!$this->canView($report)) {
            $this->fail('Bạn không có quyền xem báo cáo này.', '/internship-reports', 403);
            return;
        }

        $this->render('internship_reports/show', [
            'report' => $report,
            'canResubmit' => AuthController::hasRole('student')
                && (int)$report['student_id'] === (int)AuthController::id()
                && TopicAssignment::getByStudent((int)AuthController::id(), (int)$report['period_id'], true) !== null
                && in_array($report['status'], [InternshipReport::STATUS_REJECTED, InternshipReport::STATUS_RESUBMIT_REQUIRED], true),
            'canReview' => $this->canReview($report)
                && in_array($report['status'], [InternshipReport::STATUS_SUBMITTED, InternshipReport::STATUS_REVIEWING], true),
            'statusLabels' => InternshipReport::STATUS_LABELS,
            'statusBadges' => InternshipReport::STATUS_BADGES,
            'decisionLabels' => \App\Models\ReportReview::DECISION_LABELS,
            // Nhận xét ngay trong trang chi tiết: phiên bản mới nhất + dữ liệu đã nhập khi lỗi.
            'csrfToken' => AuthController::csrfToken(),
            'reviewOldInput' => (array)(AuthController::pullFlashData('old_input') ?: []),
            'decisionBadges' => \App\Models\ReportReview::DECISION_BADGES,
            'success' => AuthController::pullFlash('success'),
            'error' => AuthController::pullFlash('error'),
        ]);
    }

    public function download(): void
    {
        AuthController::requireRole('student', 'lecturer', 'enterprise', 'admin');
        $submissionId = filter_var($_GET['submission_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$submissionId || $submissionId < 1) {
            $this->fail('Mã phiên bản báo cáo không hợp lệ.', '/internship-reports', 400);
            return;
        }

        $submission = InternshipReport::findSubmissionById((int)$submissionId);
        if (!$submission) {
            $this->fail('Tệp báo cáo không tồn tại.', '/internship-reports', 404);
            return;
        }
        if (!$this->canView($submission)) {
            $this->fail('Bạn không có quyền tải tệp báo cáo này.', '/internship-reports', 403);
            return;
        }

        $storageRoot = realpath(dirname(__DIR__, 2) . '/public/uploads/reports');
        $relativePath = str_replace(['\\', "\0"], ['/', ''], (string)$submission['file_path']);
        $missingMessage = 'Tệp đính kèm của lượt nộp này không còn trên máy chủ nên chưa thể tải về. '
            . 'Lịch sử nộp, nhận xét và điểm vẫn được giữ nguyên; vui lòng liên hệ giảng viên hướng dẫn hoặc quản trị viên.';
        $backTo = '/internship-reports/detail?id=' . (int)($submission['report_id'] ?? 0);
        if ($storageRoot === false || !str_starts_with($relativePath, 'uploads/reports/')) {
            $this->fail($missingMessage, $backTo, 302);
            return;
        }
        $filePath = realpath(dirname(__DIR__, 2) . '/public/' . $relativePath);
        if ($filePath === false || !str_starts_with($filePath, $storageRoot . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
            // Tệp mất (dữ liệu mẫu cũ, xóa tay): báo trong giao diện, không trả chuỗi thô hay lỗi 500.
            $this->fail($missingMessage, $backTo, 302);
            return;
        }

        $originalName = (string)$submission['file_name'];
        $fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($originalName)) ?: 'report';
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . (string)filesize($filePath));
        header('Content-Disposition: attachment; filename="' . $fallbackName . '"; filename*=UTF-8\'\'' . rawurlencode(basename($originalName)));
        header('X-Content-Type-Options: nosniff');
        readfile($filePath);
        exit;
    }

    private function studentMilestoneFromQuery(): ?array
    {
        $milestoneId = filter_var($_GET['milestone_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$milestoneId || $milestoneId < 1) {
            $this->fail('Vui lòng chọn mốc cần nộp báo cáo.', '/internship-reports', 400);
            return null;
        }

        return $this->studentMilestone((int)$milestoneId);
    }

    private function studentMilestone(int $milestoneId): ?array
    {
        $milestone = Milestone::findById($milestoneId);
        if (!$milestone || ($milestone['status'] ?? '') === Milestone::STATUS_CANCELLED) {
            $this->fail('Mốc không tồn tại trong đợt phân công đã công bố của bạn.', '/internship-reports', 404);
            return null;
        }

        $assignment = TopicAssignment::getByStudent(
            (int)AuthController::id(),
            (int)$milestone['period_id'],
            true
        );
        if (!$assignment) {
            $this->fail('Bạn không có phân công đã công bố trong đợt của mốc này.', '/internship-reports', 403);
            return null;
        }

        $milestone['assignment_id'] = (int)$assignment['id'];
        return $milestone;
    }

    private function canView(array $record): bool
    {
        $userId = (int)AuthController::id();

        return (
            AuthController::hasRole('student')
            && (int)($record['student_id'] ?? 0) === $userId
        ) || $this->canReview($record) || (
            // Quản trị viên: chỉ đọc báo cáo của phân công đã công bố.
            AuthController::hasRole('admin')
            && ($record['assignment_status'] ?? null) === 'published'
        ) || (
            AuthController::hasRole('lecturer')
            && ($record['assignment_status'] ?? null) === 'published'
            && (int)($record['assignment_reviewer_id'] ?? 0) === $userId
        );
    }

    private function canReview(array $record): bool
    {
        $userId = (int)AuthController::id();
        if (($record['assignment_status'] ?? null) !== 'published') {
            return false;
        }

        return (AuthController::hasRole('lecturer') && (int)($record['lecturer_id'] ?? 0) === $userId)
            || (AuthController::hasRole('enterprise') && ((int)($record['enterprise_id'] ?? 0) === $userId
                || \App\Models\EnterpriseAccess::canAccessAssignment($userId, (int)($record['assignment_id'] ?? 0))));
    }

    private function checkCsrf(string $redirect): bool
    {
        if (AuthController::verifyCsrf()) {
            return true;
        }
        $this->fail('Phiên làm việc không hợp lệ. Vui lòng thử lại.', $redirect, 403);
        return false;
    }

    private function preserveInput(): void
    {
        AuthController::setFlashData('old_input', $_POST);
    }

    private function oldInput(): array
    {
        $value = AuthController::pullFlashData('old_input');
        return is_array($value) ? $value : [];
    }

    private function removeStoredFile(?array $fileInfo): void
    {
        if (!$fileInfo || empty($fileInfo['file_path'])) {
            return;
        }
        $path = realpath(dirname(__DIR__, 2) . '/public/' . $fileInfo['file_path']);
        $root = realpath(dirname(__DIR__, 2) . '/public/uploads/reports');
        if ($path !== false && $root !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path)) {
            unlink($path);
        }
    }

    private function fail(string $message, string $redirect, int $status = 422): void
    {
        if ($status >= 300 && $status < 400) {
            // Chuyển hướng kèm thông báo trong giao diện (không đặt mã lỗi).
            AuthController::setFlash('error', $message);
            AuthController::go($redirect);
            return;
        }
        http_response_code($status);
        if (in_array($status, [403, 404], true)) {
            http_response_code($status);
            echo self::escape($message);
            return;
        }

        AuthController::setFlash('error', $message);
        AuthController::go($redirect);
    }
}
