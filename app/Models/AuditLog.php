<?php
declare(strict_types=1);

namespace App\Models;

use App\Controllers\AuthController;
use App\Core\Database;

final class AuditLog
{
    public const ACTIONS = [
        'login' => 'Đăng nhập',
        'create' => 'Thêm dữ liệu',
        'update' => 'Sửa dữ liệu',
        'delete' => 'Xóa dữ liệu',
        'roles' => 'Thay đổi quyền',
        'status' => 'Đổi trạng thái tài khoản',
        'settings' => 'Lưu cấu hình',
    ];

    public static function admin(string $action, string $type, ?int $id = null, bool $success = true): void
    {
        if (!AuthController::hasRole('admin')) {
            return;
        }
        self::record(AuthController::id(), $_SESSION['username'], 'admin', $action, $type, $id, $success);
    }

    public static function login(bool $success): void
    {
        // Do not record credentials or the identifier submitted by a failed attempt.
        $id = $success ? AuthController::id() : null;
        self::record(
            $id,
            $success ? $_SESSION['username'] : 'Chưa xác thực',
            $success ? (AuthController::roles()[0] ?? 'unknown') : 'guest',
            'login', 'user', $id, $success
        );
    }

    private static function record(
        ?int $actorId,
        string $actorName,
        string $role,
        string $action,
        string $type,
        ?int $id,
        bool $success
    ): void {
        try {
            $stmt = Database::getConnection()->prepare(
                'INSERT INTO audit_logs
                 (actor_id, actor_name, actor_role, action, target_type, target_id, result, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $actorId, $actorName, $role,
                $action, $type, $id, $success ? 'success' : 'failure', date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            error_log('Audit log write failed.');
        }
    }

    public static function page(array $filters, int $page, int $limit): array
    {
        $conditions = [];
        $params = [];
        if ($filters['q'] !== '') {
            $conditions[] = '(actor_name LIKE ? OR target_type LIKE ?)';
            $params[] = '%' . $filters['q'] . '%';
            $params[] = '%' . $filters['q'] . '%';
        }
        foreach (['actor' => 'actor_name = ?', 'action' => 'action = ?', 'from' => 'created_at >= ?', 'to' => 'created_at <= ?'] as $key => $condition) {
            if ($filters[$key] !== '') {
                $conditions[] = $condition;
                $params[] = $key === 'to' ? $filters[$key] . ' 23:59:59' : $filters[$key];
            }
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $db = Database::getConnection();
        $count = $db->prepare('SELECT COUNT(*) FROM audit_logs' . $where);
        $count->execute($params);
        $pages = max(1, (int)ceil((int)$count->fetchColumn() / $limit));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $limit;
        $stmt = $db->prepare('SELECT * FROM audit_logs' . $where . " ORDER BY created_at DESC, id DESC LIMIT $limit OFFSET $offset");
        $stmt->execute($params);
        return ['rows' => $stmt->fetchAll(), 'pages' => $pages, 'page' => $page];
    }
}
