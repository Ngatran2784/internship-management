<header class="ui-topbar d-print-none">
    <div class="ui-topbar-start">
        <button type="button" class="ui-icon-button d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#ui-sidebar" aria-controls="ui-sidebar" aria-label="Mở hoặc đóng menu"><i class="ti ti-menu-2" aria-hidden="true"></i></button>
        <button type="button" class="ui-icon-button d-none d-lg-inline-flex" data-ui-sidebar-toggle aria-controls="ui-sidebar" aria-expanded="true" aria-label="Thu gọn menu"><i class="ti ti-layout-sidebar-left-collapse" aria-hidden="true"></i></button>
        <span class="ui-topbar-divider"></span>
        <nav class="ui-breadcrumb" aria-label="Đường dẫn trang">
            <a href="<?= $escape($baseUrl) ?>/dashboard" aria-label="<?= $escape($navigationLabels['/dashboard']) ?>"><i class="ti ti-home" aria-hidden="true"></i></a>
            <?php if ($active !== '' && $active !== '/dashboard' && ($navigationLabels[$active] ?? '') !== $pageHeading): ?>
                <i class="ti ti-chevron-right" aria-hidden="true"></i><a class="ui-breadcrumb-parent" href="<?= $escape($baseUrl . $active) ?>"><?= $escape($navigationLabels[$active] ?? '') ?></a>
            <?php endif; ?>
            <i class="ti ti-chevron-right" aria-hidden="true"></i><span><?= $escape($pageHeading) ?></span>
        </nav>
    </div>
    <?php $unreadNotifications = \App\Models\Notification::unreadCount((int)($_SESSION['user_id'] ?? 0)); ?>
    <div class="d-flex align-items-center gap-2">
    <a class="ui-icon-button position-relative" href="<?= $escape($baseUrl) ?>/notifications" aria-label="Thông báo<?= $unreadNotifications ? ' (' . $unreadNotifications . ' chưa đọc)' : '' ?>" data-notification-bell>
        <i class="ti ti-bell" aria-hidden="true"></i>
        <?php if ($unreadNotifications > 0): ?><span class="badge bg-red text-white position-absolute top-0 start-100 translate-middle badge-pill" data-unread-count><?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?></span><?php endif; ?>
    </a>
    <div class="dropdown">
        <button class="ui-account" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Tài khoản">
            <?php if ($currentUserAvatar): ?>
                <img class="ui-account-avatar" src="<?= $escape($baseUrl . '/' . ltrim($currentUserAvatar, '/')) ?>" alt="">
            <?php else: ?><span class="ui-account-avatar"><?= $escape($headerInitials) ?></span><?php endif; ?>
            <span class="ui-account-copy"><strong><?= $escape($currentFullName) ?></strong><small><?= $escape($displayRole) ?></small></span><i class="ti ti-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="dropdown-menu dropdown-menu-end ui-account-menu">
            <div class="dropdown-header"><?= $escape($displayRole) ?></div>
            <a class="dropdown-item" href="<?= $escape($baseUrl) ?>/profile"><i class="ti ti-user me-2" aria-hidden="true"></i>Hồ sơ cá nhân</a>
            <a class="dropdown-item" href="<?= $escape($baseUrl) ?>/dashboard"><i class="ti ti-layout-dashboard me-2" aria-hidden="true"></i><?= $escape($navigationLabels['/dashboard']) ?></a>
            <div class="dropdown-divider"></div>
            <form action="<?= $escape($baseUrl) ?>/logout" method="POST" class="m-0">
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <button type="submit" class="dropdown-item text-danger"><i class="ti ti-logout me-2" aria-hidden="true"></i>Đăng xuất</button>
            </form>
        </div>
    </div>
    </div>
</header>
