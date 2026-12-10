<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Giảng viên hướng dẫn (GVHD) của đề tài thực tập.
 *
 * - Người đề xuất đề tài có thể là giảng viên hoặc đại diện doanh nghiệp. Chỉ tài khoản có vai trò giảng viên
 *   mới được làm GVHD; tài khoản doanh nghiệp không bao giờ được ghi vào topic_assignments.lecturer_id.
 * - Đề tài thực tập do người không có vai trò giảng viên đề xuất (ví dụ doanh nghiệp) phải được Trưởng bộ môn
 *   chỉ định GVHD khi duyệt hoặc sau khi duyệt. GVHD được lưu ở project_topic_details.supervisor_id
 *   (bảng mà luồng phân công thực tập đã đọc sẵn).
 * - GVHD phải đang hoạt động và còn chỉ tiêu hướng dẫn trong đợt (chỉ tiêu cấu hình của đợt,
 *   hoặc mặc định TopicMatchingService::DEFAULT_MAX_STUDENTS_PER_LECTURER khi đợt chưa cấu hình).
 */
final class TopicSupervisor
{
    public const DEFAULT_QUOTA = 5;

    public function __construct(private ?PDO $pdo = null)
    {
        $this->pdo ??= Database::getConnection();
    }

    public function ready(): bool
    {
        return TopicAssignment::tableExists($this->pdo, 'project_topic_details');
    }

    /** Tài khoản đang hoạt động và có vai trò giảng viên. */
    public function isActiveLecturer(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM users u
            JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id AND r.name = 'lecturer'
            WHERE u.id = ? AND u.status = 1 LIMIT 1");
        $stmt->execute([$userId]);
        return $stmt->fetchColumn() !== false;
    }

    /** Đề tài thực tập cần Trưởng bộ môn chỉ định GVHD (người đề xuất không phải giảng viên). */
    public function needsAssignedSupervisor(array $topic): bool
    {
        return ($topic['type'] ?? '') === Topic::TYPE_INTERNSHIP
            && !in_array('lecturer', User::getRoles((int)($topic['proposer_id'] ?? 0)), true);
    }

    /** GVHD đã chỉ định cho đề tài, hoặc null. */
    public function current(int $topicId): ?int
    {
        if (!$this->ready()) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT supervisor_id FROM project_topic_details WHERE topic_id = ?');
        $stmt->execute([$topicId]);
        $id = $stmt->fetchColumn();
        return $id === false || $id === null ? null : (int)$id;
    }

    /** GVHD hiệu lực của đề tài thực tập: chỉ định riêng, hoặc người đề xuất nếu là giảng viên; null nếu chưa có. */
    public function effective(array $topic): ?int
    {
        $assigned = $this->current((int)$topic['id']);
        if ($assigned !== null) {
            return $assigned;
        }
        return $this->needsAssignedSupervisor($topic) ? null : (int)$topic['proposer_id'];
    }

    /** Chỉ tiêu còn lại của giảng viên trong đợt (không tính các phân công có id trong $excludeAssignments). */
    public function remainingQuota(int $lecturerId, int $periodId, array $excludeAssignments = []): int
    {
        $configured = TopicAssignment::configuredLecturerQuotas($this->pdo, $periodId);
        $quota = $configured === null ? self::DEFAULT_QUOTA : (int)($configured[$lecturerId] ?? 0);
        $sql = "SELECT COUNT(*) FROM topic_assignments WHERE period_id = ? AND lecturer_id = ? AND status <> 'cancelled'";
        $params = [$periodId, $lecturerId];
        $exclude = array_values(array_filter(array_map('intval', $excludeAssignments)));
        if ($exclude) {
            $sql .= ' AND id NOT IN (' . implode(',', array_fill(0, count($exclude), '?')) . ')';
            array_push($params, ...$exclude);
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $quota - (int)$stmt->fetchColumn();
    }

    /**
     * Chỉ định hoặc đổi GVHD cho đề tài thực tập (Trưởng bộ môn).
     * Các phân công chưa hủy của đề tài được chuyển sang GVHD mới khi: còn ở dạng nháp, hoặc đã công bố nhưng
     * GVHD đang ghi không có vai trò giảng viên (dữ liệu sai cần sửa) và chưa có phiếu chấm GVHD.
     * Trả về số phân công đã chuyển.
     */
    public function assign(int $topicId, int $lecturerId, ?int $actorId = null): int
    {
        if (!$this->ready()) {
            throw new InvalidArgumentException('Chưa cài đặt bảng project_topic_details để lưu giảng viên hướng dẫn.');
        }
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare('SELECT t.id, t.type, t.status, t.period_id, t.proposer_id, p.status AS period_status
                FROM topics t JOIN internship_periods p ON p.id = t.period_id WHERE t.id = ? FOR UPDATE');
            $stmt->execute([$topicId]);
            $topic = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$topic) {
                throw new InvalidArgumentException('Đề tài không tồn tại.');
            }
            if ($topic['type'] !== Topic::TYPE_INTERNSHIP) {
                throw new InvalidArgumentException('Giảng viên hướng dẫn của đề tài đồ án được chỉ định trong quy trình phân công đồ án.');
            }
            if (!in_array($topic['status'], [Topic::STATUS_PENDING, Topic::STATUS_APPROVED], true)) {
                throw new InvalidArgumentException('Chỉ chỉ định giảng viên hướng dẫn cho đề tài đang chờ duyệt hoặc đã duyệt.');
            }
            if ($topic['period_status'] === InternshipPeriod::STATUS_CLOSED) {
                throw new InvalidArgumentException('Đợt đã kết thúc, không thể thay đổi giảng viên hướng dẫn.');
            }
            if (!$this->isActiveLecturer($lecturerId)) {
                throw new InvalidArgumentException('Giảng viên hướng dẫn phải là tài khoản có vai trò giảng viên và đang hoạt động.');
            }

            $rows = $this->pdo->prepare("SELECT a.id, a.status, a.lecturer_id, ar.lecturer_id AS reviewer_id
                FROM topic_assignments a LEFT JOIN assignment_reviewers ar ON ar.assignment_id = a.id
                WHERE a.topic_id = ? AND a.status <> 'cancelled' FOR UPDATE");
            $rows->execute([$topicId]);
            $move = [];
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ((int)$row['lecturer_id'] === $lecturerId) {
                    continue;
                }
                $wrongLecturer = !in_array('lecturer', User::getRoles((int)$row['lecturer_id']), true);
                if ($row['status'] === TopicAssignment::STATUS_DRAFT
                    || ($wrongLecturer && !$this->hasSupervisorForm((int)$row['id']))) {
                    if ((int)($row['reviewer_id'] ?? 0) === $lecturerId) {
                        throw new InvalidArgumentException('Giảng viên này đang là phản biện của một sinh viên thuộc đề tài; không thể đồng thời là hướng dẫn.');
                    }
                    $move[] = (int)$row['id'];
                }
            }
            if ($this->remainingQuota($lecturerId, (int)$topic['period_id'], $move) - count($move) < ($move ? 0 : 1)) {
                throw new InvalidArgumentException('Giảng viên đã hết chỉ tiêu hướng dẫn trong đợt.');
            }

            $this->pdo->prepare("INSERT INTO project_topic_details (topic_id, supervisor_id, fields) VALUES (?, ?, '{}')
                ON DUPLICATE KEY UPDATE supervisor_id = VALUES(supervisor_id)")->execute([$topicId, $lecturerId]);
            if ($move) {
                $this->pdo->prepare('UPDATE topic_assignments SET lecturer_id = ? WHERE id IN ('
                    . implode(',', array_fill(0, count($move), '?')) . ')')->execute([$lecturerId, ...$move]);
            }
            if ($own) {
                $this->pdo->commit();
            }
            return count($move);
        } catch (Throwable $error) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function hasSupervisorForm(int $assignmentId): bool
    {
        if (!TopicAssignment::tableExists($this->pdo, 'rubric_evaluations')) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM rubric_evaluations WHERE assignment_id = ? AND form_type = 'supervisor'");
        $stmt->execute([$assignmentId]);
        return $stmt->fetchColumn() !== false;
    }
}
