<?php
declare(strict_types=1);

namespace App\Models;

use App\Controllers\AuthController;
use App\Core\Database;
use PDO;

/**
 * Nhật ký hoạt động hệ thống.
 *
 * Hai nhóm sự kiện:
 * - Bảo mật/quản trị (SECURITY_ACTIONS): đăng nhập, khóa đăng nhập, đăng xuất, quản lý tài khoản,
 *   phân quyền, cấu hình và thao tác dữ liệu của quản trị viên. Luôn được ghi, không tắt được.
 * - Nghiệp vụ: duyệt đề tài, phân công. Ghi khi cấu hình audit_business_events = 1.
 *
 * Không bao giờ lưu mật khẩu, token, CSRF hay tên đăng nhập đã nhập ở lần đăng nhập thất bại.
 * Lỗi ghi được đưa vào error_log để không làm hỏng nghiệp vụ chính.
 */
final class AuditLog
{
    public const ACTIONS = [
        'login' => 'Đăng nhập',
        'login_locked' => 'Khóa đăng nhập tạm thời',
        'logout' => 'Đăng xuất',
        'create' => 'Thêm dữ liệu',
        'update' => 'Sửa dữ liệu',
        'delete' => 'Xóa dữ liệu',
        'roles' => 'Thay đổi quyền',
        'status' => 'Đổi trạng thái tài khoản',
        'settings' => 'Lưu cấu hình',
        'settings_reset' => 'Khôi phục cấu hình mặc định',
        'approve' => 'Duyệt đề tài',
        'reject' => 'Từ chối đề tài',
        'assign' => 'Phân công sinh viên',
        'publish' => 'Công bố phân công',
        'unpublish' => 'Rút lại công bố phân công',
        'cancel' => 'Hủy phân công',
        'assign_reviewer' => 'Gán giảng viên phản biện',
        'assignment_exception' => 'Phân công ngoại lệ',
        'topic_supervisor' => 'Chỉ định giảng viên hướng dẫn',
        'confirm_eligibility' => 'Xác nhận danh sách đủ điều kiện',
        'update_reviewer_quota' => 'Cập nhật chỉ tiêu phản biện',
        'submit' => 'Hoàn thành phiếu chấm',
        'lock' => 'Khóa điểm',
        'publish_result' => 'Công bố kết quả đánh giá',
        'rubric' => 'Quản lý bộ tiêu chí',
        'apply' => 'Ứng tuyển vị trí thực tập',
        'application' => 'Xử lý đơn ứng tuyển',
        'position_status' => 'Đổi trạng thái vị trí thực tập',
    ];

    public const SECURITY_ACTIONS = [
        'login', 'login_locked', 'logout', 'create', 'update', 'delete', 'roles', 'status', 'settings', 'settings_reset',
    ];

    public const TARGETS = [
        'user' => 'Tài khoản',
        'period' => 'Đợt thực tập / đồ án',
        'milestone' => 'Mốc tiến độ',
        'topic' => 'Đề tài',
        'assignment' => 'Phân công',
        'academic_record' => 'Dữ liệu học tập',
        'rubric' => 'Bộ tiêu chí',
        'rubric_evaluation' => 'Phiếu chấm',
        'position' => 'Vị trí thực tập',
        'application' => 'Đơn ứng tuyển',
        'system_settings' => 'Cấu hình hệ thống',
    ];

    public const ROLE_LABELS = Role::LABELS + ['guest' => 'Chưa xác thực', 'unknown' => 'Chưa xác định'];

    /** Thao tác quản trị: chỉ ghi khi người thực hiện có vai trò admin (giữ hành vi cũ). */
    public static function admin(string $action, string $type, ?int $id = null, bool $success = true, ?string $description = null): void
    {
        if (!AuthController::hasRole('admin')) {
            return;
        }
        self::record(AuthController::id(), (string)($_SESSION['username'] ?? ''), 'admin', $action, $type, $id, $success, $description);
    }

    /**
     * Sự kiện nghiệp vụ của người dùng hiện tại (mọi vai trò), ví dụ duyệt đề tài, phân công.
     * $role là vai trò dùng để thực hiện; mặc định là vai trò cao nhất của phiên.
     */
    public static function event(string $action, string $type, ?int $id, bool $success = true, ?string $description = null, ?string $role = null): void
    {
        if (!in_array($action, self::SECURITY_ACTIONS, true) && SystemSetting::all()['audit_business_events'] !== '1') {
            return;
        }
        $role ??= AuthController::primaryRole() ?? 'unknown';
        self::record(AuthController::id(), (string)($_SESSION['username'] ?? 'Chưa xác thực'), $role, $action, $type, $id, $success, $description);
    }

    public static function login(bool $success, ?string $description = null): void
    {
        // Không ghi định danh đã nhập ở lần thất bại để tránh lộ mật khẩu gõ nhầm vào ô tên đăng nhập.
        $id = $success ? AuthController::id() : null;
        self::record(
            $id,
            $success ? (string)$_SESSION['username'] : 'Chưa xác thực',
            $success ? (AuthController::primaryRole() ?? 'unknown') : 'guest',
            'login', 'user', $id, $success, $description
        );
    }

    public static function loginLocked(): void
    {
        self::record(null, 'Chưa xác thực', 'guest', 'login_locked', 'user', null, false,
            'Tạm khóa đăng nhập do nhập sai vượt số lần cho phép.');
    }

    public static function logout(): void
    {
        if (AuthController::id() !== null) {
            self::record(AuthController::id(), (string)($_SESSION['username'] ?? ''), AuthController::primaryRole() ?? 'unknown',
                'logout', 'user', AuthController::id(), true, null);
        }
    }

    private static function record(?int $actorId, string $actorName, string $role, string $action, string $type,
        ?int $id, bool $success, ?string $description): void
    {
        $ip = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null;
        $description = $description === null ? null : mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $description) ?? ''), 0, 500);
        try {
            Database::getConnection()->prepare(
                'INSERT INTO audit_logs
                 (actor_id, actor_name, actor_role, action, target_type, target_id, result, description, ip_address, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $actorId, mb_substr($actorName !== '' ? $actorName : 'Chưa xác định', 0, 255), mb_substr($role, 0, 32),
                $action, $type, $id, $success ? 'success' : 'failure', $description ?: null, $ip, date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            error_log('Audit log write failed: ' . $e->getMessage());
        }
    }

    /**
     * Một trang nhật ký theo bộ lọc đã kiểm tra.
     * Bộ lọc: q (nội dung), actor (tên đăng nhập, khớp một phần), role, action, result, from, to (Y-m-d).
     *
     * @return array{rows: list<array>, total: int, pages: int, page: int, limit: int}
     */
    public static function page(array $filters, int $page, int $limit): array
    {
        [$where, $params] = self::where($filters);
        $db = Database::getConnection();
        $count = $db->prepare('SELECT COUNT(*) FROM audit_logs l LEFT JOIN users u ON u.id = l.actor_id' . $where);
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $pages = max(1, (int)ceil($total / $limit));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $limit;
        $stmt = $db->prepare(
            'SELECT l.id, l.actor_id, l.actor_name, l.actor_role, l.action, l.target_type, l.target_id, l.result,
                    l.description, l.ip_address, l.created_at, u.full_name AS actor_full_name
             FROM audit_logs l LEFT JOIN users u ON u.id = l.actor_id' . $where
            . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($params);
        return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total, 'pages' => $pages, 'page' => $page, 'limit' => $limit];
    }

    /** Bốn chỉ số tổng quan tính trên toàn bộ bảng nhật ký. */
    public static function summary(): array
    {
        $row = Database::getConnection()->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY), 0) AS today,
                    COALESCE(SUM(result = 'success'), 0) AS success,
                    COALESCE(SUM(result = 'failure'), 0) AS failure
             FROM audit_logs"
        )->fetch(PDO::FETCH_ASSOC);
        return array_map('intval', $row);
    }

    /** @return array{0: string, 1: list<string>} */
    private static function where(array $filters): array
    {
        $conditions = [];
        $params = [];
        $like = static fn(string $v): string => '%' . addcslashes($v, '%_\\') . '%';
        if (($filters['q'] ?? '') !== '') {
            $conditions[] = '(l.actor_name LIKE ? OR l.target_type LIKE ? OR l.action LIKE ? OR l.description LIKE ? OR u.full_name LIKE ?)';
            array_push($params, ...array_fill(0, 5, $like($filters['q'])));
        }
        if (($filters['actor'] ?? '') !== '') {
            $conditions[] = 'l.actor_name LIKE ?';
            $params[] = $like($filters['actor']);
        }
        foreach (['role' => 'l.actor_role = ?', 'action' => 'l.action = ?', 'result' => 'l.result = ?'] as $key => $condition) {
            if (($filters[$key] ?? '') !== '') {
                $conditions[] = $condition;
                $params[] = $filters[$key];
            }
        }
        if (($filters['from'] ?? '') !== '') {
            $conditions[] = 'l.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (($filters['to'] ?? '') !== '') {
            $conditions[] = 'l.created_at < ? + INTERVAL 1 DAY';
            $params[] = $filters['to'];
        }
        return [($conditions ? ' WHERE ' . implode(' AND ', $conditions) : ''), $params];
    }
}
