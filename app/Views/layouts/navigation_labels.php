<?php
// Presentation labels only. Routes and their role permissions remain in sidebar.php.
$navigationRoles = $_SESSION['roles'] ?? [];
$navigationAdmin = in_array('admin', $navigationRoles, true);
// Trang /project-matching chỉ còn chức năng riêng của Sinh viên (hồ sơ, nguyện vọng đồ án)
// và Giảng viên (chuyên môn, đề xuất chỉ tiêu, xét lựa chọn). Chế độ chỉ nhận vai trò tài khoản thực có.
$navigationMode = is_string($_GET['mode'] ?? null) && in_array($_GET['mode'], $navigationRoles, true) ? $_GET['mode'] : null;
$navigationStudent = in_array('student', $navigationRoles, true);
$navigationLecturer = in_array('lecturer', $navigationRoles, true);
$navigationPrimary = class_exists(\App\Controllers\AuthController::class) ? \App\Controllers\AuthController::primaryRole() : null;
$dashboardLabels = ['admin' => 'Tổng quan hệ thống', 'department_head' => 'Tổng quan bộ môn', 'lecturer' => 'Tổng quan hướng dẫn',
    'student' => 'Tổng quan học tập', 'enterprise' => 'Tổng quan doanh nghiệp'];
$projectLabel = match (true) {
    $navigationMode === 'lecturer', $navigationLecturer && !$navigationStudent => 'Xét chọn & chỉ tiêu đồ án',
    default => 'Đăng ký đồ án',
};
return [
    '/dashboard' => $navigationAdmin ? 'Tổng quan hệ thống' : ($dashboardLabels[$navigationPrimary] ?? 'Bảng điều khiển'),
    '/profile' => 'Hồ sơ cá nhân',
    '/users' => 'Quản lý người dùng',
    '/academic-records' => 'Dữ liệu học vụ',
    '/periods/eligibility' => 'Xét điều kiện tham gia',
    '/periods' => 'Đợt thực tập & đồ án',
    '/topics' => 'Danh sách đề tài',
    '/topics/create' => 'Đề xuất đề tài',
    '/topics/pending' => 'Đề tài chờ duyệt',
    '/assignments' => 'Phân công đề tài',
    '/assignments/my-students' => 'Sinh viên được giao',
    '/rubrics/reviewer-dossiers' => 'Hồ sơ phản biện',
    '/rubrics' => 'Bộ tiêu chí đánh giá',
    '/applications' => 'Ứng tuyển vị trí thực tập',
    '/my-academic' => 'Học vụ & điều kiện tham gia',
    '/rubrics/results' => 'Quản lý kết quả đánh giá',
    '/rubrics/student-result' => 'Kết quả đánh giá của tôi',
    '/enterprises' => 'Quản lý doanh nghiệp',
    '/positions' => 'Vị trí thực tập',
    '/placements' => 'Tiếp nhận sinh viên',
    '/assignments/enterprise-students' => 'Sinh viên tại doanh nghiệp',
    '/wishes' => 'Nguyện vọng của tôi',
    '/assignments/my-result' => 'Kết quả phân công',
    '/project-matching' => $projectLabel,
    '/milestones' => $navigationAdmin ? 'Mốc tiến độ'
        : (in_array('student', $navigationRoles, true) ? 'Tiến độ của tôi' : 'Tiến độ sinh viên'),
    '/internship-logs' => 'Nhật ký thực tập',
    '/internship-reports' => 'Báo cáo',
    '/statistics' => 'Thống kê',
    '/admin/audit-logs' => 'Nhật ký hệ thống',
    '/admin/settings' => 'Cấu hình hệ thống',
];
