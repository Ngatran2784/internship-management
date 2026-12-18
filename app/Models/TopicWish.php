<?php

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * TopicWish Model - Quản lý nguyện vọng đăng ký đề tài của sinh viên
 *
 * Nghiệp vụ:
 * - Sinh viên đăng ký tối đa 3 nguyện vọng (NV1, NV2, NV3) trong một đợt thực tập / đồ án đang mở.
 * - Chỉ được đăng ký các đề tài đã được duyệt (status = 'approved').
 * - Đợt thực tập / đồ án phải ở trạng thái đang diễn ra (status = 'active') và trong thời hạn đăng ký.
 * - Không được đăng ký trùng đề tài trong cùng một đợt.
 * - Không được trùng thứ tự ưu tiên (1, 2, 3) trong cùng một đợt.
 * - Cập nhật / lưu nguyện vọng được thực thi trong một giao dịch (transaction) nguyên tử.
 * - Nguyện vọng bị khóa (không thêm, sửa, xóa) sau khi kết quả phân công được công bố (xem lockReason()).
 */
class TopicWish
{
    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const MAX_WISHES = 3;

    public const ALLOWED_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    public const ALLOWED_PRIORITIES = [1, 2, 3];

    public const STATUS_LABELS = [
        self::STATUS_PENDING  => 'Chờ xét duyệt',
        self::STATUS_APPROVED => 'Đã trúng tuyển',
        self::STATUS_REJECTED => 'Không trúng tuyển',
    ];

    public const STATUS_BADGES = [
        self::STATUS_PENDING  => 'bg-warning-lt text-warning',
        self::STATUS_APPROVED => 'bg-success-lt text-success',
        self::STATUS_REJECTED => 'bg-danger-lt text-danger',
    ];

    /**
     * Kiểm tra quyền đăng ký nguyện vọng: Chỉ sinh viên được phép đăng ký
     */
    public static function canRegister(array $userRoles): bool
    {
        return in_array('student', $userRoles, true);
    }

    public static function hasConsecutivePriorities(array $wishes): bool
    {
        $priorities = array_map(static fn(array $wish): int => (int)($wish['priority'] ?? 0), $wishes);
        sort($priorities);
        return $priorities === [] || $priorities === range(1, count($priorities));
    }

    /**
     * Lấy danh sách nguyện vọng của sinh viên theo đợt cụ thể
     */
    public static function getByPeriod(int $periodId): array
    {
        $stmt = Database::getConnection()->prepare('SELECT w.student_id, u.username, u.full_name, w.priority, w.status,
            t.code AS topic_code, t.name AS topic_name
            FROM topic_wishes w JOIN users u ON u.id = w.student_id JOIN topics t ON t.id = w.topic_id
            WHERE w.period_id = ? ORDER BY u.username, w.priority');
        $stmt->execute([$periodId]);
        return $stmt->fetchAll();
    }

    public static function getByStudentAndPeriod(int $studentId, int $periodId): array
    {
        $pdo = Database::getConnection();
        $sql = "
            SELECT 
                w.id,
                w.student_id,
                w.topic_id,
                w.period_id,
                w.priority,
                w.status,
                w.note,
                w.created_at,
                w.updated_at,
                t.code AS topic_code,
                t.name AS topic_name,
                t.description AS topic_description,
                t.type AS topic_type,
                t.max_students AS topic_max_students,
                t.status AS topic_status,
                u.full_name AS proposer_name,
                p.name AS period_name,
                p.code AS period_code,
                p.status AS period_status,
                p.start_date AS period_start_date,
                p.end_date AS period_end_date
            FROM `topic_wishes` w
            INNER JOIN `topics` t ON w.topic_id = t.id
            INNER JOIN `internship_periods` p ON w.period_id = p.id
            LEFT JOIN `users` u ON t.proposer_id = u.id
            WHERE w.student_id = :student_id
              AND w.period_id = :period_id
            ORDER BY w.priority ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':student_id' => $studentId,
            ':period_id'  => $periodId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy toàn bộ nguyện vọng của sinh viên qua các đợt
     */
    public static function getByStudent(int $studentId): array
    {
        $pdo = Database::getConnection();
        $sql = "
            SELECT 
                w.id,
                w.student_id,
                w.topic_id,
                w.period_id,
                w.priority,
                w.status,
                w.note,
                w.created_at,
                w.updated_at,
                t.code AS topic_code,
                t.name AS topic_name,
                t.type AS topic_type,
                t.status AS topic_status,
                u.full_name AS proposer_name,
                p.name AS period_name,
                p.code AS period_code,
                p.status AS period_status,
                p.start_date AS period_start_date,
                p.end_date AS period_end_date
            FROM `topic_wishes` w
            INNER JOIN `topics` t ON w.topic_id = t.id
            INNER JOIN `internship_periods` p ON w.period_id = p.id
            LEFT JOIN `users` u ON t.proposer_id = u.id
            WHERE w.student_id = :student_id
            ORDER BY p.id DESC, w.priority ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':student_id' => $studentId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Kiểm tra đợt thực tập có mở cho phép sinh viên đăng ký nguyện vọng không
     */
    public static function isPeriodOpenForRegistration(int $periodId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT status, start_date, end_date 
            FROM `internship_periods` 
            WHERE id = :id 
            LIMIT 1
        ");
        $stmt->execute([':id' => $periodId]);

        return self::isPeriodRowOpen($stmt->fetch(PDO::FETCH_ASSOC) ?: null);
    }

    /**
     * Cùng quy tắc với isPeriodOpenForRegistration nhưng dùng dòng đợt đã tải (status, start_date, end_date),
     * để danh sách đợt không phải truy vấn lại từng đợt.
     */
    public static function isPeriodRowOpen(?array $period): bool
    {
        return self::registrationTimeReason($period) === null;
    }

    public static function registrationTimeReason(?array $period): ?string
    {
        if ($period === null) return 'Đợt thực tập/đồ án không tồn tại.';
        if (($period['status'] ?? '') === InternshipPeriod::STATUS_CLOSED) return 'Đợt đã kết thúc.';
        if (($period['status'] ?? '') !== InternshipPeriod::STATUS_ACTIVE) return 'Đợt chưa mở đăng ký nguyện vọng.';
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        if ($today < $period['start_date']) return 'Đợt chưa mở đăng ký nguyện vọng.';
        if ($today > $period['end_date']) return 'Đã hết thời gian đăng ký nguyện vọng.';
        // Mốc đăng ký riêng của đợt (nếu Quản trị viên đã đặt) thu hẹp thời gian đăng ký.
        $schedule = json_decode((string)($period['schedule'] ?? ''), true) ?: [];
        $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i');
        if (!empty($schedule['registration_start']) && $now < $schedule['registration_start']) return 'Chưa đến thời gian đăng ký nguyện vọng (từ ' . str_replace('T', ' ', $schedule['registration_start']) . ').';
        if (!empty($schedule['registration_end']) && $now > $schedule['registration_end']) return 'Đã hết thời gian đăng ký nguyện vọng (đến ' . str_replace('T', ' ', $schedule['registration_end']) . ').';
        return null;
    }

    /**
     * Lý do nguyện vọng của sinh viên trong đợt bị khóa, hoặc null nếu còn được thay đổi.
     *
     * - Sinh viên đã có phân công được công bố trong đợt: khóa (mọi loại đợt).
     * - Đợt thực tập (type = internship) đã có kết quả phân công công bố: khóa với mọi sinh viên;
     *   sinh viên chưa được phân công sau khi công bố do Trưởng bộ môn xử lý thủ công.
     * - Đợt đồ án: luồng /project-matching tự bảo vệ sinh viên đã có kết quả; sinh viên chưa có kết quả
     *   vẫn đăng ký cho lần chạy bổ sung.
     * Phân công ở trạng thái nháp (chưa công bố) không khóa nguyện vọng.
     */
    public static function lockReason(int $studentId, int $periodId): ?string
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT p.type,
                    EXISTS(SELECT 1 FROM topic_assignments a
                            WHERE a.period_id = p.id AND a.student_id = :student AND a.status = 'published') AS own_published,
                    EXISTS(SELECT 1 FROM topic_assignments a
                            WHERE a.period_id = p.id AND a.status = 'published') AS has_published
               FROM internship_periods p WHERE p.id = :period"
        );
        $stmt->execute([':student' => $studentId, ':period' => $periodId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? self::lockReasonFromRow($row) : null;
    }

    /**
     * lockReason cho nhiều đợt bằng một truy vấn. Trả về [period_id => lý do] chỉ với các đợt đang bị khóa.
     *
     * @param int[] $periodIds
     */
    public static function lockReasons(int $studentId, array $periodIds): array
    {
        $periodIds = array_values(array_unique(array_filter(array_map('intval', $periodIds), static fn(int $id): bool => $id > 0)));
        if ($periodIds === []) {
            return [];
        }
        $stmt = Database::getConnection()->prepare(
            "SELECT p.id, p.type,
                    EXISTS(SELECT 1 FROM topic_assignments a
                            WHERE a.period_id = p.id AND a.student_id = ? AND a.status = 'published') AS own_published,
                    EXISTS(SELECT 1 FROM topic_assignments a
                            WHERE a.period_id = p.id AND a.status = 'published') AS has_published
               FROM internship_periods p WHERE p.id IN (" . implode(',', array_fill(0, count($periodIds), '?')) . ')'
        );
        $stmt->execute([$studentId, ...$periodIds]);
        $reasons = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reason = self::lockReasonFromRow($row);
            if ($reason !== null) {
                $reasons[(int)$row['id']] = $reason;
            }
        }

        return $reasons;
    }

    private static function lockReasonFromRow(array $row): ?string
    {
        if ((int)$row['own_published'] === 1) {
            return 'Kết quả phân công của bạn trong đợt này đã được công bố nên không thể thêm, sửa hoặc hủy nguyện vọng.';
        }
        if ($row['type'] === 'internship' && (int)$row['has_published'] === 1) {
            return 'Đợt này đã công bố kết quả phân công nên nguyện vọng đã bị khóa. '
                . 'Nếu chưa được phân công, vui lòng liên hệ Trưởng bộ môn.';
        }
        return null;
    }

    /**
     * Lấy danh sách các đề tài đã duyệt thuộc một đợt để sinh viên lựa chọn
     */
    public static function getApprovedTopicsForPeriod(int $periodId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT 
                t.id,
                t.code,
                t.name,
                t.description,
                t.type,
                t.max_students,
                t.status,
                u.full_name AS proposer_name
            FROM `topics` t
            LEFT JOIN `users` u ON t.proposer_id = u.id
            WHERE t.period_id = :period_id
              AND t.status = :status
              AND t.type = (SELECT p_type.type FROM internship_periods p_type WHERE p_type.id = t.period_id)
            ORDER BY t.code ASC
        ");
        $stmt->execute([
            ':period_id' => $periodId,
            ':status'    => Topic::STATUS_APPROVED,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lưu danh sách nguyện vọng của sinh viên cho một đợt (Thêm mới hoặc Cập nhật lại toàn bộ)
     *
     * @param int $studentId Mã sinh viên
     * @param int $periodId Mã đợt
     * @param array $wishes Mảng các nguyện vọng: [['topic_id' => int, 'priority' => int, 'note' => string], ...]
     * @return array Danh sách nguyện vọng sau khi lưu thành công
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function saveWishes(int $studentId, int $periodId, array $wishes): array
    {
        if (empty($wishes)) {
            throw new InvalidArgumentException('Danh sách nguyện vọng không được để trống.');
        }

        if (count($wishes) > self::MAX_WISHES) {
            throw new InvalidArgumentException('Sinh viên chỉ được đăng ký tối đa ' . self::MAX_WISHES . ' nguyện vọng.');
        }

        $pdo = Database::getConnection();

        // 1. Kiểm tra đợt thực tập hợp lệ và còn hạn
        $stmtPeriod = $pdo->prepare("SELECT id, status, start_date, end_date FROM `internship_periods` WHERE id = :id LIMIT 1");
        $stmtPeriod->execute([':id' => $periodId]);
        $period = $stmtPeriod->fetch(PDO::FETCH_ASSOC);

        if (!$period) {
            throw new InvalidArgumentException('Đợt thực tập/đồ án không tồn tại.');
        }

        $timeReason = self::registrationTimeReason($period);
        if ($timeReason !== null) throw new InvalidArgumentException($timeReason);

        // 2. Kiểm tra trùng lặp đề tài và thứ tự ưu tiên trong input
        $seenTopics = [];
        $seenPriorities = [];

        foreach ($wishes as $w) {
            $topicId = isset($w['topic_id']) ? (int)$w['topic_id'] : 0;
            $priority = isset($w['priority']) ? (int)$w['priority'] : 0;

            if ($topicId <= 0) {
                throw new InvalidArgumentException('Mã đề tài không hợp lệ.');
            }

            if (!in_array($priority, self::ALLOWED_PRIORITIES, true)) {
                throw new InvalidArgumentException('Thứ tự ưu tiên nguyện vọng phải từ 1 đến ' . self::MAX_WISHES . '.');
            }

            if (isset($seenTopics[$topicId])) {
                throw new InvalidArgumentException('Không được đăng ký trùng một đề tài cho nhiều nguyện vọng.');
            }
            $seenTopics[$topicId] = true;

            if (isset($seenPriorities[$priority])) {
                throw new InvalidArgumentException('Thứ tự ưu tiên các nguyện vọng không được trùng nhau.');
            }
            $seenPriorities[$priority] = true;
        }

        if (!self::hasConsecutivePriorities($wishes)) {
            throw new InvalidArgumentException('Nguyện vọng phải liên tiếp từ NV1 đến NV2, NV3; không được bỏ trống nguyện vọng ở giữa.');
        }

        // 3. Kiểm tra tính hợp lệ của từng đề tài: phải tồn tại, thuộc đợt này và đã được duyệt (approved)
        $placeholders = implode(',', array_fill(0, count($seenTopics), '?'));
        $stmtTopicCheck = $pdo->prepare("
            SELECT t.id, t.code, t.name, t.status, t.period_id, t.type, p.type AS period_type
            FROM `topics` t
            INNER JOIN `internship_periods` p ON p.id = t.period_id
            WHERE t.id IN ($placeholders)
        ");
        $stmtTopicCheck->execute(array_keys($seenTopics));
        $fetchedTopics = $stmtTopicCheck->fetchAll(PDO::FETCH_ASSOC);

        if (count($fetchedTopics) !== count($seenTopics)) {
            throw new InvalidArgumentException('Một số đề tài lựa chọn không tồn tại trong hệ thống.');
        }

        foreach ($fetchedTopics as $ft) {
            if ((int)$ft['period_id'] !== $periodId) {
                throw new InvalidArgumentException("Đề tài [{$ft['code']}] không thuộc đợt đăng ký này.");
            }
            if ($ft['status'] !== Topic::STATUS_APPROVED) {
                throw new InvalidArgumentException("Đề tài [{$ft['code']}] chưa được phê duyệt, không thể đăng ký.");
            }
            Topic::assertMatchesPeriodType($ft);
        }

        // 4. Thực thi lưu trữ trong Transaction
        $alreadyInTransaction = $pdo->inTransaction();
        if (!$alreadyInTransaction) {
            $pdo->beginTransaction();
        }

        try {
            // Khóa dòng đợt để tuần tự hóa với thao tác công bố/đóng đợt, rồi kiểm tra lại hạn và khóa nguyện vọng trong giao dịch
            $lockedPeriod = $pdo->prepare('SELECT id, status, start_date, end_date FROM `internship_periods` WHERE id = :id FOR UPDATE');
            $lockedPeriod->execute([':id' => $periodId]);
            if (!self::isPeriodRowOpen($lockedPeriod->fetch(PDO::FETCH_ASSOC) ?: null)) {
                throw new InvalidArgumentException('Đợt này vừa đóng hoặc đã hết hạn đăng ký nguyện vọng.');
            }
            $blocked = PeriodEligibility::blockedReason($periodId, $studentId);
            if ($blocked !== null) {
                throw new InvalidArgumentException($blocked);
            }
            $lock = self::lockReason($studentId, $periodId);
            if ($lock !== null) {
                throw new InvalidArgumentException($lock);
            }

            // Xóa các nguyện vọng cũ của sinh viên trong đợt này
            $stmtDel = $pdo->prepare("DELETE FROM `topic_wishes` WHERE student_id = :student_id AND period_id = :period_id");
            $stmtDel->execute([
                ':student_id' => $studentId,
                ':period_id'  => $periodId,
            ]);

            // Thêm các nguyện vọng mới
            $stmtInsert = $pdo->prepare("
                INSERT INTO `topic_wishes` (`student_id`, `topic_id`, `period_id`, `priority`, `status`, `note`, `created_at`, `updated_at`)
                VALUES (:student_id, :topic_id, :period_id, :priority, :status, :note, NOW(), NOW())
            ");

            foreach ($wishes as $item) {
                $note = isset($item['note']) && is_string($item['note']) ? trim($item['note']) : null;
                $stmtInsert->execute([
                    ':student_id' => $studentId,
                    ':topic_id'   => (int)$item['topic_id'],
                    ':period_id'  => $periodId,
                    ':priority'   => (int)$item['priority'],
                    ':status'     => self::STATUS_PENDING,
                    ':note'       => !empty($note) ? mb_substr($note, 0, 255) : null,
                ]);
            }

            if (!$alreadyInTransaction) {
                $pdo->commit();
            }

            return self::getByStudentAndPeriod($studentId, $periodId);
        } catch (\Throwable $e) {
            if (!$alreadyInTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                throw $e;
            }
            throw new RuntimeException('Lỗi khi lưu nguyện vọng: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Hủy toàn bộ nguyện vọng của sinh viên trong một đợt
     */
    public static function deleteByStudentAndPeriod(int $studentId, int $periodId): bool
    {
        $pdo = Database::getConnection();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            // Cùng khóa đợt với lưu nguyện vọng và công bố, tránh xóa sau khi vừa công bố.
            $pdo->prepare('SELECT id FROM internship_periods WHERE id = ? FOR UPDATE')->execute([$periodId]);
            if (!self::isPeriodOpenForRegistration($periodId)) {
                throw new InvalidArgumentException('Đợt này đã hết hạn hoặc không mở, không thể thay đổi nguyện vọng.');
            }
            $lock = self::lockReason($studentId, $periodId);
            if ($lock !== null) {
                throw new InvalidArgumentException($lock);
            }

            $stmt = $pdo->prepare("DELETE FROM `topic_wishes` WHERE student_id = :student_id AND period_id = :period_id");
            $result = $stmt->execute([
                ':student_id' => $studentId,
                ':period_id'  => $periodId,
            ]);
            if ($ownTransaction) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $error) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
