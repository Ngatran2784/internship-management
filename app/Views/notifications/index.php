<?php
/** Danh sách thông báo của người dùng đang đăng nhập. */
$pageTitle = 'Thông báo';
$pageHeading = 'Thông báo';
$pageDescription = 'Thông báo theo sự kiện nghiệp vụ liên quan đến bạn';
$activePage = 'notifications';
require dirname(__DIR__) . '/layouts/header.php';
$escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES, 'UTF-8');
?>
<div class="container-xl my-4">
    <?php if (!empty($success)): ?><div class="alert alert-success"><?= $escape($success) ?></div><?php endif; ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="btn-group">
            <a class="btn btn-sm <?= $unreadOnly ? 'btn-outline-primary' : 'btn-primary' ?>" href="<?= $escape($baseUrl) ?>/notifications">Tất cả</a>
            <a class="btn btn-sm <?= $unreadOnly ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= $escape($baseUrl) ?>/notifications?filter=unread">Chưa đọc</a>
        </div>
        <form method="post" action="<?= $escape($baseUrl) ?>/notifications/read"><input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
            <button class="btn btn-sm btn-outline-secondary">Đánh dấu tất cả đã đọc</button></form>
    </div>
    <div class="list-group" data-notifications>
        <?php foreach ($notifications as $n): ?>
            <form method="post" action="<?= $escape($baseUrl) ?>/notifications/read" class="list-group-item <?= $n['read_at'] === null ? 'bg-azure-lt' : '' ?>" data-notification-id="<?= (int)$n['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                <button class="btn btn-link p-0 text-start text-reset w-100 text-decoration-none">
                    <div class="d-flex justify-content-between"><strong><?= $escape($n['title']) ?></strong><span class="small text-secondary"><?= $escape($n['created_at']) ?></span></div>
                    <?php if (!empty($n['body'])): ?><div class="small text-secondary"><?= $escape($n['body']) ?></div><?php endif; ?>
                </button>
            </form>
        <?php endforeach; ?>
        <?php if (!$notifications): ?><div class="list-group-item text-secondary">Không có thông báo.</div><?php endif; ?>
    </div>
    <div class="mt-3"><?= \App\Core\Pager::footer($pager, $baseUrl . '/notifications', $unreadOnly ? ['filter' => 'unread'] : []) ?></div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
