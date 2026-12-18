<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\TopicAssignment;
use InvalidArgumentException;
use PDO;
use Throwable;

final class ProjectMatchingService
{
    /** Hạng của lựa chọn giảng viên chưa đánh giá/chưa xếp hạng: sau mọi lựa chọn được xếp hạng, trước lựa chọn ưu tiên thấp. */
    public const NEUTRAL_RANK = 10001;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function transaction(int $period, callable $action): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $row = $this->rows('SELECT type, status FROM internship_periods WHERE id = ? FOR UPDATE', [$period])[0] ?? [];
            if (($row['type'] ?? '') !== 'graduation_project') {
                throw new InvalidArgumentException('Chọn đợt đồ án chưa đóng.');
            }
            if (($row['status'] ?? '') === 'closed') throw new InvalidArgumentException('Đợt đã kết thúc.');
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
            'period' => 'SELECT id,type,status,start_date,end_date,schedule FROM internship_periods WHERE id = ?',
            'eligible' => 'SELECT student_id FROM project_eligible_students WHERE period_id = ? ORDER BY student_id',
            'quotas' => 'SELECT lecturer_id,slots FROM project_supervisor_quotas WHERE period_id = ? ORDER BY lecturer_id',
            'topics' => 'SELECT t.id,t.code,t.name,t.description,t.status,t.type,t.max_students,d.supervisor_id,d.fields
                FROM topics t LEFT JOIN project_topic_details d ON d.topic_id=t.id WHERE t.period_id=? ORDER BY t.id',
            'wishes' => 'SELECT student_id,topic_id,priority,status,created_at FROM topic_wishes WHERE period_id=? ORDER BY student_id,priority',
            'fallbacks' => 'SELECT student_id,topic_id,created_at FROM project_fallbacks WHERE period_id=? ORDER BY student_id,topic_id',
            'preferences' => 'SELECT p.* FROM project_preferences p JOIN topics t ON t.id=p.topic_id WHERE t.period_id=? ORDER BY p.topic_id,p.student_id',
            'assignments' => 'SELECT a.id,a.student_id,a.topic_id,a.lecturer_id,a.status,a.assignment_method,a.matched_wish_priority,
                l.assignment_id AS locked, r.lecturer_id AS reviewer,
                ' . TopicAssignment::historyCondition($this->pdo, 'a') . ' AS has_history
                FROM topic_assignments a LEFT JOIN project_assignment_locks l ON l.assignment_id=a.id
                LEFT JOIN assignment_reviewers r ON r.assignment_id=a.id WHERE a.period_id=? ORDER BY a.student_id',
        ];
        $snapshot = [];
        $lock = $this->pdo->inTransaction() ? ' FOR UPDATE' : '';
        foreach ($tables as $key => $sql) {
            $snapshot[$key] = $this->rows($sql . $lock, [$period]);
        }
        // Danh sách người dùng và hồ sơ đọc đầy đủ để hiển thị, nhưng chỉ khóa các dòng liên quan đến đợt.
        // Người ngoài đợt sửa hồ sơ không làm phương án mất hiệu lực và không bị chặn chờ khóa.
        $snapshot['users'] = $this->rows("SELECT u.id,u.username,u.full_name,u.status,r.name AS role
            FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
            WHERE r.name IN ('student','lecturer') ORDER BY u.id,r.name");
        $snapshot['profiles'] = $this->rows('SELECT user_id,kind,fields FROM project_profiles ORDER BY user_id,kind');
        $related = self::relatedUsers($snapshot);
        if ($lock !== '' && $related) {
            $marks = implode(',', array_fill(0, count($related), '?'));
            $this->rows("SELECT id FROM users WHERE id IN ($marks) ORDER BY id FOR UPDATE", $related);
            $this->rows("SELECT user_id FROM project_profiles WHERE user_id IN ($marks) ORDER BY user_id,kind FOR UPDATE", $related);
            // Đọc lại sau khi khóa để dữ liệu liên quan là bản mới nhất.
            $fresh = $this->rows("SELECT u.id,u.username,u.full_name,u.status,r.name AS role
                FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
                WHERE r.name IN ('student','lecturer') AND u.id IN ($marks) ORDER BY u.id,r.name", $related);
            $freshProfiles = $this->rows("SELECT user_id,kind,fields FROM project_profiles WHERE user_id IN ($marks) ORDER BY user_id,kind", $related);
            $keep = array_flip($related);
            $snapshot['users'] = array_merge(array_filter($snapshot['users'], static fn(array $r): bool => !isset($keep[(int)$r['id']])), $fresh);
            $snapshot['profiles'] = array_merge(array_filter($snapshot['profiles'], static fn(array $r): bool => !isset($keep[(int)$r['user_id']])), $freshProfiles);
            usort($snapshot['users'], static fn(array $a, array $b): int => [(int)$a['id'], $a['role']] <=> [(int)$b['id'], $b['role']]);
            usort($snapshot['profiles'], static fn(array $a, array $b): int => [(int)$a['user_id'], $a['kind']] <=> [(int)$b['user_id'], $b['kind']]);
        }
        // Sinh viên có tên trong danh sách nhưng nay không còn đủ điều kiện (chưa có ngoại lệ) hoặc bị khóa:
        // không đăng ký và không được phân công mới; phân công/nguyện vọng đã có vẫn giữ nguyên.
        $snapshot['blocked'] = array_map(static fn(int $id): array => ['student_id' => $id], \App\Models\PeriodEligibility::blockedIds($period));
        return $snapshot;
    }

    /**
     * Người dùng liên quan đến đợt: sinh viên đủ điều kiện, đã đăng ký, có phân công; giảng viên hướng dẫn,
     * có chỉ tiêu, đã xét duyệt nguyện vọng hoặc có phân công.
     * @return int[]
     */
    public static function relatedUsers(array $snapshot): array
    {
        $ids = [];
        foreach ($snapshot['eligible'] as $row) {
            $ids[(int)$row['student_id']] = true;
        }
        foreach ($snapshot['quotas'] as $row) {
            $ids[(int)$row['lecturer_id']] = true;
        }
        foreach ($snapshot['topics'] as $row) {
            if ($row['supervisor_id'] !== null) {
                $ids[(int)$row['supervisor_id']] = true;
            }
        }
        foreach (array_merge($snapshot['wishes'], $snapshot['fallbacks']) as $row) {
            $ids[(int)$row['student_id']] = true;
        }
        foreach ($snapshot['preferences'] as $row) {
            $ids[(int)$row['student_id']] = true;
            $ids[(int)$row['lecturer_id']] = true;
        }
        foreach ($snapshot['assignments'] as $row) {
            $ids[(int)$row['student_id']] = true;
            $ids[(int)$row['lecturer_id']] = true;
            if ($row['reviewer'] !== null) {
                $ids[(int)$row['reviewer']] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids);
        return $ids;
    }

    /**
     * Tiêu chí phân xử đồng hạng: băm tất định (CRC32) của đợt, sinh viên, đề tài. Cùng dữ liệu luôn cho cùng kết quả,
     * không thiên vị mã sinh viên thấp, người đăng ký sớm hay điểm cao; kiểm chứng lại được từ ba mã định danh.
     */
    public static function tieBreak(int $period, int $student, int $topic): int
    {
        return crc32($period . ':' . $student . ':' . $topic) % 1000;
    }

    /**
     * Tách danh sách nhãn (lĩnh vực, kỹ năng...) do người dùng nhập.
     * Giữ nguyên cách viết gốc (chỉ chuẩn hóa Unicode NFC và khoảng trắng); bỏ nhãn trùng không phân biệt hoa thường.
     */
    public static function labels(string $value): array
    {
        $parts = preg_split('/[,;\r\n]+/u', self::nfc($value)) ?: [];
        $labels = [];
        foreach ($parts as $part) {
            $part = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $part) ?? '');
            $key = self::labelKey($part);
            if ($key !== '' && !isset($labels[$key])) {
                $labels[$key] = $part;
            }
        }
        ksort($labels, SORT_STRING);
        return array_values($labels);
    }

    /**
     * Khóa so khớp của một nhãn: NFC, gộp khoảng trắng (kể cả khoảng trắng không ngắt), chữ thường.
     * Không bỏ dấu tiếng Việt và không gộp các từ khác nhau (ví dụ "C" và "C#", "Java" và "JavaScript").
     */
    public static function labelKey(string $label): string
    {
        static $cache = [];
        if (!isset($cache[$label])) {
            if (count($cache) > 50000) {
                $cache = [];
            }
            $cache[$label] = mb_strtolower(trim(preg_replace('/[\s\p{Z}]+/u', ' ', self::nfc($label)) ?? ''), 'UTF-8');
        }
        return $cache[$label];
    }

    /** @return string[] khóa so khớp duy nhất của danh sách nhãn */
    public static function labelKeys(array $labels): array
    {
        $keys = [];
        foreach ($labels as $label) {
            if (is_string($label) && ($key = self::labelKey($label)) !== '') {
                $keys[$key] = $key;
            }
        }
        return array_values($keys);
    }

    private static function nfc(string $value): string
    {
        return class_exists(\Normalizer::class) ? (\Normalizer::normalize($value, \Normalizer::FORM_C) ?: $value) : $value;
    }

    /**
     * Độ tương đồng Jaccard giữa hai nhóm nhãn (đã chuẩn hóa bằng labelKeys).
     * Dùng chung cho gợi ý đề tài, gợi ý giảng viên hướng dẫn và gợi ý giảng viên phản biện.
     * @return array{0:string[],1:int} [các nhãn chung, số phần tử của hợp]
     */
    public static function jaccardParts(array $left, array $right): array
    {
        $left = self::labelKeys($left);
        $right = self::labelKeys($right);
        return [array_values(array_intersect($left, $right)), count(array_unique(array_merge($left, $right)))];
    }

    /** Hệ số Jaccard trong [0,1]; 0 khi cả hai nhóm rỗng. */
    public static function jaccard(array $left, array $right): float
    {
        [$common, $union] = self::jaccardParts($left, $right);
        return $union === 0 ? 0.0 : count($common) / $union;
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
                array_merge($topic['keywords'] ?? [], preg_split('/[^\pL\pM\pN]+/u', self::nfc((string)($record['description'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [])],
            [5, 'chuyên môn giảng viên', $student['fields'] ?? [], $lecturer['fields'] ?? []],
        ];
        foreach ($components as [$weight, $label, $left, $right]) {
            [$common, $unionSize] = self::jaccardParts($left, $right);
            if ($common) {
                $score += intdiv($weight * count($common), $unionSize);
                $matches[] = $label . ': ' . implode(', ', array_slice($common, 0, 5));
            }
        }
        if (!empty($student['preferred_lecturer']) && (int)$student['preferred_lecturer'] === (int)($record['supervisor_id'] ?? 0)) {
            $score += 5;
            $matches[] = 'Giảng viên mong muốn';
        }
        return [$score, $matches];
    }

    /** Giảng viên được chọn cho đợt: cùng danh mục đề tài đã duyệt và có chỉ tiêu hướng dẫn. */
    public static function preferredLecturers(array $s): array
    {
        $period = $s['period'][0] ?? [];
        if (($period['type'] ?? '') !== 'graduation_project') return [];
        $quota = array_map('intval', array_column($s['quotas'], 'slots', 'lecturer_id'));
        $active = [];
        foreach ($s['users'] as $user) {
            if ($user['role'] === 'lecturer' && (int)$user['status'] === 1) $active[(int)$user['id']] = $user;
        }
        $lecturers = [];
        foreach ($s['topics'] as $topic) {
            $id = (int)$topic['supervisor_id'];
            if ($topic['status'] === 'approved' && $topic['type'] === $period['type']
                && (int)$topic['max_students'] > 0 && ($quota[$id] ?? 0) > 0 && isset($active[$id])) {
                $lecturers[$id] = $active[$id];
            }
        }
        $collator = class_exists(\Collator::class) ? new \Collator('vi_VN') : null;
        $key = static function (string $name): string {
            $parts = preg_split('/\s+/u', trim($name));
            return mb_strtolower(end($parts) . ' ' . $name, 'UTF-8');
        };
        uasort($lecturers, static function (array $a, array $b) use ($collator, $key): int {
            $left = $key($a['full_name']); $right = $key($b['full_name']);
            return ($collator ? $collator->compare($left, $right) : strcmp($left, $right)) ?: ((int)$a['id'] <=> (int)$b['id']);
        });
        return $lecturers;
    }

    /** Không sửa JSON gốc: giá trị chung cũ chỉ có hiệu lực khi hợp lệ trong đợt đang xét. */
    public static function preferredLecturerState(array $profile, int $period, array $lecturers): array
    {
        $byPeriod = is_array($profile['preferred_lecturers_by_period'] ?? null) ? $profile['preferred_lecturers_by_period'] : [];
        $specific = $period > 0 && array_key_exists((string)$period, $byPeriod);
        $raw = $specific ? $byPeriod[(string)$period] : ($profile['preferred_lecturer'] ?? 0);
        $id = filter_var($raw, FILTER_VALIDATE_INT);
        $valid = $period > 0 && $id !== false && $id > 0 && isset($lecturers[$id]);
        return ['selected' => $valid ? $id : 0, 'invalid' => $period > 0 && !empty($raw) && !$valid,
            'legacy' => !$specific && !empty($profile['preferred_lecturer']), 'specific' => $specific];
    }

    public static function canEditPreferredLecturer(array $s, array $input, int $student): bool
    {
        return self::registrationBlockReason($s, $input, $student) === null;
    }

    /** Cùng một lý do cho giao diện, lưu nguyện vọng và lựa chọn GV; không khóa việc sắp lại 3 NV. */
    public static function registrationBlockReason(array $s, array $input, int $student): ?string
    {
        $timeReason = \App\Models\TopicWish::registrationTimeReason($s['period'][0] ?? null);
        if ($timeReason !== null) return $timeReason;
        if (isset($input['blocked'][$student])) {
            return \App\Models\PeriodEligibility::blockedReason((int)($s['period'][0]['id'] ?? 0), $student)
                ?? 'Bạn không còn đủ điều kiện để đăng ký mới trong đợt này.';
        }
        if (!isset($input['users']['student'][$student]) || !in_array($student, $input['eligible'], true)) {
            return 'Bạn chưa có tên trong danh sách sinh viên đủ điều kiện tham gia đợt này.';
        }
        if (isset($input['protected'][$student])) return 'Bạn đã được phân công đề tài hoặc phân công đã có lịch sử được bảo vệ nên không thể sửa nguyện vọng.';
        if (($input['status'][$student] ?? '') === 'cancelled') return 'Phân công đã hủy có lịch sử cần được giữ nguyên; vui lòng liên hệ Trưởng bộ môn.';
        return null;
    }

    /**
     * @param bool $releaseManual true khi trưởng bộ môn đã chọn và xác nhận đưa các bản nháp thủ công
     *                            chưa khóa vào tái tối ưu. Mặc định giữ nguyên bản nháp thủ công.
     */
    public static function inputs(array $s, bool $releaseManual = false): array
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
        $blocked = array_fill_keys(array_map('intval', array_column($s['blocked'] ?? [], 'student_id')), true);
        $eligible = array_values(array_filter(array_map('intval', array_column($s['eligible'], 'student_id')),
            static fn(int $id): bool => !isset($blocked[$id])));
        $topics = [];
        foreach ($s['topics'] as $row) {
            $lecturer = (int)$row['supervisor_id'];
            if ($row['status'] === 'approved' && $row['type'] === 'graduation_project' && isset($users['lecturer'][$lecturer])) {
                $row['metadata'] = json_decode($row['fields'], true, 512, JSON_THROW_ON_ERROR);
                $topics[(int)$row['id']] = $row;
            }
        }
        $fixed = [];
        $protected = [];
        $manual = [];
        $cancelled = [];
        $topicRemaining = array_map('intval', array_column($topics, 'max_students', 'id'));
        $remaining = $quota;
        foreach ($s['assignments'] as $row) {
            $student = (int)$row['student_id'];
            if ($row['status'] === 'cancelled') {
                if ($row['has_history'] || $row['reviewer'] || $row['locked']) {
                    $cancelled[$student] = true;
                }
                continue;
            }
            $isProtected = $row['status'] === 'published' || $row['locked'] || $row['reviewer'] || $row['has_history'];
            $isManual = !$isProtected && $row['assignment_method'] === 'manual';
            if ($isProtected) {
                $protected[$student] = true;
            }
            if ($isManual) {
                $manual[$student] = $row;
            }
            if ($isProtected || ($isManual && !$releaseManual)) {
                $fixed[$student] = $row;
                $topic = (int)$row['topic_id'];
                $lecturer = (int)$row['lecturer_id'];
                $topicRemaining[$topic] = ($topicRemaining[$topic] ?? 0) - 1;
                $remaining[$lecturer] = ($remaining[$lecturer] ?? 0) - 1;
            }
        }
        $preferredLecturers = self::preferredLecturers($s);
        foreach ($profiles['student'] ?? [] as $id => $studentProfile) {
            $state = self::preferredLecturerState($studentProfile, (int)($s['period'][0]['id'] ?? 0), $preferredLecturers);
            $profiles['student'][$id]['preferred_lecturer'] = $state['selected'];
        }
        $profile = $profiles['student'] ?? [];
        $selection = $registered = [];
        $preferences = [];
        foreach ($s['preferences'] as $row) {
            $preferences[$row['student_id']][$row['topic_id']] = $row;
        }
        $codes = $status = [];
        foreach ($s['wishes'] as $row) {
            $registered[(int)$row['student_id']] = true;
            if ($row['status'] !== 'rejected') {
                $selection[$row['student_id']][$row['topic_id']] = (int)$row['priority'];
            } else {
                $codes[(int)$row['student_id']][(int)$row['topic_id']] = 'rejected';
            }
        }
        $rawTopics = array_column($s['topics'], null, 'id');
        foreach ($s['fallbacks'] as $row) {
            $selection[$row['student_id']][$row['topic_id']] ??= 0;
        }
        $students = $eligible;
        usort($students, static fn(int $a, int $b): int =>
            [($users['student'][$a]['username'] ?? ''), $a] <=> [($users['student'][$b]['username'] ?? ''), $b]);
        $periodId = (int)($s['period'][0]['id'] ?? 0);
        $options = $details = $reasons = [];
        $supervisors = [];
        foreach ($topics as $id => $topic) {
            $lecturer = (int)$topic['supervisor_id'];
            if (isset($quota[$lecturer])) {
                $supervisors[$lecturer]['capacity'] = max(0, $remaining[$lecturer]);
                $supervisors[$lecturer]['topics'][] = $id;
                // Cân bằng tải: giảng viên đã giữ (chỉ tiêu - còn lại) sinh viên; mỗi sinh viên thêm tốn chi phí lồi theo tỷ lệ chỉ tiêu.
                $supervisors[$lecturer]['load'] = ['base' => max(0, $quota[$lecturer] - $remaining[$lecturer]), 'quota' => $quota[$lecturer]];
            }
        }
        foreach ($students as $student) {
            if (!isset($users['student'][$student]) || isset($cancelled[$student])) {
                $reasons[$student] = 'Tài khoản không hoạt động hoặc phân công đã hủy có lịch sử cần giữ.';
                $status[$student] = isset($users['student'][$student]) ? 'cancelled' : 'inactive';
                continue;
            }
            foreach ($selection[$student] ?? [] as $id => $priority) {
                if (!isset($topics[$id])) {
                    $raw = $rawTopics[$id] ?? null;
                    $codes[$student][(int)$id] = $raw && $raw['status'] === 'approved' && $raw['type'] === 'graduation_project' ? 'no_supervisor' : 'no_suitable';
                    continue;
                }
                $topic = $topics[$id];
                $lecturer = (int)$topic['supervisor_id'];
                // Chưa đánh giá (không có bản ghi, hoặc bản ghi của giảng viên cũ) ≠ từ chối chính thức:
                // chưa đánh giá vẫn là cạnh hợp lệ với hạng trung lập; chỉ từ chối chính thức mới loại cạnh.
                $review = $preferences[$student][$id] ?? [];
                if ((int)($review['lecturer_id'] ?? 0) !== $lecturer) {
                    $review = [];
                }
                $code = null;
                if (!isset($quota[$lecturer])) {
                    $code = 'no_quota';
                } elseif (($review['decision'] ?? '') === 'rejected') {
                    $code = 'rejected';
                } elseif (array_diff(self::labelKeys($topic['metadata']['requirements'] ?? []),
                    self::labelKeys(array_merge($profile[$student]['skills'] ?? [], $profile[$student]['technology'] ?? [])))) {
                    $code = 'requirement';
                }
                if ($code !== null) {
                    $codes[$student][(int)$id] = $code;
                    continue;
                }
                [$score, $why] = self::similarity($profile[$student] ?? [], $topic['metadata'], $profiles['lecturer'][$lecturer] ?? [], $topic);
                $rank = (int)($review['preference_rank'] ?? 0) ?: self::NEUTRAL_RANK;
                if (($review['decision'] ?? '') === 'low') {
                    $rank += self::NEUTRAL_RANK + 2;
                }
                // Véc-tơ chi phí so sánh từ điển: dự phòng · NV1 · NV2 · NV3 · độ phù hợp (mọi lựa chọn) ·
                // nguyện vọng của giảng viên · tải hướng dẫn (đặt ở cạnh giảng viên → đích) · đồng hạng.
                // Đồng hạng dùng băm tất định theo (đợt, sinh viên, đề tài): không dựa vào thời điểm đăng ký, mã sinh viên hay điểm.
                $options[$student][(int)$id] = [
                    (int)($priority === 0), (int)($priority !== 1), (int)($priority !== 2), (int)($priority !== 3),
                    max(0, 100 - $score), $rank, 0, self::tieBreak($periodId, $student, (int)$id),
                ];
                $details[$student][(int)$id] = ['topic_id' => (int)$id, 'lecturer_id' => $lecturer, 'priority' => $priority,
                    'score' => $score, 'why' => $why, 'reviewed' => $review !== [] && ($review['decision'] ?? '') !== 'pending'];
            }
            if (isset($fixed[$student])) {
                unset($options[$student]);
                continue;
            }
            $reasons[$student] = isset($options[$student]) ? 'Thiếu suất trong nhóm lựa chọn hợp lệ.' :
                (isset($codes[$student]) ? implode('; ', array_unique(array_map(static fn(string $c): string => AssignmentDiagnostics::LABELS[$c],
                    $codes[$student]))) . '.' : 'Chưa đăng ký nguyện vọng hoặc phương án dự phòng.');
        }
        return compact('users','profiles','eligible','blocked','topics','quota','remaining','topicRemaining','registered','selection','codes','status',
            'fixed','protected','manual','releaseManual','supervisors','options','details','reasons','preferences');
    }

    /**
     * Mô phỏng phương án. $releaseManual chỉ được bật khi trưởng bộ môn đã chọn và xác nhận
     * đưa bản nháp thủ công chưa khóa vào tái tối ưu; lựa chọn được lưu cùng bản chạy.
     */
    public function run(int $period, int $actor, bool $releaseManual = false): int
    {
        return $this->transaction($period, function () use ($period, $actor, $releaseManual): int {
            $s = $this->snapshot($period);
            $input = self::inputs($s, $releaseManual);
            $rows = [];
            $missing = array_diff_key($input['reasons'], $input['fixed']);
            $stats = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
            foreach ((new MinCostMaxFlow())->solve($input['topicRemaining'], $input['supervisors'], $input['options']) as $student => $topic) {
                $rows[$student] = $input['details'][$student][$topic];
                unset($missing[$student]);
                $stats[$rows[$student]['priority']]++;
            }
            $changes = self::changes($s['assignments'], $input['fixed'], $rows);
            $diagnostics = self::diagnose($input, array_map(static fn(array $r): int => (int)$r['topic_id'], $rows));
            $diagnosis = $diagnostics['diagnosis'];
            $bottleneck = $diagnostics['bottleneck'];
            $suggestions = $diagnostics['suggestions'];
            foreach ($diagnosis as $student => $d) {
                $missing[$student] = $d['primary']['label'] . ($d['related'] ? ' (liên quan: ' . implode('; ', array_column($d['related'], 'label')) . ')' : '');
            }
            $previous = $this->rows('SELECT id, result FROM project_matching_runs WHERE period_id=? ORDER BY id DESC LIMIT 1', [$period])[0] ?? null;
            $compare = null;
            if ($previous) {
                $old = json_decode($previous['result'], true, 512, JSON_THROW_ON_ERROR);
                $oldRows = array_map(static fn(array $r): int => (int)$r['topic_id'], $old['rows'] ?? []);
                $newRows = array_map(static fn(array $r): int => (int)$r['topic_id'], $rows);
                $compare = ['previous_run' => (int)$previous['id'], 'before' => count($oldRows), 'after' => count($newRows),
                    'added' => array_keys(array_diff_key($newRows, $oldRows)), 'removed' => array_keys(array_diff_key($oldRows, $newRows)),
                    'moved' => array_keys(array_filter($newRows, static fn(int $t, int $st): bool => isset($oldRows[$st]) && $oldRows[$st] !== $t, ARRAY_FILTER_USE_BOTH))];
            }
            $release_manual = $releaseManual;
            $this->write('INSERT INTO project_matching_runs (period_id,created_by,snapshot_hash,result) VALUES (?,?,?,?)', [
                $period, $actor, self::hash($s),
                json_encode(compact('rows','missing','stats','changes','release_manual','diagnosis','bottleneck','suggestions','compare'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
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
                throw new InvalidArgumentException('Phương án không còn hiệu lực. Hãy tạo lại phương án.');
            }
            $result = json_decode($run['result'], true, 512, JSON_THROW_ON_ERROR);
            $input = self::inputs($s, (bool)($result['release_manual'] ?? false));
            if (min([0, ...$input['remaining'], ...$input['topicRemaining']]) < 0) {
                throw new InvalidArgumentException('Kết quả giữ lại vượt chỉ tiêu hoặc chưa có cấu hình. Cần rà soát trước khi duyệt.');
            }

            $exceptions = $this->exceptionIds($period);
            foreach ($input['fixed'] as $student => $row) {
                if ($row['status'] === 'draft' && isset($exceptions[(int)$row['id']])) {
                    // Phân công ngoại lệ: không dựa trên nguyện vọng; kiểm tra lại đề tài và GVHD hiện hành.
                    if ((int)($input['topics'][(int)$row['topic_id']]['supervisor_id'] ?? 0) !== (int)$row['lecturer_id']) {
                        throw new InvalidArgumentException('Phân công ngoại lệ không còn khớp đề tài/giảng viên hướng dẫn. Hãy rà soát lại.');
                    }
                    continue;
                }
                if ($row['status'] === 'draft' && (int)($input['details'][$student][(int)$row['topic_id']]['lecturer_id'] ?? 0) !== (int)$row['lecturer_id']) {
                    throw new InvalidArgumentException('Phân công cố định không còn hợp lệ. Hãy rà soát dữ liệu hoặc mở khóa bản nháp.');
                }
            }

            if ($action === 'approve') {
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

    /**
     * Phân loại nguyên nhân chưa phân công, điểm nghẽn (lát cắt cực tiểu) và gợi ý đề tài còn suất.
     * @param array<int,int> $match studentId => topicId
     */
    public static function diagnose(array $input, array $match): array
    {
        $analysis = AssignmentDiagnostics::analyze($input['topicRemaining'], $input['supervisors'], $input['options'], $match);
        $diagnosis = [];
        foreach (array_diff_key($input['reasons'], $input['fixed'], $match) as $student => $_) {
            $diagnosis[$student] = AssignmentDiagnostics::classify($input['status'][$student] ?? null,
                isset($input['selection'][$student]) || isset($input['codes'][$student]), $input['codes'][$student] ?? [],
                array_keys($input['options'][$student] ?? []), $analysis);
        }
        $topicNames = array_map(static fn(array $t): string => $t['name'], $input['topics']);
        $lecturerNames = array_map(static fn(array $u): string => $u['full_name'], $input['users']['lecturer']);
        $bottleneck = ['exact' => $analysis['exact'],
            'proposals' => AssignmentDiagnostics::proposals($analysis, $input['options'], $topicNames, $lecturerNames)];

        // Gợi ý: đề tài còn suất (cả đề tài và giảng viên), đạt điều kiện bắt buộc, giảng viên chưa từ chối sinh viên.
        $suggestions = [];
        foreach ($diagnosis as $student => $d) {
            if (in_array($d['primary']['code'], ['inactive', 'cancelled'], true)) {
                continue;
            }
            $list = [];
            foreach ($input['topics'] as $id => $topic) {
                $lecturer = (int)$topic['supervisor_id'];
                $review = $input['preferences'][$student][$id] ?? [];
                if (($analysis['topic_free'][$id] ?? 0) <= 0 || ($analysis['lecturer_free'][$lecturer] ?? 0) <= 0
                    || ($review['decision'] ?? '') === 'rejected'
                    || array_diff(self::labelKeys($topic['metadata']['requirements'] ?? []), self::labelKeys(array_merge(
                        $input['profiles']['student'][$student]['skills'] ?? [], $input['profiles']['student'][$student]['technology'] ?? [])))) {
                    continue;
                }
                [$score, $why] = self::similarity($input['profiles']['student'][$student] ?? [], $topic['metadata'],
                    $input['profiles']['lecturer'][$lecturer] ?? [], $topic);
                $list[] = ['topic_id' => (int)$id, 'lecturer_id' => $lecturer, 'score' => $score, 'why' => $why,
                    'in_choices' => isset($input['selection'][$student][$id])];
            }
            usort($list, static fn(array $a, array $b): int => [$b['score'], $a['topic_id']] <=> [$a['score'], $b['topic_id']]);
            $suggestions[$student] = array_slice($list, 0, 3);
        }
        return compact('diagnosis', 'bottleneck', 'suggestions');
    }

    /**
     * Danh sách thay đổi so với phân công hiện có (để trưởng bộ môn xem trước khi duyệt).
     * Mỗi phần tử: student_id => ['before' => ?{topic_id,status,method}, 'after' => ?{topic_id,priority}].
     */
    public static function changes(array $assignments, array $fixed, array $rows): array
    {
        $before = [];
        foreach ($assignments as $row) {
            if ($row['status'] === 'draft' && !isset($fixed[(int)$row['student_id']])) {
                $before[(int)$row['student_id']] = ['topic_id' => (int)$row['topic_id'], 'status' => $row['status'], 'method' => $row['assignment_method']];
            }
        }
        $changes = [];
        foreach ($before + array_fill_keys(array_keys($rows), null) as $student => $_) {
            $old = $before[$student] ?? null;
            $new = isset($rows[$student]) ? ['topic_id' => (int)$rows[$student]['topic_id'], 'priority' => $rows[$student]['priority']] : null;
            if (($old['topic_id'] ?? null) !== ($new['topic_id'] ?? null) || ($old !== null && $old['method'] === 'manual')) {
                $changes[$student] = ['before' => $old, 'after' => $new];
            }
        }
        ksort($changes);
        return $changes;
    }

    public function saveDraft(int $period, int $student, array $row, int $actor, string $method, ?string $note = null): void
    {
        $this->write("INSERT INTO topic_assignments (period_id,student_id,topic_id,lecturer_id,matched_wish_priority,assignment_method,status,assigned_by,notes)
            VALUES (?,?,?,?,?,?,'draft',?,?)
            ON DUPLICATE KEY UPDATE topic_id=VALUES(topic_id), lecturer_id=VALUES(lecturer_id), matched_wish_priority=VALUES(matched_wish_priority),
                assignment_method=VALUES(assignment_method),status=VALUES(status),assigned_by=VALUES(assigned_by),notes=VALUES(notes)",
            [$period, $student, $row['topic_id'], $row['lecturer_id'], $row['priority'] ?: null, $method, $actor,
            $note ?? ($row['priority'] ? 'Nguyện vọng ' . $row['priority'] . ' đã xác nhận.' : 'Phương án dự phòng do sinh viên xác nhận.')]);
    }

    /** Bảng phân công ngoại lệ đã được tạo (database/01_schema.sql) hay chưa. */
    public function topicSlotRequestsReady(): bool
    {
        return TopicAssignment::tableExists($this->pdo, 'project_topic_slot_requests');
    }

    /** Đề xuất số sinh viên theo đề tài của đợt: [topic_id => requested_slots]. Chỉ để hiển thị, không dùng khi phân công. */
    public function topicSlotRequests(int $period): array
    {
        if (!$this->topicSlotRequestsReady()) {
            return [];
        }
        return array_map('intval', array_column(
            $this->rows('SELECT topic_id,requested_slots FROM project_topic_slot_requests WHERE period_id=?', [$period]),
            'requested_slots', 'topic_id'
        ));
    }

    public function exceptionsReady(): bool
    {
        return TopicAssignment::tableExists($this->pdo, 'assignment_exceptions');
    }

    /** Id các phân công ngoại lệ (không hủy) của đợt: [assignment_id => true]. */
    public function exceptionIds(int $period): array
    {
        if (!$this->exceptionsReady()) {
            return [];
        }
        $rows = $this->rows("SELECT x.assignment_id FROM assignment_exceptions x
            JOIN topic_assignments a ON a.id = x.assignment_id WHERE a.period_id = ? AND a.status <> 'cancelled'", [$period]);
        return array_fill_keys(array_map('intval', array_column($rows, 'assignment_id')), true);
    }

    /**
     * Phân công ngoại lệ cho sinh viên đủ điều kiện nhưng không có cặp nguyện vọng/dự phòng hợp lệ.
     * Kiểm tra: sinh viên trong danh sách đủ điều kiện, chưa có phân công cố định (đã công bố/khóa/lịch sử),
     * không còn lựa chọn hợp lệ; đề tài đồ án đã duyệt của đợt; giảng viên là GVHD của đề tài, đang hoạt động,
     * có chỉ tiêu; còn suất đề tài và chỉ tiêu giảng viên sau khi trừ các bản nháp khác. Bản nháp được khóa
     * để không bị tái tối ưu; không tạo nguyện vọng thay sinh viên.
     */
    public function assignException(array $s, array $input, int $period, int $student, int $topic, int $lecturer, string $reason, int $actor): int
    {
        if (!$this->exceptionsReady()) {
            throw new InvalidArgumentException('Chưa cài đặt bảng phân công ngoại lệ (chạy database/migrations/upgrade_database.php).');
        }
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('Lý do phân công ngoại lệ phải từ 10 đến 255 ký tự.');
        }
        if (isset($input['blocked'][$student])) {
            throw new InvalidArgumentException('Sinh viên không còn đủ điều kiện theo dữ liệu học vụ hiện tại (hoặc tài khoản bị khóa); Trưởng bộ môn cần xác nhận ngoại lệ có lý do trước khi phân công.');
        }
        if (!in_array($student, $input['eligible'], true) || !isset($input['users']['student'][$student])) {
            throw new InvalidArgumentException('Sinh viên không thuộc danh sách đủ điều kiện hoặc không còn hoạt động.');
        }
        if (isset($input['protected'][$student])) {
            throw new InvalidArgumentException('Sinh viên đã có phân công được công bố, khóa hoặc có lịch sử. Không thể phân công trùng.');
        }
        if (!empty($input['details'][$student])) {
            throw new InvalidArgumentException('Sinh viên còn nguyện vọng hoặc phương án dự phòng hợp lệ. Hãy dùng điều chỉnh thủ công thông thường.');
        }
        $info = $input['topics'][$topic] ?? null;
        if ($info === null) {
            throw new InvalidArgumentException('Đề tài không phải đề tài đồ án đã duyệt của đợt hoặc chưa có giảng viên hướng dẫn hoạt động.');
        }
        if ((int)$info['supervisor_id'] !== $lecturer || !isset($input['users']['lecturer'][$lecturer])) {
            throw new InvalidArgumentException('Giảng viên phải là giảng viên hướng dẫn đang hoạt động của đề tài đã chọn.');
        }
        if (!isset($input['quota'][$lecturer])) {
            throw new InvalidArgumentException('Giảng viên chưa được cấu hình chỉ tiêu chính thức trong đợt.');
        }
        $topicLeft = $input['topicRemaining'];
        $lecturerLeft = $input['remaining'];
        if (isset($input['fixed'][$student])) {
            // Điều chỉnh lại bản nháp thủ công của chính sinh viên: trả lại suất đang giữ.
            $own = $input['fixed'][$student];
            $topicLeft[(int)$own['topic_id']] = ($topicLeft[(int)$own['topic_id']] ?? 0) + 1;
            $lecturerLeft[(int)$own['lecturer_id']] = ($lecturerLeft[(int)$own['lecturer_id']] ?? 0) + 1;
        }
        foreach ($s['assignments'] as $existing) {
            $other = (int)$existing['student_id'];
            if ($other === $student || isset($input['fixed'][$other]) || $existing['status'] !== 'draft') {
                continue;
            }
            $topicLeft[(int)$existing['topic_id']] = ($topicLeft[(int)$existing['topic_id']] ?? 0) - 1;
            $lecturerLeft[(int)$existing['lecturer_id']] = ($lecturerLeft[(int)$existing['lecturer_id']] ?? 0) - 1;
        }
        if (($topicLeft[$topic] ?? 0) <= 0) {
            throw new InvalidArgumentException('Đề tài đã hết suất.');
        }
        if (($lecturerLeft[$lecturer] ?? 0) <= 0) {
            throw new InvalidArgumentException('Giảng viên đã hết chỉ tiêu hướng dẫn trong đợt.');
        }
        $this->saveDraft($period, $student, ['topic_id' => $topic, 'lecturer_id' => $lecturer, 'priority' => 0], $actor, 'manual',
            mb_substr('Phân công ngoại lệ: ' . $reason, 0, 255));
        $id = (int)($this->rows('SELECT id FROM topic_assignments WHERE period_id=? AND student_id=?', [$period, $student])[0]['id'] ?? 0);
        $this->write('INSERT INTO assignment_exceptions (assignment_id, reason, created_by) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE reason=VALUES(reason), created_by=VALUES(created_by), created_at=NOW()', [$id, $reason, $actor]);
        $this->write('INSERT INTO project_assignment_locks VALUES (?) ON DUPLICATE KEY UPDATE assignment_id=VALUES(assignment_id)', [$id]);
        return $id;
    }

    /** Băm dữ liệu của đợt; chỉ tính người dùng và hồ sơ liên quan đến đợt. */
    public static function hash(array $snapshot): string
    {
        $keep = array_flip(self::relatedUsers($snapshot));
        $snapshot['users'] = array_values(array_filter($snapshot['users'], static fn(array $r): bool => isset($keep[(int)$r['id']])));
        $snapshot['profiles'] = array_values(array_filter($snapshot['profiles'], static fn(array $r): bool => isset($keep[(int)$r['user_id']])));
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
