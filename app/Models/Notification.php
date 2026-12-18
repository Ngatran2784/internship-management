<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Thông báo trong hệ thống. Được tạo trong cùng giao dịch với sự kiện nghiệp vụ (duyệt đề tài, công bố phân công,
 * gán phản biện, nhận xét báo cáo, công bố điểm, xét đơn ứng tuyển, duyệt vị trí...).
 * Gửi thông báo không bao giờ làm hỏng nghiệp vụ chính: nếu CSDL chưa có bảng (chưa nâng cấp) thì bỏ qua.
 */
final class Notification
{
    private static ?bool $ready = null;

    /** @param int[] $userIds */
    public static function send(array $userIds, string $type, string $title, ?string $body = null, ?string $link = null): int
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        if (!$userIds || !self::ready()) {
            return 0;
        }
        if ($link !== null && (!str_starts_with($link, '/') || str_starts_with($link, '//'))) {
            $link = null; // chỉ cho phép liên kết nội bộ, tránh chuyển hướng ra ngoài
        }
        $pdo = Database::getConnection();
        $statement = $pdo->prepare('INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)');
        foreach (array_chunk($userIds, 500) as $chunk) {
            foreach ($chunk as $id) {
                $statement->execute([$id, mb_substr($type, 0, 40), mb_substr($title, 0, 255), $body === null ? null : mb_substr($body, 0, 1000), $link]);
            }
        }
        return count($userIds);
    }

    public static function unreadCount(int $userId): int
    {
        if (!self::ready()) {
            return 0;
        }
        $s = Database::getConnection()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $s->execute([$userId]);
        return (int)$s->fetchColumn();
    }

    public static function forUser(int $userId, bool $unreadOnly = false, int $limit = 200): array
    {
        if (!self::ready()) {
            return [];
        }
        $s = Database::getConnection()->prepare('SELECT * FROM notifications WHERE user_id = ?' . ($unreadOnly ? ' AND read_at IS NULL' : '')
            . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)));
        $s->execute([$userId]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Đánh dấu đã đọc: một thông báo của chính người dùng, hoặc tất cả ($id = null). Trả về số dòng đổi. */
    public static function markRead(int $userId, ?int $id = null): int
    {
        if (!self::ready()) {
            return 0;
        }
        $s = Database::getConnection()->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL' . ($id !== null ? ' AND id = ?' : ''));
        $s->execute($id !== null ? [$userId, $id] : [$userId]);
        return $s->rowCount();
    }

    /** Liên kết của một thông báo thuộc người dùng (để mở và đánh dấu đã đọc). */
    public static function linkFor(int $userId, int $id): ?string
    {
        if (!self::ready()) {
            return null;
        }
        $s = Database::getConnection()->prepare('SELECT link FROM notifications WHERE id = ? AND user_id = ?');
        $s->execute([$id, $userId]);
        $link = $s->fetchColumn();
        return $link === false ? null : ($link ?: '/notifications');
    }

    /** Người dùng có vai trò cho trước (đang hoạt động). */
    public static function usersWithRole(string $role): array
    {
        $s = Database::getConnection()->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.name = ? AND u.status = 1");
        $s->execute([$role]);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Đại diện đang hoạt động của doanh nghiệp sở hữu vị trí. */
    public static function representativesOfPosition(int $positionId): array
    {
        $s = Database::getConnection()->prepare("SELECT er.user_id FROM internship_positions ip JOIN enterprise_representatives er ON er.enterprise_id = ip.enterprise_id AND er.status = 'active' WHERE ip.id = ?");
        $s->execute([$positionId]);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    }

    private static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = (bool)Database::getConnection()->query("SHOW TABLES LIKE 'notifications'")->fetchColumn();
            } catch (Throwable) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }
}
