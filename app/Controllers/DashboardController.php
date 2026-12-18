<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\InternshipPeriod;
use App\Models\Role;
use App\Models\Topic;
use App\Models\TopicAssignment;
use App\Models\TopicWish;
use App\Models\User;
use Throwable;

/**
 * DashboardController - Bảng điều khiển trung tâm đa vai trò
 * Hỗ trợ 5 vai trò chuẩn
 */
class DashboardController extends Controller
{
    /**
     * GET /dashboard - Hiển thị bảng điều khiển tổng quan cá nhân hóa theo vai trò
     */
    public function index(): void
    {
        AuthController::requireLogin();
        $userId    = (int)AuthController::id();
        $userRoles = AuthController::roles();
        $primary   = AuthController::primaryRole();

        // 1. Quản lý danh sách đợt thực tập và xác định period_id an toàn
        try {
            $allPeriods = InternshipPeriod::visibleTo(AuthController::roles());
        } catch (Throwable $e) {
            error_log('DashboardController::index error loading periods: ' . $e->getMessage());
            $allPeriods = [];
        }

        $activePeriods = array_values(array_filter($allPeriods, fn($p) => ($p['status'] ?? '') === InternshipPeriod::STATUS_ACTIVE));
        $draftPeriods  = array_values(array_filter($allPeriods, fn($p) => ($p['status'] ?? '') === InternshipPeriod::STATUS_DRAFT));
        $closedPeriods = array_values(array_filter($allPeriods, fn($p) => ($p['status'] ?? '') === InternshipPeriod::STATUS_CLOSED));

        // Xác thực $_GET['period_id']
        $rawPeriodId = $_GET['period_id'] ?? null;
        $periodId = filter_var($rawPeriodId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($periodId === false) {
            $periodId = null;
        }

        // Kiểm tra đợt có tồn tại trong hệ thống không
        $selectedPeriod = null;
        if ($periodId !== null) {
            foreach ($allPeriods as $p) {
                if ((int)$p['id'] === $periodId) {
                    $selectedPeriod = $p;
                    break;
                }
            }
            if ($selectedPeriod === null) {
                $periodId = null; // ID không tồn tại
            }
        }

        // Sinh viên không được xem nội dung đợt nháp (draft)
        $isStudentOnly = $userRoles === ['student'];
        if ($isStudentOnly && $selectedPeriod !== null && ($selectedPeriod['status'] ?? '') === InternshipPeriod::STATUS_DRAFT) {
            $selectedPeriod = null;
            $periodId = null;
        }

        // Doanh nghiệp chỉ tham gia các đợt thực tập doanh nghiệp (type = internship)
        $isEnterpriseOnly = $userRoles === ['enterprise'];

        if ($isEnterpriseOnly) {
            $allPeriods = array_values(array_filter($allPeriods, static fn(array $p): bool => $p['type'] === InternshipPeriod::TYPE_INTERNSHIP));
        }
        if ($periodId === null || ($isEnterpriseOnly && ($selectedPeriod['type'] ?? '') !== InternshipPeriod::TYPE_INTERNSHIP)) {
            $selectedPeriod = InternshipPeriod::defaultFor($allPeriods, $userId, $userRoles);
            $periodId = $selectedPeriod ? (int)$selectedPeriod['id'] : null;
        }

        // 2. Thu thập dữ liệu theo vai trò
        $roleData = [];
        // Danh sách đầy đủ đã tải ở các khối vai trò, workspaceData dùng lại thay vì truy vấn lần nữa.
        $shared = [];
        // Dùng chung cho khối admin và phần tổng quan bên dưới (trước đây truy vấn hai lần).
        $approvedTopicCounts = Topic::approvedCountsByType();

        // --- A. Dữ liệu cho Admin ---
        if (in_array('admin', $userRoles, true)) {
            try {
                // Một tài khoản có thể kiêm nhiệm: tổng số tài khoản khác tổng số tài khoản theo từng vai trò.
                $roleCounts = User::countsByRoles(Role::validNames());
                $accountCounts = User::statusCounts();
                $roleData['admin'] = [
                    'total_users'       => $accountCounts['total'],
                    'active_users'      => $accountCounts['active'],
                    'locked_users'      => $accountCounts['locked'],
                    'no_valid_role'     => $accountCounts['no_valid_role'],
                    'multi_role_users'  => $accountCounts['multi_role'],
                    'role_total'        => count(Role::validNames()),
                    'count_admins'      => $roleCounts['admin'],
                    'count_students'    => $roleCounts['student'],
                    'count_lecturers'   => $roleCounts['lecturer'],
                    'count_enterprises' => $roleCounts['enterprise'],
                    'count_dept_heads'  => $roleCounts['department_head'],
                    'approved_topics'   => $approvedTopicCounts,
                    'recent_activity'   => \App\Models\AuditLog::page([], 1, 5)['rows'],
                ];
            } catch (Throwable $e) {
                error_log('DashboardController admin stats error: ' . $e->getMessage());
                $roleData['admin'] = [];
            }
        }

        // --- C. Dữ liệu cho Trưởng bộ môn (department_head) ---
        if (in_array('department_head', $userRoles, true)) {
            try {
                $pendingCbnTopics = $periodId 
                    ? Topic::all(['period_id' => $periodId, 'status' => Topic::STATUS_PENDING]) 
                    : Topic::all(['status' => Topic::STATUS_PENDING]);
                $approvedTopicsWithSlots = $periodId ? TopicAssignment::getApprovedTopicsWithSlots($periodId) : [];
                $shared['pending_topics'] = $pendingCbnTopics;
                $shared['approved_with_slots'] = $approvedTopicsWithSlots;
                $roleData['department_head'] = [
                    'pending_cbn_count'  => count($pendingCbnTopics),
                    'pending_cbn_topics' => array_slice($pendingCbnTopics, 0, 5),
                    'topics_with_slots'  => array_slice($approvedTopicsWithSlots, 0, 5),
                    'total_approved'     => count($approvedTopicsWithSlots),
                ];
            } catch (Throwable $e) {
                error_log('DashboardController department_head stats error: ' . $e->getMessage());
                $roleData['department_head'] = [];
            }
        }

        // --- D. Dữ liệu cho Giảng viên (lecturer) ---
        if (in_array('lecturer', $userRoles, true)) {
            try {
                $myTopics = $periodId 
                    ? Topic::all(['proposer_id' => $userId, 'period_id' => $periodId]) 
                    : Topic::all(['proposer_id' => $userId]);
                $myStudents = $periodId 
                    ? TopicAssignment::getByLecturer($userId, $periodId) 
                    : [];
                $shared['lecturer_students'] = $myStudents;
                $shared['lecturer_topic_total'] = count($myTopics);
                
                $myApproved = 0; $myPending = 0; $myDraft = 0;
                foreach ($myTopics as $t) {
                    if ($t['status'] === Topic::STATUS_APPROVED) $myApproved++;
                    elseif (str_starts_with($t['status'], 'pending')) $myPending++;
                    elseif ($t['status'] === Topic::STATUS_DRAFT) $myDraft++;
                }

                $roleData['lecturer'] = [
                    'topics'         => array_slice($myTopics, 0, 5),
                    'total_topics'   => count($myTopics),
                    'approved_count' => $myApproved,
                    'pending_count'  => $myPending,
                    'draft_count'    => $myDraft,
                    'students'       => $myStudents,
                    'total_students' => count($myStudents),
                ];
            } catch (Throwable $e) {
                error_log('DashboardController lecturer stats error: ' . $e->getMessage());
                $roleData['lecturer'] = [];
            }
        }

        // --- E. Dữ liệu cho Sinh viên (student) ---
        if (in_array('student', $userRoles, true)) {
            try {
                $myWishes = $periodId ? TopicWish::getByStudentAndPeriod($userId, $periodId) : [];
                $isPeriodPublished = $periodId ? TopicAssignment::hasPublishedAssignments($periodId) : false;
                $myAssignment = $periodId ? TopicAssignment::getByStudent($userId, $periodId, true) : null;
                $roleData['student'] = [
                    'wishes'             => $myWishes,
                    'assignment'         => $myAssignment,
                    'has_assignment'     => $myAssignment !== null,
                    'is_published'       => $isPeriodPublished,
                    'can_register'       => $periodId ? TopicWish::isPeriodOpenForRegistration($periodId) : false,
                ];
            } catch (Throwable $e) {
                error_log('DashboardController student stats error: ' . $e->getMessage());
                $roleData['student'] = [];
            }
        }

        // --- F. Dữ liệu cho Doanh nghiệp (enterprise): vị trí thực tập và sinh viên đã tiếp nhận ---
        if (in_array('enterprise', $userRoles, true)) {
            try {
                $entIds = (new \App\Models\Enterprise($pdo))->enterpriseIdsForUser($userId);
                $posFilters = ['enterprise_ids' => $entIds];
                if ($periodId) {
                    $posFilters['period_id'] = $periodId;
                }
                $positions = $entIds ? (new \App\Models\InternshipPosition($pdo))->list($posFilters) : [];
                $placements = $entIds ? (new \App\Models\PositionPlacement($pdo))->history(
                    ['enterprise_ids' => $entIds] + ($periodId ? ['period_id' => $periodId] : [])) : [];
                $roleData['enterprise'] = [
                    'positions'      => array_slice($positions, 0, 5),
                    'total_positions' => count($positions),
                    'open_count'     => count(array_filter($positions, static fn(array $p): bool => $p['status'] === 'open')),
                    'active_count'   => count(array_filter($placements, static fn(array $p): bool => $p['status'] === 'active')),
                    'completed_count' => count(array_filter($placements, static fn(array $p): bool => $p['status'] === 'completed')),
                    'total_capacity' => array_sum(array_map(static fn(array $p): int => (int)$p['capacity'], $positions)),
                ];
            } catch (Throwable $e) {
                error_log('DashboardController enterprise stats error: ' . $e->getMessage());
                $roleData['enterprise'] = [];
            }
        }

        // Không gian làm việc theo vai trò đang hiển thị (dữ liệu thật, chỉ trong phạm vi quyền của tài khoản).
        $workspaceRole = in_array($primary, ['department_head', 'lecturer', 'student', 'enterprise'], true) ? $primary : null;
        $workspace = $workspaceRole ? $this->workspaceData($workspaceRole, $userId, $periodId, $shared) : [];

        $this->render('dashboard/index', [
            'allPeriods'          => $allPeriods,
            'activePeriods'       => $activePeriods,
            'draftPeriods'        => $draftPeriods,
            'closedPeriods'       => $closedPeriods,
            'selectedPeriod'      => $selectedPeriod,
            'selectedPeriodId'    => $periodId,
            'totalPeriods'        => count($allPeriods),
            'countActive'         => count($activePeriods),
            'countDraft'          => count($draftPeriods),
            'countClosed'         => count($closedPeriods),
            'typeLabels'          => InternshipPeriod::TYPE_LABELS,
            'statusLabels'        => InternshipPeriod::STATUS_LABELS,
            'approvedTopicCounts' => $approvedTopicCounts,
            'topicStatsAvailable' => true,
            'primaryRole'         => $primary,
            'userRoles'           => $userRoles,
            'roleData'            => $roleData,
            'workspaceRole'       => $workspaceRole,
            'workspace'           => $workspace,
            // Sidebar dùng lại để đếm báo cáo cần nhận xét, không truy vấn lại trong cùng request.
            'reviewTasksByRole'   => $workspace['review_tasks'] ?? [],
        ]);
    }

    /**
     * Số liệu cho bảng điều khiển của Trưởng bộ môn, Giảng viên, Sinh viên, Doanh nghiệp.
     * Chỉ dùng các truy vấn phạm vi sẵn có (theo người đăng nhập và đợt đang chọn); lỗi một khối không làm hỏng trang.
     * $shared chứa kết quả cùng truy vấn, cùng tham số đã tải ở index(); khối nào lỗi thì không có khóa và được truy vấn lại.
     */
    private function workspaceData(string $role, int $userId, ?int $periodId, array $shared = []): array
    {
        $data = [];
        try {
            $pdo = \App\Core\Database::getConnection();
            $inPeriod = static fn(array $row): bool => $periodId === null || (int)($row['period_id'] ?? 0) === $periodId;
            if ($role === 'department_head') {
                $data['pending'] = $shared['pending_topics'] ?? ($periodId ? Topic::all(['period_id' => $periodId, 'status' => Topic::STATUS_PENDING]) : Topic::all(['status' => Topic::STATUS_PENDING]));
                $data['topics'] = $shared['approved_with_slots'] ?? ($periodId ? TopicAssignment::getApprovedTopicsWithSlots($periodId) : []);
                $data['stats'] = $periodId ? TopicAssignment::getStatistics($periodId) : [];
            } elseif ($role === 'lecturer') {
                $data['students'] = $shared['lecturer_students'] ?? ($periodId ? TopicAssignment::getByLecturer($userId, $periodId) : []);
                $dossiers = (new \App\Models\RubricEvaluation($pdo))->reviewerDossiers($userId, $periodId ? ['period_id' => $periodId] : [], 1);
                $data['dossiers'] = $dossiers['dossiers'] ?? [];
                $data['dossier_total'] = (int)($dossiers['pagination']['total'] ?? count($data['dossiers']));
                $data['dossier_open'] = count(array_filter($data['dossiers'], static fn(array $d): bool => ($d['review_status'] ?? '') !== 'submitted'));
                $data['review_tasks']['lecturer'] = \App\Models\InternshipReport::reviewTasks($userId, 'lecturer');
                $reports = array_values(array_filter($data['review_tasks']['lecturer'], $inPeriod));
                $data['reports_needed'] = array_values(array_filter($reports, static fn(array $r): bool => $r['review_task'] === 'needed' && ($r['assignment_status'] ?? '') === 'published'));
                $data['topics_total'] = $shared['lecturer_topic_total']
                    ?? count($periodId ? Topic::all(['proposer_id' => $userId, 'period_id' => $periodId]) : Topic::all(['proposer_id' => $userId]));
            } elseif ($role === 'student') {
                $milestones = $periodId ? \App\Models\Milestone::getStudentMilestones($userId, $periodId) : [];
                $milestones = array_values(array_filter($milestones, static fn(array $m): bool => ($m['status'] ?? '') !== 'cancelled'));
                $data['milestones'] = $milestones;
                $data['milestones_done'] = count(array_filter($milestones, static fn(array $m): bool => $m['student_progress_state'] === 'completed'));
                $now = date('Y-m-d H:i:s');
                $upcoming = array_values(array_filter($milestones, static fn(array $m): bool => empty($m['report_id'])
                    && !empty($m['due_date']) && $m['due_date'] >= $now));
                usort($upcoming, static fn(array $a, array $b): int => strcmp($a['due_date'], $b['due_date']));
                $data['upcoming'] = $upcoming;
                $data['logs'] = $periodId ? \App\Models\InternshipLog::getByStudent($userId, $periodId) : [];
                $data['reports_submitted'] = count(array_filter($milestones, static fn(array $m): bool => !empty($m['report_id'])));
                $assignment = $periodId ? TopicAssignment::getByStudent($userId, $periodId, true) : null;
                $data['assignment'] = $assignment;
                $data['placement'] = $assignment && \App\Models\EnterpriseAccess::placementsReady()
                    ? (new \App\Models\PositionPlacement($pdo))->currentForAssignment((int)$assignment['id']) : null;
                $activity = [];
                foreach ($data['logs'] as $log) {
                    $activity[] = [(string)($log['updated_at'] ?? $log['created_at'] ?? $log['log_date']), 'ti-notebook', 'Ghi nhật ký thực tập',
                        'Tuần ' . (int)$log['week_number'] . ' · ngày ' . date('d/m/Y', strtotime((string)$log['log_date']))];
                }
                foreach ($milestones as $m) {
                    if (!empty($m['report_submitted_at'])) {
                        $activity[] = [(string)$m['report_submitted_at'], 'ti-file-upload', 'Nộp báo cáo', (string)$m['title']];
                    }
                }
                usort($activity, static fn(array $a, array $b): int => strcmp($b[0], $a[0]));
                $data['activity'] = array_slice($activity, 0, 5);
            } elseif ($role === 'enterprise') {
                $scope = (new \App\Models\Enterprise($pdo))->enterpriseIdsForUser($userId);
                $filters = ['enterprise_ids' => $scope];
                if ($periodId) {
                    $filters['period_id'] = $periodId;
                }
                $data['positions'] = (new \App\Models\InternshipPosition($pdo))->list($filters);
                $data['students'] = $periodId ? TopicAssignment::getByEnterprise($userId, $periodId, true) : [];
                $data['review_tasks']['enterprise'] = \App\Models\InternshipReport::reviewTasks($userId, 'enterprise');
                $reports = array_values(array_filter($data['review_tasks']['enterprise'], $inPeriod));
                $data['reports_needed'] = array_values(array_filter($reports, static fn(array $r): bool => $r['review_task'] === 'needed' && ($r['assignment_status'] ?? '') === 'published'));
            }
        } catch (Throwable $e) {
            error_log('DashboardController workspace error: ' . $e->getMessage());
            $data['error'] = true;
        }
        return $data;
    }
}
