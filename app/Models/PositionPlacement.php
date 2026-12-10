<?php
declare(strict_types=1);

namespace App\Models;

use DomainException;
use PDO;
use PDOException;
use Throwable;

/**
 * Tiếp nhận sinh viên vào vị trí thực tập.
 *
 * Một tiếp nhận gắn một kết quả phân công (topic_assignments) với một vị trí.
 * Điều kiện tiếp nhận (place):
 * - Vị trí 'open', doanh nghiệp 'active', còn chỉ tiêu (khóa dòng vị trí FOR UPDATE).
 * - Phân công cùng đợt với vị trí và không ở trạng thái 'cancelled'.
 * - Nếu vị trí gắn đề tài, phân công phải thuộc đúng đề tài đó.
 * - Khi người thao tác là đại diện doanh nghiệp ($enterpriseTopicsOnly = true), phân công phải thuộc
 *   đề tài thực tập do chính doanh nghiệp sở hữu vị trí đề xuất (người đề xuất là đại diện của doanh nghiệp đó).
 *   Admin/Trưởng bộ môn không bị giới hạn bởi điều kiện này.
 * - Mỗi phân công chỉ có một tiếp nhận 'active' (UNIQUE active_assignment_key).
 *
 * Kết thúc (end) chuyển sang completed/withdrawn/cancelled, giữ bản ghi làm lịch sử.
 * Chuyển vị trí (move) = withdrawn bản ghi cũ + tiếp nhận mới trong một giao dịch.
 */
final class PositionPlacement
{
    public const STATUS_ACTIVE = 'active';
    public const END_STATUSES = ['completed', 'withdrawn', 'cancelled'];

    public function __construct(private PDO $pdo)
    {
    }

    public function place(
        int $positionId,
        int $assignmentId,
        ?int $actorId,
        ?string $note = null,
        bool $enterpriseTopicsOnly = false
    ): int {
        return $this->transaction(
            fn(): int => $this->placeInTransaction($positionId, $assignmentId, $actorId, $note, $enterpriseTopicsOnly)
        );
    }

    public function end(int $placementId, string $status, ?int $actorId, ?string $reason = null): void
    {
        if (!in_array($status, self::END_STATUSES, true)) {
            throw new DomainException('Trạng thái kết thúc không hợp lệ.');
        }
        $this->transaction(function () use ($placementId, $status, $actorId, $reason): void {
            $placement = $this->one('SELECT id, status FROM position_placements WHERE id = ? FOR UPDATE', [$placementId]);
            if ($placement === null) {
                throw new DomainException('Không tìm thấy bản ghi tiếp nhận.');
            }
            if ($placement['status'] !== self::STATUS_ACTIVE) {
                throw new DomainException('Chỉ kết thúc được tiếp nhận đang hoạt động.');
            }
            $this->pdo->prepare(
                'UPDATE position_placements SET status = ?, end_reason = ?, ended_at = NOW(), ended_by = ? WHERE id = ?'
            )->execute([$status, self::clip($reason), $actorId, $placementId]);
        });
    }

    /** Chuyển sinh viên sang vị trí khác: bản ghi cũ thành 'withdrawn', tạo tiếp nhận mới. */
    public function move(int $assignmentId, int $newPositionId, ?int $actorId, ?string $reason = null): int
    {
        return $this->transaction(function () use ($assignmentId, $newPositionId, $actorId, $reason): int {
            $current = $this->one(
                "SELECT id, position_id FROM position_placements WHERE assignment_id = ? AND status = 'active' FOR UPDATE",
                [$assignmentId]
            );
            if ($current === null) {
                throw new DomainException('Sinh viên chưa có vị trí đang hoạt động để chuyển.');
            }
            if ((int)$current['position_id'] === $newPositionId) {
                throw new DomainException('Sinh viên đang ở vị trí này.');
            }
            $this->pdo->prepare(
                "UPDATE position_placements SET status = 'withdrawn', end_reason = ?, ended_at = NOW(), ended_by = ? WHERE id = ?"
            )->execute([self::clip($reason ?? 'Chuyển vị trí'), $actorId, (int)$current['id']]);

            return $this->placeInTransaction($newPositionId, $assignmentId, $actorId, $reason);
        });
    }

    /** Tiếp nhận đang hoạt động của một phân công, hoặc null. */
    public function currentForAssignment(int $assignmentId): ?array
    {
        return $this->history(['assignment_id' => $assignmentId, 'status' => self::STATUS_ACTIVE])[0] ?? null;
    }

    /**
     * Lịch sử tiếp nhận kèm sinh viên, vị trí, doanh nghiệp.
     * Bộ lọc: assignment_id, student_id, position_id, enterprise_id, period_id, status, enterprise_ids (int[]).
     */
    public function history(array $filters = []): array
    {
        $where = ['1 = 1'];
        $params = [];
        $map = [
            'assignment_id' => 'pp.assignment_id', 'student_id' => 'a.student_id', 'position_id' => 'pp.position_id',
            'enterprise_id' => 'p.enterprise_id', 'period_id' => 'p.period_id',
        ];
        foreach ($map as $key => $column) {
            if (isset($filters[$key])) {
                $where[] = "$column = ?";
                $params[] = (int)$filters[$key];
            }
        }
        if (isset($filters['status'])) {
            $where[] = 'pp.status = ?';
            $params[] = (string)$filters['status'];
        }
        if (array_key_exists('enterprise_ids', $filters)) {
            $ids = array_values(array_filter(array_map('intval', (array)$filters['enterprise_ids']), static fn(int $v): bool => $v > 0));
            if ($ids === []) {
                return [];
            }
            $where[] = 'p.enterprise_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        $statement = $this->pdo->prepare(
            "SELECT pp.id, pp.position_id, pp.assignment_id, pp.status, pp.note, pp.end_reason,
                    pp.started_at, pp.ended_at, pp.created_by, pp.ended_by,
                    a.student_id, a.period_id, a.topic_id, a.lecturer_id, a.status AS assignment_status,
                    s.username AS student_code, s.full_name AS student_name, s.email AS student_email,
                    p.code AS position_code, p.title AS position_title, p.status AS position_status,
                    e.id AS enterprise_id, e.name AS enterprise_name, e.status AS enterprise_status
             FROM position_placements pp
             JOIN topic_assignments a ON a.id = pp.assignment_id
             JOIN users s ON s.id = a.student_id
             JOIN internship_positions p ON p.id = pp.position_id
             JOIN enterprises e ON e.id = p.enterprise_id
             WHERE " . implode(' AND ', $where) . ' ORDER BY pp.started_at DESC, pp.id DESC'
        );
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Phân công trong đợt chưa có vị trí đang hoạt động, để chọn khi tiếp nhận.
     * Nếu vị trí gắn đề tài thì chỉ trả phân công thuộc đề tài đó.
     * Nếu $enterpriseTopicsOnly thì chỉ trả phân công thuộc đề tài do doanh nghiệp sở hữu vị trí đề xuất.
     */
    public function assignableForPosition(int $positionId, bool $enterpriseTopicsOnly = false): array
    {
        $position = $this->one(
            'SELECT period_id, topic_id, enterprise_id FROM internship_positions WHERE id = ?',
            [$positionId]
        );
        if ($position === null) {
            return [];
        }
        $sql = "SELECT a.id AS assignment_id, a.status, s.username AS student_code, s.full_name AS student_name,
                       t.code AS topic_code, t.name AS topic_name
                FROM topic_assignments a JOIN users s ON s.id = a.student_id JOIN topics t ON t.id = a.topic_id
                WHERE a.period_id = ? AND a.status <> 'cancelled'
                  AND NOT EXISTS (SELECT 1 FROM position_placements pp WHERE pp.assignment_id = a.id AND pp.status = 'active')";
        $params = [(int)$position['period_id']];
        if ($position['topic_id'] !== null) {
            $sql .= ' AND a.topic_id = ?';
            $params[] = (int)$position['topic_id'];
        }
        if ($enterpriseTopicsOnly) {
            $sql .= ' AND ' . self::enterpriseTopicCondition('t');
            $params[] = (int)$position['enterprise_id'];
        }
        $statement = $this->pdo->prepare($sql . ' ORDER BY s.username');
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Điều kiện SQL: đề tài (alias $topicAlias) là đề tài thực tập do một đại diện của doanh nghiệp
     * (tham số vị trí kế tiếp) đề xuất. Không lọc trạng thái liên kết đại diện: đề tài do người từng đại diện
     * doanh nghiệp đề xuất vẫn thuộc doanh nghiệp đó.
     */
    private static function enterpriseTopicCondition(string $topicAlias): string
    {
        return "{$topicAlias}.type = 'internship' AND EXISTS (
                    SELECT 1 FROM enterprise_representatives pp_er
                     WHERE pp_er.enterprise_id = ? AND pp_er.user_id = {$topicAlias}.proposer_id)";
    }

    private function placeInTransaction(
        int $positionId,
        int $assignmentId,
        ?int $actorId,
        ?string $note,
        bool $enterpriseTopicsOnly = false
    ): int {
        $position = $this->one(
            'SELECT p.id, p.period_id, p.topic_id, p.capacity, p.status, p.enterprise_id, e.status AS enterprise_status
             FROM internship_positions p JOIN enterprises e ON e.id = p.enterprise_id
             WHERE p.id = ? FOR UPDATE',
            [$positionId]
        );
        if ($position === null) {
            throw new DomainException('Không tìm thấy vị trí thực tập.');
        }
        if ($position['enterprise_status'] !== Enterprise::STATUS_ACTIVE) {
            throw new DomainException('Doanh nghiệp đã ngừng hợp tác.');
        }
        if ($position['status'] !== InternshipPosition::STATUS_OPEN) {
            throw new DomainException('Vị trí không ở trạng thái đang tiếp nhận.');
        }
        $assignment = $this->one(
            'SELECT id, period_id, topic_id, status FROM topic_assignments WHERE id = ? FOR UPDATE',
            [$assignmentId]
        );
        if ($assignment === null || $assignment['status'] === 'cancelled') {
            throw new DomainException('Phân công không tồn tại hoặc đã hủy.');
        }
        if ((int)$assignment['period_id'] !== (int)$position['period_id']) {
            throw new DomainException('Phân công và vị trí phải cùng đợt thực tập.');
        }
        if ($position['topic_id'] !== null && (int)$position['topic_id'] !== (int)$assignment['topic_id']) {
            throw new DomainException('Vị trí gắn đề tài khác với đề tài được phân công.');
        }
        if ($enterpriseTopicsOnly && $this->one(
            'SELECT 1 FROM topics t WHERE t.id = ? AND ' . self::enterpriseTopicCondition('t'),
            [(int)$assignment['topic_id'], (int)$position['enterprise_id']]
        ) === null) {
            throw new DomainException('Doanh nghiệp chỉ được tiếp nhận sinh viên thuộc đề tài do doanh nghiệp đề xuất.');
        }
        $occupied = (new InternshipPosition($this->pdo))->occupiedCount($positionId);
        if ($occupied >= (int)$position['capacity']) {
            throw new DomainException('Vị trí đã đủ chỉ tiêu tiếp nhận.');
        }

        try {
            $this->pdo->prepare(
                "INSERT INTO position_placements (position_id, assignment_id, status, note, created_by)
                 VALUES (?, ?, 'active', ?, ?)"
            )->execute([$positionId, $assignmentId, self::clip($note), $actorId]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new DomainException('Sinh viên đã có vị trí thực tập đang hoạt động.');
            }
            throw $exception;
        }

        return (int)$this->pdo->lastInsertId();
    }

    private function transaction(callable $operation): mixed
    {
        $owns = !$this->pdo->inTransaction();
        if ($owns) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $operation();
            if ($owns) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $exception) {
            if ($owns && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function clip(?string $text): ?string
    {
        $text = $text === null ? '' : trim($text);
        return $text === '' ? null : mb_substr($text, 0, 255);
    }

    private function one(string $sql, array $params): ?array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
