<?php

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * InternshipPeriod Model - Quản lý bảng `internship_periods`
 *
 * Hỗ trợ quản lý cả Đợt thực tập và Đợt đồ án tốt nghiệp sinh viên.
 * Toàn bộ câu truy vấn sử dụng PDO Prepared Statements nhằm phòng chống SQL Injection.
 */
class InternshipPeriod
{
    public const TYPE_INTERNSHIP         = 'internship';
    public const TYPE_GRADUATION_PROJECT = 'graduation_project';

    public const STATUS_DRAFT  = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CLOSED = 'closed';

    public const ALLOWED_TYPES = [
        self::TYPE_INTERNSHIP,
        self::TYPE_GRADUATION_PROJECT,
    ];

    public const ALLOWED_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ACTIVE,
        self::STATUS_CLOSED,
    ];

    public const TYPE_LABELS = [
        self::TYPE_INTERNSHIP         => 'Thực tập tốt nghiệp',
        self::TYPE_GRADUATION_PROJECT => 'Đồ án tốt nghiệp',
    ];

    public const STATUS_LABELS = [
        self::STATUS_DRAFT  => 'Bản nháp',
        self::STATUS_ACTIVE => 'Đang diễn ra',
        self::STATUS_CLOSED => 'Đã kết thúc',
    ];

    /**
     * Lấy danh sách đợt thực tập/đồ án có hỗ trợ bộ lọc và tìm kiếm
     *
     * @param array $filters ['type' => string, 'status' => string, 'keyword' => string]
     * @return array Danh sách các đợt sắp xếp theo start_date giảm dần, id giảm dần
     */
    public static function all(array $filters = []): array
    {
        $pdo = Database::getConnection();

        $sql = 'SELECT * FROM `internship_periods` WHERE 1=1';
        $params = [];

        if (!empty($filters['type']) && in_array($filters['type'], self::ALLOWED_TYPES, true)) {
            $sql .= ' AND `type` = :type';
            $params['type'] = $filters['type'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], self::ALLOWED_STATUSES, true)) {
            $sql .= ' AND `status` = :status';
            $params['status'] = $filters['status'];
        }

        if (!empty($filters['keyword'])) {
            $sql .= ' AND (`code` LIKE :kw_code OR `name` LIKE :kw_name)';
            $kw = '%' . trim((string)$filters['keyword']) . '%';
            $params['kw_code'] = $kw;
            $params['kw_name'] = $kw;
        }

        $sql .= ' ORDER BY `start_date` DESC, `id` DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function canViewDrafts(array $roles): bool
    {
        return (bool)array_intersect(['admin', 'department_head'], $roles);
    }

    /** Danh sách đợt được phép hiển thị trong các màn hình nghiệp vụ. */
    public static function visibleTo(array $roles, array $filters = []): array
    {
        return array_values(array_filter(self::all($filters), static fn(array $period): bool =>
            $period['status'] !== self::STATUS_DRAFT || self::canViewDrafts($roles)));
    }

    /** Ưu tiên công việc của giảng viên, thay vì chọn một đợt mới nhưng không liên quan. */
    public static function defaultFor(array $periods, int $userId, array $roles): ?array
    {
        $assignments = $topics = [];
        $lecturer = in_array('lecturer', $roles, true) && !self::canViewDrafts($roles);
        if ($lecturer) {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("SELECT DISTINCT a.period_id FROM topic_assignments a
                LEFT JOIN assignment_reviewers r ON r.assignment_id=a.id
                WHERE (a.lecturer_id=? OR r.lecturer_id=?) AND a.status='published'");
            $stmt->execute([$userId, $userId]);
            $assignments = array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
            $stmt = $pdo->prepare('SELECT DISTINCT period_id FROM topics WHERE proposer_id=?');
            $stmt->execute([$userId]);
            $topics = array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
            if (TopicAssignment::tableExists($pdo, 'project_topic_details')) {
                $stmt = $pdo->prepare('SELECT DISTINCT t.period_id FROM topics t
                    JOIN project_topic_details d ON d.topic_id=t.id WHERE d.supervisor_id=?');
                $stmt->execute([$userId]);
                $topics += array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
            }
        }
        $selected = null;
        $best = PHP_INT_MAX;
        $today = date('Y-m-d');
        foreach ($periods as $period) {
            $id = (int)$period['id'];
            $active = $period['status'] === self::STATUS_ACTIVE
                && $period['start_date'] <= $today && $period['end_date'] >= $today;
            $rank = $active ? 4 : ($period['status'] === self::STATUS_CLOSED ? 5 : 6);
            if ($lecturer && isset($assignments[$id])) {
                $rank = $active ? 0 : 2;
            } elseif ($lecturer && isset($topics[$id])) {
                $rank = $active ? 1 : 3;
            }
            if ($rank < $best) {
                $best = $rank;
                $selected = $period;
            }
        }
        return $selected;
    }

    /**
     * Tìm đợt theo khóa chính ID
     */
    public static function findById(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM `internship_periods` WHERE `id` = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Tìm đợt theo mã code định danh duy nhất
     */
    public static function findByCode(string $code): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM `internship_periods` WHERE `code` = :code LIMIT 1');
        $stmt->execute(['code' => trim($code)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Kiểm tra xem mã đợt đã tồn tại trong CSDL hay chưa (trừ ID hiện tại khi cập nhật)
     */
    public static function existsCode(string $code, ?int $excludeId = null): bool
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT COUNT(*) FROM `internship_periods` WHERE `code` = :code';
        $params = ['code' => trim($code)];

        if ($excludeId !== null) {
            $sql .= ' AND `id` != :exclude_id';
            $params['exclude_id'] = $excludeId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Kiểm tra tính hợp lệ của dữ liệu đầu vào theo quy chuẩn nghiệp vụ
     *
     * @param array $data Dữ liệu người dùng gửi lên
     * @param int|null $currentId ID bản ghi khi chỉnh sửa (nếu có)
     * @return array Danh sách thông báo lỗi (trống nếu hợp lệ)
     */
    public static function validate(array $data, ?int $currentId = null): array
    {
        $errors = [];

        // 1. Kiểm tra mã đợt (code)
        $code = isset($data['code']) ? trim((string)$data['code']) : '';
        if ($code === '') {
            $errors[] = 'Mã đợt không được để trống.';
        } elseif (mb_strlen($code) < 3 || mb_strlen($code) > 50) {
            $errors[] = 'Mã đợt phải từ 3 đến 50 ký tự.';
        } elseif (!preg_match('/^[A-Za-z0-9_\-\.]+$/', $code)) {
            $errors[] = 'Mã đợt chỉ được chứa chữ cái không dấu, số, dấu gạch nối (-), gạch dưới (_) hoặc dấu chấm.';
        } elseif (self::existsCode($code, $currentId)) {
            $errors[] = "Mã đợt '{$code}' đã tồn tại trong hệ thống. Vui lòng chọn mã khác.";
        }

        // 2. Kiểm tra tên đợt (name)
        $name = isset($data['name']) ? trim((string)$data['name']) : '';
        if ($name === '') {
            $errors[] = 'Tên đợt không được để trống.';
        } elseif (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            $errors[] = 'Tên đợt phải từ 3 đến 150 ký tự.';
        }

        // 3. Kiểm tra loại đợt (type)
        $type = isset($data['type']) ? trim((string)$data['type']) : '';
        if ($type === '' || !in_array($type, self::ALLOWED_TYPES, true)) {
            $errors[] = 'Loại đợt không hợp lệ. Chỉ chấp nhận Thực tập (internship) hoặc Đồ án tốt nghiệp (graduation_project).';
        }

        // 4. Kiểm tra ngày bắt đầu (start_date) và ngày kết thúc (end_date)
        $startDateStr = isset($data['start_date']) ? trim((string)$data['start_date']) : '';
        $endDateStr   = isset($data['end_date']) ? trim((string)$data['end_date']) : '';

        $startDate = self::parseDate($startDateStr);
        $endDate   = self::parseDate($endDateStr);

        if ($startDate === null) {
            $errors[] = 'Ngày bắt đầu không hợp lệ (định dạng chuẩn YYYY-MM-DD).';
        }

        if ($endDate === null) {
            $errors[] = 'Ngày kết thúc không hợp lệ (định dạng chuẩn YYYY-MM-DD).';
        }

        if ($startDate !== null && $endDate !== null) {
            if ($endDate < $startDate) {
                $errors[] = 'Ngày kết thúc không được trước ngày bắt đầu.';
            }
        }

        // 5. Kiểm tra trạng thái (status) nếu có truyền
        if (isset($data['status'])) {
            $status = trim((string)$data['status']);
            if (!in_array($status, self::ALLOWED_STATUSES, true)) {
                $errors[] = 'Trạng thái đợt không hợp lệ. Chỉ chấp nhận: draft, active, closed.';
            }
        }

        // 6. Điều kiện tham gia và mốc thời gian (chỉ kiểm tra khi được gửi lên)
        foreach (['eligibility_rules', 'schedule'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                try {
                    $key === 'schedule' ? self::normalizeSchedule($data[$key]) : \App\Services\EligibilityEvaluator::normalizeRules($data[$key]);
                } catch (InvalidArgumentException $e) {
                    $errors[] = $e->getMessage();
                }
            }
        }

        return $errors;
    }

    /** Mốc thời gian của đợt (datetime-local); thứ tự: mỗi cặp bắt đầu/kết thúc không đảo ngược. */
    public const SCHEDULE_KEYS = ['registration_start', 'registration_end', 'assignment_start', 'assignment_end', 'report_due', 'evaluation_end', 'publish_date'];

    /** @throws InvalidArgumentException */
    public static function normalizeSchedule(array $input): array
    {
        $out = [];
        foreach (self::SCHEDULE_KEYS as $key) {
            $value = trim((string)($input[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value) ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value) ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $value);
            if (!$date) {
                throw new InvalidArgumentException('Mốc thời gian "' . $key . '" không hợp lệ (định dạng YYYY-MM-DDTHH:MM).');
            }
            $out[$key] = $date->format('Y-m-d\TH:i');
        }
        foreach ([['registration_start', 'registration_end'], ['assignment_start', 'assignment_end'], ['evaluation_end', 'publish_date']] as [$from, $to]) {
            if (isset($out[$from], $out[$to]) && $out[$to] < $out[$from]) {
                throw new InvalidArgumentException('Mốc "' . $to . '" không được trước mốc "' . $from . '".');
            }
        }
        return $out;
    }

    /** Cột JSON điều kiện/mốc thời gian để ghi CSDL; null nếu không gửi lên. */
    private static function jsonColumns(array $data): array
    {
        $columns = [];
        if (isset($data['eligibility_rules']) && is_array($data['eligibility_rules'])) {
            $columns['eligibility_rules'] = json_encode(\App\Services\EligibilityEvaluator::normalizeRules($data['eligibility_rules']), JSON_UNESCAPED_UNICODE);
        }
        if (isset($data['schedule']) && is_array($data['schedule'])) {
            $schedule = self::normalizeSchedule($data['schedule']);
            $columns['schedule'] = $schedule === [] ? null : json_encode($schedule, JSON_UNESCAPED_UNICODE);
        }
        return $columns;
    }

    /**
     * Tạo mới đợt thực tập/đồ án
     *
     * @param array $data ['code', 'name', 'type', 'start_date', 'end_date', 'status' (tùy chọn), 'description' (tùy chọn)]
     * @return int ID đợt vừa tạo
     * @throws InvalidArgumentException khi dữ liệu không hợp lệ
     */
    public static function create(array $data): int
    {
        $errors = self::validate($data);
        if (!empty($errors)) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $pdo = Database::getConnection();
        $json = self::jsonColumns($data);
        $stmt = $pdo->prepare(
            'INSERT INTO `internship_periods`
                (`code`, `name`, `type`, `start_date`, `end_date`, `status`, `description`, `eligibility_rules`, `schedule`)
             VALUES
                (:code, :name, :type, :start_date, :end_date, :status, :description, :eligibility_rules, :schedule)'
        );

        $description = isset($data['description']) && trim((string)$data['description']) !== ''
            ? trim((string)$data['description'])
            : null;

        $status = isset($data['status']) && in_array($data['status'], self::ALLOWED_STATUSES, true)
            ? $data['status']
            : self::STATUS_DRAFT;

        $stmt->execute([
            'code'        => strtoupper(trim((string)$data['code'])),
            'name'        => trim((string)$data['name']),
            'type'        => trim((string)$data['type']),
            'start_date'  => trim((string)$data['start_date']),
            'end_date'    => trim((string)$data['end_date']),
            'status'      => $status,
            'description' => $description,
            'eligibility_rules' => $json['eligibility_rules'] ?? null,
            'schedule'    => $json['schedule'] ?? null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * Cập nhật thông tin đợt
     *
     * @param int $id ID đợt cần cập nhật
     * @param array $data Thông tin cần cập nhật
     * @return bool
     * @throws InvalidArgumentException khi không tìm thấy đợt hoặc dữ liệu không hợp lệ
     */
    public static function update(int $id, array $data): bool
    {
        $existing = self::findById($id);
        if ($existing === null) {
            throw new InvalidArgumentException('Đợt thực tập/đồ án không tồn tại.');
        }

        $errors = self::validate($data, $id);
        if (!empty($errors)) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $pdo = Database::getConnection();
        if (trim((string)$data['type']) !== $existing['type']) {
            $mismatch = $pdo->prepare('SELECT COUNT(*) FROM `topics` WHERE period_id = :id AND type <> :type');
            $mismatch->execute(['id' => $id, 'type' => trim((string)$data['type'])]);
            if ((int)$mismatch->fetchColumn() > 0) {
                throw new InvalidArgumentException('Không thể đổi loại đợt vì đợt đang có đề tài thuộc loại khác. Hãy chuyển hoặc xóa các đề tài đó trước.');
            }
        }
        $json = self::jsonColumns($data);
        $jsonSet = '';
        foreach (array_keys($json) as $column) {
            $jsonSet .= ", `$column` = :$column";
        }
        $stmt = $pdo->prepare(
            'UPDATE `internship_periods`
                SET `code` = :code,
                    `name` = :name,
                    `type` = :type,
                    `start_date` = :start_date,
                    `end_date` = :end_date,
                    `status` = :status,
                    `description` = :description' . $jsonSet . '
              WHERE `id` = :id'
        );

        $description = isset($data['description']) && trim((string)$data['description']) !== ''
            ? trim((string)$data['description'])
            : null;

        $status = isset($data['status']) && in_array($data['status'], self::ALLOWED_STATUSES, true)
            ? $data['status']
            : $existing['status'];

        return $stmt->execute([
            'id'          => $id,
            'code'        => strtoupper(trim((string)$data['code'])),
            'name'        => trim((string)$data['name']),
            'type'        => trim((string)$data['type']),
            'start_date'  => trim((string)$data['start_date']),
            'end_date'    => trim((string)$data['end_date']),
            'status'      => $status,
            'description' => $description,
        ] + $json);
    }

    /**
     * Cập nhật trạng thái đợt theo quy tắc chuyển đổi trạng thái
     *
     * Quy tắc trạng thái:
     * - draft -> active: Mở đợt cho sinh viên/giảng viên bắt đầu tham gia
     * - active -> closed: Đóng đợt khi kết thúc kỳ, khóa toàn bộ thao tác nộp/đăng ký
     * - closed -> active: Mở lại đợt trong trường hợp cần xử lý phúc khảo hoặc bổ sung
     * - active -> draft: Trả về bản nháp để điều chỉnh thông tin nếu cần
     *
     * @param int $id ID đợt
     * @param string $newStatus Trạng thái mới (draft, active, closed)
     * @return bool
     * @throws InvalidArgumentException khi trạng thái không hợp lệ hoặc không tìm thấy đợt
     */
    public static function updateStatus(int $id, string $newStatus): bool
    {
        $period = self::findById($id);
        if ($period === null) {
            throw new InvalidArgumentException('Đợt thực tập/đồ án không tồn tại.');
        }

        if (!in_array($newStatus, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException("Trạng thái mới '{$newStatus}' không hợp lệ.");
        }

        if ($period['status'] === $newStatus) {
            return true; // Trạng thái không thay đổi, coi như thành công
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE `internship_periods` SET `status` = :status WHERE `id` = :id');

        return $stmt->execute([
            'id'     => $id,
            'status' => $newStatus,
        ]);
    }

    /**
     * Chuyển đổi chuỗi ngày thành đối tượng DateTimeImmutable nếu hợp lệ
     */
    private static function parseDate(string $dateStr): ?DateTimeImmutable
    {
        if ($dateStr === '') {
            return null;
        }

        $d = DateTimeImmutable::createFromFormat('Y-m-d', $dateStr);
        if ($d === false) {
            return null;
        }

        // Đảm bảo không bị parse tràn ngày (ví dụ 2026-02-31 thành 2026-03-03)
        return $d->format('Y-m-d') === $dateStr ? $d : null;
    }

    /**
     * Kiểm tra điều kiện có thể xóa đợt hay không theo quy tắc nghiệp vụ nghiêm ngặt
     *
     * Quy tắc:
     * 1. Đợt phải tồn tại.
     * 2. Chỉ cho phép xóa khi trạng thái là 'draft' (Bản nháp). Không cho phép xóa đợt 'active' hoặc 'closed'.
     * 3. Không có bất kỳ dữ liệu nghiệp vụ liên quan nào (đề tài, đăng ký sinh viên, phân công giảng viên, báo cáo, chấm điểm).
     * 4. Kiểm tra cả khóa ngoại trong information_schema và các bảng nghiệp vụ có khả năng liên kết.
     *
     * @param int $id ID của đợt cần kiểm tra
     * @param string &$reason Lý do từ chối xóa nếu không thỏa mãn điều kiện
     * @param \PDO|null $pdo Kết nối PDO (nếu đang chạy trong transaction)
     * @return bool True nếu đủ điều kiện xóa, False nếu không
     */
    public static function canDelete(int $id, string &$reason = '', ?\PDO $pdo = null): bool
    {
        $pdo = $pdo ?? Database::getConnection();

        // 1. Kiểm tra tồn tại
        $stmt = $pdo->prepare('SELECT * FROM `internship_periods` WHERE `id` = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $period = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($period === false || $period === null) {
            $reason = 'Đợt thực tập/đồ án không tồn tại hoặc đã bị xóa trước đó.';
            return false;
        }

        // 2. Ràng buộc trạng thái: Chỉ cho phép xóa khi là draft (Bản nháp)
        if ($period['status'] !== self::STATUS_DRAFT) {
            $statusName = self::STATUS_LABELS[$period['status']] ?? $period['status'];
            $reason = "Không thể xóa đợt đang ở trạng thái '{$statusName}'. Hệ thống chỉ cho phép xóa các đợt ở trạng thái 'Bản nháp'.";
            return false;
        }

        // 3. Quét kiểm tra các khóa ngoại thực tế trong information_schema
        try {
            $fkSql = "SELECT TABLE_NAME, COLUMN_NAME
                        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                       WHERE TABLE_SCHEMA = DATABASE()
                         AND REFERENCED_TABLE_SCHEMA = DATABASE()
                         AND REFERENCED_TABLE_NAME = 'internship_periods'
                         AND REFERENCED_COLUMN_NAME = 'id'";
            $fkStmt = $pdo->query($fkSql);
            if ($fkStmt) {
                $fks = $fkStmt->fetchAll(\PDO::FETCH_ASSOC);
                $tableLabels = [
                    'topics'                => 'đề tài đồ án/thực tập',
                    'topic_registrations'   => 'sinh viên đăng ký đề tài',
                    'student_registrations' => 'sinh viên đăng ký đợt',
                    'period_students'       => 'danh sách sinh viên tham gia đợt',
                    'lecturer_assignments'  => 'giảng viên phân công hướng dẫn',
                    'progress_reports'      => 'báo cáo tiến độ',
                    'evaluations'           => 'đánh giá và kết quả chấm điểm',
                    'milestones'            => 'kế hoạch mốc thời gian',
                ];
                foreach ($fks as $fk) {
                    $tbl = $fk['TABLE_NAME'];
                    $col = $fk['COLUMN_NAME'];
                    $checkFkStmt = $pdo->prepare("SELECT COUNT(*) FROM `{$tbl}` WHERE `{$col}` = :id");
                    $checkFkStmt->execute(['id' => $id]);
                    if ((int)$checkFkStmt->fetchColumn() > 0) {
                        $label = $tableLabels[$tbl] ?? "trong bảng '{$tbl}'";
                        $reason = "Không thể xóa đợt vì đã có dữ liệu {$label} liên kết.";
                        return false;
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log("InternshipPeriod::canDelete FK check error: " . $e->getMessage());
        }

        // 4. Quét kiểm tra các bảng nghiệp vụ có khả năng liên kết trong hệ thống
        $potentialTables = [
            'topics'                => 'đề tài đồ án/thực tập',
            'topic_registrations'   => 'sinh viên đăng ký đề tài',
            'student_registrations' => 'sinh viên đăng ký đợt',
            'period_students'       => 'danh sách sinh viên tham gia đợt',
            'lecturer_assignments'  => 'giảng viên phân công hướng dẫn',
            'progress_reports'      => 'báo cáo tiến độ',
            'evaluations'           => 'đánh giá và kết quả chấm điểm',
            'milestones'            => 'kế hoạch mốc thời gian',
        ];

        foreach ($potentialTables as $table => $label) {
            try {
                // Kiểm tra xem bảng có tồn tại hay không (hỗ trợ cả bảng thường và bảng test)
                $testStmt = $pdo->query("SELECT 1 FROM `{$table}` LIMIT 1");
                if ($testStmt !== false) {
                    try {
                        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `period_id` = :id");
                        $checkStmt->execute(['id' => $id]);
                        if ((int)$checkStmt->fetchColumn() > 0) {
                            $reason = "Không thể xóa đợt vì đã có dữ liệu {$label} liên kết.";
                            return false;
                        }
                    } catch (\Throwable $eCol1) {
                        try {
                            $checkStmt2 = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `internship_period_id` = :id");
                            $checkStmt2->execute(['id' => $id]);
                            if ((int)$checkStmt2->fetchColumn() > 0) {
                                $reason = "Không thể xóa đợt vì đã có dữ liệu {$label} liên kết.";
                                return false;
                            }
                        } catch (\Throwable $eCol2) {
                            // Bảng không có cột liên kết period
                        }
                    }
                }
            } catch (\Throwable $eTbl) {
                // Bảng không tồn tại trong CSDL, bỏ qua
            }
        }

        return true;
    }

    /**
     * Xóa an toàn đợt thực tập/đồ án bản nháp
     *
     * Thực hiện kiểm tra và xóa trong Transaction kèm FOR UPDATE để tránh xung đột dữ liệu.
     *
     * @param int $id ID đợt cần xóa
     * @return bool
     * @throws \InvalidArgumentException khi không đủ điều kiện xóa hoặc xóa thất bại
     */
    public static function delete(int $id): bool
    {
        $pdo = Database::getConnection();
        $isExistingTransaction = $pdo->inTransaction();

        if (!$isExistingTransaction) {
            $pdo->beginTransaction();
        }

        try {
            // Khóa dòng với FOR UPDATE để ngăn ngừa thay đổi trạng thái đồng thời
            $lockStmt = $pdo->prepare('SELECT * FROM `internship_periods` WHERE `id` = :id FOR UPDATE');
            $lockStmt->execute(['id' => $id]);
            $lockedPeriod = $lockStmt->fetch(\PDO::FETCH_ASSOC);

            if ($lockedPeriod === false || $lockedPeriod === null) {
                throw new \InvalidArgumentException('Đợt thực tập/đồ án không tồn tại hoặc đã bị xóa trước đó.');
            }

            $reason = '';
            if (!self::canDelete($id, $reason, $pdo)) {
                throw new \InvalidArgumentException($reason !== '' ? $reason : 'Không đủ điều kiện xóa đợt này.');
            }

            // Thực thi xóa chính xác bản ghi ở trạng thái draft bằng Prepared Statements
            $deleteStmt = $pdo->prepare('DELETE FROM `internship_periods` WHERE `id` = :id AND `status` = :status');
            $success = $deleteStmt->execute([
                'id'     => $id,
                'status' => self::STATUS_DRAFT,
            ]);

            if (!$success || $deleteStmt->rowCount() === 0) {
                throw new \InvalidArgumentException('Không thể xóa đợt thực tập/đồ án. Vui lòng kiểm tra lại trạng thái.');
            }

            if (!$isExistingTransaction) {
                $pdo->commit();
            }

            return true;
        } catch (\Throwable $e) {
            if (!$isExistingTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
