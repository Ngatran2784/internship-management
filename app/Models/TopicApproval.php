<?php

namespace App\Models;

use App\Core\Database;
use InvalidArgumentException;
use PDO;

/**
 * TopicApproval Model - Quy trình gửi duyệt / duyệt / từ chối đề tài và lịch sử xét duyệt
 *
 * Luồng trạng thái của đề tài (bảng `topics`):
 *   draft ──gửi duyệt──► pending ──duyệt──► approved
 *   rejected ──gửi duyệt lại──► pending     pending ──từ chối──► rejected
 *
 * Mỗi lần duyệt/từ chối được ghi vào bảng `topic_approvals` (người xử lý, thời điểm, lý do).
 * Việc đổi trạng thái dùng câu UPDATE có điều kiện trạng thái hiện tại nên không thể duyệt lặp.
 */
class TopicApproval
{
    public const DECISION_APPROVED = 'approved';
    public const DECISION_REJECTED = 'rejected';

    public const DECISION_LABELS = [
        self::DECISION_APPROVED => 'Đã duyệt',
        self::DECISION_REJECTED => 'Từ chối',
    ];

    /** Các vai trò được xét duyệt đề tài */
    public const REVIEWER_ROLES = ['department_head'];

    public const MAX_COMMENT_LENGTH = 1000;

    /**
     * Người dùng có quyền duyệt/từ chối đề tài không
     */
    public static function canReview(array $userRoles): bool
    {
        return count(array_intersect(self::REVIEWER_ROLES, $userRoles)) > 0;
    }

    /**
     * Người dùng có được gửi duyệt đề tài này không:
     * Đề tài ở trạng thái draft/rejected do chính người đề xuất gửi.
     */
    public static function canSubmit(array $topic, int $userId, array $userRoles): bool
    {
        return Topic::canEdit($topic, $userId, $userRoles);
    }

    /**
     * Gửi duyệt: draft/rejected -> pending
     *
     * @throws InvalidArgumentException khi đề tài không tồn tại, sai trạng thái hoặc đợt đã kết thúc
     */
    public static function submit(int $topicId): void
    {
        $topic = Topic::findById($topicId);
        if ($topic === null) {
            throw new InvalidArgumentException('Đề tài không tồn tại.');
        }

        if (!in_array($topic['status'], [Topic::STATUS_DRAFT, Topic::STATUS_REJECTED], true)) {
            throw new InvalidArgumentException("Chỉ gửi duyệt được đề tài ở trạng thái 'Bản nháp' hoặc 'Từ chối'.");
        }

        self::assertPeriodNotClosed($topic);
        Topic::assertMatchesPeriodType($topic);

        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE `topics`
                SET `status` = :new_status, `updated_at` = NOW()
              WHERE `id` = :id AND `status` IN (:old_draft, :old_rejected)'
        );
        $stmt->execute([
            'new_status'   => Topic::STATUS_PENDING,
            'id'           => $topicId,
            'old_draft'    => Topic::STATUS_DRAFT,
            'old_rejected' => Topic::STATUS_REJECTED,
        ]);

        if ($stmt->rowCount() === 0) {
            throw new InvalidArgumentException('Đề tài vừa được thay đổi trạng thái ở nơi khác, vui lòng tải lại trang.');
        }
    }

    /**
     * Duyệt hoặc từ chối đề tài đang chờ duyệt, ghi lịch sử xét duyệt trong cùng một transaction.
     *
     * @throws InvalidArgumentException khi dữ liệu sai, đề tài không ở trạng thái pending, hoặc đã có người xử lý
     */
    /** Người xét duyệt chính là người đề xuất đề tài (không được tự xét duyệt). */
    public static function isSelfReview(array $topic, int $userId): bool
    {
        return $userId > 0 && (int)($topic['proposer_id'] ?? 0) === $userId;
    }

    /**
     * @param int|null $supervisorId GVHD do Trưởng bộ môn chỉ định khi duyệt đề tài thực tập
     *                               mà người đề xuất không phải giảng viên (bắt buộc trong trường hợp đó).
     */
    public static function review(int $topicId, int $reviewerId, string $decision, ?string $comments = null, ?int $supervisorId = null): void
    {
        if (!in_array($decision, [self::DECISION_APPROVED, self::DECISION_REJECTED], true)) {
            throw new InvalidArgumentException('Quyết định xét duyệt không hợp lệ.');
        }

        $comments = $comments === null ? null : trim($comments);
        if ($comments === '') {
            $comments = null;
        }

        if ($decision === self::DECISION_REJECTED && $comments === null) {
            throw new InvalidArgumentException('Vui lòng nhập lý do từ chối.');
        }

        if ($comments !== null && mb_strlen($comments) > self::MAX_COMMENT_LENGTH) {
            throw new InvalidArgumentException('Nhận xét tối đa ' . self::MAX_COMMENT_LENGTH . ' ký tự.');
        }

        $topic = Topic::findById($topicId);
        if ($topic === null) {
            throw new InvalidArgumentException('Đề tài không tồn tại.');
        }

        if ($topic['status'] !== Topic::STATUS_PENDING) {
            throw new InvalidArgumentException("Đề tài không ở trạng thái 'Chờ duyệt' (có thể đã được xử lý).");
        }

        // Tách biệt người đề xuất và người xét duyệt: Trưởng bộ môn không tự duyệt/từ chối đề tài của mình.
        if (self::isSelfReview($topic, $reviewerId)) {
            throw new InvalidArgumentException('Không thể tự xét duyệt đề tài do chính mình đề xuất. Đề tài cần một Trưởng bộ môn khác xét duyệt.');
        }

        self::assertPeriodNotClosed($topic);
        if ($decision === self::DECISION_APPROVED) {
            Topic::assertMatchesPeriodType($topic);
        }

        $supervisors = new TopicSupervisor();
        $needsSupervisor = $decision === self::DECISION_APPROVED && $supervisors->needsAssignedSupervisor($topic)
            && $supervisors->current($topicId) === null;
        if ($needsSupervisor && !$supervisorId) {
            throw new InvalidArgumentException('Đề tài thực tập do doanh nghiệp đề xuất cần chọn giảng viên hướng dẫn trước khi duyệt.');
        }

        $newStatus = $decision === self::DECISION_APPROVED ? Topic::STATUS_APPROVED : Topic::STATUS_REJECTED;

        $pdo            = Database::getConnection();
        $ownTransaction = !$pdo->inTransaction();

        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            // Điều kiện status = 'pending' đảm bảo chỉ một người xử lý thành công
            $update = $pdo->prepare(
                'UPDATE `topics`
                    SET `status` = :new_status, `updated_at` = NOW()
                  WHERE `id` = :id AND `status` = :old_status'
            );
            $update->execute([
                'new_status' => $newStatus,
                'id'         => $topicId,
                'old_status' => Topic::STATUS_PENDING,
            ]);

            if ($update->rowCount() === 0) {
                throw new InvalidArgumentException('Đề tài vừa được người khác xử lý, vui lòng tải lại trang.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO `topic_approvals` (`topic_id`, `reviewer_id`, `decision`, `comments`)
                 VALUES (:topic_id, :reviewer_id, :decision, :comments)'
            );
            $insert->execute([
                'topic_id'    => $topicId,
                'reviewer_id' => $reviewerId,
                'decision'    => $decision,
                'comments'    => $comments,
            ]);

            if ($decision === self::DECISION_APPROVED && $supervisorId
                && $supervisors->needsAssignedSupervisor($topic)) {
                $supervisors->assign($topicId, $supervisorId, $reviewerId);
            }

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
     * Lịch sử xét duyệt của một đề tài (mới nhất trước)
     */
    public static function history(int $topicId): array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT a.`id`, a.`topic_id`, a.`reviewer_id`, a.`decision`, a.`comments`, a.`created_at`,
                    u.`full_name` AS reviewer_name, u.`username` AS reviewer_username
               FROM `topic_approvals` a
         INNER JOIN `users` u ON u.`id` = a.`reviewer_id`
              WHERE a.`topic_id` = :topic_id
           ORDER BY a.`created_at` DESC, a.`id` DESC'
        );
        $stmt->execute(['topic_id' => $topicId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy bản ghi xét duyệt gần nhất của một đề tài
     */
    public static function latest(int $topicId): ?array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT a.`id`, a.`topic_id`, a.`reviewer_id`, a.`decision`, a.`comments`, a.`created_at`,
                    u.`full_name` AS reviewer_name, u.`username` AS reviewer_username
               FROM `topic_approvals` a
         INNER JOIN `users` u ON u.`id` = a.`reviewer_id`
              WHERE a.`topic_id` = :topic_id
           ORDER BY a.`created_at` DESC, a.`id` DESC
              LIMIT 1'
        );
        $stmt->execute(['topic_id' => $topicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Lấy bản ghi từ chối gần nhất của một đề tài
     */
    public static function latestRejection(int $topicId): ?array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT a.`id`, a.`topic_id`, a.`reviewer_id`, a.`decision`, a.`comments`, a.`created_at`,
                    u.`full_name` AS reviewer_name, u.`username` AS reviewer_username
               FROM `topic_approvals` a
         INNER JOIN `users` u ON u.`id` = a.`reviewer_id`
              WHERE a.`topic_id` = :topic_id AND a.`decision` = :decision
           ORDER BY a.`created_at` DESC, a.`id` DESC
              LIMIT 1'
        );
        $stmt->execute([
            'topic_id' => $topicId,
            'decision' => self::DECISION_REJECTED,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Đề tài đã có lịch sử xét duyệt chưa (dùng để từ chối xóa cứng đề tài có liên kết nghiệp vụ)
     */
    public static function hasHistory(int $topicId): bool
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare('SELECT 1 FROM `topic_approvals` WHERE `topic_id` = :topic_id LIMIT 1');
        $stmt->execute(['topic_id' => $topicId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Không cho gửi duyệt hoặc xét duyệt khi đợt đã kết thúc
     */
    private static function assertPeriodNotClosed(array $topic): void
    {
        if (($topic['period_status'] ?? null) === InternshipPeriod::STATUS_CLOSED) {
            throw new InvalidArgumentException('Đợt của đề tài đã kết thúc, không thể thực hiện thao tác này.');
        }
        Topic::assertProposalPeriodOpen((int)$topic['period_id']);
    }
}
