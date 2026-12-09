<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Khóa đăng nhập tạm thời theo định danh (tên đăng nhập/email viết thường).
 * Khóa theo chuỗi đã nhập, không phụ thuộc tài khoản có tồn tại hay không, nên không lộ
 * danh sách tài khoản. Chỉ lưu băm SHA-256 của định danh.
 *
 * Quy tắc: sai liên tiếp đủ login_max_attempts lần -> khóa login_lock_minutes phút.
 * Hết thời gian khóa, lần sai kế tiếp bắt đầu đếm lại từ 1. Đăng nhập đúng xóa bộ đếm.
 */
final class LoginThrottle
{
    public static function hash(string $identifier): string
    {
        return hash('sha256', mb_strtolower(trim($identifier), 'UTF-8'));
    }

    /** Số giây còn bị khóa, 0 nếu không bị khóa. */
    public static function lockedSeconds(string $identifier, ?PDO $db = null): int
    {
        $db ??= Database::getConnection();
        $stmt = $db->prepare('SELECT GREATEST(TIMESTAMPDIFF(SECOND, NOW(), locked_until), 0)
                              FROM login_attempts WHERE identifier_hash = ? AND locked_until > NOW()');
        $stmt->execute([self::hash($identifier)]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /** Ghi một lần sai. Trả về true nếu lần sai này làm tài khoản bị khóa. */
    public static function fail(string $identifier, ?PDO $db = null): bool
    {
        $db ??= Database::getConnection();
        $max = SystemSetting::int('login_max_attempts');
        $minutes = SystemSetting::int('login_lock_minutes');
        $hash = self::hash($identifier);
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT failed_count, locked_until FROM login_attempts WHERE identifier_hash = ? FOR UPDATE');
            $stmt->execute([$hash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $expiredLock = $row && $row['locked_until'] !== null && strtotime((string)$row['locked_until']) <= time();
            $count = (!$row || $expiredLock) ? 1 : (int)$row['failed_count'] + 1;
            $lock = $count >= $max;
            $db->prepare(
                'INSERT INTO login_attempts (identifier_hash, failed_count, last_failed_at, locked_until)
                 VALUES (?, ?, NOW(), ' . ($lock ? 'NOW() + INTERVAL ? MINUTE' : 'NULL') . ')
                 ON DUPLICATE KEY UPDATE failed_count = VALUES(failed_count), last_failed_at = VALUES(last_failed_at),
                    locked_until = VALUES(locked_until)'
            )->execute($lock ? [$hash, $count, $minutes] : [$hash, $count]);
            $db->commit();
            return $lock;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function clear(string $identifier, ?PDO $db = null): void
    {
        ($db ?? Database::getConnection())->prepare('DELETE FROM login_attempts WHERE identifier_hash = ?')
            ->execute([self::hash($identifier)]);
    }
}
