<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Gợi ý giảng viên phản biện cho một phân công đã công bố.
 *
 * Dùng chung công cụ đo tương đồng của hệ thống (ProjectMatchingService::jaccardParts) và cộng điểm có
 * trọng số, không có thuật toán ghép cặp riêng. Điểm 0–100, hiển thị cùng lý do để Trưởng bộ môn tự quyết:
 *
 *   40 điểm  lĩnh vực chuyên môn     Jaccard(lĩnh vực đề tài, lĩnh vực giảng viên)
 *   25 điểm  hướng nghiên cứu        Jaccard(lĩnh vực + từ khóa đề tài, hướng nghiên cứu giảng viên)
 *   20 điểm  công nghệ, kỹ năng      Jaccard(công nghệ + kỹ năng đề tài, công nghệ + kỹ năng giảng viên)
 *   15 điểm  khối lượng phản biện    15 × (chỉ tiêu còn lại / chỉ tiêu)
 *
 * Ràng buộc cứng (không đạt thì không chọn được, vẫn hiển thị kèm lý do ở cuối danh sách):
 * không phải giảng viên hoạt động, trùng giảng viên hướng dẫn, là người đề xuất đề tài, chính người thao tác,
 * hết chỉ tiêu phản biện của đợt, hoặc đã là phản biện hiện tại.
 */
final class ReviewerSuggestionService
{
    public const WEIGHT_FIELDS = 40;
    public const WEIGHT_RESEARCH = 25;
    public const WEIGHT_TECHNOLOGY = 20;
    public const WEIGHT_LOAD = 15;
    /**
     * Chỉ tiêu phản biện mặc định của đợt, theo thứ tự ưu tiên: chỉ tiêu riêng của giảng viên (reviewer_quotas)
     * > chỉ tiêu mặc định của đợt (internship_periods.reviewer_default_quota) > cấu hình hệ thống reviewer_default_quota.
     */
    public function defaultQuota(int $periodId): int
    {
        $stmt = $this->pdo->prepare('SELECT reviewer_default_quota FROM internship_periods WHERE id = ?');
        $stmt->execute([$periodId]);
        $value = $stmt->fetchColumn();
        return $value !== false && $value !== null ? (int)$value : \App\Models\SystemSetting::int('reviewer_default_quota');
    }

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Chỉ tiêu phản biện đã cấu hình: [lecturer_id => slots]. */
    public function configuredQuotas(int $periodId): array
    {
        $stmt = $this->pdo->prepare('SELECT lecturer_id, slots FROM reviewer_quotas WHERE period_id = ?');
        $stmt->execute([$periodId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Giao/đổi giảng viên phản biện cho một phân công đã công bố (Trưởng bộ môn). Kiểm tra toàn bộ quy tắc trong một giao dịch:
     * đúng đợt, phân công đã công bố, giảng viên đang hoạt động và khác GVHD, không tự giao cho mình, không xung đột lợi ích,
     * còn chỉ tiêu, không đổi người khi phiếu phản biện đã lập. Khóa dòng tài khoản giảng viên (FOR UPDATE) để hai thao tác
     * đồng thời giao cho cùng giảng viên được tuần tự hóa và không vượt chỉ tiêu.
     *
     * @return int|null giảng viên phản biện trước đó (null nếu giao lần đầu)
     * @throws \InvalidArgumentException khi vi phạm quy tắc (không ghi gì)
     */
    public function assign(int $assignment, int $lecturer, int $periodId, int $actorId): ?int
    {
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare("SELECT a.period_id, a.lecturer_id, a.status, ar.lecturer_id AS reviewer_id
                FROM topic_assignments a LEFT JOIN assignment_reviewers ar ON ar.assignment_id = a.id
                WHERE a.id = ? FOR UPDATE");
            $stmt->execute([$assignment]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row || $periodId <= 0 || (int)$row['period_id'] !== $periodId) {
                throw new \InvalidArgumentException('Phân công không tồn tại hoặc không thuộc đợt đã chọn.');
            }
            // Điều kiện giao/đổi GVPB là "Công bố phân công đề tài" (khác với "Công bố điểm" sau khi đánh giá).
            if ($row['status'] === 'draft') {
                throw new \InvalidArgumentException('Công bố phân công đề tài trước khi giao phản biện.');
            }
            if ($row['status'] !== 'published') {
                throw new \InvalidArgumentException('Phân công đề tài đã hủy nên không thể giao phản biện.');
            }
            // Khóa tài khoản giảng viên: tuần tự hóa các thao tác giao phản biện cho cùng người.
            $user = $this->pdo->prepare("SELECT u.status, EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                    WHERE ur.user_id = u.id AND r.name = 'lecturer') AS is_lecturer FROM users u WHERE u.id = ? FOR UPDATE");
            $user->execute([$lecturer]);
            $user = $user->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$user || (int)$row['lecturer_id'] === $lecturer || !(int)$user['is_lecturer'] || (int)$user['status'] !== 1) {
                throw new \InvalidArgumentException('Chọn giảng viên phản biện đang hoạt động, có vai trò giảng viên và khác người hướng dẫn.');
            }
            if ($lecturer === $actorId) {
                throw new \InvalidArgumentException('Không thể tự phân công mình làm giảng viên phản biện. Hãy chọn giảng viên khác.');
            }
            $current = $row['reviewer_id'] === null ? null : (int)$row['reviewer_id'];
            if ($current === $lecturer) {
                throw new \InvalidArgumentException('Giảng viên này đã là phản biện của phân công.');
            }
            $stmt = $this->pdo->prepare('SELECT t.proposer_id FROM topic_assignments a JOIN topics t ON t.id = a.topic_id WHERE a.id = ?');
            $stmt->execute([$assignment]);
            if ((int)$stmt->fetchColumn() === $lecturer) {
                throw new \InvalidArgumentException('Giảng viên là người đề xuất đề tài nên không thể phản biện (xung đột lợi ích).');
            }
            $quota = $this->quotaFor((int)$row['period_id'], $lecturer, $assignment);
            if ($quota['remaining'] <= 0) {
                throw new \InvalidArgumentException('Giảng viên đã hết chỉ tiêu phản biện của đợt (' . $quota['load'] . '/' . $quota['quota'] . ').');
            }
            if ($current !== null && \App\Models\TopicAssignment::reviewerEvaluationStatus($this->pdo, $assignment) !== null) {
                throw new \InvalidArgumentException('Phiếu phản biện đã được lập nên không thể đổi giảng viên phản biện.');
            }
            $this->pdo->prepare('INSERT INTO assignment_reviewers VALUES (?, ?)
                ON DUPLICATE KEY UPDATE lecturer_id = VALUES(lecturer_id)')->execute([$assignment, $lecturer]);
            if ($own) {
                $this->pdo->commit();
            }
            return $current;
        } catch (\Throwable $error) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Số hồ sơ đang phản biện trong đợt: [lecturer_id => count] (không tính phân công đã hủy). */
    public function loads(int $periodId, ?int $exceptAssignment = null): array
    {
        $stmt = $this->pdo->prepare("SELECT r.lecturer_id, COUNT(*) FROM assignment_reviewers r
            JOIN topic_assignments a ON a.id = r.assignment_id
            WHERE a.period_id = ? AND a.status <> 'cancelled' AND r.assignment_id <> ? GROUP BY r.lecturer_id");
        $stmt->execute([$periodId, $exceptAssignment ?? 0]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Số hồ sơ phản biện còn nhận thêm của giảng viên, hoặc null nếu hợp lệ. Dùng chung cho gợi ý và
     * kiểm tra khi lưu để hai nơi không lệch nhau.
     */
    public function quotaFor(int $periodId, int $lecturerId, ?int $exceptAssignment = null): array
    {
        $quota = $this->configuredQuotas($periodId)[$lecturerId] ?? $this->defaultQuota($periodId);
        $load = $this->loads($periodId, $exceptAssignment)[$lecturerId] ?? 0;
        return ['quota' => $quota, 'load' => $load, 'remaining' => max(0, $quota - $load)];
    }

    /**
     * @return array{assignment:array,candidates:array<int,array>}|null null nếu phân công không tồn tại
     */
    public function suggest(int $assignmentId, int $actorId = 0): ?array
    {
        $stmt = $this->pdo->prepare("SELECT a.id, a.period_id, a.lecturer_id, a.status, a.topic_id, ar.lecturer_id AS reviewer_id,
                t.name AS topic_name, t.description, t.proposer_id, d.fields AS topic_fields
            FROM topic_assignments a JOIN topics t ON t.id = a.topic_id
            LEFT JOIN project_topic_details d ON d.topic_id = t.id
            LEFT JOIN assignment_reviewers ar ON ar.assignment_id = a.id WHERE a.id = ?");
        $stmt->execute([$assignmentId]);
        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$assignment) {
            return null;
        }
        $period = (int)$assignment['period_id'];
        $lecturers = $this->pdo->query("SELECT u.id, u.full_name, u.status, p.fields AS profile
            FROM users u
            JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id AND r.name = 'lecturer'
            LEFT JOIN project_profiles p ON p.user_id = u.id AND p.kind = 'lecturer'")->fetchAll(PDO::FETCH_ASSOC);
        $topic = self::topicLabels($assignment, $lecturers);
        $quotas = $this->configuredQuotas($period);
        $defaultQuota = $this->defaultQuota($period);
        $loads = $this->loads($period, $assignmentId);

        $candidates = [];
        foreach ($lecturers as $row) {
            $id = (int)$row['id'];
            $profile = $row['profile'] ? (json_decode($row['profile'], true) ?: []) : [];
            $quota = $quotas[$id] ?? $defaultQuota;
            $load = $loads[$id] ?? 0;
            $remaining = max(0, $quota - $load);

            $reason = null;
            if ((int)$row['status'] !== 1) {
                $reason = 'Tài khoản đang bị khóa.';
            } elseif ($id === (int)$assignment['lecturer_id']) {
                $reason = 'Là giảng viên hướng dẫn của hồ sơ.';
            } elseif ($id === (int)$assignment['proposer_id']) {
                $reason = 'Là người đề xuất đề tài (xung đột lợi ích).';
            } elseif ($actorId > 0 && $id === $actorId) {
                $reason = 'Không thể tự phân công chính mình.';
            } elseif ($assignment['reviewer_id'] !== null && $id === (int)$assignment['reviewer_id']) {
                $reason = 'Đã là giảng viên phản biện hiện tại.';
            } elseif ($remaining <= 0) {
                $reason = 'Đã hết chỉ tiêu phản biện của đợt (' . $load . '/' . $quota . ').';
            }

            [$fieldCommon, $fieldUnion] = ProjectMatchingService::jaccardParts($topic['fields'], $profile['fields'] ?? []);
            [$researchCommon, $researchUnion] = ProjectMatchingService::jaccardParts(
                array_merge($topic['fields'], $topic['keywords']), array_merge($profile['research'] ?? [], $profile['keywords'] ?? []));
            [$techCommon, $techUnion] = ProjectMatchingService::jaccardParts(
                array_merge($topic['technology'], $topic['skills']), array_merge($profile['technology'] ?? [], $profile['skills'] ?? []));
            $parts = [
                'fields' => $fieldUnion ? self::WEIGHT_FIELDS * count($fieldCommon) / $fieldUnion : 0.0,
                'research' => $researchUnion ? self::WEIGHT_RESEARCH * count($researchCommon) / $researchUnion : 0.0,
                'technology' => $techUnion ? self::WEIGHT_TECHNOLOGY * count($techCommon) / $techUnion : 0.0,
                'load' => $quota > 0 ? self::WEIGHT_LOAD * $remaining / $quota : 0.0,
            ];
            $why = [];
            if ($fieldCommon) {
                $why[] = 'Chuyên môn: ' . implode(', ', array_slice($fieldCommon, 0, 3));
            }
            if ($researchCommon) {
                $why[] = 'Hướng nghiên cứu: ' . implode(', ', array_slice($researchCommon, 0, 3));
            }
            if ($techCommon) {
                $why[] = 'Công nghệ/kỹ năng: ' . implode(', ', array_slice($techCommon, 0, 3));
            }
            $why[] = $remaining > 0 ? 'Còn ' . $remaining . '/' . $quota . ' chỉ tiêu phản biện' : 'Hết chỉ tiêu phản biện';
            $candidates[$id] = [
                'id' => $id,
                'full_name' => $row['full_name'],
                'expertise' => array_values(array_slice($profile['fields'] ?? [], 0, 4)),
                'score' => (int)round(array_sum($parts)),
                'parts' => array_map(static fn(float $v): float => round($v, 1), $parts),
                'reasons' => $why,
                'load' => $load,
                'quota' => $quota,
                'custom_quota' => isset($quotas[$id]),
                'remaining' => $remaining,
                'selectable' => $reason === null,
                'blocked_reason' => $reason,
            ];
        }
        uasort($candidates, static fn(array $a, array $b): int =>
            [$b['selectable'], $b['score'], $b['remaining'], mb_strtolower($a['full_name'], 'UTF-8'), $a['id']]
            <=> [$a['selectable'], $a['score'], $a['remaining'], mb_strtolower($b['full_name'], 'UTF-8'), $b['id']]);
        $rank = 0;
        foreach ($candidates as &$candidate) {
            $candidate['rank'] = $candidate['selectable'] ? ++$rank : null;
        }
        unset($candidate);
        return ['assignment' => $assignment, 'candidates' => array_values($candidates), 'default_quota' => $defaultQuota];
    }

    /**
     * Nhãn của đề tài: dùng hồ sơ đề tài đồ án nếu có. Đề tài thực tập không có hồ sơ riêng nên nhận diện
     * nhãn bằng cách tìm các nhãn chuyên môn/công nghệ/kỹ năng của giảng viên xuất hiện trong tên và mô tả đề tài.
     */
    private static function topicLabels(array $assignment, array $lecturers): array
    {
        $details = $assignment['topic_fields'] ? (json_decode($assignment['topic_fields'], true) ?: []) : [];
        if ($details) {
            return ['fields' => $details['fields'] ?? [], 'keywords' => $details['keywords'] ?? [],
                'technology' => $details['technology'] ?? [], 'skills' => $details['skills'] ?? []];
        }
        $text = ProjectMatchingService::labelKey((string)$assignment['topic_name'] . ' ' . (string)$assignment['description']);
        $found = ['fields' => [], 'technology' => [], 'skills' => []];
        foreach ($lecturers as $row) {
            $profile = $row['profile'] ? (json_decode($row['profile'], true) ?: []) : [];
            foreach ($found as $kind => $_) {
                foreach ($profile[$kind] ?? [] as $label) {
                    $key = ProjectMatchingService::labelKey((string)$label);
                    if ($key !== '' && str_contains($text, $key)) {
                        $found[$kind][$key] = $key;
                    }
                }
            }
        }
        return ['fields' => array_values($found['fields']), 'keywords' => [], 'technology' => array_values($found['technology']),
            'skills' => array_values($found['skills'])];
    }
}
