<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $decodedPath = str_replace(chr(92), '/', rawurldecode((string)$requestPath));
    if (preg_match('~^/uploads/reports(?:/|$)~i', $decodedPath)) {
        http_response_code(403);
        exit;
    }
    if (is_string($requestPath) && !preg_match('~(?:^|/)\.~', $requestPath)) {
        $publicRoot = realpath(__DIR__);
        $requestedFile = realpath(
            __DIR__ . DIRECTORY_SEPARATOR . ltrim(rawurldecode($requestPath), '/\\')
        );

        if (
            $publicRoot !== false
            && $requestedFile !== false
            && str_starts_with($requestedFile, $publicRoot . DIRECTORY_SEPARATOR)
            && !str_starts_with(strtolower($requestedFile), strtolower($publicRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'reports' . DIRECTORY_SEPARATOR))
            && is_file($requestedFile)
            && strtolower(pathinfo($requestedFile, PATHINFO_EXTENSION)) !== 'php'
        ) {
            return false;
        }
    }
}

// Thiết lập múi giờ và hiển thị lỗi môi trường phát triển
date_default_timezone_set('Asia/Ho_Chi_Minh');
ini_set('display_errors', '0');
error_reporting(E_ALL);

// 1. ĐĂNG KÝ AUTOLOADER CHO NAMESPACE DỰ ÁN (App\ -> app/)
spl_autoload_register(function (string $class) {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

use App\Core\Router;
use App\Controllers\AdminSystemController;
use App\Controllers\AuthController;
use App\Controllers\UserController;
use App\Controllers\InternshipPeriodController;
use App\Controllers\DashboardController;
use App\Controllers\TopicController;
use App\Controllers\TopicApprovalController;
use App\Controllers\TopicWishController;
use App\Controllers\ProjectMatchingController;
use App\Controllers\TopicAssignmentController;
use App\Controllers\RubricEvaluationController;
use App\Controllers\RubricController;
use App\Controllers\PositionApplicationController;
use App\Controllers\EnterpriseController;
use App\Controllers\InternshipPositionController;
use App\Controllers\PositionPlacementController;
use App\Controllers\MilestoneController;
use App\Controllers\InternshipLogController;
use App\Controllers\InternshipReportController;
use App\Controllers\ReportReviewController;
use App\Controllers\StatisticsController;

// 2. KHỞI TẠO ROUTER
$router = new Router();

// 3. ĐĂNG KÝ ROUTE
// Route / : Bảo vệ đăng nhập - chuyển hướng sang /dashboard nếu đã đăng nhập, ngược lại sang /login
$router->get('/', function () {
    AuthController::startSession();
    if (AuthController::check()) {
        AuthController::go('/dashboard');
    } else {
        AuthController::go('/login');
    }
});

// --- Xác thực & Quản lý phiên làm việc ---
$router->get('/login',           [AuthController::class, 'showLoginForm']);
$router->post('/login',          [AuthController::class, 'login']);
$router->get('/forgot-password', [AuthController::class, 'showForgotPasswordForm']);
$router->post('/forgot-password',[AuthController::class, 'sendResetLink']);
$router->get('/reset-password',  [AuthController::class, 'showResetPasswordForm']);
$router->post('/reset-password', [AuthController::class, 'resetPassword']);
$router->post('/logout',         [AuthController::class, 'logout']);
$router->get('/logout', function () {
    AuthController::go('/dashboard');
});

// Sau khi đăng nhập chuyển về /dashboard (đồng bộ dữ liệu thực tế)
$router->get('/dashboard', [DashboardController::class, 'index']);
$router->get('/admin/audit-logs', [AdminSystemController::class, 'audit']);
$router->get('/admin/settings', [AdminSystemController::class, 'settings']);
$router->post('/admin/settings', [AdminSystemController::class, 'updateSettings']);
$router->post('/admin/settings/reset', [AdminSystemController::class, 'resetSettings']);


// --- Quản lý Người dùng & Hồ sơ cá nhân ---
$router->get('/users',        [UserController::class, 'index']);
$router->post('/users/roles', [UserController::class, 'assignRoles']);
$router->get('/users/create',  [UserController::class, 'create']);
$router->post('/users/create', [UserController::class, 'store']);
$router->post('/users',        [UserController::class, 'store']);
$router->get('/users/edit',    [UserController::class, 'edit']);
$router->post('/users/update', [UserController::class, 'update']);
$router->post('/users/status', [UserController::class, 'updateStatus']);
$router->get('/profile',      [UserController::class, 'profile']);
$router->post('/profile',     [UserController::class, 'profile']);
$router->post('/profile/avatar',        [UserController::class, 'profile']);
$router->post('/profile/avatar/delete', [UserController::class, 'profile']);

// --- Quản lý Đợt thực tập & Đồ án tốt nghiệp ---
$router->get('/periods',          [InternshipPeriodController::class, 'index']);
$router->get('/periods/create',   [InternshipPeriodController::class, 'create']);
$router->post('/periods/create',  [InternshipPeriodController::class, 'store']);
$router->post('/periods',         [InternshipPeriodController::class, 'store']);
$router->get('/periods/detail',   [InternshipPeriodController::class, 'show']);
$router->get('/periods/eligibility', [\App\Controllers\PeriodEligibilityController::class, 'index']);
$router->post('/periods/eligibility', [\App\Controllers\PeriodEligibilityController::class, 'store']);
$router->get('/periods/eligibility/export', [\App\Controllers\PeriodEligibilityController::class, 'export']);
$router->get('/academic-records', [\App\Controllers\AcademicRecordController::class, 'index']);
$router->post('/academic-records/save', [\App\Controllers\AcademicRecordController::class, 'save']);
$router->post('/academic-records/import', [\App\Controllers\AcademicRecordController::class, 'import']);
$router->get('/academic-records/template', [\App\Controllers\AcademicRecordController::class, 'template']);
$router->get('/periods/edit',     [InternshipPeriodController::class, 'edit']);
$router->post('/periods/update',  [InternshipPeriodController::class, 'update']);
$router->post('/periods/edit',    [InternshipPeriodController::class, 'update']);
$router->post('/periods/status',  [InternshipPeriodController::class, 'updateStatus']);
$router->post('/periods/delete',  [InternshipPeriodController::class, 'destroy']);
$router->get('/periods/delete',   function () { AuthController::go('/periods'); });

// Hỗ trợ alias trực tiếp /periods/{id} sang xem chi tiết đợt
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
if (preg_match('#/periods/(\d+)$#', $reqPath, $matches)) {
    $_GET['id'] = (int)$matches[1];
    $router->get('/periods/' . $matches[1], [InternshipPeriodController::class, 'show']);
}

// --- Quản lý Đề tài thực tập & Đồ án tốt nghiệp ---
$router->get('/topics',         [TopicController::class, 'index']);
$router->get('/topics/create',  [TopicController::class, 'create']);
$router->post('/topics/create', [TopicController::class, 'store']);
$router->post('/topics',        [TopicController::class, 'store']);
$router->get('/topics/detail',  [TopicController::class, 'show']);
$router->get('/topics/edit',    [TopicController::class, 'edit']);
$router->post('/topics/update', [TopicController::class, 'update']);
$router->post('/topics/edit',   [TopicController::class, 'update']);

// --- Xét duyệt đề tài ---
$router->get('/topics/pending',  [TopicApprovalController::class, 'pending']);
$router->get('/topics/history',  [TopicApprovalController::class, 'history']);
$router->post('/topics/submit',  [TopicApprovalController::class, 'submit']);
$router->post('/topics/approve', [TopicApprovalController::class, 'approve']);
$router->post('/topics/reject',  [TopicApprovalController::class, 'reject']);
$router->post('/topics/supervisor', [TopicApprovalController::class, 'supervisor']);

$router->get('/project-matching', [ProjectMatchingController::class, 'index']);
$router->post('/project-matching', [ProjectMatchingController::class, 'store']);

// --- Đăng ký nguyện vọng đề tài (Sinh viên) ---
$router->get('/wishes',          [TopicWishController::class, 'index']);
$router->get('/wishes/create',   [TopicWishController::class, 'create']);
$router->get('/wishes/edit',     [TopicWishController::class, 'create']);
$router->post('/wishes/save',    [TopicWishController::class, 'save']);
$router->post('/wishes/update',  [TopicWishController::class, 'save']);
$router->post('/wishes/delete',  [TopicWishController::class, 'delete']);

// --- Phân công đề tài & giảng viên ---
$router->get('/assignments',                     [TopicAssignmentController::class, 'index']);
$router->get('/assignments/create',              [TopicAssignmentController::class, 'create']);
$router->post('/assignments/create',             [TopicAssignmentController::class, 'store']);
$router->post('/assignments/manual',             [TopicAssignmentController::class, 'store']);
$router->get('/assignments/preview',             [TopicAssignmentController::class, 'preview']);
$router->post('/assignments/auto-match',         [TopicAssignmentController::class, 'autoMatch']);
$router->post('/assignments/reviewer', [TopicAssignmentController::class, 'assignReviewer']);
$router->get('/assignments/reviewer-suggestions', [TopicAssignmentController::class, 'reviewerSuggestions']);
$router->post('/assignments/reviewer-quota', [TopicAssignmentController::class, 'saveReviewerQuota']);
$router->post('/assignments/publish',            [TopicAssignmentController::class, 'publish']);
$router->post('/assignments/unpublish',          [TopicAssignmentController::class, 'unpublish']);
$router->post('/assignments/cancel',             [TopicAssignmentController::class, 'cancel']);
$router->get('/assignments/progress', [TopicAssignmentController::class, 'progress']);
$router->get('/assignments/my-students',         [TopicAssignmentController::class, 'supervisorStudents']);
$router->get('/assignments/supervisor-students', [TopicAssignmentController::class, 'supervisorStudents']);
$router->get('/assignments/enterprise-students', [TopicAssignmentController::class, 'enterpriseStudents']);
$router->get('/assignments/my-result',           [TopicAssignmentController::class, 'myResult']);
$router->get('/assignments/result',              [TopicAssignmentController::class, 'myResult']);
$router->get('/rubrics/supervisor', [RubricEvaluationController::class, 'showSupervisor']);
$router->post('/rubrics/supervisor', [RubricEvaluationController::class, 'saveSupervisor']);
$router->get('/rubrics/reviewer-dossiers', [RubricEvaluationController::class, 'reviewerDossiers']);
$router->get('/rubrics/reviewer-dossier', [RubricEvaluationController::class, 'reviewerDossier']);
$router->get('/rubrics/results', [RubricEvaluationController::class, 'results']);
$router->post('/rubrics/results/lock', [RubricEvaluationController::class, 'lockResult']);
$router->post('/rubrics/results/publish', [RubricEvaluationController::class, 'publishResult']);
$router->get('/rubrics/student-result', [RubricEvaluationController::class, 'studentResult']);
$router->get('/rubrics/reviewer', [RubricEvaluationController::class, 'showReviewer']);
$router->post('/rubrics/reviewer', [RubricEvaluationController::class, 'saveReviewer']);
$router->get('/rubrics/enterprise', [RubricEvaluationController::class, 'showEnterprise']);
$router->post('/rubrics/enterprise', [RubricEvaluationController::class, 'saveEnterprise']);
$router->get('/rubrics', [RubricController::class, 'index']);
$router->post('/rubrics/manage', [RubricController::class, 'manage']);

// --- Doanh nghiệp, vị trí thực tập và tiếp nhận sinh viên ---
$router->get('/enterprises', [EnterpriseController::class, 'index']);
$router->get('/enterprises/create', [EnterpriseController::class, 'create']);
$router->post('/enterprises/create', [EnterpriseController::class, 'store']);
$router->get('/enterprises/detail', [EnterpriseController::class, 'show']);
$router->get('/enterprises/edit', [EnterpriseController::class, 'edit']);
$router->post('/enterprises/update', [EnterpriseController::class, 'update']);
$router->post('/enterprises/status', [EnterpriseController::class, 'setStatus']);
$router->post('/enterprises/representatives/add', [EnterpriseController::class, 'addRepresentative']);
$router->post('/enterprises/representatives/end', [EnterpriseController::class, 'endRepresentative']);
$router->get('/positions', [InternshipPositionController::class, 'index']);
$router->get('/positions/create', [InternshipPositionController::class, 'create']);
$router->post('/positions/create', [InternshipPositionController::class, 'store']);
$router->get('/positions/detail', [InternshipPositionController::class, 'show']);
$router->get('/positions/edit', [InternshipPositionController::class, 'edit']);
$router->post('/positions/update', [InternshipPositionController::class, 'update']);
$router->post('/positions/status', [InternshipPositionController::class, 'setStatus']);
$router->get('/placements', [PositionPlacementController::class, 'index']);
$router->post('/placements/place', [PositionPlacementController::class, 'place']);
$router->post('/placements/end', [PositionPlacementController::class, 'end']);
$router->get('/applications', [PositionApplicationController::class, 'index']);
$router->get('/my-academic', [\App\Controllers\AcademicRecordController::class, 'mine']);
$router->get('/notifications', [\App\Controllers\NotificationController::class, 'index']);
$router->post('/notifications/read', [\App\Controllers\NotificationController::class, 'read']);
$router->post('/applications/apply', [PositionApplicationController::class, 'apply']);
$router->post('/applications/withdraw', [PositionApplicationController::class, 'withdraw']);
$router->post('/applications/decide', [PositionApplicationController::class, 'decide']);
// --- Quản lý Mốc tiến độ (Milestones) ---
$router->get('/milestones',                     [MilestoneController::class, 'index']);
$router->get('/milestones/detail',              [MilestoneController::class, 'show']);
$router->get('/milestones/show',                [MilestoneController::class, 'show']);
$router->get('/milestones/create',              [MilestoneController::class, 'create']);
$router->post('/milestones/create',             [MilestoneController::class, 'store']);
$router->post('/milestones',                    [MilestoneController::class, 'store']);
$router->get('/milestones/edit',                [MilestoneController::class, 'edit']);
$router->post('/milestones/edit',               [MilestoneController::class, 'update']);
$router->post('/milestones/update',             [MilestoneController::class, 'update']);
$router->post('/milestones/delete',             [MilestoneController::class, 'delete']);
$router->get('/api/milestones/progress',        [MilestoneController::class, 'progressApi']);

// --- Nhật ký thực tập, báo cáo và nhận xét ---
$router->get('/internship-logs',                 [InternshipLogController::class, 'index']);
$router->get('/internship-logs/create',          [InternshipLogController::class, 'create']);
$router->post('/internship-logs/store',          [InternshipLogController::class, 'store']);
$router->get('/internship-logs/detail',          [InternshipLogController::class, 'show']);
$router->get('/internship-logs/edit',            [InternshipLogController::class, 'edit']);
$router->post('/internship-logs/update',         [InternshipLogController::class, 'update']);
$router->post('/internship-logs/delete',         [InternshipLogController::class, 'delete']);
$router->post('/internship-logs/confirm',        [InternshipLogController::class, 'confirm']);
$router->post('/internship-logs/reject',         [InternshipLogController::class, 'reject']);

$router->get('/internship-reports',              [InternshipReportController::class, 'index']);
$router->get('/internship-reports/create',       [InternshipReportController::class, 'create']);
$router->post('/internship-reports/submit',      [InternshipReportController::class, 'submit']);
$router->get('/internship-reports/detail',       [InternshipReportController::class, 'show']);
$router->get('/internship-reports/download',     [InternshipReportController::class, 'download']);

$router->get('/report-reviews',                  [ReportReviewController::class, 'index']);
$router->get('/report-reviews/create',           [ReportReviewController::class, 'create']);
$router->post('/report-reviews/store',           [ReportReviewController::class, 'store']);

// --- Thống kê và xuất Excel ---
$router->get('/statistics',        [StatisticsController::class, 'index']);
$router->get('/statistics/data',   [StatisticsController::class, 'data']);
$router->get('/statistics/export', [StatisticsController::class, 'export']);

// Hỗ trợ alias trực tiếp /topics/{id} sang xem chi tiết đề tài
if (preg_match('#/topics/(\d+)$#', $reqPath, $topicMatches)) {
    $_GET['id'] = (int)$topicMatches[1];
    $router->get('/topics/' . $topicMatches[1], [TopicController::class, 'show']);
}

// 4. ĐIỀU HƯỚNG REQUEST (chỉ tự động dispatch khi truy cập qua Web hoặc chạy trực tiếp file index.php)
if (php_sapi_name() !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    $router->dispatch();
}
