<?php
declare(strict_types=1);

namespace App\Models;

use DomainException;
use PDO;
use Throwable;

/**
 * Đơn ứng tuyển vị trí thực tập: sinh viên ứng tuyển -> doanh nghiệp tiếp nhận hoặc từ chối.
 *
 * Điều kiện ứng tuyển: vị trí đang tiếp nhận (đã được nhà trường duyệt), doanh nghiệp đang hợp tác, sinh viên có phân công
 * thực tập ĐÃ CÔNG BỐ trong cùng đợt, chưa có vị trí đang hoạt động, vẫn đủ điều kiện tham gia đợt (PeriodEligibility),
 * đề tài phù hợp ràng buộc của vị trí (vị trí gắn đề tài / đề tài đã gắn với doanh nghiệp khác).
 * Chấp nhận = tạo tiếp nhận (PositionPlacement::place, cùng kiểm tra chỉ tiêu) trong cùng giao dịch; các đơn đang chờ
 * khác của sinh viên trong đợt tự chuyển "withdrawn". Không xóa đơn nào (giữ lịch sử).
 */
final class PositionApplication
{
    public const STATUS_LABELS = ['pending' => 'Chờ doanh nghiệp xét', 'accepted' => 'Đã tiếp nhận', 'rejected' => 'Bị từ chối', 'withdrawn' => 'Đã rút'];

    public function __construct(private PDO $pdo)
    {
    }

    /** Phân công thực tập đã công bố của sinh viên trong đợt của vị trí (null nếu không có). */
    public function assignmentFor(int $studentId, int $periodId): ?array
    {
        return $this->one("SELECT a.id, a.topic_id, a.period_id FROM topic_assignments a JOIN topics t ON t.id = a.topic_id
            WHERE a.student_id = ? AND a.period_id = ? AND a.status = 'published' AND t.type = 'internship'", [$studentId, $periodId]);
    }

    /** Lý do sinh viên KHÔNG thể ứng tuyển vị trí (null nếu được). Dùng chung cho giao diện và khi lưu. */
    public function blockReason(int $studentId, array $position): ?string
    {
        if ($position['status'] !== InternshipPosition::STATUS_OPEN || ($position['enterprise_status'] ?? 'active') !== Enterprise::STATUS_ACTIVE) {
            return 'Vị trí không ở trạng thái đang tiếp nhận.';
        }
        $assignment = $this->assignmentFor($studentId, (int)$position['period_id']);
        if ($assignment === null) {
            return 'Bạn chưa có phân công thực tập đã công bố trong đợt của vị trí này.';
        }
        $blocked = PeriodEligibility::blockedReason((int)$position['period_id'], $studentId);
        if ($blocked !== null) {
            return $blocked;
        }
        if ($this->one("SELECT 1 FROM position_placements WHERE assignment_id = ? AND status = 'active'", [$assignment['id']])) {
            return 'Bạn đã có vị trí thực tập đang hoạt động.';
        }
        if ($position['topic_id'] !== null && (int)$position['topic_id'] !== (int)$assignment['topic_id']) {
            return 'Vị trí chỉ nhận sinh viên của đề tài gắn với vị trí.';
        }
        if ($this->one('SELECT 1 FROM internship_positions WHERE topic_id = ? AND enterprise_id <> ? LIMIT 1', [$assignment['topic_id'], $position['enterprise_id']])) {
            return 'Đề tài của bạn đã gắn với vị trí của doanh nghiệp khác.';
        }
        if ((int)($position['remaining'] ?? 1) <= 0) {
            return 'Vị trí đã đủ chỉ tiêu.';
        }
        return null;
    }

    public function apply(int $studentId, int $positionId, ?string $motivation): int
    {
        return $this->transaction(function () use ($studentId, $positionId, $motivation): int {
            $position = $this->lockPosition($positionId);
            $reason = $this->blockReason($studentId, $position);
            if ($reason !== null) {
                throw new DomainException($reason);
            }
            $assignment = $this->assignmentFor($studentId, (int)$position['period_id']);
            $motivation = self::clip($motivation, 1000);
            $existing = $this->one('SELECT id, status FROM position_applications WHERE position_id = ? AND assignment_id = ? FOR UPDATE', [$positionId, $assignment['id']]);
            if ($existing !== null) {
                if (in_array($existing['status'], ['pending', 'accepted'], true)) {
                    throw new DomainException('Bạn đã ứng tuyển vị trí này.');
                }
                if ($existing['status'] === 'rejected') {
                    throw new DomainException('Doanh nghiệp đã từ chối đơn của bạn ở vị trí này.');
                }
                // Đơn đã rút: mở lại (giữ cùng bản ghi để không trùng lặp).
                $this->pdo->prepare("UPDATE position_applications SET status = 'pending', motivation = ?, decision_note = NULL, decided_by = NULL, decided_at = NULL WHERE id = ?")
                    ->execute([$motivation, $existing['id']]);
                return (int)$existing['id'];
            }
            $this->pdo->prepare('INSERT INTO position_applications (position_id, assignment_id, student_id, motivation) VALUES (?, ?, ?, ?)')
                ->execute([$positionId, $assignment['id'], $studentId, $motivation]);
            return (int)$this->pdo->lastInsertId();
        });
    }

    public function withdraw(int $applicationId, int $studentId): void
    {
        $this->transaction(function () use ($applicationId, $studentId): void {
            $app = $this->one('SELECT id, status FROM position_applications WHERE id = ? AND student_id = ? FOR UPDATE', [$applicationId, $studentId]);
            if ($app === null) {
                throw new DomainException('Không tìm thấy đơn ứng tuyển.');
            }
            if ($app['status'] !== 'pending') {
                throw new DomainException('Chỉ rút được đơn đang chờ xét.');
            }
            $this->pdo->prepare("UPDATE position_applications SET status = 'withdrawn', decision_note = 'Sinh viên rút đơn', decided_at = NOW() WHERE id = ?")->execute([$applicationId]);
        });
    }

    /**
     * Doanh nghiệp xét đơn. $representativeId phải là đại diện đang hoạt động của doanh nghiệp sở hữu vị trí.
     * accept: tạo tiếp nhận (kiểm tra chỉ tiêu, ràng buộc đề tài, điều kiện của sinh viên) và rút các đơn chờ khác của sinh viên.
     */
    public function decide(int $applicationId, int $representativeId, bool $accept, ?string $note): void
    {
        $this->transaction(function () use ($applicationId, $representativeId, $accept, $note): void {
            $app = $this->one('SELECT * FROM position_applications WHERE id = ? FOR UPDATE', [$applicationId]);
            if ($app === null || !$this->representativeOf($representativeId, (int)$app['position_id'])) {
                throw new DomainException('Không tìm thấy đơn ứng tuyển thuộc doanh nghiệp của bạn.');
            }
            if ($app['status'] !== 'pending') {
                throw new DomainException('Đơn đã được xử lý.');
            }
            $note = self::clip($note, 255);
            if (!$accept) {
                if ($note === null) {
                    throw new DomainException('Cần nhập lý do từ chối.');
                }
                $this->pdo->prepare("UPDATE position_applications SET status = 'rejected', decision_note = ?, decided_by = ?, decided_at = NOW() WHERE id = ?")
                    ->execute([$note, $representativeId, $applicationId]);
                return;
            }
            $position = $this->lockPosition((int)$app['position_id']);
            $blocked = PeriodEligibility::blockedReason((int)$position['period_id'], (int)$app['student_id']);
            if ($blocked !== null) {
                throw new DomainException($blocked);
            }
            $placement = (new PositionPlacement($this->pdo))->place((int)$app['position_id'], (int)$app['assignment_id'], $representativeId, $note ?? 'Tiếp nhận từ đơn ứng tuyển', true);
            $this->pdo->prepare("UPDATE position_applications SET status = 'accepted', decision_note = ?, decided_by = ?, decided_at = NOW(), placement_id = ? WHERE id = ?")
                ->execute([$note, $representativeId, $placement, $applicationId]);
            $this->pdo->prepare("UPDATE position_applications SET status = 'withdrawn', decision_note = 'Đã được tiếp nhận ở vị trí khác', decided_at = NOW()
                WHERE assignment_id = ? AND status = 'pending' AND id <> ?")->execute([$app['assignment_id'], $applicationId]);
        });
    }

    /** Vị trí đang tiếp nhận trong các đợt sinh viên có phân công thực tập đã công bố, kèm lý do không ứng tuyển được. */
    public function openPositionsForStudent(int $studentId): array
    {
        $positions = (new InternshipPosition($this->pdo))->list(['status' => InternshipPosition::STATUS_OPEN]);
        $periods = array_map('intval', $this->pdo->query("SELECT DISTINCT a.period_id FROM topic_assignments a JOIN topics t ON t.id = a.topic_id
            WHERE a.status = 'published' AND t.type = 'internship' AND a.student_id = " . $studentId)->fetchAll(PDO::FETCH_COLUMN));
        $rows = [];
        foreach ($positions as $position) {
            if (in_array((int)$position['period_id'], $periods, true)) {
                $position['block_reason'] = $this->blockReason($studentId, $position);
                $rows[] = $position;
            }
        }
        return $rows;
    }

    /**
     * Danh sách đơn. Bộ lọc: student_id, enterprise_user (đại diện: chỉ đơn vào vị trí của doanh nghiệp mình), status, period_id.
     */
    public function list(array $filters = []): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filters['student_id'])) {
            $where[] = 'pa.student_id = ?';
            $params[] = (int)$filters['student_id'];
        }
        if (!empty($filters['enterprise_user'])) {
            $where[] = "EXISTS (SELECT 1 FROM enterprise_representatives er WHERE er.enterprise_id = ip.enterprise_id AND er.user_id = ? AND er.status = 'active')";
            $params[] = (int)$filters['enterprise_user'];
        }
        if (!empty($filters['status']) && isset(self::STATUS_LABELS[$filters['status']])) {
            $where[] = 'pa.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['period_id'])) {
            $where[] = 'ip.period_id = ?';
            $params[] = (int)$filters['period_id'];
        }
        $statement = $this->pdo->prepare("SELECT pa.*, ip.code AS position_code, ip.title AS position_title, ip.period_id, ip.capacity,
                e.name AS enterprise_name, s.username AS student_code, s.full_name AS student_name, s.email AS student_email,
                t.code AS topic_code, t.name AS topic_name, p.code AS period_code, d.full_name AS decided_by_name
            FROM position_applications pa
            JOIN internship_positions ip ON ip.id = pa.position_id
            JOIN enterprises e ON e.id = ip.enterprise_id
            JOIN users s ON s.id = pa.student_id
            JOIN topic_assignments a ON a.id = pa.assignment_id
            JOIN topics t ON t.id = a.topic_id
            JOIN internship_periods p ON p.id = ip.period_id
            LEFT JOIN users d ON d.id = pa.decided_by
            WHERE " . implode(' AND ', $where) . " ORDER BY pa.status = 'pending' DESC, pa.created_at DESC, pa.id DESC");
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function lockPosition(int $positionId): array
    {
        $position = $this->one('SELECT p.*, e.status AS enterprise_status FROM internship_positions p JOIN enterprises e ON e.id = p.enterprise_id WHERE p.id = ? FOR UPDATE', [$positionId]);
        if ($position === null) {
            throw new DomainException('Không tìm thấy vị trí thực tập.');
        }
        $position['remaining'] = (int)$position['capacity'] - (new InternshipPosition($this->pdo))->occupiedCount($positionId);
        return $position;
    }

    private function representativeOf(int $userId, int $positionId): bool
    {
        return $this->one("SELECT 1 FROM internship_positions ip JOIN enterprise_representatives er ON er.enterprise_id = ip.enterprise_id
            AND er.user_id = ? AND er.status = 'active' WHERE ip.id = ?", [$userId, $positionId]) !== null;
    }

    private function transaction(callable $operation): mixed
    {
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $operation();
            if ($own) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function clip(?string $text, int $limit): ?string
    {
        $text = $text === null ? '' : trim($text);
        return $text === '' ? null : mb_substr($text, 0, $limit);
    }

    private function one(string $sql, array $params): ?array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
