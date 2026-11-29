<?php

namespace App\Models;

use App\Core\Database;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * ReportReview Model - Quản lý bảng `report_reviews` (Nhận xét, kết quả duyệt và yêu cầu chỉnh sửa)
 *
 * Nghiệp vụ:
 * - Lưu trữ nhận xét, đánh giá của Giảng viên hướng dẫn hoặc Cán bộ Doanh nghiệp.
 * - Ghi nhận yêu cầu chỉnh sửa (edit_requirements) khi ra quyết định `resubmit_required`.
 * - Tự động đồng bộ trạng thái tổng thể của báo cáo (`internship_reports`).
 */
class ReportReview
{
    public const DECISION_APPROVED          = 'approved';
    public const DECISION_REJECTED          = 'rejected';
    public const DECISION_RESUBMIT_REQUIRED = 'resubmit_required';
    public const DECISION_COMMENT_ONLY      = 'comment_only';

    public const ALLOWED_DECISIONS = [
        self::DECISION_APPROVED,
        self::DECISION_REJECTED,
        self::DECISION_RESUBMIT_REQUIRED,
        self::DECISION_COMMENT_ONLY,
    ];

    public const DECISION_LABELS = [
        self::DECISION_APPROVED          => 'Phê duyệt (Đạt)',
        self::DECISION_REJECTED          => 'Từ chối (Không đạt)',
        self::DECISION_RESUBMIT_REQUIRED => 'Yêu cầu nộp lại',
        self::DECISION_COMMENT_ONLY      => 'Góp ý / Nhận xét',
    ];

    public const DECISION_BADGES = [
        self::DECISION_APPROVED          => 'bg-success-lt text-success',
        self::DECISION_REJECTED          => 'bg-danger-lt text-danger',
        self::DECISION_RESUBMIT_REQUIRED => 'bg-warning-lt text-warning',
        self::DECISION_COMMENT_ONLY      => 'bg-info-lt text-info',
    ];

    /**
     * Tạo nhận xét / kết quả đánh giá báo cáo
     */
    public static function create(array $data): int
    {
        if (empty($data['report_id']) || empty($data['reviewer_id']) || empty($data['comments'])) {
            throw new InvalidArgumentException('Vui lòng cung cấp đầy đủ ID báo cáo, người nhận xét và nội dung nhận xét.');
        }

        $decision = $data['decision'] ?? self::DECISION_COMMENT_ONLY;
        if (!in_array($decision, self::ALLOWED_DECISIONS, true)) {
            throw new InvalidArgumentException('Quyết định đánh giá không hợp lệ.');
        }

        if ($decision === self::DECISION_RESUBMIT_REQUIRED && empty($data['edit_requirements']) && empty($data['comments'])) {
            throw new InvalidArgumentException('Vui lòng nêu rõ các yêu cầu cần chỉnh sửa khi yêu cầu sinh viên nộp lại.');
        }

        $pdo = Database::getConnection();
        $isOwnTransaction = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $isOwnTransaction = true;
        }

        try {
            $sql = "
                INSERT INTO `report_reviews` (
                    `report_id`, `submission_id`, `reviewer_id`, `decision`,
                    `comments`, `edit_requirements`, `score`, `reviewed_at`, `created_at`
                ) VALUES (
                    :report_id, :submission_id, :reviewer_id, :decision,
                    :comments, :edit_requirements, :score, NOW(), NOW()
                )
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':report_id'         => (int)$data['report_id'],
                ':submission_id'     => !empty($data['submission_id']) ? (int)$data['submission_id'] : null,
                ':reviewer_id'       => (int)$data['reviewer_id'],
                ':decision'          => $decision,
                ':comments'          => trim($data['comments']),
                ':edit_requirements' => !empty($data['edit_requirements']) ? trim($data['edit_requirements']) : null,
                ':score'             => isset($data['score']) && is_numeric($data['score']) ? (float)$data['score'] : null,
            ]);

            $reviewId = (int)$pdo->lastInsertId();

            // Đồng bộ trạng thái báo cáo chính
            $newReportStatus = match ($decision) {
                self::DECISION_APPROVED          => InternshipReport::STATUS_APPROVED,
                self::DECISION_REJECTED          => InternshipReport::STATUS_REJECTED,
                self::DECISION_RESUBMIT_REQUIRED => InternshipReport::STATUS_RESUBMIT_REQUIRED,
                default                          => InternshipReport::STATUS_REVIEWING,
            };

            $score = isset($data['score']) && is_numeric($data['score']) ? (float)$data['score'] : null;
            InternshipReport::updateStatus((int)$data['report_id'], $newReportStatus, $score);

            if ($isOwnTransaction) {
                $pdo->commit();
            }
            return $reviewId;
        } catch (\Throwable $e) {
            if ($isOwnTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Lỗi hệ thống khi lưu nhận xét báo cáo: ' . $e->getMessage());
        }
    }

    /**
     * Lấy danh sách nhận xét của một báo cáo
     */
    public static function getByReport(int $reportId): array
    {
        return InternshipReport::getReviews($reportId);
    }

    // =========================================================================
    // QUYỀN NHẬN XÉT VÀ NHẬN XÉT THEO PHIÊN BẢN MỚI NHẤT
    // =========================================================================

    /** Trạng thái báo cáo cho phép nhận xét (đang chờ giảng viên xem xét) */
    public const REVIEWABLE_STATUSES = [
        InternshipReport::STATUS_SUBMITTED,
        InternshipReport::STATUS_REVIEWING,
    ];

    /** Vai trò quản lý được nhận xét thay giảng viên */
    public const MANAGING_ROLES = ['admin', 'training_dept', 'department_head'];

    public const MAX_COMMENT_LENGTH = 3000;
    public const MAX_SCORE          = 10;

    /**
     * Người dùng có quyền nhận xét báo cáo này không:
     * giảng viên hướng dẫn của phân công, hoặc vai trò quản lý.
     */
    public static function canReview(array $report, int $userId, array $roles): bool
    {
        if (count(array_intersect(self::MANAGING_ROLES, $roles)) > 0) {
            return true;
        }

        return in_array('lecturer', $roles, true) && (int)($report['lecturer_id'] ?? 0) === $userId;
    }

    /**
     * Kiểm tra dữ liệu nhận xét.
     *
     * @return array ['errors' => string[], 'data' => array dữ liệu đã làm sạch]
     */
    public static function validateInput(array $input): array
    {
        $errors   = [];
        $decision = is_string($input['decision'] ?? null) ? trim($input['decision']) : '';
        $comments = is_string($input['comments'] ?? null) ? trim($input['comments']) : '';
        $edit     = is_string($input['edit_requirements'] ?? null) ? trim($input['edit_requirements']) : '';

        if (!in_array($decision, self::ALLOWED_DECISIONS, true)) {
            $errors[] = 'Quyết định đánh giá không hợp lệ.';
        }

        if ($comments === '') {
            $errors[] = 'Vui lòng nhập nội dung nhận xét.';
        } elseif (mb_strlen($comments) > self::MAX_COMMENT_LENGTH) {
            $errors[] = 'Nội dung nhận xét tối đa ' . self::MAX_COMMENT_LENGTH . ' ký tự.';
        }

        if ($decision === self::DECISION_RESUBMIT_REQUIRED && $edit === '') {
            $errors[] = 'Vui lòng nêu rõ yêu cầu chỉnh sửa khi yêu cầu sinh viên nộp lại.';
        }
        if (mb_strlen($edit) > self::MAX_COMMENT_LENGTH) {
            $errors[] = 'Yêu cầu chỉnh sửa tối đa ' . self::MAX_COMMENT_LENGTH . ' ký tự.';
        }

        $score    = null;
        $rawScore = $input['score'] ?? '';
        if (is_string($rawScore)) {
            $rawScore = trim(str_replace(',', '.', $rawScore));
        }
        if ($rawScore !== '' && $rawScore !== null) {
            if (!is_numeric($rawScore) || (float)$rawScore < 0 || (float)$rawScore > self::MAX_SCORE) {
                $errors[] = 'Điểm phải là số từ 0 đến ' . self::MAX_SCORE . '.';
            } else {
                $score = round((float)$rawScore, 2);
            }
        }

        return [
            'errors' => $errors,
            'data'   => [
                'decision'          => $decision,
                'comments'          => $comments,
                'edit_requirements' => $edit !== '' ? $edit : null,
                'score'             => $score,
            ],
        ];
    }

    /**
     * Nhận xét phiên bản MỚI NHẤT của báo cáo, đồng bộ trạng thái báo cáo trong cùng một transaction.
     * Khóa báo cáo để hai người không xử lý cùng lúc; chỉ nhận xét được khi báo cáo đang chờ duyệt.
     * Nhận xét cũ và các phiên bản nộp cũ được giữ nguyên.
     *
     * @return int ID nhận xét vừa lưu
     * @throws InvalidArgumentException khi dữ liệu sai hoặc báo cáo không ở trạng thái chờ duyệt
     */
    public static function reviewLatest(int $reportId, int $reviewerId, array $input): int
    {
        $check = self::validateInput($input);
        if ($check['errors']) {
            throw new InvalidArgumentException(implode(' ', $check['errors']));
        }

        $pdo            = Database::getConnection();
        $ownTransaction = !$pdo->inTransaction();

        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $stmt = $pdo->prepare(
                'SELECT `id`, `status`, `current_version` FROM `internship_reports` WHERE `id` = :id FOR UPDATE'
            );
            $stmt->execute([':id' => $reportId]);
            $report = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$report) {
                throw new InvalidArgumentException('Báo cáo không tồn tại.');
            }

            if (!in_array($report['status'], self::REVIEWABLE_STATUSES, true)) {
                throw new InvalidArgumentException(
                    'Báo cáo không ở trạng thái chờ xem xét (đã được xử lý hoặc đang chờ sinh viên nộp lại).'
                );
            }

            $stmt = $pdo->prepare(
                'SELECT `id` FROM `report_submissions` WHERE `report_id` = :report_id AND `version` = :version LIMIT 1'
            );
            $stmt->execute([':report_id' => $reportId, ':version' => (int)$report['current_version']]);
            $submissionId = $stmt->fetchColumn();

            $reviewId = self::create([
                'report_id'         => $reportId,
                'submission_id'     => $submissionId !== false ? (int)$submissionId : null,
                'reviewer_id'       => $reviewerId,
                'decision'          => $check['data']['decision'],
                'comments'          => $check['data']['comments'],
                'edit_requirements' => $check['data']['edit_requirements'],
                'score'             => $check['data']['score'],
            ]);

            if ($ownTransaction) {
                $pdo->commit();
            }

            return $reviewId;
        } catch (\Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
