<?php
$scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$baseUrl = $scriptDirectory === '/' || $scriptDirectory === '.' ? '' : rtrim($scriptDirectory, '/');
$pageTitle = $pageTitle ?? 'Hệ thống Quản lý Thực tập & Đồ án';
$pageHeading = $pageHeading ?? 'Bảng điều khiển tổng quan';
$pageDescription = $pageDescription ?? '';
$activePage = $activePage ?? '';
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

// Đồng bộ trạng thái đăng nhập từ Session
if (class_exists(\App\Controllers\AuthController::class)) {
    \App\Controllers\AuthController::startSession();
    $isLoggedIn = \App\Controllers\AuthController::check();
    $csrfToken = \App\Controllers\AuthController::csrfToken();
} else {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    $isLoggedIn = isset($_SESSION['user_id']);
    $csrfToken = $_SESSION['csrf_token'] ?? '';
}

$currentFullName = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'Người dùng');
$currentRoles = $_SESSION['roles'] ?? [];
$currentUserAvatar = $_SESSION['avatar_path'] ?? ($_SESSION['avatar'] ?? null);
if ($currentUserAvatar === null && !empty($_SESSION['user_id']) && class_exists(\App\Models\User::class)) {
    $sessionUser = \App\Models\User::findById((int)$_SESSION['user_id']);
    if ($sessionUser) {
        $currentUserAvatar = $sessionUser['avatar_path'] ?? $sessionUser['avatar'] ?? null;
        $_SESSION['avatar_path'] = $currentUserAvatar;
    }
}
$headerWords = preg_split('/\s+/u', trim($currentFullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$headerInitials = '';
if (count($headerWords) >= 2) {
    $headerInitials = mb_strtoupper(mb_substr($headerWords[0], 0, 1) . mb_substr(end($headerWords), 0, 1));
} elseif (count($headerWords) === 1) {
    $headerInitials = mb_strtoupper(mb_substr($headerWords[0], 0, 2));
} else {
    $headerInitials = 'U';
}
$roleLabels = [
    'admin'           => 'Quản trị viên',
    'department_head' => 'Trưởng bộ môn',
    'lecturer'        => 'Giảng viên',
    'student'         => 'Sinh viên',
    'enterprise'      => 'Đại diện doanh nghiệp',
];
$primaryRole = class_exists(\App\Controllers\AuthController::class) 
    ? \App\Controllers\AuthController::primaryRole() 
    : (!empty($currentRoles) ? $currentRoles[0] : null);
$displayRole = $primaryRole !== null ? ($roleLabels[$primaryRole] ?? $primaryRole) : 'Thành viên';
$isAdmin = in_array('admin', $currentRoles, true);
$isStudent = in_array('student', $currentRoles, true);
$canManagePeriods = $isAdmin;
// Khung giao diện chung (sidebar nhóm, thanh trên, kiểu chữ) theo bản Admin cho mọi vai trò đã đăng nhập.
$useAppShell = !empty($isLoggedIn);
$navigationLabels = require __DIR__ . '/navigation_labels.php';
$navigationPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($baseUrl !== '' && str_starts_with($navigationPath, $baseUrl . '/')) {
    $navigationPath = substr($navigationPath, strlen($baseUrl));
}
$navigationPath = preg_replace('~^/index\.php(?=/|$)~', '', $navigationPath);
if (isset($navigationLabels[$navigationPath])
    && !($navigationPath === '/topics' && ($_GET['proposer'] ?? '') === 'me')) {
    $pageTitle = $pageHeading = $navigationLabels[$navigationPath];
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="Hệ thống quản lý thực tập và đồ án sinh viên">
    <?php
    try {
        $systemName = \App\Models\SystemSetting::all()['system_name'];
    } catch (\Throwable) {
        $systemName = \App\Models\SystemSetting::DEFAULTS['system_name'];
    }
    ?>
    <title><?= $escape($pageTitle . ' | ' . $systemName) ?></title>
    <link rel="icon" type="image/x-icon" href="<?= $escape($baseUrl) ?>/favicon.ico">
    <link rel="shortcut icon" type="image/png" href="<?= $escape($baseUrl) ?>/assets/images/vinhuni-logo.png">
    <link href="<?= $escape($baseUrl) ?>/assets/tabler/css/tabler.min.css" rel="stylesheet">
    <link href="<?= $escape($baseUrl) ?>/assets/tabler/css/tabler-icons.min.css" rel="stylesheet">
    <style>
        :root {
            /* Một bộ font hệ thống hỗ trợ đầy đủ tiếng Việt, không phụ thuộc tải font qua mạng. */
            --tblr-font-sans-serif: "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif;
        }
        body { overflow-x: hidden; }
        .app-page-wrapper { min-height: 100vh; display: flex; flex-direction: column; }
        .app-page-wrapper > .page-body { flex: 1 0 auto; }
        .app-brand-title { font-size: 1.05rem; font-weight: 700; line-height: 1.3; letter-spacing: -.01em; }
        .app-topbar { min-height: 2.875rem; padding-top: 0; padding-bottom: 0; }
        .app-topbar .navbar-nav { min-height: 2.875rem; }
        .app-sidebar { overflow-x: hidden !important; }
        .app-sidebar .navbar-nav { overflow-x: hidden; }
        .app-sidebar .nav-link { white-space: nowrap; padding: 0.5rem 0.875rem; text-overflow: ellipsis; overflow: hidden; }
        .app-sidebar .nav-link-title { font-size: .875rem; font-weight: 500; line-height: 1.35; white-space: nowrap; }
        .app-sidebar .sidebar-group-toggle {
            width: 100%;
            display: flex;
            align-items: center;

            color: rgba(255, 255, 255, .82);
            border: 0;
            background: transparent;
            text-align: left;

            font-size: .875rem;
            font-weight: 500;
            line-height: 1.35;
            padding: 0.5rem 0.875rem;

        }
        .app-sidebar .sidebar-group-toggle:hover,
        .app-sidebar .sidebar-group-toggle:focus-visible { color: #fff; }
        .app-sidebar .sidebar-group-title { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
        .app-sidebar .sidebar-group-chevron { margin-left: auto; flex: 0 0 auto; transition: transform .2s ease; }
        .app-sidebar .sidebar-group-toggle[aria-expanded="true"] .sidebar-group-chevron { transform: rotate(180deg); }
        .app-sidebar .sidebar-submenu { padding-left: .5rem; }
        .app-search { width: min(20rem, 100%); }
        .dashboard-stat-body { padding-top: .7rem !important; padding-bottom: .7rem !important; }
        .app-search .form-control { height: 2rem; }
        .empty-state-icon {
            width: 3rem;
            height: 3rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #f1f5f9;
            color: #64748b;
        }
        @media (min-width: 992px) {
            .navbar-vertical.navbar-expand-lg.app-sidebar { width: 16rem; }
            .navbar-vertical.navbar-expand-lg.app-sidebar ~ .app-page-wrapper { margin-left: 16rem; }
        }
        @media (min-width: 1200px) {
            .app-page-wrapper > .page-header { margin-top: 1.5rem; }
        }
        @media (min-width: 1400px) {
            .navbar-vertical.navbar-expand-lg.app-sidebar { width: 16rem; }
            .navbar-vertical.navbar-expand-lg.app-sidebar ~ .app-page-wrapper { margin-left: 16rem; }
        }
        /* Container ô mật khẩu có nút ẩn/hiện */
        .input-group.input-password-group,
        .input-group:has(.toggle-password-btn),
        .has-password-toggle {
            position: relative !important;
        }
        .input-group.input-password-group > .form-control,
        .input-group:has(.toggle-password-btn) > .form-control,
        .has-password-toggle > .form-control,
        .has-password-toggle-input {
            border-top-right-radius: var(--tblr-border-radius, 4px) !important;
            border-bottom-right-radius: var(--tblr-border-radius, 4px) !important;
            padding-right: 2.75rem !important;
        }
        .input-group.input-password-group > .toggle-password-btn,
        .input-group:has(.toggle-password-btn) > .toggle-password-btn,
        .has-password-toggle > .toggle-password-btn {
            position: absolute !important;
            right: 14px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            z-index: 5 !important;
            width: 24px !important;
            height: 24px !important;
        }

        /* Đảm bảo nút ẩn/hiện mật khẩu luôn phẳng, không viền, không nền riêng */
        .toggle-password-btn,
        button.toggle-password-btn {
            background: transparent !important;
            background-color: transparent !important;
            border: 0 !important;
            outline: none !important;
            box-shadow: none !important;
            padding: 0 !important;
            margin: 0 !important;
            color: #6c7a91 !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            transition: color 0.15s ease-in-out !important;
            -webkit-appearance: none !important;
            appearance: none !important;
        }
        .toggle-password-btn:hover,
        button.toggle-password-btn:hover {
            color: #002b66 !important;
            background: transparent !important;
        }
        .toggle-password-btn:hover i,
        button.toggle-password-btn:hover i {
            color: #002b66 !important;
        }
        .toggle-password-btn:focus-visible,
        button.toggle-password-btn:focus-visible {
            outline: none !important;
            box-shadow: 0 0 0 2px rgba(0, 43, 102, 0.25) !important;
            border-radius: 4px !important;
            color: #002b66 !important;
        }
        .toggle-password-btn i,
        button.toggle-password-btn i {
            font-size: 19px !important;
            width: 19px !important;
            height: 19px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            stroke-width: 1.5 !important;
            color: inherit !important;
            transition: color 0.15s ease-in-out !important;
        }
    </style>
    <link href="<?= $escape($baseUrl) ?>/assets/css/vinhuni-theme.css?v=20261211_1" rel="stylesheet">
    <?php if ($useAppShell): ?>
    <link href="<?= $escape($baseUrl) ?>/assets/css/ui-redesign.css?v=20261213_1" rel="stylesheet">
    <?php endif; ?>
    <link href="<?= $escape($baseUrl) ?>/assets/css/sidebar-behavior.css?v=20261211_1" rel="stylesheet">
    <?php foreach (($extraStyles ?? []) as $extraStyle): ?>
    <link href="<?= $escape($baseUrl . $extraStyle) ?>" rel="stylesheet">
    <?php endforeach; ?>
</head>
<body class="<?= $useAppShell ? 'ui-redesign' : '' ?>">
<div class="page">
    <?php $sidebarSiteName = \App\Models\SystemSetting::all()['site_name']; require __DIR__ . '/sidebar.php'; ?>

    <div class="page-wrapper app-page-wrapper">
        <?php if ($useAppShell): ?>
            <?php require __DIR__ . '/admin_topbar.php'; ?>
        <?php else: ?>
        <header class="navbar navbar-expand-md app-topbar d-print-none bg-white border-bottom">
            <div class="container-xl">
                <div class="navbar-nav flex-row ms-auto align-items-center">
                    <div class="nav-item dropdown">
                    <?php if ($isLoggedIn): ?>
                        <a href="#" class="nav-link d-flex lh-1 text-reset p-0" data-bs-toggle="dropdown" aria-label="Tài khoản">
                            <?php if (!empty($currentUserAvatar)): ?>
                            <span class="avatar avatar-sm rounded-circle" style="background-image: url('<?= $escape($baseUrl . '/' . ltrim($currentUserAvatar, '/')) ?>'); background-size: cover; background-position: center;"></span>
                        <?php else: ?>
                            <span class="avatar avatar-sm rounded-circle bg-primary-lt text-primary fw-bold">
                                <?= $escape($headerInitials) ?>
                            </span>
                        <?php endif; ?>
                            <span class="d-none d-sm-block ps-2 text-start">
                                <span class="fw-medium d-block"><?= $escape($currentFullName) ?></span>
                                <?php if (mb_strtolower(trim((string)$currentFullName)) !== mb_strtolower(trim((string)$displayRole))): ?>
                                    <span class="small text-secondary"><?= $escape($displayRole) ?></span>
                                <?php endif; ?>
                            </span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
                            <div class="dropdown-header">
                                <span class="d-block fw-bold text-dark"><?= $escape($currentFullName) ?></span>
                                <?php if (mb_strtolower(trim((string)$currentFullName)) !== mb_strtolower(trim((string)$displayRole))): ?>
                                    <span class="small text-secondary"><?= $escape($displayRole) ?></span>
                                <?php endif; ?>
                            </div>
                            <a href="<?= $escape($baseUrl) ?>/dashboard" class="dropdown-item">
                                <i class="ti ti-dashboard me-2"></i>Bảng điều khiển tổng quan
                            </a>
                            <a href="<?= $escape($baseUrl) ?>/profile" class="dropdown-item">
                                <i class="ti ti-user me-2"></i>Hồ sơ cá nhân
                            </a>
                            <div class="dropdown-divider"></div>
                            <form action="<?= $escape($baseUrl) ?>/logout" method="POST" class="m-0 p-0">
                                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                <button type="submit" class="dropdown-item text-danger border-0 bg-transparent w-100 text-start">
                                    <i class="ti ti-logout me-2"></i>Đăng xuất
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <a href="#" class="nav-link d-flex lh-1 text-reset p-0" data-bs-toggle="dropdown" aria-label="Tài khoản">
                            <span class="avatar avatar-sm bg-secondary-lt">
                                <i class="ti ti-user fs-2"></i>
                            </span>
                            <span class="d-none d-sm-block ps-2 text-start">
                                <span class="fw-medium d-block">Hệ thống quản lý</span>
                                <span class="small text-secondary">Chưa đăng nhập</span>
                            </span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
                            <a href="<?= $escape($baseUrl) ?>/login" class="dropdown-item">
                                <i class="ti ti-login me-2"></i>Đăng nhập tài khoản
                            </a>
                        </div>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>
        <?php endif; ?>

        <?php if (empty($hidePageHeader)): ?>
        <div class="page-header d-print-none py-2">
            <div class="container-xl">
                <div class="row g-2 align-items-center">
                    <div class="col">
                        <?php if (!empty($pagePretitle) && $pagePretitle !== 'HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN SINH VIÊN'): ?>
                            <div class="page-pretitle text-secondary"><?= $escape($pagePretitle) ?></div>
                        <?php endif; ?>
                        <h1 class="page-title"><?= $escape($pageHeading) ?></h1>
                        <?php if (!empty($pageDescription) && $pageDescription !== 'HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN SINH VIÊN' && mb_strtolower(trim((string)$pageDescription)) !== mb_strtolower(trim((string)$pageHeading))): ?>
                            <div class="text-secondary mt-1"><?= $escape($pageDescription) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($pageActions)): ?>
                        <div class="col-12 col-sm-auto ms-sm-auto text-sm-end d-print-none">
                            <?= $pageActions ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <main class="page-body mt-2">
