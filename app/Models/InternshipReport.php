<?php

namespace App\Models;

use App\Core\Database;

require_once __DIR__ . '/EnterpriseAccess.php';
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
                   ar.lecturer_id AS assignment_reviewer_id,
                   a.status AS assignment_status,
                   CASE WHEN t.type = 'internship' AND p.type = 'internship' AND a.status = 'published' THEN t.proposer_id END AS enterprise_id
            FROM `internship_reports` r
            INNER JOIN `milestones` m ON r.milestone_id = m.id
            INNER JOIN `users` u_s ON r.student_id = u_s.id
            INNER JOIN `internship_periods` p ON r.period_id = p.id
            INNER JOIN `topic_assignments` a ON r.assignment_id = a.id
            LEFT JOIN assignment_reviewers ar ON ar.assignment_id = a.id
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
                   r.period_id,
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
        if (!in_array($role, ['lecturer', 'enterprise', 'admin'], true)) {
            throw new InvalidArgumentException('Vai trò người nhận xét không hợp lệ.');
        }

        // admin: xem toàn bộ báo cáo của phân công đã công bố (chỉ đọc).
        $ownerCondition = $role === 'admin' ? ':reviewer_id > 0' : ($role === 'lecturer'
            ? ':reviewer_id IN (a.lecturer_id, ar.lecturer_id)'
            : "(t.proposer_id = :reviewer_id OR " . EnterpriseAccess::placementCondition('a.id', ':enterprise_user') . ")
                AND t.type = 'internship' AND p.type = 'internship' AND a.status = 'published'");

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
                   ar.lecturer_id AS assignment_reviewer_id,
                   a.status AS assignment_status,
                   CASE WHEN t.type = 'internship' AND p.type = 'internship' AND a.status = 'published' THEN t.proposer_id END AS enterprise_id,
                   sub.id AS latest_submission_id,
                   sub.file_name AS latest_file_name,
                   sub.submitted_at AS latest_submission_at
            FROM `internship_reports` r
            INNER JOIN `milestones` m ON r.milestone_id = m.id
            INNER JOIN `internship_periods` p ON r.period_id = p.id
            INNER JOIN `topic_assignments` a ON r.assignment_id = a.id
            LEFT JOIN assignment_reviewers ar ON ar.assignment_id = a.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            INNER JOIN `users` u ON r.student_id = u.id
            LEFT JOIN `report_submissions` sub
                ON sub.report_id = r.id AND sub.version = r.current_version
            WHERE {$ownerCondition}
              AND a.status = 'published'
            ORDER BY r.submitted_at DESC, r.id DESC
        ");
        $params = [':reviewer_id' => $reviewerId];
        if ($role === 'enterprise' && EnterpriseAccess::placementsReady()) {
            $params[':enterprise_user'] = $reviewerId;
        }
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Báo cáo trong phạm vi người nhận xét kèm nhiệm vụ nhận xét của CHÍNH tài khoản đó:
     * - review_task = 'needed'   : báo cáo đang chờ nhận xét (đã nộp/đang xem) và tài khoản chưa nhận xét phiên bản mới nhất;
     * - review_task = 'reviewed' : tài khoản đã nhận xét ít nhất một phiên bản;
     * - review_task = 'none'     : còn lại (chưa đến lượt hoặc không cần nhận xét).
     * Không dựa vào nhận xét của người khác. Phạm vi báo cáo giữ nguyên như getByReviewer().
     */
    public static function reviewTasks(int $reviewerId, string $role): array
    {
        $rows = self::getByReviewer($reviewerId, $role);
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn(array $row): int => (int)$row['id'], $rows);
        $stmt = Database::getConnection()->prepare(
            'SELECT report_id, submission_id, MAX(reviewed_at) AS reviewed_at FROM report_reviews
             WHERE reviewer_id = ? AND report_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
             GROUP BY report_id, submission_id'
        );
        $stmt->execute([$reviewerId, ...$ids]);
        $mine = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $review) {
            $mine[(int)$review['report_id']][(int)$review['submission_id']] = $review['reviewed_at'];
        }
        $unique = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if (isset($unique[$id])) {
                continue; // Một báo cáo có thể lặp khi có nhiều dòng phản biện.
            }
            $latest = (int)($row['latest_submission_id'] ?? 0);
            $reviewedLatest = $latest > 0 && isset($mine[$id][$latest]);
            // Giảng viên chỉ nhận xét báo cáo của sinh viên mình hướng dẫn (giảng viên phản biện chỉ xem), như ReportReviewController::canReview.
            $mayReview = ($row['assignment_status'] ?? '') === 'published'
                && ($role !== 'lecturer' || (int)($row['lecturer_id'] ?? 0) === $reviewerId);
            $reviewable = $mayReview && in_array($row['status'], [self::STATUS_SUBMITTED, self::STATUS_REVIEWING], true) && $latest > 0;
            $row['reviewed_by_me'] = isset($mine[$id]);
            $row['my_last_review_at'] = isset($mine[$id]) ? max($mine[$id]) : null;
            $row['review_task'] = $reviewable && !$reviewedLatest ? 'needed' : (isset($mine[$id]) ? 'reviewed' : 'none');
            $unique[$id] = $row;
        }
        return array_values($unique);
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
                   ar.lecturer_id AS assignment_reviewer_id,
                   a.status AS assignment_status,
                   CASE WHEN t.type = 'internship' AND p.type = 'internship' AND a.status = 'published' THEN t.proposer_id END AS enterprise_id
            FROM `report_submissions` sub
            INNER JOIN `internship_reports` r ON sub.report_id = r.id
            INNER JOIN `topic_assignments` a ON r.assignment_id = a.id
            LEFT JOIN assignment_reviewers ar ON ar.assignment_id = a.id
            INNER JOIN `topics` t ON a.topic_id = t.id
            INNER JOIN internship_periods p ON p.id = a.period_id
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
                   u.username AS reviewer_username,
                   sub.version AS submission_version
            FROM `report_reviews` rev
            INNER JOIN `users` u ON rev.reviewer_id = u.id
            LEFT JOIN `report_submissions` sub ON sub.id = rev.submission_id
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

            // Chống nộp trùng khi hai yêu cầu chạy song song: người gọi truyền phiên bản đã thấy lúc kiểm tra
            // (0 = chưa có báo cáo); nếu dòng đã đổi trong lúc chờ khóa thì dừng thay vì tạo thêm phiên bản.
            if (array_key_exists('expected_version', $data)
                && (int)($existingReport['current_version'] ?? 0) !== (int)$data['expected_version']) {
                throw new InvalidArgumentException('Báo cáo vừa được nộp ở một phiên khác. Vui lòng tải lại trang để xem phiên bản mới nhất.');
            }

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
            if ($e instanceof InvalidArgumentException) {
                throw $e;
            }
            if ($e instanceof \PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Báo cáo vừa được nộp ở một phiên khác. Vui lòng tải lại trang để xem phiên bản mới nhất.', 0, $e);
            }
            throw new RuntimeException('Lỗi hệ thống khi lưu báo cáo: ' . $e->getMessage(), 0, $e);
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
}
