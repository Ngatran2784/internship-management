<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use Throwable;

final class ProjectMatchingService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function transaction(int $period, callable $action): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $row = $this->rows('SELECT type, status FROM internship_periods WHERE id = ? FOR UPDATE', [$period])[0] ?? [];
            if (($row['type'] ?? '') !== 'graduation_project' || ($row['status'] ?? '') === 'closed') {
                throw new InvalidArgumentException('Chọn đợt đồ án chưa đóng.');
            }
            $result = $action();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function write(string $sql, array $params): void
    {
        $this->pdo->prepare($sql)->execute($params);
    }

    public function snapshot(int $period): array
    {
        $tables = [
            'period' => 'SELECT id,type,status,start_date,end_date FROM internship_periods WHERE id = ?',
            'eligible' => 'SELECT student_id FROM project_eligible_students WHERE period_id = ? ORDER BY student_id',
            'quotas' => 'SELECT lecturer_id,slots FROM project_supervisor_quotas WHERE period_id = ? ORDER BY lecturer_id',
            'topics' => 'SELECT t.id,t.code,t.name,t.description,t.status,t.type,t.max_students,d.supervisor_id,d.fields
                FROM topics t LEFT JOIN project_topic_details d ON d.topic_id=t.id WHERE t.period_id=? ORDER BY t.id',
            'wishes' => 'SELECT student_id,topic_id,priority,status,created_at FROM topic_wishes WHERE period_id=? ORDER BY student_id,priority',
            'fallbacks' => 'SELECT student_id,topic_id,created_at FROM project_fallbacks WHERE period_id=? ORDER BY student_id,topic_id',
            'preferences' => 'SELECT p.* FROM project_preferences p JOIN topics t ON t.id=p.topic_id WHERE t.period_id=? ORDER BY p.topic_id,p.student_id',
            'assignments' => 'SELECT a.id,a.student_id,a.topic_id,a.lecturer_id,a.status,a.assignment_method,a.matched_wish_priority,
                l.assignment_id AS locked, r.lecturer_id AS reviewer,
                EXISTS(SELECT 1 FROM internship_logs x WHERE x.assignment_id=a.id) AS has_logs,
                EXISTS(SELECT 1 FROM internship_reports x WHERE x.assignment_id=a.id) AS has_reports
                FROM topic_assignments a LEFT JOIN project_assignment_locks l ON l.assignment_id=a.id
                LEFT JOIN assignment_reviewers r ON r.assignment_id=a.id WHERE a.period_id=? ORDER BY a.student_id',
        ];
        $snapshot = [];
        $lock = $this->pdo->inTransaction() ? ' FOR UPDATE' : '';
        foreach ($tables as $key => $sql) {
            $snapshot[$key] = $this->rows($sql . $lock, [$period]);
        }
        $snapshot['users'] = $this->rows("SELECT u.id,u.username,u.full_name,u.status,r.name AS role
            FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
            WHERE r.name IN ('student','lecturer') ORDER BY u.id,r.name" . $lock);
        $snapshot['profiles'] = $this->rows('SELECT user_id,kind,fields FROM project_profiles ORDER BY user_id,kind' . $lock);
        return $snapshot;
    }

    public static function labels(string $value): array
    {
        $parts = preg_split('/[,;\r\n]+/u', mb_strtolower($value, 'UTF-8')) ?: [];
        $parts = array_values(array_unique(array_filter(array_map('trim', $parts), static fn(string $part): bool => $part !== '')));
        sort($parts, SORT_STRING);
        return $parts;
    }

    public static function similarity(array $student, array $topic, array $lecturer, array $record): array
    {
        $matches = [];
        $score = 0;
        $components = [
            [30, 'lĩnh vực', $student['fields'] ?? [], $topic['fields'] ?? []],
            [25, 'kỹ năng', $student['skills'] ?? [], $topic['skills'] ?? []],
            [20, 'công nghệ', $student['technology'] ?? [], $topic['technology'] ?? []],
            [15, 'từ khóa và hướng nghiên cứu', array_merge($student['keywords'] ?? [], $student['research'] ?? []),
                array_merge($topic['keywords'] ?? [], preg_split('/[^\pL\pN]+/u', mb_strtolower($record['description'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [])],
            [5, 'chuyên môn giảng viên', $student['fields'] ?? [], $lecturer['fields'] ?? []],
        ];
        foreach ($components as [$weight, $label, $left, $right]) {
            $common = array_intersect($left, $right);
            $union = array_unique(array_merge($left, $right));
            if ($common) {
                $score += intdiv($weight * count(array_unique($common)), count($union));
                $matches[] = $label . ': ' . implode(', ', array_slice(array_unique($common), 0, 5));
            }
        }
        if (!empty($student['preferred_lecturer']) && (int)$student['preferred_lecturer'] === (int)($record['supervisor_id'] ?? 0)) {
            $score += 5;
            $matches[] = 'Giảng viên mong muốn';
        }
        return [$score, $matches];
    }

    public static function inputs(array $s): array
    {
        $users = ['student' => [], 'lecturer' => []];
        foreach ($s['users'] as $row) {
            if ((int)$row['status'] === 1) {
                $users[$row['role']][(int)$row['id']] = $row;
            }
        }
        $profiles = [];
        foreach ($s['profiles'] as $row) {
            $profiles[$row['kind']][(int)$row['user_id']] = json_decode($row['fields'], true, 512, JSON_THROW_ON_ERROR);
        }
        $quota = array_map('intval', array_column($s['quotas'], 'slots', 'lecturer_id'));
        $eligible = array_map('intval', array_column($s['eligible'], 'student_id'));
        $topics = [];
        foreach ($s['topics'] as $row) {
            $lecturer = (int)$row['supervisor_id'];
            if ($row['status'] === 'approved' && $row['type'] === 'graduation_project' && isset($users['lecturer'][$lecturer])) {
                $row['metadata'] = json_decode($row['fields'], true, 512, JSON_THROW_ON_ERROR);
                $topics[(int)$row['id']] = $row;
            }
        }
        $fixed = [];
        $cancelled = [];
        $topicRemaining = array_map('intval', array_column($topics, 'max_students', 'id'));
        $remaining = $quota;
        foreach ($s['assignments'] as $row) {
            $student = (int)$row['student_id'];
            if ($row['status'] === 'cancelled') {
                if ($row['has_logs'] || $row['has_reports'] || $row['reviewer'] || $row['locked']) {
                    $cancelled[$student] = true;
                }
                continue;
            }
            if ($row['status'] === 'published' || $row['locked'] || $row['reviewer'] || $row['has_logs'] || $row['has_reports']) {
                $fixed[$student] = $row;
                $topic = (int)$row['topic_id'];
                $lecturer = (int)$row['lecturer_id'];
                $topicRemaining[$topic] = ($topicRemaining[$topic] ?? 0) - 1;
                $remaining[$lecturer] = ($remaining[$lecturer] ?? 0) - 1;
            }
        }
        $profile = $profiles['student'] ?? [];
        $selection = $registered = [];
        $timestamps = [];
        foreach (array_merge($s['fallbacks'], $s['wishes']) as $row) {
            $timestamps[$row['student_id']][$row['topic_id']] = $row['created_at'];
        }
        $timeOrder = array_values(array_unique(array_column(array_merge($s['fallbacks'], $s['wishes']), 'created_at')));
        sort($timeOrder, SORT_STRING);
        $timeRank = array_flip($timeOrder);
        $preferences = [];
        foreach ($s['preferences'] as $row) {
            $preferences[$row['student_id']][$row['topic_id']] = $row;
        }
        foreach ($s['wishes'] as $row) {
            $registered[(int)$row['student_id']] = true;
            if ($row['status'] !== 'rejected') {
                $selection[$row['student_id']][$row['topic_id']] = (int)$row['priority'];
            }
        }
        foreach ($s['fallbacks'] as $row) {
            $selection[$row['student_id']][$row['topic_id']] ??= 0;
        }
        $students = $eligible;
        usort($students, static fn(int $a, int $b): int =>
            [($users['student'][$a]['username'] ?? ''), $a] <=> [($users['student'][$b]['username'] ?? ''), $b]);
        $topicOrder = array_keys($topics);
        usort($topicOrder, static fn(int $a, int $b): int => [$topics[$a]['code'], $a] <=> [$topics[$b]['code'], $b]);
        $topicRank = array_flip($topicOrder);
        $options = $details = $reasons = [];
        $supervisors = [];
        foreach ($topics as $id => $topic) {
            $lecturer = (int)$topic['supervisor_id'];
            if (isset($quota[$lecturer])) {
                $supervisors[$lecturer]['capacity'] = max(0, $remaining[$lecturer]);
                $supervisors[$lecturer]['topics'][] = $id;
            }
        }
        foreach ($students as $studentOrder => $student) {
            if (!isset($users['student'][$student]) || isset($cancelled[$student])) {
                $reasons[$student] = 'Tài khoản không hoạt động hoặc phân công đã hủy có lịch sử cần giữ.';
                continue;
            }
            foreach ($selection[$student] ?? [] as $id => $priority) {
                if (!isset($topics[$id])) {
                    continue;
                }
                $topic = $topics[$id];
                $lecturer = (int)$topic['supervisor_id'];
                $review = $preferences[$student][$id] ?? [];
                if (!isset($quota[$lecturer]) || (int)($review['lecturer_id'] ?? 0) !== $lecturer
                    || !in_array($review['decision'] ?? '', ['accepted','low','confirmed'], true)
                    || array_diff($topic['metadata']['requirements'] ?? [], $profile[$student]['skills'] ?? [])) {
                    continue;
                }
                [$score] = self::similarity($profile[$student] ?? [], $topic['metadata'], $profiles['lecturer'][$lecturer] ?? [], $topic);
                $rank = (int)$review['preference_rank'] ?: 10001;
                if ($review['decision'] === 'low') {
                    $rank += 10002;
                }
                $submittedAt = $timestamps[$student][$id] ?? null;
                $options[$student][(int)$id] = [
                    (int)($priority === 0), (int)($priority !== 1), (int)($priority !== 2), (int)($priority !== 3),
                    $priority === 0 ? 100 - $score : 0, $rank, $timeRank[$submittedAt ?? ''] ?? count($timeOrder),
                    $studentOrder + $topicRank[$id],
                ];
                $details[$student][(int)$id] = ['topic_id' => (int)$id, 'lecturer_id' => $lecturer, 'priority' => $priority];
            }
            if (isset($fixed[$student])) {
                unset($options[$student]);
                continue;
            }
            $reasons[$student] = isset($options[$student]) ? 'Thiếu suất trong nhóm lựa chọn hợp lệ.' :
                (isset($selection[$student]) ? 'Thiếu xác nhận, điều kiện phù hợp hoặc chỉ tiêu giảng viên.' : 'Chưa đăng ký nguyện vọng hoặc phương án dự phòng.');
        }
        return compact('users','profiles','eligible','topics','quota','remaining','topicRemaining','registered',
            'fixed','supervisors','options','details','reasons','preferences');
    }

    public function run(int $period, int $actor): int
    {
        return $this->transaction($period, function () use ($period, $actor): int {
            $s = $this->snapshot($period);
            $input = self::inputs($s);
            $rows = [];
            $missing = array_diff_key($input['reasons'], $input['fixed']);
            $stats = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
            foreach ((new MinCostMaxFlow())->solve($input['topicRemaining'], $input['supervisors'], $input['options']) as $student => $topic) {
                $rows[$student] = $input['details'][$student][$topic];
                unset($missing[$student]);
                $stats[$rows[$student]['priority']]++;
            }
            $this->write('INSERT INTO project_matching_runs (period_id,created_by,snapshot_hash,result) VALUES (?,?,?,?)', [
                $period, $actor, self::hash($s), json_encode(compact('rows','missing','stats'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            return (int)$this->pdo->lastInsertId();
        });
    }

    public function transition(int $period, int $runId, string $action, int $actor): void
    {
        $this->transaction($period, function () use ($period, $runId, $action, $actor): void {
            $run = $this->rows('SELECT * FROM project_matching_runs WHERE period_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$period])[0] ?? [];
            $s = $this->snapshot($period);
            $expected = $action === 'approve' ? 'preview' : 'approved';
            if ((int)($run['id'] ?? 0) !== $runId || ($run['state'] ?? '') !== $expected
                || !hash_equals($run['snapshot_hash'], self::hash($s))) {
                throw new InvalidArgumentException('Phương án không còn hiệu lực. Hãy mô phỏng lại.');
            }
            $input = self::inputs($s);
            if (min([0, ...$input['remaining'], ...$input['topicRemaining']]) < 0) {
                throw new InvalidArgumentException('Kết quả giữ lại vượt chỉ tiêu hoặc chưa có cấu hình. Cần rà soát trước khi duyệt.');
            }

            foreach ($input['fixed'] as $student => $row) {
                if ($row['status'] === 'draft' && (int)($input['details'][$student][(int)$row['topic_id']]['lecturer_id'] ?? 0) !== (int)$row['lecturer_id']) {
                    throw new InvalidArgumentException('Phân công cố định không còn hợp lệ. Hãy rà soát dữ liệu hoặc mở khóa bản nháp.');
                }
            }

            if ($action === 'approve') {
                $result = json_decode($run['result'], true, 512, JSON_THROW_ON_ERROR);
                foreach ($s['assignments'] as $row) {
                    if ($row['status'] === 'draft' && !isset($input['fixed'][(int)$row['student_id']])) {
                        $this->write("UPDATE topic_assignments SET status='cancelled' WHERE id=?", [(int)$row['id']]);
                    }
                }
                foreach ($result['rows'] as $student => $row) {
                    $this->saveDraft($period, (int)$student, $row, $actor, 'auto');
                }
                $this->write("UPDATE project_matching_runs SET state='approved',snapshot_hash=? WHERE id=?", [
                    self::hash($this->snapshot($period)), $runId,
                ]);
                return;
            }

            $this->write("UPDATE topic_assignments SET status='published' WHERE period_id=? AND status='draft'", [$period]);
            $this->write("UPDATE project_matching_runs SET state='published' WHERE id=?", [$runId]);
        });
    }

    public function saveDraft(int $period, int $student, array $row, int $actor, string $method): void
    {
        $this->write("INSERT INTO topic_assignments (period_id,student_id,topic_id,lecturer_id,matched_wish_priority,assignment_method,status,assigned_by,notes)
            VALUES (?,?,?,?,?,?,'draft',?,?)
            ON DUPLICATE KEY UPDATE topic_id=VALUES(topic_id), lecturer_id=VALUES(lecturer_id), matched_wish_priority=VALUES(matched_wish_priority),
                assignment_method=VALUES(assignment_method),status=VALUES(status),assigned_by=VALUES(assigned_by),notes=VALUES(notes)",
            [$period, $student, $row['topic_id'], $row['lecturer_id'], $row['priority'] ?: null, $method, $actor,
            $row['priority'] ? 'Nguyện vọng ' . $row['priority'] . ' đã xác nhận.' : 'Phương án dự phòng do sinh viên xác nhận.']);
    }

    private static function hash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
