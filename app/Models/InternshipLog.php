<?php

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * InternshipLog Model - Quản lý bảng `internship_logs` (Nhật ký thực tập của sinh viên)
 *
 * Chức năng:
 * - Lưu trữ nhật ký công việc hằng tuần của sinh viên.
 * - Liên kết toàn vẹn với kết quả phân công (`topic_assignments`), sinh viên và đợt thực tập.
 * - Hỗ trợ quy trình phê duyệt / xác nhận của Giảng viên hướng dẫn hoặc Cán bộ Doanh nghiệp.
 */
class InternshipLog
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_REJECTED  = 'rejected';

    public const ALLOWED_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_CONFIRMED,
        self::STATUS_REJECTED,
    ];

    public const STATUS_LABELS = [
        self::STATUS_DRAFT     => 'Bản nháp',
        self::STATUS_SUBMITTED => 'Đã gửi duyệt',
        self::STATUS_CONFIRMED => 'Đã xác nhận',
        self::STATUS_REJECTED  => 'Yêu cầu viết lại',
    ];

    public const STATUS_BADGES = [
        self::STATUS_DRAFT     => 'bg-secondary-lt text-secondary',
        self::STATUS_SUBMITTED => 'bg-warning-lt text-warning',
        self::STATUS_CONFIRMED => 'bg-success-lt text-success',
        self::STATUS_REJECTED  => 'bg-danger-lt text-danger',
    ];

    /**
     * Tìm nhật ký theo ID
     */
    public static function findById(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT l.*,
                   u_s.full_name AS student_name,
                   u_s.username AS student_code,
                   u_c.full_name AS confirmer_name,
                   p.name AS period_name,
                   t.name AS topic_name,
                   a.lecturer_id,
                   t.proposer_id AS enterprise_id
            FROM `internship_logs` l
            INNER JOIN `users` u_s ON l.student_id = u_s.id
            LEFT JOIN `users` u_c ON l.confirmed_by = u_c.id
            INNER JOIN `internship_periods` p ON l.period_id = p.id
            INNER JOIN `topic_assignments` a ON l.assignment_id = a.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            WHERE l.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Lấy danh sách nhật ký của một sinh viên
     */
    public static function getByStudent(int $studentId, ?int $periodId = null): array
    {
        $pdo = Database::getConnection();

        $sql = "
            SELECT l.*,
                   u_c.full_name AS confirmer_name
            FROM `internship_logs` l
            LEFT JOIN `users` u_c ON l.confirmed_by = u_c.id
            WHERE l.student_id = :student_id
        ";

        $params = [':student_id' => $studentId];

        if ($periodId !== null) {
            $sql .= " AND l.period_id = :period_id";
            $params[':period_id'] = $periodId;
        }

        $sql .= " ORDER BY l.week_number ASC, l.log_date ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy nhật ký thuộc các đề tài do một doanh nghiệp đề xuất
     */
    public static function getByEnterprise(int $enterpriseId, ?int $periodId = null, ?string $status = null): array
    {
        $pdo = Database::getConnection();
        $sql = "
            SELECT l.*,
                   u_s.full_name AS student_name,
                   u_s.username AS student_code,
                   u_c.full_name AS confirmer_name,
                   p.name AS period_name,
                   t.name AS topic_name,
                   a.lecturer_id,
                   t.proposer_id AS enterprise_id
            FROM `internship_logs` l
            INNER JOIN `topic_assignments` a ON l.assignment_id = a.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            INNER JOIN `users` u_s ON l.student_id = u_s.id
            LEFT JOIN `users` u_c ON l.confirmed_by = u_c.id
            INNER JOIN `internship_periods` p ON l.period_id = p.id
            WHERE t.proposer_id = :enterprise_id
              AND a.status <> 'cancelled'
        ";
        $params = [':enterprise_id' => $enterpriseId];

        if ($periodId !== null) {
            $sql .= " AND l.period_id = :period_id";
            $params[':period_id'] = $periodId;
        }
        if ($status !== null) {
            $sql .= " AND l.status = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY l.week_number DESC, l.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy danh sách nhật ký theo phân công
     */
    public static function getByAssignment(int $assignmentId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT l.*, u_c.full_name AS confirmer_name
            FROM `internship_logs` l
            LEFT JOIN `users` u_c ON l.confirmed_by = u_c.id
            WHERE l.assignment_id = :assignment_id
            ORDER BY l.week_number ASC
        ");
        $stmt->execute([':assignment_id' => $assignmentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy danh sách nhật ký cần duyệt của các sinh viên do một Giảng viên hướng dẫn
     */
    public static function getByLecturer(int $lecturerId, int $periodId, ?string $status = null): array
    {
        $pdo = Database::getConnection();

        $sql = "
            SELECT l.*,
                   u_s.full_name AS student_name,
                   u_s.username AS student_code,
                   t.name AS topic_name
            FROM `internship_logs` l
            INNER JOIN `topic_assignments` a ON l.assignment_id = a.id
            INNER JOIN `users` u_s ON l.student_id = u_s.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            WHERE a.lecturer_id = :lecturer_id
              AND a.period_id = :period_id
              AND a.status <> 'cancelled'
        ";

        $params = [
            ':lecturer_id' => $lecturerId,
            ':period_id'   => $periodId,
        ];

        if ($status !== null) {
            $sql .= " AND l.status = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY l.week_number DESC, l.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tạo nhật ký thực tập mới
     */
    public static function create(array $data): int
    {
        if (empty($data['assignment_id']) || empty($data['student_id']) || empty($data['week_number']) || empty($data['work_done'])) {
            throw new InvalidArgumentException('Vui lòng điền đầy đủ các thông tin bắt buộc của nhật ký thực tập.');
        }

        $pdo = Database::getConnection();

        // Kiểm tra xem tuần này đã có nhật ký chưa
        $stmtCheck = $pdo->prepare("
            SELECT id FROM `internship_logs` 
            WHERE assignment_id = :aid AND week_number = :week
        ");
        $stmtCheck->execute([
            ':aid'  => (int)$data['assignment_id'],
            ':week' => (int)$data['week_number'],
        ]);
        if ($stmtCheck->fetch()) {
            throw new InvalidArgumentException("Nhật ký tuần thứ {$data['week_number']} đã tồn tại trong đợt phân công này.");
        }

        $sql = "
            INSERT INTO `internship_logs` (
                `assignment_id`, `student_id`, `period_id`, `week_number`, `log_date`,
                `work_done`, `difficulties`, `plan_next_week`, `status`, `created_at`
            ) VALUES (
                :assignment_id, :student_id, :period_id, :week_number, :log_date,
                :work_done, :difficulties, :plan_next_week, :status, NOW()
            )
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':assignment_id' => (int)$data['assignment_id'],
            ':student_id'    => (int)$data['student_id'],
            ':period_id'     => (int)$data['period_id'],
            ':week_number'   => (int)$data['week_number'],
            ':log_date'      => $data['log_date'] ?? date('Y-m-d'),
            ':work_done'     => trim($data['work_done']),
            ':difficulties'  => !empty($data['difficulties']) ? trim($data['difficulties']) : null,
            ':plan_next_week'=> !empty($data['plan_next_week']) ? trim($data['plan_next_week']) : null,
            ':status'        => $data['status'] ?? self::STATUS_DRAFT,
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * Cập nhật nội dung nhật ký
     */
    public static function update(int $id, array $data): bool
    {
        $existing = self::findById($id);
        if (!$existing) {
            throw new InvalidArgumentException('Bản ghi nhật ký không tồn tại.');
        }

        if ($existing['status'] === self::STATUS_CONFIRMED) {
            throw new InvalidArgumentException('Nhật ký đã được xác nhận, không thể chỉnh sửa.');
        }

        $pdo = Database::getConnection();

        $sql = "
            UPDATE `internship_logs`
            SET `work_done`       = :work_done,
                `difficulties`    = :difficulties,
                `plan_next_week`  = :plan_next_week,
                `log_date`        = :log_date,
                `status`          = :status,
                `updated_at`      = NOW()
            WHERE `id` = :id
        ";

        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':id'            => $id,
            ':work_done'     => trim($data['work_done'] ?? $existing['work_done']),
            ':difficulties'  => isset($data['difficulties']) ? trim($data['difficulties']) : $existing['difficulties'],
            ':plan_next_week'=> isset($data['plan_next_week']) ? trim($data['plan_next_week']) : $existing['plan_next_week'],
            ':log_date'      => $data['log_date'] ?? $existing['log_date'],
            ':status'        => $data['status'] ?? $existing['status'],
        ]);
    }

    /**
     * Giảng viên hoặc Cán bộ DN xác nhận nhật ký
     */
    public static function confirm(int $id, int $confirmerId, ?string $comment = null): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            UPDATE `internship_logs`
            SET `status`             = :status,
                `confirmed_by`       = :confirmer_id,
                `supervisor_comment` = :comment,
                `confirmed_at`       = NOW(),
                `updated_at`         = NOW()
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'           => $id,
            ':status'       => self::STATUS_CONFIRMED,
            ':confirmer_id' => $confirmerId,
            ':comment'      => $comment ? trim($comment) : null,
        ]);
    }

    /**
     * Yêu cầu viết lại nhật ký
     */
    public static function reject(int $id, int $confirmerId, ?string $comment = null): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            UPDATE `internship_logs`
            SET `status`             = :status,
                `confirmed_by`       = :confirmer_id,
                `supervisor_comment` = :comment,
                `confirmed_at`       = NOW(),
                `updated_at`         = NOW()
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'           => $id,
            ':status'       => self::STATUS_REJECTED,
            ':confirmer_id' => $confirmerId,
            ':comment'      => $comment ? trim($comment) : null,
        ]);
    }

    /**
     * Xóa nhật ký (chỉ khi ở trạng thái draft)
     */
    public static function delete(int $id): bool
    {
        $existing = self::findById($id);
        if (!$existing) {
            throw new InvalidArgumentException('Nhật ký không tồn tại.');
        }

        if ($existing['status'] === self::STATUS_CONFIRMED) {
            throw new InvalidArgumentException('Không thể xóa nhật ký đã được xác nhận.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM `internship_logs` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    // =========================================================================
    // KIỂM TRA DỮ LIỆU, PHẠM VI PHÂN CÔNG VÀ QUYỀN XEM
    // =========================================================================

    /** Số tuần tối đa của một nhật ký */
    public const MAX_WEEK_NUMBER = 52;

    /** Độ dài nội dung */
    public const MIN_WORK_DONE_LENGTH = 10;
    public const MAX_TEXT_LENGTH      = 5000;

    /** Trạng thái sinh viên được tự chọn khi lưu (không được tự đặt confirmed/rejected) */
    public const STUDENT_SAVE_STATUSES = [self::STATUS_DRAFT, self::STATUS_SUBMITTED];

    /** Trạng thái cho phép sinh viên chỉnh sửa */
    public const STUDENT_EDITABLE_STATUSES = [self::STATUS_DRAFT, self::STATUS_REJECTED];

    /** Vai trò quản lý được xem toàn bộ nhật ký */
    public const MANAGING_ROLES = ['admin', 'training_dept', 'department_head'];

    /**
     * Thông tin phân công kèm trạng thái và thời gian của đợt (phục vụ kiểm tra phạm vi)
     */
    public static function getScopeAssignment(int $assignmentId): ?array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT a.`id`, a.`student_id`, a.`period_id`, a.`lecturer_id`, a.`status`,
                    p.`status` AS period_status, p.`start_date` AS period_start_date,
                    p.`end_date` AS period_end_date, p.`name` AS period_name
               FROM `topic_assignments` a
         INNER JOIN `internship_periods` p ON p.`id` = a.`period_id`
              WHERE a.`id` = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $assignmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Kiểm tra dữ liệu nhật ký do sinh viên gửi lên.
     *
     * @param array|null $existing nhật ký hiện có khi sửa (tuần và phân công được giữ nguyên)
     * @return array ['errors' => string[], 'data' => array dữ liệu đã làm sạch]
     */
    public static function validateInput(int $studentId, array $input, ?array $existing = null): array
    {
        $errors = [];
        $data   = [];

        // --- Phân công (phạm vi) ---
        if ($existing !== null) {
            $assignmentId = (int)$existing['assignment_id'];
        } else {
            $assignmentId = filter_var($input['assignment_id'] ?? null, FILTER_VALIDATE_INT);
            $assignmentId = ($assignmentId !== false && $assignmentId > 0) ? $assignmentId : 0;
        }

        $scope = $assignmentId > 0 ? self::getScopeAssignment($assignmentId) : null;

        if ($assignmentId === 0) {
            $errors[] = 'Vui lòng chọn phân công thực tập.';
        } elseif ($scope === null
            || (int)$scope['student_id'] !== $studentId
            || $scope['status'] !== 'published') {
            $errors[] = 'Phân công không hợp lệ hoặc chưa được công bố cho bạn.';
            $scope = null;
        } elseif ($scope['period_status'] === 'closed') {
            $errors[] = 'Đợt thực tập đã kết thúc, không thể thêm hoặc sửa nhật ký.';
        }

        $data['assignment_id'] = $assignmentId;
        $data['student_id']    = $studentId;
        $data['period_id']     = $scope ? (int)$scope['period_id'] : 0;

        // --- Tuần thực tập ---
        if ($existing !== null) {
            $data['week_number'] = (int)$existing['week_number'];
        } else {
            $week = filter_var($input['week_number'] ?? null, FILTER_VALIDATE_INT);
            if ($week === false || $week < 1 || $week > self::MAX_WEEK_NUMBER) {
                $errors[] = 'Tuần thực tập phải là số nguyên từ 1 đến ' . self::MAX_WEEK_NUMBER . '.';
                $week = 0;
            }
            $data['week_number'] = (int)$week;
        }

        // --- Ngày ghi nhật ký ---
        $rawDate = is_string($input['log_date'] ?? null) ? trim($input['log_date']) : '';
        $date    = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
        $dateErr = DateTimeImmutable::getLastErrors();

        if ($rawDate === '') {
            $errors[] = 'Vui lòng nhập ngày ghi nhật ký.';
        } elseif ($date === false || ($dateErr && ($dateErr['warning_count'] > 0 || $dateErr['error_count'] > 0))) {
            $errors[] = 'Ngày ghi nhật ký không hợp lệ (định dạng YYYY-MM-DD).';
        } elseif ($scope !== null) {
            $start = new DateTimeImmutable((string)$scope['period_start_date']);
            $end   = new DateTimeImmutable((string)$scope['period_end_date']);
            if ($date < $start || $date > $end) {
                $errors[] = 'Ngày ghi nhật ký phải nằm trong thời gian của đợt ('
                    . $start->format('d/m/Y') . ' đến ' . $end->format('d/m/Y') . ').';
            }
        }
        $data['log_date'] = $rawDate;

        // --- Nội dung ---
        $workDone = is_string($input['work_done'] ?? null) ? trim($input['work_done']) : '';
        $len      = mb_strlen($workDone);
        if ($workDone === '') {
            $errors[] = 'Vui lòng nhập nội dung công việc đã thực hiện.';
        } elseif ($len < self::MIN_WORK_DONE_LENGTH || $len > self::MAX_TEXT_LENGTH) {
            $errors[] = 'Nội dung công việc phải từ ' . self::MIN_WORK_DONE_LENGTH . ' đến ' . self::MAX_TEXT_LENGTH . ' ký tự.';
        }
        $data['work_done'] = $workDone;

        foreach (['difficulties' => 'Khó khăn, vướng mắc', 'plan_next_week' => 'Kế hoạch tuần tới'] as $field => $label) {
            $value = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
            if (mb_strlen($value) > self::MAX_TEXT_LENGTH) {
                $errors[] = "{$label} tối đa " . self::MAX_TEXT_LENGTH . ' ký tự.';
            }
            $data[$field] = $value;
        }

        // --- Trạng thái ---
        $status = $input['status'] ?? self::STATUS_DRAFT;
        if (!is_string($status) || !in_array($status, self::STUDENT_SAVE_STATUSES, true)) {
            $errors[] = 'Trạng thái nhật ký không hợp lệ.';
            $status = self::STATUS_DRAFT;
        }
        $data['status'] = $status;

        return ['errors' => $errors, 'data' => $data];
    }

    /**
     * Thêm nhật ký mới sau khi kiểm tra dữ liệu và phạm vi phân công.
     *
     * @throws InvalidArgumentException khi dữ liệu sai hoặc trùng tuần
     */
    public static function createValidated(int $studentId, array $input): int
    {
        $result = self::validateInput($studentId, $input);
        if ($result['errors']) {
            throw new InvalidArgumentException(implode(' ', $result['errors']));
        }

        try {
            return self::create($result['data']);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                throw new InvalidArgumentException(
                    "Nhật ký tuần thứ {$result['data']['week_number']} đã tồn tại trong phân công này."
                );
            }
            throw $e;
        }
    }

    /**
     * Cập nhật nhật ký của chính sinh viên (chỉ khi đang là bản nháp hoặc bị yêu cầu viết lại).
     * Khóa dòng trong transaction để không ghi đè nhật ký vừa được xác nhận.
     *
     * @throws InvalidArgumentException khi không hợp lệ hoặc không còn ở trạng thái chỉnh sửa được
     */
    public static function updateEditable(int $id, int $studentId, array $input): void
    {
        $pdo            = Database::getConnection();
        $ownTransaction = !$pdo->inTransaction();

        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $stmt = $pdo->prepare('SELECT * FROM `internship_logs` WHERE `id` = :id FOR UPDATE');
            $stmt->execute([':id' => $id]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                throw new InvalidArgumentException('Nhật ký không tồn tại.');
            }
            if ((int)$existing['student_id'] !== $studentId) {
                throw new InvalidArgumentException('Bạn không có quyền sửa nhật ký này.');
            }
            if (!in_array($existing['status'], self::STUDENT_EDITABLE_STATUSES, true)) {
                throw new InvalidArgumentException('Chỉ sửa được nhật ký ở trạng thái Bản nháp hoặc Yêu cầu viết lại.');
            }

            $result = self::validateInput($studentId, $input, $existing);
            if ($result['errors']) {
                throw new InvalidArgumentException(implode(' ', $result['errors']));
            }

            $d    = $result['data'];
            $stmt = $pdo->prepare(
                'UPDATE `internship_logs`
                    SET `work_done` = :work_done, `difficulties` = :difficulties,
                        `plan_next_week` = :plan_next_week, `log_date` = :log_date,
                        `status` = :status, `updated_at` = NOW()
                  WHERE `id` = :id'
            );
            $stmt->execute([
                ':work_done'      => $d['work_done'],
                ':difficulties'   => $d['difficulties'] !== '' ? $d['difficulties'] : null,
                ':plan_next_week' => $d['plan_next_week'] !== '' ? $d['plan_next_week'] : null,
                ':log_date'       => $d['log_date'],
                ':status'         => $d['status'],
                ':id'             => $id,
            ]);

            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Người dùng có được xem nhật ký này không:
     * sinh viên chủ nhật ký, giảng viên hướng dẫn của phân công, hoặc vai trò quản lý.
     */
    public static function canView(array $log, int $userId, array $roles): bool
    {
        if (count(array_intersect(self::MANAGING_ROLES, $roles)) > 0) {
            return true;
        }

        if (in_array('student', $roles, true) && (int)$log['student_id'] === $userId) {
            return true;
        }

        if (in_array('lecturer', $roles, true)) {
            $scope = self::getScopeAssignment((int)$log['assignment_id']);
            return $scope !== null && (int)$scope['lecturer_id'] === $userId;
        }

        return false;
    }

    /**
     * Danh sách nhật ký của cả đợt (dành cho vai trò quản lý)
     */
    public static function getByPeriod(int $periodId, ?string $status = null): array
    {
        $pdo = Database::getConnection();

        $sql = 'SELECT l.*, u_s.full_name AS student_name, u_s.username AS student_code,
                       t.name AS topic_name, u_l.full_name AS lecturer_name
                  FROM `internship_logs` l
            INNER JOIN `topic_assignments` a ON a.`id` = l.`assignment_id`
            INNER JOIN `users` u_s ON u_s.`id` = l.`student_id`
            INNER JOIN `users` u_l ON u_l.`id` = a.`lecturer_id`
            INNER JOIN `topics` t ON t.`id` = a.`topic_id`
                 WHERE l.`period_id` = :period_id';
        $params = [':period_id' => $periodId];

        if ($status !== null && $status !== '') {
            $sql .= ' AND l.`status` = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY l.`week_number` DESC, l.`created_at` DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
