<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Phạm vi truy cập của tài khoản Đại diện doanh nghiệp đối với một phân công thực tập.
 *
 * Một phân công thuộc phạm vi khi phân công đã công bố, đề tài và đợt là loại thực tập, và:
 *  - đề tài do chính tài khoản đề xuất (topics.proposer_id), hoặc
 *  - sinh viên đang/đã được tiếp nhận (position_placements active/completed) vào vị trí của doanh nghiệp
 *    mà tài khoản là đại diện đang hoạt động, và doanh nghiệp đang hợp tác.
 *
 * Nếu CSDL chưa có migration doanh nghiệp/vị trí, chỉ áp dụng điều kiện người đề xuất.
 */
final class EnterpriseAccess
{
    private static array $ready = [];

    /** Điều kiện SQL theo tiếp nhận vị trí, dùng tham số $param (id tài khoản đại diện). */
    public static function placementCondition(string $assignmentColumn, string $param): string
    {
        if (!self::placementsReady()) {
            return '0 = 1';
        }

        return "EXISTS (SELECT 1 FROM position_placements ea_pp
                    JOIN internship_positions ea_ip ON ea_ip.id = ea_pp.position_id
                    JOIN enterprises ea_e ON ea_e.id = ea_ip.enterprise_id AND ea_e.status = 'active'
                    JOIN enterprise_representatives ea_r ON ea_r.enterprise_id = ea_ip.enterprise_id
                         AND ea_r.status = 'active' AND ea_r.user_id = {$param}
                   WHERE ea_pp.assignment_id = {$assignmentColumn} AND ea_pp.status IN ('active', 'completed'))";
    }

    /** Tài khoản đại diện có quyền theo dõi phân công thực tập đã công bố hay không. */
    public static function canAccessAssignment(int $userId, int $assignmentId): bool
    {
        if ($userId <= 0 || $assignmentId <= 0) {
            return false;
        }
        $stmt = Database::getConnection()->prepare(
            "SELECT 1 FROM topic_assignments a
               JOIN topics t ON t.id = a.topic_id
               JOIN internship_periods p ON p.id = a.period_id
              WHERE a.id = :assignment_id AND a.status = 'published'
                AND t.type = 'internship' AND p.type = 'internship'
                AND (t.proposer_id = :proposer OR " . self::placementCondition('a.id', ':representative') . ')
              LIMIT 1'
        );
        $params = [':assignment_id' => $assignmentId, ':proposer' => $userId];
        if (self::placementsReady()) {
            $params[':representative'] = $userId;
        }
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    /** Có đủ bảng tiếp nhận vị trí hay không. Dùng SHOW TABLES, không quét information_schema. */
    public static function placementsReady(): bool
    {
        $pdo = Database::getConnection();
        $key = spl_object_id($pdo);
        if (!isset(self::$ready[$key])) {
            $ready = true;
            foreach (['position_placements', 'internship_positions', 'enterprises', 'enterprise_representatives'] as $table) {
                $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
                $ready = $ready && $stmt !== false && $stmt->fetchColumn() !== false;
            }
            self::$ready[$key] = $ready;
        }

        return self::$ready[$key];
    }
}
