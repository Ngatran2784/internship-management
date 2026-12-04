<?php

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * InternshipReport Model - Quản lý bảng `internship_reports` và `report_submissions`
 *
 * Nghiệp vụ cốt lõi:
 * - Lưu trữ báo cáo của sinh viên theo từng mốc tiến độ (milestone).
 * - Lưu toàn bộ lịch sử các lần nộp và nộp lại (v1, v2, v3...) qua bảng `report_submissions`.
 * - Tuyệt đối KHÔNG ghi đè làm mất tệp tin hay dữ liệu của các phiên bản nộp trước.
 * - Kiểm tra chính xác hạn nộp (due_date) và đánh dấu cờ `is_late` khi sinh viên nộp sau thời hạn.
 */
class InternshipReport
{
    public const STATUS_DRAFT             = 'draft';
    public const STATUS_SUBMITTED         = 'submitted';
    public const STATUS_REVIEWING         = 'reviewing';
    public const STATUS_APPROVED          = 'approved';
    public const STATUS_REJECTED          = 'rejected';
    public const STATUS_RESUBMIT_REQUIRED = 'resubmit_required';

    public const ALLOWED_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_REVIEWING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_RESUBMIT_REQUIRED,
    ];

    public const STATUS_LABELS = [
        self::STATUS_DRAFT             => 'Bản nháp',
        self::STATUS_SUBMITTED         => 'Đã nộp bài',
        self::STATUS_REVIEWING         => 'Đang chấm điểm',
        self::STATUS_APPROVED          => 'Đã duyệt (Đạt)',
        self::STATUS_REJECTED          => 'Không đạt',
        self::STATUS_RESUBMIT_REQUIRED => 'Cần nộp lại',
    ];

    public const STATUS_BADGES = [
        self::STATUS_DRAFT             => 'bg-secondary-lt text-secondary',
        self::STATUS_SUBMITTED         => 'bg-info-lt text-info',
        self::STATUS_REVIEWING         => 'bg-primary-lt text-primary',
        self::STATUS_APPROVED          => 'bg-success-lt text-success',
        self::STATUS_REJECTED          => 'bg-danger-lt text-danger',
        self::STATUS_RESUBMIT_REQUIRED => 'bg-warning-lt text-warning',
    ];

    /**
     * Tìm báo cáo theo ID
     */
    public static function findById(int $id, bool $withSubmissions = true): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT r.*,
                   m.title AS milestone_title,
                   m.due_date AS milestone_due_date,
                   m.start_date AS milestone_start_date,
                   m.status AS milestone_status,
                   u_s.full_name AS student_name,
                   u_s.username AS student_code,
                   u_s.email AS student_email,
                   p.code AS period_code,
                   p.name AS period_name,
                   t.name AS topic_name,
                   a.lecturer_id,
                   t.proposer_id AS enterprise_id
            FROM `internship_reports` r
            INNER JOIN `milestones` m ON r.milestone_id = m.id
            INNER JOIN `users` u_s ON r.student_id = u_s.id
            INNER JOIN `internship_periods` p ON r.period_id = p.id
            INNER JOIN `topic_assignments` a ON r.assignment_id = a.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            WHERE r.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $report = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$report) {
            return null;
        }

        if ($withSubmissions) {
            $report['submissions'] = self::getSubmissions($id);
            $report['reviews']     = self::getReviews($id);
        }

        return $report;
    }

    /**
     * Lấy báo cáo theo Sinh viên và Mốc tiến độ
     */
    public static function getByStudentAndMilestone(int $studentId, int $milestoneId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT r.* 
            FROM `internship_reports` r
            WHERE r.student_id = :student_id AND r.milestone_id = :milestone_id
            LIMIT 1
        ");
        $stmt->execute([
            ':student_id'   => $studentId,
            ':milestone_id' => $milestoneId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? self::findById((int)$row['id']) : null;
    }

    public static function getByStudent(int $studentId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT r.id,
                   r.title,
                   r.current_version,
                   r.status,
                   r.grade,
                   r.submitted_at,
                   m.title AS milestone_title,
                   m.due_date AS milestone_due_date,
                   p.name AS period_name
            FROM `internship_reports` r
            INNER JOIN `milestones` m ON r.milestone_id = m.id
            INNER JOIN `internship_periods` p ON r.period_id = p.id
            WHERE r.student_id = :student_id
            ORDER BY r.submitted_at DESC, r.id DESC
        ");
        $stmt->execute([':student_id' => $studentId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy báo cáo trong phạm vi giảng viên hướng dẫn hoặc doanh nghiệp
     */
    public static function getByReviewer(int $reviewerId, string $role): array
    {
        if (!in_array($role, ['lecturer', 'enterprise'], true)) {
            throw new InvalidArgumentException('Vai trò người nhận xét không hợp lệ.');
        }

        $ownerCondition = $role === 'lecturer'
            ? 'a.lecturer_id = :reviewer_id'
            : 't.proposer_id = :reviewer_id';

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT r.id,
                   r.title,
                   r.current_version,
                   r.status,
                   r.grade,
                   r.submitted_at,
                   r.student_id,
                   r.assignment_id,
                   r.milestone_id,
                   r.period_id,
                   m.title AS milestone_title,
                   m.due_date AS milestone_due_date,
                   p.name AS period_name,
                   u.full_name AS student_name,
                   u.username AS student_code,
                   t.name AS topic_name,
                   a.lecturer_id,
                   t.proposer_id AS enterprise_id,
                   sub.id AS latest_submission_id,
                   sub.file_name AS latest_file_name,
                   sub.submitted_at AS latest_submission_at
            FROM `internship_reports` r
            INNER JOIN `milestones` m ON r.milestone_id = m.id
            INNER JOIN `internship_periods` p ON r.period_id = p.id
            INNER JOIN `topic_assignments` a ON r.assignment_id = a.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            INNER JOIN `users` u ON r.student_id = u.id
            LEFT JOIN `report_submissions` sub
                ON sub.report_id = r.id AND sub.version = r.current_version
            WHERE {$ownerCondition}
              AND a.status <> 'cancelled'
            ORDER BY r.submitted_at DESC, r.id DESC
        ");
        $stmt->execute([':reviewer_id' => $reviewerId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findSubmissionById(int $submissionId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT sub.*,
                   r.student_id,
                   r.assignment_id,
                   r.milestone_id,
                   r.period_id,
                   r.title AS report_title,
                   a.lecturer_id,
                   t.proposer_id AS enterprise_id
            FROM `report_submissions` sub
            INNER JOIN `internship_reports` r ON sub.report_id = r.id
            INNER JOIN `topic_assignments` a ON r.assignment_id = a.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            WHERE sub.id = :submission_id
            LIMIT 1
        ");
        $stmt->execute([':submission_id' => $submissionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Lấy toàn bộ lịch sử các lần nộp (submissions) của báo cáo
     */
    public static function getSubmissions(int $reportId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT sub.*
            FROM `report_submissions` sub
            WHERE sub.report_id = :report_id
            ORDER BY sub.version DESC
        ");
        $stmt->execute([':report_id' => $reportId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy toàn bộ danh sách nhận xét của báo cáo
     */
    public static function getReviews(int $reportId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT rev.*,
                   u.full_name AS reviewer_name,
                   u.username AS reviewer_username
            FROM `report_reviews` rev
            INNER JOIN `users` u ON rev.reviewer_id = u.id
            WHERE rev.report_id = :report_id
            ORDER BY rev.created_at DESC
        ");
        $stmt->execute([':report_id' => $reportId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Nộp báo cáo mới hoặc nộp lại (resubmit) phiên bản tiếp theo
     * Đảm bảo tính nguyên tử (Transaction) và không ghi đè dữ liệu cũ
     *
     * @param array $data Thông tin báo cáo: milestone_id, assignment_id, student_id, period_id, title, student_note
     * @param array $fileInfo Thông tin tệp tin đã upload: file_name, file_path, file_size, file_mime, file_ext
     * @return array Thông tin báo cáo và submission vừa tạo
     */
    public static function submit(array $data, array $fileInfo): array
    {
        $pdo = Database::getConnection();

        // 1. Kiểm tra tồn tại mốc tiến độ
        $milestone = Milestone::findById((int)$data['milestone_id']);
        if (!$milestone) {
            throw new InvalidArgumentException('Mốc tiến độ không tồn tại.');
        }

        // 2. Kiểm tra nộp trễ hạn (is_late)
        $now = new DateTimeImmutable();
        $dueDate = new DateTimeImmutable($milestone['due_date']);
        $isLate = ($now > $dueDate) ? 1 : 0;

        $isOwnTransaction = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $isOwnTransaction = true;
        }

        try {
            // 3. Tìm bản ghi báo cáo hiện có (nếu có)
            $stmtReport = $pdo->prepare("
                SELECT id, current_version, status 
                FROM `internship_reports` 
                WHERE student_id = :student_id AND milestone_id = :milestone_id
                FOR UPDATE
            ");
            $stmtReport->execute([
                ':student_id'   => (int)$data['student_id'],
                ':milestone_id' => (int)$data['milestone_id'],
            ]);
            $existingReport = $stmtReport->fetch(PDO::FETCH_ASSOC);

            if ($existingReport) {
                // Đã có báo cáo -> Nộp lại phiên bản mới (v+1)
                $reportId = (int)$existingReport['id'];
                $newVersion = (int)$existingReport['current_version'] + 1;

                $stmtUpdate = $pdo->prepare("
                    UPDATE `internship_reports`
                    SET `current_version` = :new_version,
                        `status`          = :status,
                        `title`           = :title,
                        `submitted_at`    = NOW(),
                        `updated_at`      = NOW()
                    WHERE `id` = :id
                ");
                $stmtUpdate->execute([
                    ':new_version' => $newVersion,
                    ':status'      => self::STATUS_SUBMITTED,
                    ':title'       => trim($data['title']),
                    ':id'          => $reportId,
                ]);
            } else {
                // Chưa có báo cáo -> Tạo mới bản ghi báo cáo với version = 1
                $newVersion = 1;
                $stmtInsert = $pdo->prepare("
                    INSERT INTO `internship_reports` (
                        `milestone_id`, `assignment_id`, `student_id`, `period_id`,
                        `title`, `current_version`, `status`, `submitted_at`, `created_at`
                    ) VALUES (
                        :milestone_id, :assignment_id, :student_id, :period_id,
                        :title, 1, :status, NOW(), NOW()
                    )
                ");
                $stmtInsert->execute([
                    ':milestone_id'  => (int)$data['milestone_id'],
                    ':assignment_id' => (int)$data['assignment_id'],
                    ':student_id'    => (int)$data['student_id'],
                    ':period_id'     => (int)$data['period_id'],
                    ':title'         => trim($data['title']),
                    ':status'        => self::STATUS_SUBMITTED,
                ]);
                $reportId = (int)$pdo->lastInsertId();
            }

            // 4. Lưu bản ghi lần nộp lịch sử vào `report_submissions`
            $stmtSub = $pdo->prepare("
                INSERT INTO `report_submissions` (
                    `report_id`, `version`, `file_name`, `file_path`, `file_size`,
                    `file_mime`, `file_ext`, `student_note`, `is_late`, `submitted_at`
                ) VALUES (
                    :report_id, :version, :file_name, :file_path, :file_size,
                    :file_mime, :file_ext, :student_note, :is_late, NOW()
                )
            ");
            $stmtSub->execute([
                ':report_id'    => $reportId,
                ':version'      => $newVersion,
                ':file_name'    => $fileInfo['file_name'],
                ':file_path'    => $fileInfo['file_path'],
                ':file_size'    => (int)$fileInfo['file_size'],
                ':file_mime'    => $fileInfo['file_mime'],
                ':file_ext'     => $fileInfo['file_ext'],
                ':student_note' => !empty($data['student_note']) ? trim($data['student_note']) : null,
                ':is_late'      => $isLate,
            ]);
            $submissionId = (int)$pdo->lastInsertId();

            if ($isOwnTransaction) {
                $pdo->commit();
            }

            return [
                'report_id'     => $reportId,
                'submission_id' => $submissionId,
                'version'       => $newVersion,
                'is_late'       => $isLate,
            ];
        } catch (\Throwable $e) {
            if ($isOwnTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Lỗi hệ thống khi lưu báo cáo: ' . $e->getMessage());
        }
    }

    /**
     * Cập nhật trạng thái và điểm của báo cáo
     */
    public static function updateStatus(int $reportId, string $status, ?float $grade = null): bool
    {
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException('Trạng thái báo cáo không hợp lệ.');
        }

        $pdo = Database::getConnection();
        $sql = "UPDATE `internship_reports` SET `status` = :status";
        $params = [':status' => $status, ':id' => $reportId];

        if ($grade !== null) {
            $sql .= ", `grade` = :grade";
            $params[':grade'] = $grade;
        }

        $sql .= ", `updated_at` = NOW() WHERE `id` = :id";

        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }

    // =========================================================================
    // KIỂM TRA ĐIỀU KIỆN NỘP BÁO CÁO, NỘP AN TOÀN VÀ TRUY VẤN THEO QUYỀN
    // =========================================================================

    /** Trạng thái cho phép sinh viên nộp lại (báo cáo đang chờ duyệt hoặc đã duyệt thì không nộp lại được) */
    public const RESUBMIT_ALLOWED_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_REJECTED,
        self::STATUS_RESUBMIT_REQUIRED,
    ];

    public const MIN_TITLE_LENGTH   = 3;
    public const MAX_TITLE_LENGTH   = 255;
    public const MAX_NOTE_LENGTH    = 2000;

    /** Vai trò quản lý được xem toàn bộ báo cáo */
    public const MANAGING_ROLES = ['admin', 'training_dept', 'department_head'];

    /**
     * Kiểm tra điều kiện nộp báo cáo (không ghi dữ liệu).
     * Phân công được suy ra từ mốc tiến độ: phân công ĐÃ CÔNG BỐ của sinh viên trong đúng đợt của mốc.
     * Nộp sau hạn vẫn được chấp nhận và được gắn cờ is_late.
     *
     * @return array ['errors' => string[], 'data' => array, 'next_version' => int, 'is_late' => bool, 'milestone' => ?array]
     */
    public static function validateSubmission(int $studentId, array $input): array
    {
        $errors    = [];
        $milestone = null;

        $milestoneId = filter_var($input['milestone_id'] ?? null, FILTER_VALIDATE_INT);
        if ($milestoneId === false || $milestoneId <= 0) {
            $errors[] = 'Vui lòng chọn mốc tiến độ cần nộp báo cáo.';
        } else {
            $milestone = Milestone::findById($milestoneId);
            if ($milestone === null) {
                $errors[] = 'Mốc tiến độ không tồn tại.';
            }
        }

        $assignment = null;
        if ($milestone !== null) {
            if ($milestone['status'] === Milestone::STATUS_CANCELLED) {
                $errors[] = 'Mốc tiến độ đã bị hủy, không thể nộp báo cáo.';
            }
            if (($milestone['period_status'] ?? '') === 'closed') {
                $errors[] = 'Đợt thực tập đã kết thúc, không thể nộp báo cáo.';
            }

            $assignment = TopicAssignment::getByStudent($studentId, (int)$milestone['period_id'], true);
            if ($assignment === null) {
                $errors[] = 'Bạn chưa có phân công đề tài được công bố trong đợt của mốc này.';
            }
        }

        $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
        $len   = mb_strlen($title);
        if ($title === '') {
            $errors[] = 'Vui lòng nhập tiêu đề báo cáo.';
        } elseif ($len < self::MIN_TITLE_LENGTH || $len > self::MAX_TITLE_LENGTH) {
            $errors[] = 'Tiêu đề báo cáo phải từ ' . self::MIN_TITLE_LENGTH . ' đến ' . self::MAX_TITLE_LENGTH . ' ký tự.';
        }

        $note = is_string($input['student_note'] ?? null) ? trim($input['student_note']) : '';
        if (mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            $errors[] = 'Ghi chú tối đa ' . self::MAX_NOTE_LENGTH . ' ký tự.';
        }

        $nextVersion = 1;
        if ($milestone !== null) {
            $pdo  = Database::getConnection();
            $stmt = $pdo->prepare(
                'SELECT `status`, `current_version` FROM `internship_reports`
                  WHERE `student_id` = :student_id AND `milestone_id` = :milestone_id LIMIT 1'
            );
            $stmt->execute([':student_id' => $studentId, ':milestone_id' => (int)$milestone['id']]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $nextVersion = (int)$existing['current_version'] + 1;
                $blocked     = self::resubmitBlockedMessage((string)$existing['status']);
                if ($blocked !== null) {
                    $errors[] = $blocked;
                }
            }
        }

        $isLate = $milestone !== null
            && new DateTimeImmutable() > new DateTimeImmutable((string)$milestone['due_date']);

        return [
            'errors'       => $errors,
            'data'         => [
                'milestone_id'  => $milestone ? (int)$milestone['id'] : 0,
                'assignment_id' => $assignment ? (int)$assignment['id'] : 0,
                'student_id'    => $studentId,
                'period_id'     => $milestone ? (int)$milestone['period_id'] : 0,
                'title'         => $title,
                'student_note'  => $note,
            ],
            'next_version' => $nextVersion,
            'is_late'      => $isLate,
            'milestone'    => $milestone,
        ];
    }

    /**
     * Thông báo khi báo cáo ở trạng thái không cho nộp lại, hoặc null nếu được nộp
     */
    public static function resubmitBlockedMessage(string $status): ?string
    {
        if (in_array($status, self::RESUBMIT_ALLOWED_STATUSES, true)) {
            return null;
        }

        return $status === self::STATUS_APPROVED
            ? 'Báo cáo đã được duyệt, không thể nộp lại.'
            : 'Báo cáo đang chờ giảng viên xem xét, chưa thể nộp lại.';
    }

    /**
     * Nộp báo cáo (v1) hoặc nộp lại (v+1) một cách an toàn:
     * khóa báo cáo hiện có, kiểm tra lại điều kiện trong transaction rồi ghi phiên bản mới.
     * Các phiên bản và tệp cũ luôn được giữ nguyên.
     *
     * @return array ['report_id', 'submission_id', 'version', 'is_late']
     * @throws InvalidArgumentException khi dữ liệu hoặc trạng thái không cho phép nộp
     */
    public static function submitChecked(int $studentId, array $input, array $fileInfo): array
    {
        $pdo            = Database::getConnection();
        $ownTransaction = !$pdo->inTransaction();

        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $milestoneId = filter_var($input['milestone_id'] ?? null, FILTER_VALIDATE_INT);
            if ($milestoneId !== false && $milestoneId > 0) {
                $lock = $pdo->prepare(
                    'SELECT `id` FROM `internship_reports`
                      WHERE `student_id` = :student_id AND `milestone_id` = :milestone_id FOR UPDATE'
                );
                $lock->execute([':student_id' => $studentId, ':milestone_id' => $milestoneId]);
            }

            $check = self::validateSubmission($studentId, $input);
            if ($check['errors']) {
                throw new InvalidArgumentException(implode(' ', $check['errors']));
            }

            $result = self::submit($check['data'], $fileInfo);

            if ($ownTransaction) {
                $pdo->commit();
            }

            return $result;
        } catch (\Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Người dùng có được xem báo cáo này không:
     * sinh viên chủ báo cáo, giảng viên hướng dẫn, hoặc vai trò quản lý.
     */
    public static function canView(array $report, int $userId, array $roles): bool
    {
        if (count(array_intersect(self::MANAGING_ROLES, $roles)) > 0) {
            return true;
        }

        if (in_array('student', $roles, true) && (int)$report['student_id'] === $userId) {
            return true;
        }

        return in_array('lecturer', $roles, true) && (int)($report['lecturer_id'] ?? 0) === $userId;
    }

    /**
     * Danh sách báo cáo của đợt; truyền $lecturerId để chỉ lấy báo cáo của sinh viên do giảng viên đó hướng dẫn
     */
    public static function getByPeriod(int $periodId, ?int $lecturerId = null, ?string $status = null): array
    {
        $pdo = Database::getConnection();

        $sql = 'SELECT r.*, m.`title` AS milestone_title, m.`due_date` AS milestone_due_date,
                       u_s.`full_name` AS student_name, u_s.`username` AS student_code,
                       t.`name` AS topic_name, a.`lecturer_id`, u_l.`full_name` AS lecturer_name
                  FROM `internship_reports` r
            INNER JOIN `milestones` m ON m.`id` = r.`milestone_id`
            INNER JOIN `users` u_s ON u_s.`id` = r.`student_id`
            INNER JOIN `topic_assignments` a ON a.`id` = r.`assignment_id`
            INNER JOIN `users` u_l ON u_l.`id` = a.`lecturer_id`
            INNER JOIN `topics` t ON t.`id` = a.`topic_id`
                 WHERE r.`period_id` = :period_id';
        $params = [':period_id' => $periodId];

        if ($lecturerId !== null) {
            $sql .= ' AND a.`lecturer_id` = :lecturer_id';
            $params[':lecturer_id'] = $lecturerId;
        }

        if ($status !== null && $status !== '') {
            $sql .= ' AND r.`status` = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY r.`submitted_at` DESC, r.`id` DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
