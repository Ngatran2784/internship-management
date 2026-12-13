<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\RubricEvaluation;
use DateTimeImmutable;
use DomainException;
use PDO;

/**
 * Truy vấn thống kê dùng chung cho màn hình, JSON và xuất Excel.
 *
 * Phạm vi (scope) do StatisticsController dựng từ phiên đăng nhập:
 *   ['all' => bool, 'roles' => string[], 'user_id' => int, 'enterprise_ids' => int[]]
 * - all = true: admin hoặc trưởng bộ môn, xem toàn bộ.
 * - lecturer: phân công mình hướng dẫn (topic_assignments.lecturer_id), đề tài mình đề xuất.
 * - enterprise: phân công có tiếp nhận tại doanh nghiệp mình đại diện, hoặc đề tài thực tập
 *   do tài khoản mình đề xuất (quy tắc cũ topics.proposer_id, giữ tương thích nhật ký/báo cáo).
 * Nhiều vai trò: hợp các phạm vi. Sinh viên không dùng thống kê.
 *
 * Mọi bộ đếm sinh viên dùng COUNT(DISTINCT ...) hoặc gộp trước theo khóa để không đếm trùng
 * phiên bản báo cáo, tiếp nhận hay phiếu chấm.
 */
final class StatisticsService
{
    public const STATE_READY = 'ready';
    public const STATE_EMPTY = 'empty';
    public const STATE_PENDING = 'pending_dependency';

    /** Báo cáo, tiêu đề và vai trò được xem (kiểm tra ở backend). */
    public const REPORTS = [
        'students' => [
            'title' => 'Sinh viên theo đợt và tình trạng phân công',
            'roles' => ['admin', 'department_head', 'lecturer', 'enterprise'],
        ],
        'topics' => [
            'title' => 'Đề tài và chỉ tiêu theo đợt',
            'roles' => ['admin', 'department_head', 'lecturer', 'enterprise'],
        ],
        'positions' => [
            'title' => 'Doanh nghiệp, vị trí và chỉ tiêu tiếp nhận',
            'roles' => ['admin', 'department_head', 'enterprise'],
        ],
        'submissions' => [
            'title' => 'Tiến độ nộp báo cáo theo mốc',
            'roles' => ['admin', 'department_head', 'lecturer', 'enterprise'],
        ],
        'results' => [
            'title' => 'Kết quả đánh giá đã công bố',
            'roles' => ['admin', 'department_head', 'lecturer'],
        ],
    ];

    /** Định nghĩa chỉ số: đối tượng đếm, phạm vi, nguồn dữ liệu. Dùng cho tài liệu và sheet "Định nghĩa". */
    public const DEFINITIONS = [
        'students' => [
            'participants' => 'Số sinh viên khác nhau tham gia đợt: có nguyện vọng (topic_wishes) hoặc có phân công (topic_assignments) trong đợt. Với phạm vi giảng viên/doanh nghiệp hoặc khi lọc doanh nghiệp: chỉ sinh viên có phân công trong phạm vi.',
            'published' => 'Sinh viên có phân công trạng thái published (đã công bố).',
            'draft' => 'Sinh viên có phân công trạng thái draft (dự thảo).',
            'cancelled' => 'Sinh viên có phân công đã hủy (cancelled), chưa có phân công hiệu lực.',
            'unassigned' => 'Sinh viên tham gia nhưng chưa có dòng phân công. Để trống khi phạm vi không cho biết (giảng viên, doanh nghiệp, lọc doanh nghiệp).',
            'placed' => 'Sinh viên có tiếp nhận vị trí doanh nghiệp đang hoạt động (position_placements.status = active).',
        ],
        'topics' => [
            'topics_total' => 'Số đề tài trong đợt theo phạm vi (mọi trạng thái).',
            'approved' => 'Đề tài trạng thái approved.',
            'pending' => 'Đề tài trạng thái pending (chờ duyệt).',
            'draft' => 'Đề tài trạng thái draft.',
            'rejected' => 'Đề tài trạng thái rejected.',
            'approved_capacity' => 'Tổng max_students của đề tài approved.',
            'assigned' => 'Số phân công chưa hủy (draft + published) trên đề tài approved.',
            'remaining' => 'approved_capacity - assigned, không âm.',
        ],
        'positions' => [
            'positions_total' => 'Số vị trí của doanh nghiệp trong đợt (mọi trạng thái).',
            'open' => 'Vị trí đang tiếp nhận (open).',
            'closed' => 'Vị trí đã đóng nhận (closed).',
            'draft_inactive' => 'Vị trí nháp hoặc ngừng hoạt động.',
            'capacity' => 'Tổng chỉ tiêu của vị trí open + closed.',
            'occupied' => 'Số tiếp nhận active + completed trên mọi vị trí (kể cả vị trí đã ngừng, để giữ lịch sử).',
            'active_students' => 'Số sinh viên khác nhau đang thực tập (tiếp nhận active).',
            'remaining_open' => 'Tổng chỉ tiêu còn trống của các vị trí đang open.',
        ],
        'submissions' => [
            'required' => 'Số lượt nộp bắt buộc = số phân công published trong phạm vi × mốc này (mỗi sinh viên một lượt mỗi mốc).',
            'submitted' => 'Lượt có báo cáo khác draft và có ít nhất một phiên bản nộp.',
            'on_time' => 'Lượt có ít nhất một phiên bản nộp đúng hạn (MIN(is_late) = 0). Nhiều phiên bản chỉ tính một lượt.',
            'late' => 'Lượt đã nộp nhưng mọi phiên bản đều trễ hạn.',
            'missing_overdue' => 'Lượt chưa nộp và đã qua hạn chót của mốc.',
            'missing_not_due' => 'Lượt chưa nộp và chưa đến hạn chót.',
            'approved' => 'Lượt có báo cáo trạng thái approved.',
        ],
        'results' => [
            'supervisor_score' => 'Tổng điểm phiếu GVHD, chỉ hiện khi phiếu đã công bố (published). Để trống nghĩa là chưa có kết quả, khác điểm 0.',
            'reviewer_score' => 'Tổng điểm phiếu GVPB, chỉ hiện khi phiếu đã công bố.',
            'supervisor_status' => 'Chưa chấm / Chưa công bố / Đã công bố.',
            'reviewer_status' => 'Chưa chấm / Chưa công bố / Đã công bố.',
            'final_score' => 'Điểm tổng kết = 50% điểm GVHD + 50% điểm GVPB, làm tròn đến hai chữ số thập phân. Chỉ hiện khi cả hai phiếu đã công bố.',
        ],
    ];

    /** Bộ lọc mỗi báo cáo chấp nhận. */
    public const FILTERS = [
        'students' => ['period_id', 'enterprise_id'],
        'topics' => ['period_id', 'enterprise_id'],
        'positions' => ['period_id', 'enterprise_id'],
        'submissions' => ['period_id', 'enterprise_id'],
        'results' => ['period_id', 'enterprise_id'],
    ];

    private array $tableCache = [];

    public function __construct(private PDO $pdo, private ?DateTimeImmutable $now = null)
    {
    }

    /** Báo cáo người dùng hiện tại được xem. */
    public static function reportsFor(array $roles): array
    {
        return array_keys(array_filter(self::REPORTS, static fn(array $r): bool => array_intersect($r['roles'], $roles) !== []));
    }

    /**
     * Chuẩn hóa bộ lọc từ query string. Ném StatisticsFilterException (422) nếu sai định dạng,
     * không tồn tại hoặc không áp dụng cho báo cáo.
     *
     * @return array{period_id: ?int, enterprise_id: ?int, period: ?array, enterprise: ?array}
     */
    public function normalizeFilters(string $report, array $query, array $scope): array
    {
        $allowed = self::FILTERS[$report] ?? [];
        $result = ['period_id' => null, 'enterprise_id' => null, 'period' => null, 'enterprise' => null];
        foreach (['period_id', 'enterprise_id'] as $key) {
            if (!array_key_exists($key, $query) || $query[$key] === '' || $query[$key] === null) {
                continue;
            }
            if (!in_array($key, $allowed, true)) {
                throw new StatisticsFilterException("Bộ lọc $key không áp dụng cho báo cáo này.");
            }
            $raw = $query[$key];
            $id = is_string($raw) && preg_match('/^[1-9]\d{0,9}$/', $raw) ? (int)$raw : null;
            if ($id === null || $id > 4294967295) {
                throw new StatisticsFilterException(
                    $key === 'period_id' ? 'Mã đợt không hợp lệ.' : 'Mã doanh nghiệp không hợp lệ.'
                );
            }
            $result[$key] = $id;
        }
        if ($result['period_id'] !== null) {
            $result['period'] = $this->one('SELECT id, code, name, type, status FROM internship_periods WHERE id = ?', [$result['period_id']]);
            if ($result['period'] === null) {
                throw new StatisticsFilterException('Đợt không tồn tại.');
            }
            if (!$scope['all'] && $result['period']['status'] === 'draft') {
                throw new StatisticsAccessException('Đợt này chưa được mở để sử dụng.');
            }
        }
        if ($result['enterprise_id'] !== null) {
            if (!$this->tableExists('enterprises')) {
                throw new StatisticsFilterException('Chức năng doanh nghiệp chưa được cài đặt trên CSDL.');
            }
            $result['enterprise'] = $this->one('SELECT id, code, name, status FROM enterprises WHERE id = ?', [$result['enterprise_id']]);
            if ($result['enterprise'] === null) {
                throw new StatisticsFilterException('Doanh nghiệp không tồn tại.');
            }
            if (!$scope['all'] && in_array('enterprise', $scope['roles'], true)
                && !in_array('lecturer', $scope['roles'], true)
                && !in_array($result['enterprise_id'], $scope['enterprise_ids'], true)) {
                throw new StatisticsAccessException('Bạn không có quyền xem dữ liệu doanh nghiệp này.');
            }
        }
        return $result;
    }

    /**
     * Chạy một báo cáo. Trả về cấu trúc chung cho View, JSON và Excel:
     *   report, title, state, filters, columns[{key,label,type}], rows[], summary{}, notes[]
     */
    public function run(string $report, array $filters, array $scope): array
    {
        if (!isset(self::REPORTS[$report])) {
            throw new DomainException('Báo cáo không tồn tại.');
        }
        if (array_intersect(self::REPORTS[$report]['roles'], $scope['roles']) === []) {
            throw new StatisticsAccessException('Bạn không có quyền xem báo cáo này.');
        }
        $data = match ($report) {
            'students' => $this->students($filters, $scope),
            'topics' => $this->topics($filters, $scope),
            'positions' => $this->positions($filters, $scope),
            'submissions' => $this->submissions($filters, $scope),
            'results' => $this->results($filters, $scope),
        };
        $data += ['notes' => [], 'summary' => []];
        $data['state'] ??= $data['rows'] === [] ? self::STATE_EMPTY : self::STATE_READY;

        return [
            'report' => $report,
            'title' => self::REPORTS[$report]['title'],
            'state' => $data['state'],
            'filters' => [
                'period_id' => $filters['period_id'],
                'period' => $filters['period'],
                'enterprise_id' => $filters['enterprise_id'],
                'enterprise' => $filters['enterprise'],
            ],
            'columns' => $data['columns'],
            'rows' => $data['rows'],
            'summary' => $data['summary'],
            'notes' => $data['notes'],
            'definitions' => self::DEFINITIONS[$report],
            'generated_at' => $this->now()->format('Y-m-d H:i:s'),
        ];
    }

    // ------------------------------------------------------------------
    // Báo cáo
    // ------------------------------------------------------------------

    private function students(array $filters, array $scope): array
    {
        $columns = [
            ['key' => 'period_code', 'label' => 'Mã đợt', 'type' => 'text'],
            ['key' => 'period_name', 'label' => 'Tên đợt', 'type' => 'text'],
            ['key' => 'period_type', 'label' => 'Loại đợt', 'type' => 'text'],
            ['key' => 'participants', 'label' => 'Sinh viên tham gia', 'type' => 'int'],
            ['key' => 'published', 'label' => 'Đã công bố phân công', 'type' => 'int'],
            ['key' => 'draft', 'label' => 'Phân công dự thảo', 'type' => 'int'],
            ['key' => 'cancelled', 'label' => 'Phân công đã hủy', 'type' => 'int'],
            ['key' => 'unassigned', 'label' => 'Chưa phân công', 'type' => 'int'],
            ['key' => 'placed', 'label' => 'Đang thực tập tại doanh nghiệp', 'type' => 'int'],
        ];
        $placements = $this->tableExists('position_placements');
        $placedExpr = $placements
            ? "COUNT(DISTINCT CASE WHEN EXISTS (SELECT 1 FROM position_placements pp WHERE pp.assignment_id = a.id AND pp.status = 'active') THEN a.student_id END)"
            : 'NULL';
        $notes = $placements ? [] : ['Chưa cài bảng tiếp nhận doanh nghiệp: cột "Đang thực tập tại doanh nghiệp" để trống.'];
        $params = [];
        $periodWhere = $scope['all'] ? '' : " AND ip.status <> 'draft'";
        if ($filters['period_id'] !== null) {
            $periodWhere .= ' AND ip.id = ?';
        }

        if ($scope['all'] && $filters['enterprise_id'] === null) {
            $source = 'SELECT period_id, student_id FROM topic_wishes UNION SELECT period_id, student_id FROM topic_assignments';
            if ($this->tableExists('project_eligible_students')) {
                $source .= ' UNION SELECT period_id, student_id FROM project_eligible_students';
            }
            $sql = "SELECT ip.code AS period_code, ip.name AS period_name, ip.type AS period_type,
                        COUNT(DISTINCT x.student_id) AS participants,
                        COUNT(DISTINCT CASE WHEN a.status = 'published' THEN a.student_id END) AS published,
                        COUNT(DISTINCT CASE WHEN a.status = 'draft' THEN a.student_id END) AS draft,
                        COUNT(DISTINCT CASE WHEN a.status = 'cancelled' THEN a.student_id END) AS cancelled,
                        COUNT(DISTINCT CASE WHEN a.id IS NULL THEN x.student_id END) AS unassigned,
                        $placedExpr AS placed
                    FROM internship_periods ip
                    LEFT JOIN ($source) x ON x.period_id = ip.id
                    LEFT JOIN topic_assignments a ON a.period_id = x.period_id AND a.student_id = x.student_id
                    WHERE 1 = 1 $periodWhere
                    GROUP BY ip.id, ip.code, ip.name, ip.type, ip.start_date
                    ORDER BY ip.start_date DESC, ip.id DESC";
            if ($filters['period_id'] !== null) {
                $params[] = $filters['period_id'];
            }
        } else {
            [$scopeSql, $scopeParams] = $this->assignmentScope($scope, $filters);
            $sql = "SELECT ip.code AS period_code, ip.name AS period_name, ip.type AS period_type,
                        COUNT(DISTINCT a.student_id) AS participants,
                        COUNT(DISTINCT CASE WHEN a.status = 'published' THEN a.student_id END) AS published,
                        COUNT(DISTINCT CASE WHEN a.status = 'draft' THEN a.student_id END) AS draft,
                        COUNT(DISTINCT CASE WHEN a.status = 'cancelled' THEN a.student_id END) AS cancelled,
                        NULL AS unassigned,
                        $placedExpr AS placed
                    FROM topic_assignments a
                    JOIN topics t ON t.id = a.topic_id
                    JOIN internship_periods ip ON ip.id = a.period_id
                    WHERE $scopeSql $periodWhere
                    GROUP BY ip.id, ip.code, ip.name, ip.type, ip.start_date
                    ORDER BY ip.start_date DESC, ip.id DESC";
            $params = $scopeParams;
            if ($filters['period_id'] !== null) {
                $params[] = $filters['period_id'];
            }
            $notes[] = 'Cột "Chưa phân công" chỉ có khi xem toàn bộ, không lọc doanh nghiệp.';
        }

        $rows = $this->typed($this->rows($sql, $params), $columns);
        foreach ($rows as &$row) {
            $row['period_type'] = $row['period_type'] === 'internship' ? 'Thực tập' : 'Đồ án tốt nghiệp';
        }
        unset($row);

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => $this->sumColumns($rows, ['participants', 'published', 'draft', 'cancelled', 'unassigned', 'placed']),
            'notes' => $notes,
        ];
    }

    private function topics(array $filters, array $scope): array
    {
        $columns = [
            ['key' => 'period_code', 'label' => 'Mã đợt', 'type' => 'text'],
            ['key' => 'period_name', 'label' => 'Tên đợt', 'type' => 'text'],
            ['key' => 'topics_total', 'label' => 'Tổng đề tài', 'type' => 'int'],
            ['key' => 'approved', 'label' => 'Đã duyệt', 'type' => 'int'],
            ['key' => 'pending', 'label' => 'Chờ duyệt', 'type' => 'int'],
            ['key' => 'draft', 'label' => 'Nháp', 'type' => 'int'],
            ['key' => 'rejected', 'label' => 'Từ chối', 'type' => 'int'],
            ['key' => 'approved_capacity', 'label' => 'Chỉ tiêu đề tài đã duyệt', 'type' => 'int'],
            ['key' => 'assigned', 'label' => 'Đã phân công', 'type' => 'int'],
            ['key' => 'remaining', 'label' => 'Còn trống', 'type' => 'int'],
        ];
        [$scopeSql, $params] = $this->topicScope($scope, $filters);
        if (!$scope['all']) $scopeSql .= " AND ip.status <> 'draft'";
        if ($filters['period_id'] !== null) {
            $scopeSql .= ' AND t.period_id = ?';
            $params[] = $filters['period_id'];
        }
        $sql = "SELECT ip.code AS period_code, ip.name AS period_name,
                    COUNT(*) AS topics_total,
                    SUM(t.status = 'approved') AS approved,
                    SUM(t.status = 'pending') AS pending,
                    SUM(t.status = 'draft') AS draft,
                    SUM(t.status = 'rejected') AS rejected,
                    COALESCE(SUM(CASE WHEN t.status = 'approved' THEN t.max_students END), 0) AS approved_capacity,
                    COALESCE(SUM(CASE WHEN t.status = 'approved' THEN COALESCE(ac.assigned, 0) END), 0) AS assigned,
                    COALESCE(SUM(CASE WHEN t.status = 'approved' THEN GREATEST(CAST(t.max_students AS SIGNED) - COALESCE(ac.assigned, 0), 0) END), 0) AS remaining
                FROM topics t
                JOIN internship_periods ip ON ip.id = t.period_id
                LEFT JOIN (SELECT topic_id, COUNT(*) AS assigned FROM topic_assignments
                           WHERE status <> 'cancelled' GROUP BY topic_id) ac ON ac.topic_id = t.id
                WHERE $scopeSql
                GROUP BY ip.id, ip.code, ip.name, ip.start_date
                ORDER BY ip.start_date DESC, ip.id DESC";
        $rows = $this->typed($this->rows($sql, $params), $columns);

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => $this->sumColumns($rows, ['topics_total', 'approved', 'pending', 'draft', 'rejected', 'approved_capacity', 'assigned', 'remaining']),
        ];
    }

    private function positions(array $filters, array $scope): array
    {
        $columns = [
            ['key' => 'period_code', 'label' => 'Mã đợt', 'type' => 'text'],
            ['key' => 'enterprise_code', 'label' => 'Mã doanh nghiệp', 'type' => 'text'],
            ['key' => 'enterprise_name', 'label' => 'Tên doanh nghiệp', 'type' => 'text'],
            ['key' => 'enterprise_status', 'label' => 'Trạng thái hợp tác', 'type' => 'text'],
            ['key' => 'positions_total', 'label' => 'Tổng vị trí', 'type' => 'int'],
            ['key' => 'open', 'label' => 'Đang nhận', 'type' => 'int'],
            ['key' => 'closed', 'label' => 'Đã đóng', 'type' => 'int'],
            ['key' => 'draft_inactive', 'label' => 'Nháp/ngừng', 'type' => 'int'],
            ['key' => 'capacity', 'label' => 'Chỉ tiêu', 'type' => 'int'],
            ['key' => 'occupied', 'label' => 'Đã tiếp nhận', 'type' => 'int'],
            ['key' => 'active_students', 'label' => 'Đang thực tập', 'type' => 'int'],
            ['key' => 'remaining_open', 'label' => 'Chỉ tiêu còn trống', 'type' => 'int'],
        ];
        if (!$this->tableExists('internship_positions')) {
            return [
                'columns' => $columns, 'rows' => [], 'state' => self::STATE_PENDING,
                'notes' => ['Chưa có bảng doanh nghiệp và vị trí thực tập (chạy database/migrations/upgrade_database.php).'],
            ];
        }
        $where = [$scope['all'] ? '1 = 1' : "ip.status <> 'draft'"];
        $params = [];
        if (!$scope['all']) {
            if ($scope['enterprise_ids'] === []) {
                return [
                    'columns' => $columns, 'rows' => [],
                    'notes' => ['Tài khoản chưa được liên kết với hồ sơ doanh nghiệp nào.'],
                ];
            }
            $where[] = 'p.enterprise_id IN (' . $this->marks($scope['enterprise_ids']) . ')';
            array_push($params, ...$scope['enterprise_ids']);
        }
        if ($filters['period_id'] !== null) {
            $where[] = 'p.period_id = ?';
            $params[] = $filters['period_id'];
        }
        if ($filters['enterprise_id'] !== null) {
            $where[] = 'p.enterprise_id = ?';
            $params[] = $filters['enterprise_id'];
        }
        $sql = "SELECT ip.code AS period_code, e.code AS enterprise_code, e.name AS enterprise_name,
                    e.status AS enterprise_status,
                    COUNT(*) AS positions_total,
                    SUM(p.status = 'open') AS open,
                    SUM(p.status = 'closed') AS closed,
                    SUM(p.status IN ('draft', 'inactive')) AS draft_inactive,
                    COALESCE(SUM(CASE WHEN p.status IN ('open', 'closed') THEN p.capacity END), 0) AS capacity,
                    COALESCE(SUM(COALESCE(pl.occupied, 0)), 0) AS occupied,
                    COALESCE(SUM(COALESCE(pl.active, 0)), 0) AS active_students,
                    COALESCE(SUM(CASE WHEN p.status = 'open' AND e.status = 'active'
                        THEN GREATEST(CAST(p.capacity AS SIGNED) - COALESCE(pl.occupied, 0), 0) END), 0) AS remaining_open
                FROM internship_positions p
                JOIN enterprises e ON e.id = p.enterprise_id
                JOIN internship_periods ip ON ip.id = p.period_id
                LEFT JOIN (SELECT position_id,
                                  SUM(status IN ('active', 'completed')) AS occupied,
                                  SUM(status = 'active') AS active
                           FROM position_placements GROUP BY position_id) pl ON pl.position_id = p.id
                WHERE " . implode(' AND ', $where) . '
                GROUP BY ip.id, ip.code, ip.start_date, e.id, e.code, e.name, e.status
                ORDER BY ip.start_date DESC, ip.id DESC, e.name';
        $rows = $this->typed($this->rows($sql, $params), $columns);
        foreach ($rows as &$row) {
            $row['enterprise_status'] = $row['enterprise_status'] === 'active' ? 'Đang hợp tác' : 'Ngừng hợp tác';
        }
        unset($row);

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => $this->sumColumns($rows, ['positions_total', 'open', 'closed', 'draft_inactive', 'capacity', 'occupied', 'active_students', 'remaining_open']),
        ];
    }

    private function submissions(array $filters, array $scope): array
    {
        $columns = [
            ['key' => 'period_code', 'label' => 'Mã đợt', 'type' => 'text'],
            ['key' => 'milestone_title', 'label' => 'Mốc nộp', 'type' => 'text'],
            ['key' => 'is_mandatory', 'label' => 'Bắt buộc', 'type' => 'text'],
            ['key' => 'due_date', 'label' => 'Hạn chót', 'type' => 'datetime'],
            ['key' => 'required', 'label' => 'Lượt cần nộp', 'type' => 'int'],
            ['key' => 'submitted', 'label' => 'Đã nộp', 'type' => 'int'],
            ['key' => 'on_time', 'label' => 'Đúng hạn', 'type' => 'int'],
            ['key' => 'late', 'label' => 'Trễ hạn', 'type' => 'int'],
            ['key' => 'missing_overdue', 'label' => 'Chưa nộp, đã quá hạn', 'type' => 'int'],
            ['key' => 'missing_not_due', 'label' => 'Chưa nộp, chưa đến hạn', 'type' => 'int'],
            ['key' => 'approved', 'label' => 'Đã duyệt', 'type' => 'int'],
        ];
        [$scopeSql, $params] = $this->assignmentScope($scope, $filters);
        if (!$scope['all']) $scopeSql .= " AND ip.status <> 'draft'";
        array_unshift($params, $this->now()->format('Y-m-d H:i:s'), $this->now()->format('Y-m-d H:i:s'));
        $periodSql = '';
        if ($filters['period_id'] !== null) {
            $periodSql = ' AND m.period_id = ?';
            $params[] = $filters['period_id'];
        }
        // Mỗi cặp (phân công, mốc) là một lượt. Phiên bản nộp được gộp trước theo report_id.
        $sql = "SELECT ip.code AS period_code, m.title AS milestone_title, m.is_mandatory, m.due_date,
                    COUNT(a.id) AS required,
                    COUNT(CASE WHEN s.report_id IS NOT NULL THEN 1 END) AS submitted,
                    COUNT(CASE WHEN s.min_late = 0 THEN 1 END) AS on_time,
                    COUNT(CASE WHEN s.min_late = 1 THEN 1 END) AS late,
                    COUNT(CASE WHEN a.id IS NOT NULL AND s.report_id IS NULL AND m.due_date < ? THEN 1 END) AS missing_overdue,
                    COUNT(CASE WHEN a.id IS NOT NULL AND s.report_id IS NULL AND m.due_date >= ? THEN 1 END) AS missing_not_due,
                    COUNT(CASE WHEN s.report_id IS NOT NULL AND r.status = 'approved' THEN 1 END) AS approved
                FROM milestones m
                JOIN internship_periods ip ON ip.id = m.period_id
                JOIN topic_assignments a ON a.period_id = m.period_id AND a.status = 'published'
                JOIN topics t ON t.id = a.topic_id
                LEFT JOIN internship_reports r ON r.milestone_id = m.id AND r.assignment_id = a.id AND r.status <> 'draft'
                LEFT JOIN (SELECT report_id, MIN(is_late) AS min_late FROM report_submissions GROUP BY report_id) s
                       ON s.report_id = r.id
                WHERE m.status <> 'cancelled' AND $scopeSql $periodSql
                GROUP BY m.id, ip.code, m.title, m.is_mandatory, m.due_date, m.order_index
                ORDER BY ip.code, m.order_index, m.due_date, m.id";
        $rows = $this->typed($this->rows($sql, $params), $columns);
        foreach ($rows as &$row) {
            $row['is_mandatory'] = (int)$row['is_mandatory'] === 1 ? 'Có' : 'Không';
        }
        unset($row);

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => $this->sumColumns($rows, ['required', 'submitted', 'on_time', 'late', 'missing_overdue', 'missing_not_due', 'approved']),
            'notes' => ['Mốc chỉ xuất hiện khi trong phạm vi có ít nhất một phân công đã công bố cùng đợt.'],
        ];
    }

    private function results(array $filters, array $scope): array
    {
        $columns = [
            ['key' => 'period_code', 'label' => 'Mã đợt', 'type' => 'text'],
            ['key' => 'student_code', 'label' => 'Mã sinh viên', 'type' => 'text'],
            ['key' => 'student_name', 'label' => 'Họ tên', 'type' => 'text'],
            ['key' => 'topic_name', 'label' => 'Đề tài', 'type' => 'text'],
            ['key' => 'lecturer_name', 'label' => 'GV hướng dẫn', 'type' => 'text'],
            ['key' => 'supervisor_score', 'label' => 'Điểm GVHD', 'type' => 'decimal'],
            ['key' => 'supervisor_status', 'label' => 'Phiếu GVHD', 'type' => 'text'],
            ['key' => 'reviewer_score', 'label' => 'Điểm GVPB', 'type' => 'decimal'],
            ['key' => 'reviewer_status', 'label' => 'Phiếu GVPB', 'type' => 'text'],
            ['key' => 'final_score', 'label' => 'Điểm tổng kết', 'type' => 'decimal'],
        ];
        if (!$this->tableExists('rubric_evaluations')) {
            return [
                'columns' => $columns, 'rows' => [], 'state' => self::STATE_PENDING,
                'notes' => ['Chưa có bảng phiếu chấm (chạy database/migrations/upgrade_database.php).'],
            ];
        }
        [$scopeSql, $params] = $this->assignmentScope($scope, $filters);
        if (!$scope['all']) $scopeSql .= " AND ip.status <> 'draft'";
        $periodSql = '';
        if ($filters['period_id'] !== null) {
            $periodSql = ' AND a.period_id = ?';
            $params[] = $filters['period_id'];
        }
        // Mỗi phân công có tối đa một phiếu mỗi loại (UNIQUE assignment_id, form_type), nên JOIN không nhân dòng.
        $sql = "SELECT ip.code AS period_code, s.username AS student_code, s.full_name AS student_name,
                    t.name AS topic_name, l.full_name AS lecturer_name,
                    sv.status AS sv_status, sv.total_score AS sv_score,
                    rv.status AS rv_status, rv.total_score AS rv_score
                FROM topic_assignments a
                JOIN topics t ON t.id = a.topic_id
                JOIN users s ON s.id = a.student_id
                JOIN users l ON l.id = a.lecturer_id
                JOIN internship_periods ip ON ip.id = a.period_id
                LEFT JOIN rubric_evaluations sv ON sv.assignment_id = a.id AND sv.form_type = 'supervisor'
                LEFT JOIN rubric_evaluations rv ON rv.assignment_id = a.id AND rv.form_type = 'reviewer'
                WHERE a.status = 'published' AND $scopeSql $periodSql
                ORDER BY ip.start_date DESC, ip.id DESC, s.username";
        $rows = [];
        $published = ['supervisor' => 0, 'reviewer' => 0, 'final' => 0];
        foreach ($this->rows($sql, $params) as $raw) {
            $row = [
                'period_code' => $raw['period_code'],
                'student_code' => $raw['student_code'],
                'student_name' => $raw['student_name'],
                'topic_name' => $raw['topic_name'],
                'lecturer_name' => $raw['lecturer_name'],
            ];
            foreach (['supervisor' => 'sv', 'reviewer' => 'rv'] as $type => $prefix) {
                $status = $raw[$prefix . '_status'];
                $isPublished = $status === 'published';
                $published[$type] += $isPublished ? 1 : 0;
                // Chỉ lộ điểm khi phiếu đã công bố. null = chưa có kết quả (khác 0.00).
                $row[$type . '_score'] = $isPublished ? round((float)$raw[$prefix . '_score'], 2) : null;
                $row[$type . '_status'] = $status === null ? 'Chưa chấm' : ($isPublished ? 'Đã công bố' : 'Chưa công bố');
            }
            // Điểm tổng kết chỉ có khi cả hai phiếu đã công bố; cùng công thức với quản lý kết quả.
            $final = null;
            if ($raw['sv_status'] === 'published' && $raw['rv_status'] === 'published') {
                $final = round((float)RubricEvaluation::finalScore($raw['sv_score'], $raw['rv_score']), 2);
                $published['final']++;
            }
            $rows[] = [
                'period_code' => $row['period_code'], 'student_code' => $row['student_code'],
                'student_name' => $row['student_name'], 'topic_name' => $row['topic_name'],
                'lecturer_name' => $row['lecturer_name'],
                'supervisor_score' => $row['supervisor_score'], 'supervisor_status' => $row['supervisor_status'],
                'reviewer_score' => $row['reviewer_score'], 'reviewer_status' => $row['reviewer_status'],
                'final_score' => $final,
            ];
        }
        $notes = [];
        if ($rows !== [] && $published['supervisor'] + $published['reviewer'] === 0) {
            $notes[] = 'Chưa có phiếu nào được công bố. Điểm chỉ hiển thị sau khi chức năng khóa/công bố kết quả được thực hiện.';
        }
        $notes[] = 'Điểm tổng kết = 50% điểm GVHD + 50% điểm GVPB, chỉ tính khi cả hai phiếu đã công bố.';

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                'assignments' => count($rows),
                'supervisor_published' => $published['supervisor'],
                'reviewer_published' => $published['reviewer'],
                'final_published' => $published['final'],
            ],
            'notes' => $notes,
        ];
    }

    // ------------------------------------------------------------------
    // Phạm vi
    // ------------------------------------------------------------------

    /**
     * Điều kiện phân công (alias a, đề tài t) theo phạm vi và bộ lọc doanh nghiệp.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function assignmentScope(array $scope, array $filters): array
    {
        $parts = [];
        $params = [];
        $placements = $this->tableExists('position_placements');
        if (!$scope['all']) {
            $or = [];
            if (in_array('lecturer', $scope['roles'], true)) {
                $or[] = 'a.lecturer_id = ?';
                $params[] = $scope['user_id'];
            }
            if (in_array('enterprise', $scope['roles'], true)) {
                $or[] = "(t.proposer_id = ? AND t.type = 'internship')";
                $params[] = $scope['user_id'];
                if ($placements && $scope['enterprise_ids'] !== []) {
                    $or[] = 'EXISTS (SELECT 1 FROM position_placements pp JOIN internship_positions p ON p.id = pp.position_id
                                     WHERE pp.assignment_id = a.id AND p.enterprise_id IN (' . $this->marks($scope['enterprise_ids']) . '))';
                    array_push($params, ...$scope['enterprise_ids']);
                }
            }
            $parts[] = $or === [] ? '1 = 0' : '(' . implode(' OR ', $or) . ')';
        }
        if ($filters['enterprise_id'] !== null) {
            $parts[] = "EXISTS (SELECT 1 FROM position_placements pf JOIN internship_positions pfp ON pfp.id = pf.position_id
                         WHERE pf.assignment_id = a.id AND pf.status IN ('active', 'completed') AND pfp.enterprise_id = ?)";
            $params[] = $filters['enterprise_id'];
        }
        return [$parts === [] ? '1 = 1' : implode(' AND ', $parts), $params];
    }

    /** Điều kiện đề tài (alias t) theo phạm vi và bộ lọc doanh nghiệp. */
    private function topicScope(array $scope, array $filters): array
    {
        $parts = [];
        $params = [];
        $positions = $this->tableExists('internship_positions');
        if (!$scope['all']) {
            $or = [];
            if (array_intersect(['lecturer', 'enterprise'], $scope['roles']) !== []) {
                $or[] = 't.proposer_id = ?';
                $params[] = $scope['user_id'];
            }
            if (in_array('enterprise', $scope['roles'], true) && $positions && $scope['enterprise_ids'] !== []) {
                $or[] = 'EXISTS (SELECT 1 FROM internship_positions p WHERE p.topic_id = t.id AND p.enterprise_id IN ('
                    . $this->marks($scope['enterprise_ids']) . '))';
                array_push($params, ...$scope['enterprise_ids']);
            }
            $parts[] = $or === [] ? '1 = 0' : '(' . implode(' OR ', $or) . ')';
        }
        if ($filters['enterprise_id'] !== null) {
            $parts[] = 'EXISTS (SELECT 1 FROM internship_positions pf WHERE pf.topic_id = t.id AND pf.enterprise_id = ?)';
            $params[] = $filters['enterprise_id'];
        }
        return [$parts === [] ? '1 = 1' : implode(' AND ', $parts), $params];
    }

    // ------------------------------------------------------------------
    // Tiện ích
    // ------------------------------------------------------------------

    public function tableExists(string $table): bool
    {
        if (!array_key_exists($table, $this->tableCache)) {
            $statement = $this->pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
            );
            $statement->execute([$table]);
            $this->tableCache[$table] = (int)$statement->fetchColumn() > 0;
        }
        return $this->tableCache[$table];
    }

    /** Danh sách đợt và doanh nghiệp cho ô chọn bộ lọc, theo phạm vi. */
    public function filterOptions(array $scope): array
    {
        $periods = $this->rows('SELECT id, code, name, type, status FROM internship_periods'
            . ($scope['all'] ? '' : " WHERE status <> 'draft'") . ' ORDER BY start_date DESC, id DESC');
        $enterprises = [];
        if ($this->tableExists('enterprises')) {
            if ($scope['all'] || in_array('lecturer', $scope['roles'], true)) {
                $enterprises = $this->rows('SELECT id, code, name, status FROM enterprises ORDER BY name');
            } elseif ($scope['enterprise_ids'] !== []) {
                $enterprises = $this->rows('SELECT id, code, name, status FROM enterprises WHERE id IN ('
                    . $this->marks($scope['enterprise_ids']) . ') ORDER BY name', $scope['enterprise_ids']);
            }
        }
        return ['periods' => $periods, 'enterprises' => $enterprises];
    }

    private function typed(array $rows, array $columns): array
    {
        $types = array_column($columns, 'type', 'key');
        foreach ($rows as &$row) {
            foreach ($row as $key => $value) {
                if ($value === null) {
                    continue;
                }
                $row[$key] = match ($types[$key] ?? 'text') {
                    'int' => (int)$value,
                    'decimal' => round((float)$value, 2),
                    default => $value,
                };
            }
        }
        unset($row);
        return $rows;
    }

    /** Tổng theo cột; cột toàn null giữ null (không biến chưa có dữ liệu thành 0). */
    private function sumColumns(array $rows, array $keys): array
    {
        $sum = [];
        foreach ($keys as $key) {
            $values = array_filter(array_column($rows, $key), static fn($v): bool => $v !== null);
            $sum[$key] = $values === [] ? ($rows === [] ? 0 : null) : array_sum($values);
        }
        return $sum;
    }

    private function now(): DateTimeImmutable
    {
        return $this->now ??= new DateTimeImmutable('now');
    }

    private function marks(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    private function one(string $sql, array $params): ?array
    {
        return $this->rows($sql, $params)[0] ?? null;
    }

    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(array_values($params));
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
