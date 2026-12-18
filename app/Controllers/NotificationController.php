<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Notification;

/** Thông báo của chính người dùng đang đăng nhập (mọi vai trò). Không xem được thông báo của người khác. */
final class NotificationController extends Controller
{
    public function index(): void
    {
        AuthController::requireLogin();
        $unread = ($_GET['filter'] ?? '') === 'unread';
        $pager = \App\Core\Pager::slice(Notification::forUser((int)AuthController::id(), $unread));
        $this->render('notifications/index', [
            'pager' => $pager, 'notifications' => $pager['rows'], 'unreadOnly' => $unread,
            'csrf' => AuthController::csrfToken(), 'success' => AuthController::pullFlash('success'),
        ]);
    }

    /** POST: mở một thông báo (đánh dấu đã đọc rồi chuyển tới trang liên quan) hoặc đánh dấu tất cả đã đọc. */
    public function read(): void
    {
        AuthController::requireLogin();
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        $user = (int)AuthController::id();
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        if ($id === null) {
            Notification::markRead($user);
            AuthController::setFlash('success', 'Đã đánh dấu tất cả thông báo là đã đọc.');
            $this->redirect('/notifications');
        }
        $link = Notification::linkFor($user, $id);
        if ($link === null) {
            http_response_code(404);
            echo 'Không tìm thấy thông báo.';
            return;
        }
        Notification::markRead($user, $id);
        $this->redirect($link);
    }
}
