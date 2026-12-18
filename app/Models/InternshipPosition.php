<?php
declare(strict_types=1);

namespace App\Models;

use DomainException;
use PDO;
use PDOException;

/**
 * Vị trí thực tập doanh nghiệp theo đợt.
 *
 * Phân biệt với đề tài: đề tài (topics) là nội dung học thuật được duyệt và phân công;
 * vị trí là chỗ tiếp nhận do doanh nghiệp đưa ra, có yêu cầu và chỉ tiêu. Một vị trí có thể
 * gắn tối đa một đề tài thực tập cùng đợt (topic_id).
 *
 * Trạng thái và chuyển đổi hợp lệ (self::TRANSITIONS):
 *   draft  -> open | inactive   (draft = chờ nhà trường duyệt; lần mở đầu tiên chỉ Quản trị viên/Trưởng bộ môn)
 *   open   -> closed | inactive
 *   closed -> open | inactive
 *   inactive: trạng thái cuối, chỉ lưu lịch sử.
 *
 * Chỉ tiêu: occupied = số tiếp nhận 'active' + 'completed'. Không cho giảm capacity dưới occupied.
 */
final class InternshipPosition
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_OPEN, self::STATUS_CLOSED, self::STATUS_INACTIVE];
    public const WORK_MODES = ['onsite', 'remote', 'hybrid'];
    public const MAX_CAPACITY = 500;

    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_OPEN, self::STATUS_INACTIVE],
        self::STATUS_OPEN => [self::STATUS_CLOSED, self::STATUS_INACTIVE],
        self::STATUS_CLOSED => [self::STATUS_OPEN, self::STATUS_INACTIVE],
        self::STATUS_INACTIVE => [],
    ];

    /** Trạng thái tiếp nhận chiếm chỉ tiêu. */
    public const OCCUPYING_PLACEMENT_STATUSES = ['active', 'completed'];

    private const TEXT_FIELDS = [
        'code' => 50, 'title' => 255, 'description' => 65535, 'requirements' => 65535, 'work_location' => 255,
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Kiểm tra dữ liệu vị trí. Với cập nhật, enterprise_id và period_id lấy từ bản ghi cũ
     * (không cho chuyển vị trí sang doanh nghiệp/đợt khác để giữ lịch sử).
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public function validate(array $input, ?array $current = null): array
    {
        $data = [];
        $errors = [];
        foreach (self::TEXT_FIELDS as $field => $max) {
            $value = $input[$field] ?? null;
            if ($value !== null && !is_scalar($value)) {
                $errors[$field] = 'Giá trị không hợp lệ.';
                continue;
            }
            $value = trim((string)$value);
            if (mb_strlen($value) > $max) {
                $errors[$field] = "Tối đa {$max} ký tự.";
            }
            $data[$field] = $value === '' ? null : $value;
        }
        if ($data['code'] === null) {
            $errors['code'] = 'Mã vị trí là bắt buộc.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]+$/', $data['code'])) {
            $errors['code'] = 'Mã chỉ gồm chữ, số, dấu chấm, gạch ngang, gạch dưới.';
        } else {
            $data['code'] = strtoupper($data['code']);
        }
        if ($data['title'] === null) {
            $errors['title'] = 'Tên vị trí là bắt buộc.';
        }

        $mode = $input['work_mode'] ?? 'onsite';
        $data['work_mode'] = in_array($mode, self::WORK_MODES, true) ? $mode : null;
        if ($data['work_mode'] === null) {
            $errors['work_mode'] = 'Hình thức làm việc không hợp lệ.';
        }

        $capacity = filter_var($input['capacity'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => self::MAX_CAPACITY]]);
        $data['capacity'] = $capacity === false ? null : $capacity;
        if ($data['capacity'] === null) {
            $errors['capacity'] = 'Chỉ tiêu phải là số nguyên từ 1 đến ' . self::MAX_CAPACITY . '.';
        }

        $enterpriseId = $current ? (int)$current['enterprise_id'] : self::positiveInt($input['enterprise_id'] ?? null);
        $periodId = $current ? (int)$current['period_id'] : self::positiveInt($input['period_id'] ?? null);
        $data['enterprise_id'] = $enterpriseId;
        $data['period_id'] = $periodId;

        $enterprise = $enterpriseId ? $this->one('SELECT id, status FROM enterprises WHERE id = ?', [$enterpriseId]) : null;
        if ($enterprise === null) {
            $errors['enterprise_id'] = 'Doanh nghiệp không tồn tại.';
        } elseif (!$current && $enterprise['status'] !== Enterprise::STATUS_ACTIVE) {
            $errors['enterprise_id'] = 'Doanh nghiệp đã ngừng hợp tác.';
        }

        $period = $periodId ? $this->one('SELECT id, type, status FROM internship_periods WHERE id = ?', [$periodId]) : null;
        if ($period === null) {
            $errors['period_id'] = 'Đợt thực tập không tồn tại.';
        } elseif ($period['type'] !== 'internship') {
            $errors['period_id'] = 'Vị trí doanh nghiệp chỉ áp dụng cho đợt thực tập.';
        } elseif (!$current && $period['status'] === 'closed') {
            $errors['period_id'] = 'Đợt thực tập đã đóng.';
        }

        $rawTopic = $input['topic_id'] ?? null;
        $data['topic_id'] = null;
        if ($rawTopic !== null && $rawTopic !== '') {
            $topicId = self::positiveInt($rawTopic);
            $topic = $topicId ? $this->one('SELECT id, type, period_id, status FROM topics WHERE id = ?', [$topicId]) : null;
            if ($topic === null) {
                $errors['topic_id'] = 'Đề tài không tồn tại.';
            } elseif ($topic['type'] !== 'internship' || (int)$topic['period_id'] !== $periodId) {
                $errors['topic_id'] = 'Đề tài phải là đề tài thực tập cùng đợt với vị trí.';
            } elseif ($topic['status'] === 'rejected') {
                $errors['topic_id'] = 'Không gắn đề tài đã bị từ chối.';
            } elseif ($this->one('SELECT id FROM internship_positions WHERE topic_id = ? AND id <> ?',
                [$topicId, (int)($current['id'] ?? 0)])) {
                $errors['topic_id'] = 'Đề tài đã gắn với vị trí khác.';
            } else {
                $data['topic_id'] = $topicId;
            }
        }

        $rawMentor = $input['mentor_user_id'] ?? null;
        $data['mentor_user_id'] = null;
        if ($rawMentor !== null && $rawMentor !== '') {
            $mentorId = self::positiveInt($rawMentor);
            if (!$mentorId || !$enterpriseId || !$this->one(
                "SELECT id FROM enterprise_representatives WHERE enterprise_id = ? AND user_id = ? AND status = 'active'",
                [$enterpriseId, $mentorId]
            )) {
                $errors['mentor_user_id'] = 'Người hướng dẫn phải là đại diện đang hoạt động của doanh nghiệp.';
            } else {
                $data['mentor_user_id'] = $mentorId;
            }
        }

        if (!isset($errors['code']) && $periodId && $this->one(
            'SELECT id FROM internship_positions WHERE period_id = ? AND code = ? AND id <> ?',
            [$periodId, $data['code'], (int)($current['id'] ?? 0)]
        )) {
            $errors['code'] = 'Mã vị trí đã tồn tại trong đợt.';
        }

        if ($current && $data['capacity'] !== null) {
            $occupied = $this->occupiedCount((int)$current['id']);
            if ($data['capacity'] < $occupied) {
                $errors['capacity'] = "Chỉ tiêu không được nhỏ hơn số sinh viên đã tiếp nhận ($occupied).";
            }
        }

        return [$data, $errors];
    }

    /** Tạo vị trí ở trạng thái draft. */
    public function create(array $input, ?int $actorId): int
    {
        [$data, $errors] = $this->validate($input);
        $this->failOn($errors);
        $columns = array_keys($data);
        try {
            $this->pdo->prepare(
                'INSERT INTO internship_positions (' . implode(', ', $columns) . ", status, created_by) VALUES ("
                . implode(', ', array_fill(0, count($columns), '?')) . ", 'draft', ?)"
            )->execute([...array_values($data), $actorId]);
        } catch (PDOException $exception) {
            throw $this->duplicate($exception);
        }

        return (int)$this->pdo->lastInsertId();
    }

    /** Cập nhật nội dung. Không đổi doanh nghiệp/đợt; vị trí inactive chỉ đọc. */
    public function update(int $id, array $input): void
    {
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $current = $this->one('SELECT * FROM internship_positions WHERE id = ? FOR UPDATE', [$id]);
            if ($current === null) {
                throw new DomainException('Không tìm thấy vị trí thực tập.');
            }
            if ($current['status'] === self::STATUS_INACTIVE) {
                throw new DomainException('Vị trí đã ngừng hoạt động, chỉ được xem.');
            }
            [$data, $errors] = $this->validate($input, $current);
            $this->failOn($errors);
            unset($data['enterprise_id'], $data['period_id']);
            $sets = implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($data)));
            $this->pdo->prepare("UPDATE internship_positions SET $sets WHERE id = ?")
                ->execute([...array_values($data), $id]);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception instanceof PDOException ? $this->duplicate($exception) : $exception;
        }
    }

    /**
     * Chuyển trạng thái theo self::TRANSITIONS.
     * Mở (open) yêu cầu doanh nghiệp đang hoạt động và đợt chưa đóng.
     * Đóng/ngừng không ảnh hưởng tiếp nhận đã có.
     */
    public function transition(int $id, string $to, bool $schoolApprover = true): void
    {
        if (!in_array($to, self::STATUSES, true)) {
            throw new DomainException('Trạng thái vị trí không hợp lệ.');
        }
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $position = $this->one(
                'SELECT p.*, e.status AS enterprise_status, ip.status AS period_status
                 FROM internship_positions p JOIN enterprises e ON e.id = p.enterprise_id
                 JOIN internship_periods ip ON ip.id = p.period_id WHERE p.id = ? FOR UPDATE',
                [$id]
            );
            if ($position === null) {
                throw new DomainException('Không tìm thấy vị trí thực tập.');
            }
            if (!self::canTransition($position['status'], $to)) {
                throw new DomainException('Không thể chuyển vị trí từ trạng thái hiện tại sang trạng thái đã chọn.');
            }
            // Doanh nghiệp đăng vị trí -> nhà trường xét duyệt: lần mở đầu tiên (opened_at chưa có) cần nhà trường.
            if ($to === self::STATUS_OPEN && !$schoolApprover && $position['opened_at'] === null) {
                throw new DomainException('Vị trí mới cần nhà trường (Quản trị viên hoặc Trưởng bộ môn) duyệt trước khi mở tiếp nhận.');
            }
            if ($to === self::STATUS_OPEN && $position['enterprise_status'] !== Enterprise::STATUS_ACTIVE) {
                throw new DomainException('Doanh nghiệp đã ngừng hợp tác, không thể mở tiếp nhận.');
            }
            if ($to === self::STATUS_OPEN && $position['period_status'] === 'closed') {
                throw new DomainException('Đợt thực tập đã đóng, không thể mở tiếp nhận.');
            }
            $stamp = $to === self::STATUS_OPEN ? 'opened_at = NOW()' : 'closed_at = NOW()';
            $this->pdo->prepare("UPDATE internship_positions SET status = ?, $stamp WHERE id = ?")->execute([$to, $id]);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** Một vị trí kèm doanh nghiệp, đợt, đề tài và chỉ tiêu (capacity, occupied, remaining). */
    public function find(int $id): ?array
    {
        return $this->list(['id' => $id])[0] ?? null;
    }

    /**
     * Danh sách vị trí kèm chỉ tiêu.
     * Bộ lọc: id, period_id, enterprise_id, status, keyword, enterprise_ids (int[] phạm vi đại diện),
     *         only_open_with_slots (bool) để chọn vị trí còn nhận.
     * Mỗi dòng có: capacity, occupied, remaining, active_count, completed_count.
     */
    public function list(array $filters = []): array
    {
        $where = ['1 = 1'];
        $params = [];
        foreach (['id' => 'p.id', 'period_id' => 'p.period_id', 'enterprise_id' => 'p.enterprise_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $where[] = "$column = ?";
                $params[] = (int)$filters[$key];
            }
        }
        if (isset($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        }
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $like = '%' . addcslashes($keyword, '%_\\') . '%';
            $where[] = '(p.code LIKE ? OR p.title LIKE ? OR e.name LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (array_key_exists('enterprise_ids', $filters)) {
            $ids = array_values(array_filter(array_map('intval', (array)$filters['enterprise_ids']), static fn(int $v): bool => $v > 0));
            if ($ids === []) {
                return [];
            }
            $where[] = 'p.enterprise_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }
        $having = '';
        if (!empty($filters['only_open_with_slots'])) {
            $where[] = "p.status = 'open' AND e.status = 'active'";
            $having = ' HAVING remaining > 0';
        }

        return $this->rows(
            "SELECT p.*, e.code AS enterprise_code, e.name AS enterprise_name, e.status AS enterprise_status,
                    ip.code AS period_code, ip.name AS period_name, ip.status AS period_status,
                    t.code AS topic_code, t.name AS topic_name, mu.full_name AS mentor_name,
                    COALESCE(pl.active_count, 0) AS active_count,
                    COALESCE(pl.completed_count, 0) AS completed_count,
                    COALESCE(pl.active_count, 0) + COALESCE(pl.completed_count, 0) AS occupied,
                    CAST(p.capacity AS SIGNED) - COALESCE(pl.active_count, 0) - COALESCE(pl.completed_count, 0) AS remaining
             FROM internship_positions p
             JOIN enterprises e ON e.id = p.enterprise_id
             JOIN internship_periods ip ON ip.id = p.period_id
             LEFT JOIN topics t ON t.id = p.topic_id
             LEFT JOIN users mu ON mu.id = p.mentor_user_id
             LEFT JOIN (
                SELECT position_id,
                       SUM(status = 'active') AS active_count,
                       SUM(status = 'completed') AS completed_count
                FROM position_placements GROUP BY position_id
             ) pl ON pl.position_id = p.id
             WHERE " . implode(' AND ', $where) . $having . ' ORDER BY ip.id DESC, e.name, p.code',
            $params
        );
    }

    /** Số tiếp nhận đang chiếm chỉ tiêu (active + completed). */
    public function occupiedCount(int $positionId): int
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM position_placements WHERE position_id = ? AND status IN ('active','completed')"
        );
        $statement->execute([$positionId]);
        return (int)$statement->fetchColumn();
    }

    private function duplicate(PDOException $exception): \Throwable
    {
        if ($exception->getCode() === '23000') {
            return new DomainException('Mã vị trí hoặc đề tài đã được dùng cho vị trí khác.');
        }
        return $exception;
    }

    private function failOn(array $errors): void
    {
        if ($errors !== []) {
            throw new DomainException((string)reset($errors));
        }
    }

    private static function positiveInt(mixed $value): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    private function one(string $sql, array $params): ?array
    {
        return $this->rows($sql, $params)[0] ?? null;
    }

    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
