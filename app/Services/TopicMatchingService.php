<?php

namespace App\Services;

use App\Core\Database;
use App\Models\TopicAssignment;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * TopicMatchingService - Phân công tự động nguyện vọng đề tài cho đợt THỰC TẬP.
 *
 * Dùng chung bộ giải MinCostMaxFlow với quy trình đồ án (không có bản sao thứ hai của bộ giải).
 * Đợt đồ án tốt nghiệp đi qua ProjectMatchingService.
 *
 * Ràng buộc cứng:
 *   1. Mỗi sinh viên tối đa một đề tài trong đợt.
 *   2. Đề tài thuộc đợt, đúng loại thực tập, đã duyệt; không vượt max_students.
 *   3. Đề tài gắn vị trí doanh nghiệp: không vượt chỉ tiêu vị trí; vị trí đã đóng, ngừng hoạt động
 *      hoặc doanh nghiệp ngừng hợp tác thì không nhận thêm.
 *   4. Không vượt chỉ tiêu giảng viên. Dùng chỉ tiêu đã cấu hình cho đợt nếu có,
 *      nếu chưa có thì dùng giới hạn chung truyền vào (mặc định 5).
 *   5. Không dùng nguyện vọng đã bị từ chối; sinh viên hoặc giảng viên bị khóa không được xét.
 *   6. Giữ nguyên phân công thủ công, đã công bố, đã có lịch sử hoặc đã có người phản biện.
 *
 * Mục tiêu (theo thứ tự từ điển): tối đa số sinh viên được phân công; sau đó nhiều NV1, rồi NV2, NV3;
 * rồi điểm học tập (nếu được cung cấp), thời điểm nộp nguyện vọng, mã sinh viên.
 * Kết quả tự động chỉ là bản dự thảo (draft).
 */
class TopicMatchingService
{
    /**
     * Giới hạn chung khi đợt chưa cấu hình chỉ tiêu giảng viên.
     */
    public const DEFAULT_MAX_STUDENTS_PER_LECTURER = 5;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?: Database::getConnection();
    }

    /**
     * @param array $options
     *   - 'max_per_lecturer' (int): giới hạn chung khi chưa có chỉ tiêu cấu hình (mặc định 5)
     *   - 'dry_run' (bool): chỉ mô phỏng, không ghi CSDL
     *   - 'student_scores' (array): [student_id => float], điểm cao hơn được ưu tiên khi hòa
     *   - 'assigned_by' (int|null)
     * @throws InvalidArgumentException|RuntimeException
     */
    public function matchPeriod(int $periodId, array $options = []): array
    {
        $maxPerLecturer = isset($options['max_per_lecturer']) ? max(1, (int)$options['max_per_lecturer']) : self::DEFAULT_MAX_STUDENTS_PER_LECTURER;
        $dryRun = !empty($options['dry_run']);
        $studentScores = $options['student_scores'] ?? [];
        $assignedBy = $options['assigned_by'] ?? null;

        $manageTransaction = !$dryRun && !$this->pdo->inTransaction();
        if ($manageTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            // Khóa đợt trước khi đọc dữ liệu để tuần tự hóa với phân công thủ công, công bố và lần chạy khác.
            $stmt = $this->pdo->prepare('SELECT id, code, name, type, status FROM internship_periods WHERE id = ?' . ($dryRun ? '' : ' FOR UPDATE'));
            $stmt->execute([$periodId]);
            $period = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$period) {
                throw new InvalidArgumentException("Đợt thực tập / đồ án với ID {$periodId} không tồn tại.");
            }
            if ($period['type'] === 'graduation_project') {
                throw new InvalidArgumentException('Đợt đồ án tốt nghiệp dùng quy trình phân công đồ án.');
            }
            if (!$dryRun && $this->hasPublished($periodId)) {
                throw new RuntimeException("Đợt này đã có kết quả phân công chính thức được công bố. Không thể chạy lại thuật toán tự động khi chưa rút lại công bố.", 409);
            }

            $input = $this->buildInput($periodId, $maxPerLecturer, $studentScores, !$dryRun);
            $match = (new MinCostMaxFlow())->solve($input['topicCapacity'], $input['supervisors'], $input['options']);
            $result = $this->describe($period, $input, $match, $dryRun, $maxPerLecturer);

            $savedCount = 0;
            if (!$dryRun) {
                try {
                    TopicAssignment::deleteDraftAutoAssignments($periodId);
                    $insert = $this->pdo->prepare("
                        INSERT INTO topic_assignments
                            (period_id, student_id, topic_id, lecturer_id, matched_wish_priority, assignment_method, status, assigned_by, notes, assigned_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    foreach ($result['assigned'] as $item) {
                        $insert->execute([$periodId, $item['student_id'], $item['topic_id'], $item['lecturer_id'], $item['matched_wish_priority'],
                            TopicAssignment::METHOD_AUTO, TopicAssignment::STATUS_DRAFT, $assignedBy, $item['notes']]);
                        $savedCount++;
                    }
                } catch (Throwable $e) {
                    throw new RuntimeException("Lỗi lưu kết quả phân công: " . $e->getMessage(), 0, $e);
                }
            }
            if ($manageTransaction) {
                $this->pdo->commit();
            }
            $result['saved_records_count'] = $savedCount;
            return $result;
        } catch (Throwable $e) {
            if ($manageTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function hasPublished(int $periodId): bool
    {
        $stmt = $this->pdo->prepare("SELECT EXISTS (SELECT 1 FROM topic_assignments WHERE period_id = ? AND status = 'published')");
        $stmt->execute([$periodId]);
        return (bool)$stmt->fetchColumn();
    }

    /** Đọc dữ liệu đợt và dựng đầu vào cho bộ giải. */
    private function buildInput(int $periodId, int $maxPerLecturer, array $studentScores, bool $lock): array
    {
        $forUpdate = $lock ? ' FOR UPDATE' : '';
        $rows = function (string $sql, array $params) use ($forUpdate): array {
            $stmt = $this->pdo->prepare($sql . $forUpdate);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        };

        $period = $rows('SELECT type FROM internship_periods WHERE id = ?', [$periodId])[0];
        $hasDetails = TopicAssignment::tableExists($this->pdo, 'project_topic_details');
        $topicRows = $rows('SELECT t.id, t.code, t.name, t.max_students, t.status, t.type, t.proposer_id'
            . ($hasDetails ? ', d.supervisor_id' : ', NULL AS supervisor_id')
            . ' FROM topics t' . ($hasDetails ? ' LEFT JOIN project_topic_details d ON d.topic_id = t.id' : '')
            . ' WHERE t.period_id = ? ORDER BY t.id', [$periodId]);

        $people = [];
        $peopleIds = [];
        foreach ($topicRows as $t) {
            $peopleIds[(int)$t['proposer_id']] = true;
            if ($t['supervisor_id'] !== null) {
                $peopleIds[(int)$t['supervisor_id']] = true;
            }
        }
        $wishRows = $rows("SELECT w.id AS wish_id, w.student_id, w.topic_id, w.priority, w.status, w.note, w.created_at,
                u.username, u.full_name, u.email, u.status AS user_status
            FROM topic_wishes w JOIN users u ON u.id = w.student_id
            WHERE w.period_id = ? ORDER BY w.student_id, w.priority", [$periodId]);
        $assignmentRows = $rows('SELECT a.id, a.student_id, a.topic_id, a.lecturer_id, a.status, a.assignment_method, '
            . TopicAssignment::historyCondition($this->pdo, 'a') . ' AS has_history, '
            . (TopicAssignment::tableExists($this->pdo, 'assignment_reviewers')
                ? 'EXISTS (SELECT 1 FROM assignment_reviewers rv WHERE rv.assignment_id = a.id)' : '0') . ' AS has_reviewer
            FROM topic_assignments a WHERE a.period_id = ? ORDER BY a.student_id', [$periodId]);
        foreach ($assignmentRows as $a) {
            $peopleIds[(int)$a['lecturer_id']] = true;
        }
        if ($peopleIds) {
            $ids = array_keys($peopleIds);
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->pdo->prepare("SELECT u.id, u.full_name, u.status,
                    GROUP_CONCAT(r.name ORDER BY r.name) AS roles
                FROM users u LEFT JOIN user_roles ur ON ur.user_id = u.id LEFT JOIN roles r ON r.id = ur.role_id
                WHERE u.id IN ($marks) GROUP BY u.id, u.full_name, u.status");
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
                $p['roles'] = $p['roles'] === null ? [] : explode(',', $p['roles']);
                $people[(int)$p['id']] = $p;
            }
        }
        // GVHD là giảng viên được chỉ định riêng cho đề tài (project_topic_details.supervisor_id), hoặc người đề xuất
        // nếu người đó có vai trò giảng viên. Tài khoản doanh nghiệp/không phải giảng viên không được làm GVHD;
        // đề tài doanh nghiệp chưa có GVHD bị loại khỏi phân công. Tài khoản bị khóa không nhận thêm sinh viên.
        $canSupervise = static fn(?array $person): bool => $person !== null && (int)$person['status'] === 1
            && in_array('lecturer', $person['roles'], true);

        $positions = TopicAssignment::positionLimits($this->pdo, $periodId, $lock);
        $configured = TopicAssignment::configuredLecturerQuotas($this->pdo, $periodId);

        // Đề tài hợp lệ và lý do loại
        $topics = [];
        $topicIssue = [];
        $topicCode = [];
        foreach ($topicRows as $t) {
            $id = (int)$t['id'];
            $supervisor = $t['supervisor_id'] !== null ? (int)$t['supervisor_id'] : (int)$t['proposer_id'];
            if ($t['status'] !== 'approved') {
                $topicIssue[$id] = 'Đề tài không tồn tại hoặc chưa được duyệt';
                $topicCode[$id] = 'no_suitable';
                continue;
            }
            if ($t['type'] !== $period['type']) {
                $topicIssue[$id] = 'Đề tài không thuộc loại của đợt';
                $topicCode[$id] = 'no_suitable';
                continue;
            }
            if ($t['supervisor_id'] === null && !in_array('lecturer', $people[$supervisor]['roles'] ?? [], true)) {
                $topicIssue[$id] = 'Đề tài do doanh nghiệp đề xuất chưa được chỉ định giảng viên hướng dẫn';
                $topicCode[$id] = 'no_supervisor';
                continue;
            }
            if (!$canSupervise($people[$supervisor] ?? null)) {
                $topicIssue[$id] = 'Người hướng dẫn của đề tài không còn hoạt động hoặc không có vai trò giảng viên';
                $topicCode[$id] = 'no_supervisor';
                continue;
            }
            $cap = (int)$t['max_students'];
            $position = $positions[$id] ?? null;
            if ($position !== null) {
                if (!$position['usable']) {
                    $topicIssue[$id] = $position['reason'];
                    $topicCode[$id] = 'enterprise_full';
                    $cap = 0;
                } else {
                    $cap = min($cap, $position['capacity']);
                }
            }
            $topics[$id] = ['topic_id' => $id, 'code' => $t['code'], 'name' => $t['name'], 'max_students' => $cap,
                'lecturer_id' => $supervisor, 'lecturer_name' => $people[$supervisor]['full_name'] ?? '', 'assigned' => []];
        }

        // Chỉ tiêu giảng viên
        $lecturers = [];
        foreach ($topics as $t) {
            $l = $t['lecturer_id'];
            if (!isset($lecturers[$l])) {
                $lecturers[$l] = ['lecturer_id' => $l, 'lecturer_name' => $t['lecturer_name'],
                    'capacity' => $configured !== null ? ($configured[$l] ?? 0) : $maxPerLecturer, 'assigned' => []];
            }
        }

        // Phân công giữ nguyên
        $fixed = [];
        $cancelled = [];
        foreach ($assignmentRows as $a) {
            $student = (int)$a['student_id'];
            if ($a['status'] === TopicAssignment::STATUS_CANCELLED) {
                $cancelled[$student] = true;
                continue;
            }
            $keep = $a['assignment_method'] === TopicAssignment::METHOD_MANUAL || $a['status'] === TopicAssignment::STATUS_PUBLISHED
                || (int)$a['has_history'] === 1 || (int)$a['has_reviewer'] === 1;
            if (!$keep) {
                continue; // bản nháp tự động sẽ được tính lại
            }
            $fixed[$student] = true;
            if (isset($topics[(int)$a['topic_id']])) {
                $topics[(int)$a['topic_id']]['assigned'][] = $student;
            }
            if (isset($lecturers[(int)$a['lecturer_id']])) {
                $lecturers[(int)$a['lecturer_id']]['assigned'][] = $student;
            }
        }

        // Thứ hạng tất định
        $students = [];
        foreach ($wishRows as $w) {
            $students[(int)$w['student_id']] = ['student_id' => (int)$w['student_id'], 'student_code' => $w['username'],
                'student_name' => $w['full_name'], 'student_email' => $w['email'], 'active' => (int)$w['user_status'] === 1,
                'score' => (float)($studentScores[(int)$w['student_id']] ?? 0.0), 'wishes' => []];
        }
        foreach ($wishRows as $w) {
            $students[(int)$w['student_id']]['wishes'][(int)$w['priority']] = ['wish_id' => (int)$w['wish_id'], 'topic_id' => (int)$w['topic_id'],
                'priority' => (int)$w['priority'], 'status' => $w['status'], 'note' => $w['note'], 'created_at' => $w['created_at']];
        }
        $order = array_keys($students);
        usort($order, static fn(int $a, int $b): int => [$students[$a]['student_code'], $a] <=> [$students[$b]['student_code'], $b]);
        $studentRank = array_flip($order);
        $scores = array_values(array_unique(array_map(static fn(array $s): float => $s['score'], $students)));
        rsort($scores);
        $scoreRank = array_flip(array_map('strval', $scores));
        $times = array_values(array_unique(array_column($wishRows, 'created_at')));
        sort($times, SORT_STRING);
        $timeRank = array_flip($times);
        $topicOrder = array_keys($topics);
        usort($topicOrder, static fn(int $a, int $b): int => [$topics[$a]['code'], $a] <=> [$topics[$b]['code'], $b]);
        $topicRank = array_flip($topicOrder);

        $topicCapacity = [];
        foreach ($topics as $id => $t) {
            $topicCapacity[$id] = max(0, $t['max_students'] - count($t['assigned']));
        }
        $supervisors = [];
        foreach ($topics as $id => $t) {
            $l = $t['lecturer_id'];
            $supervisors[$l]['capacity'] = max(0, $lecturers[$l]['capacity'] - count($lecturers[$l]['assigned']));
            $supervisors[$l]['topics'][] = $id;
        }

        // Cạnh hợp lệ và lý do loại từng nguyện vọng
        $options = [];
        $wishIssue = [];
        $wishCode = [];
        foreach ($students as $sid => $s) {
            if (isset($fixed[$sid])) {
                continue;
            }
            foreach ($s['wishes'] as $p => $w) {
                $tid = $w['topic_id'];
                if (isset($cancelled[$sid])) {
                    $wishIssue[$sid][$p] = 'Phân công trước đó đã bị hủy; cần trưởng bộ môn phân công thủ công';
                } elseif (!$s['active']) {
                    $wishIssue[$sid][$p] = 'Tài khoản sinh viên không hoạt động';
                } elseif ($w['status'] === 'rejected') {
                    $wishIssue[$sid][$p] = 'Nguyện vọng đã bị từ chối';
                    $wishCode[$sid][$tid] = 'rejected';
                } elseif (!isset($topics[$tid])) {
                    $wishIssue[$sid][$p] = $topicIssue[$tid] ?? 'Đề tài không tồn tại hoặc chưa được duyệt';
                    $wishCode[$sid][$tid] = $topicCode[$tid] ?? 'no_suitable';
                } elseif ($p < 1) {
                    $wishIssue[$sid][$p] = 'Thứ tự nguyện vọng không hợp lệ';
                    $wishCode[$sid][$tid] = 'other';
                } elseif (isset($topicIssue[$tid])) {
                    // Vị trí doanh nghiệp ngừng tiếp nhận: không tạo cạnh trong đồ thị.
                    $wishIssue[$sid][$p] = $topicIssue[$tid];
                    $wishCode[$sid][$tid] = $topicCode[$tid] ?? 'other';
                } else {
                    $options[$sid][$tid] = [0, (int)($p !== 1), (int)($p !== 2), (int)($p !== 3), 0,
                        $scoreRank[(string)$s['score']], $timeRank[$w['created_at']], $studentRank[$sid] + $topicRank[$tid]];
                }
            }
        }

        return compact('topics', 'lecturers', 'students', 'fixed', 'cancelled', 'options', 'wishIssue', 'wishCode', 'topicCapacity', 'supervisors', 'configured');
    }

    /** Dựng kết quả trả về (giữ nguyên cấu trúc mà controller và giao diện đang dùng). */
    private function describe(array $period, array $input, array $match, bool $dryRun, int $maxPerLecturer): array
    {
        ['topics' => $topics, 'lecturers' => $lecturers, 'students' => $students] = $input;
        $assigned = [];
        foreach ($match as $sid => $tid) {
            $s = $students[$sid];
            $priority = 0;
            foreach ($s['wishes'] as $p => $w) {
                if ($w['topic_id'] === $tid) {
                    $priority = $p;
                    break;
                }
            }
            $lid = $topics[$tid]['lecturer_id'];
            $topics[$tid]['assigned'][] = $sid;
            $lecturers[$lid]['assigned'][] = $sid;
            $assigned[$sid] = [
                'period_id' => (int)$period['id'], 'student_id' => $sid, 'student_code' => $s['student_code'], 'student_name' => $s['student_name'],
                'topic_id' => $tid, 'topic_code' => $topics[$tid]['code'], 'topic_name' => $topics[$tid]['name'],
                'lecturer_id' => $lid, 'lecturer_name' => $lecturers[$lid]['lecturer_name'], 'matched_wish_priority' => $priority,
                'assignment_method' => TopicAssignment::METHOD_AUTO, 'status' => TopicAssignment::STATUS_DRAFT,
                'notes' => "Trúng tuyển theo nguyện vọng {$priority}",
            ];
        }
        ksort($assigned);

        $analysis = AssignmentDiagnostics::analyze($input['topicCapacity'], $input['supervisors'], $input['options'], $match);
        $unassigned = [];
        foreach ($students as $sid => $s) {
            if (isset($assigned[$sid]) || isset($input['fixed'][$sid])) {
                continue;
            }
            $state = isset($input['cancelled'][$sid]) ? 'cancelled' : (!$s['active'] ? 'inactive' : null);
            $diag = AssignmentDiagnostics::classify($state, $s['wishes'] !== [], $input['wishCode'][$sid] ?? [],
                array_keys($input['options'][$sid] ?? []), $analysis);
            $hints = [];
            if ($state === null) {
                $rejected = array_keys(array_filter($input['wishCode'][$sid] ?? [], static fn(string $c): bool => $c === 'rejected'));
                foreach ($topics as $tid => $t) {
                    $free = min($analysis['topic_free'][$tid] ?? 0, $analysis['lecturer_free'][$t['lecturer_id']] ?? 0);
                    if ($free > 0 && !in_array($tid, $rejected, true)) {
                        $hints[] = ['topic_id' => $tid, 'topic_code' => $t['code'], 'topic_name' => $t['name'], 'lecturer_name' => $t['lecturer_name'], 'free' => $free];
                    }
                }
                usort($hints, static fn(array $a, array $b): int => [$b['free'], $a['topic_code']] <=> [$a['free'], $b['topic_code']]);
            }
            $reasons = [];
            foreach ($s['wishes'] as $p => $w) {
                $tid = $w['topic_id'];
                $why = $input['wishIssue'][$sid][$p] ?? null;
                if ($why === null && isset($topics[$tid])) {
                    $lid = $topics[$tid]['lecturer_id'];
                    if (count($topics[$tid]['assigned']) >= $topics[$tid]['max_students']) {
                        $why = "Đề tài đã hết chỉ tiêu ({$topics[$tid]['max_students']})";
                    } elseif (count($lecturers[$lid]['assigned']) >= $lecturers[$lid]['capacity']) {
                        $why = "Giảng viên hướng dẫn đã đạt giới hạn chỉ tiêu ({$lecturers[$lid]['capacity']})";
                    } else {
                        $why = 'Không trúng tuyển';
                    }
                }
                $reasons[$p] = $why ?? 'Không trúng tuyển';
            }
            ksort($reasons);
            $text = [];
            foreach ($reasons as $p => $why) {
                $text[] = "NV{$p}: {$why}";
            }
            $unassigned[] = ['student_id' => $sid, 'student_code' => $s['student_code'], 'student_name' => $s['student_name'],
                'student_email' => $s['student_email'], 'score' => $s['score'], 'wishes_count' => count($s['wishes']),
                'reason' => $text ? implode('; ', $text) : 'Không có nguyện vọng hợp lệ', 'reasons' => $reasons,
                'primary_reason' => $diag['primary'], 'related_reasons' => $diag['related'], 'suggestions' => array_slice($hints, 0, 3)];
        }

        $prioCounts = [1 => 0, 2 => 0, 3 => 0];
        foreach ($assigned as $item) {
            if (isset($prioCounts[$item['matched_wish_priority']])) {
                $prioCounts[$item['matched_wish_priority']]++;
            }
        }
        return [
            'success' => true,
            'algorithm' => 'min_cost_max_flow',
            'period' => ['id' => $period['id'], 'code' => $period['code'], 'name' => $period['name'], 'status' => $period['status']],
            'is_dry_run' => $dryRun,
            'max_students_per_lecturer' => $maxPerLecturer,
            'lecturer_quota_source' => $input['configured'] !== null ? 'configured' : 'default',
            'total_students_registered' => count($students),
            'total_assigned' => count($assigned),
            'total_unassigned' => count($unassigned),
            'saved_records_count' => 0,
            'matched_by_priority' => $prioCounts,
            'topic_capacity_usage' => array_map(static fn(array $slot): array => [
                'topic_id' => $slot['topic_id'], 'code' => $slot['code'], 'name' => $slot['name'], 'capacity' => $slot['max_students'],
                'assigned' => count($slot['assigned']), 'remaining' => max(0, $slot['max_students'] - count($slot['assigned'])),
            ], $topics),
            'lecturer_capacity_usage' => array_map(static fn(array $slot): array => [
                'lecturer_id' => $slot['lecturer_id'], 'lecturer_name' => $slot['lecturer_name'], 'capacity' => $slot['capacity'],
                'assigned' => count($slot['assigned']), 'remaining' => max(0, $slot['capacity'] - count($slot['assigned'])),
            ], $lecturers),
            'bottleneck' => ['exact' => $analysis['exact'], 'proposals' => AssignmentDiagnostics::proposals($analysis, $input['options'],
                array_map(static fn(array $t): string => $t['code'] . ' - ' . $t['name'], $topics),
                array_map(static fn(array $l): string => $l['lecturer_name'], $lecturers))],
            'assigned' => array_values($assigned),
            'unassigned' => $unassigned,
            'executed_at' => date('Y-m-d H:i:s'),
        ];
    }
}
