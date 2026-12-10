<?php

namespace App\Services;

/**
 * Chẩn đoán sau khi chạy MinCostMaxFlow (dùng chung cho đợt thực tập và đồ án).
 *
 * - Phân loại nguyên nhân chưa phân công: một nguyên nhân chính và các nguyên nhân liên quan.
 * - Tìm điểm nghẽn bằng lát cắt cực tiểu trên đồ thị dư dựng lại từ kết quả của bộ giải
 *   (không chạy bộ giải thứ hai). Số liệu "chính xác" do thuật toán xác định; mục "đề xuất" cần trưởng bộ môn xem xét.
 *
 * Đồ thị: nguồn → sinh viên (1) → đề tài (1) → giảng viên (chỉ tiêu đề tài) → đích (chỉ tiêu giảng viên).
 */
final class AssignmentDiagnostics
{
    public const LABELS = [
        'inactive'        => 'Tài khoản không hoạt động',
        'cancelled'       => 'Phân công trước đó đã hủy, cần trưởng bộ môn xử lý',
        'not_eligible'    => 'Chưa thuộc danh sách đủ điều kiện',
        'not_registered'  => 'Chưa đăng ký nguyện vọng',
        'all_rejected'    => 'Toàn bộ nguyện vọng bị từ chối',
        'rejected'        => 'Nguyện vọng bị từ chối',
        'requirement'     => 'Không đạt điều kiện bắt buộc của đề tài',
        'incomplete'      => 'Dữ liệu chưa đầy đủ',
        'pending'         => 'Dữ liệu chưa đầy đủ: chờ giảng viên xác nhận nguyện vọng',
        'no_quota'        => 'Dữ liệu chưa đầy đủ: giảng viên chưa được cấp chỉ tiêu',
        'no_supervisor'   => 'Dữ liệu chưa đầy đủ: đề tài chưa có giảng viên hướng dẫn hợp lệ',
        'no_suitable'     => 'Không có đề tài hợp lệ trong lựa chọn',
        'enterprise_full' => 'Doanh nghiệp hoặc vị trí ngừng tiếp nhận',
        'topic_full'      => 'Đề tài đã hết chỉ tiêu',
        'lecturer_full'   => 'Giảng viên đã hết chỉ tiêu',
        'conflict'        => 'Xung đột do phân bố nguyện vọng (vẫn còn suất ở đề tài khác)',
        'shortage'        => 'Tổng chỉ tiêu còn lại không đủ',
        'other'           => 'Nguyên nhân khác',
    ];

    /** Thứ tự ưu tiên khi chọn nguyên nhân chính trong các lựa chọn bị loại trước khi giải. */
    private const STATIC_ORDER = ['requirement', 'no_quota', 'no_supervisor', 'pending', 'incomplete', 'enterprise_full', 'no_suitable', 'rejected', 'other'];

    /**
     * Tính mức sử dụng, phần còn trống và lát cắt cực tiểu.
     *
     * @param array<int,int> $topicCap     topicId => chỉ tiêu còn lại đưa vào bộ giải
     * @param array<int,array{capacity:int,topics:int[]}> $supervisors
     * @param array<int,array<int,mixed>> $options studentId => topicId => chi phí
     * @param array<int,int> $match        studentId => topicId (kết quả bộ giải)
     */
    public static function analyze(array $topicCap, array $supervisors, array $options, array $match): array
    {
        $owner = [];
        $lecturerCap = [];
        foreach ($supervisors as $lecturer => $row) {
            $lecturerCap[$lecturer] = max(0, (int)$row['capacity']);
            foreach ($row['topics'] as $topic) {
                $owner[(int)$topic] = (int)$lecturer;
            }
        }
        $topicUsed = $lecturerUsed = [];
        $byTopic = [];
        foreach ($match as $student => $topic) {
            $topicUsed[$topic] = ($topicUsed[$topic] ?? 0) + 1;
            $lecturerUsed[$owner[$topic]] = ($lecturerUsed[$owner[$topic]] ?? 0) + 1;
            $byTopic[$topic][] = $student;
        }
        $topicFree = $lecturerFree = [];
        foreach ($topicCap as $topic => $cap) {
            $topicFree[$topic] = max(0, (int)$cap - ($topicUsed[$topic] ?? 0));
        }
        foreach ($lecturerCap as $lecturer => $cap) {
            $lecturerFree[$lecturer] = max(0, $cap - ($lecturerUsed[$lecturer] ?? 0));
        }
        // Sức chứa còn thực sự dùng được của mỗi giảng viên (bị chặn bởi cả chỉ tiêu đề tài và chỉ tiêu giảng viên).
        $usableFree = 0;
        foreach ($lecturerCap as $lecturer => $_) {
            $sum = 0;
            foreach ($supervisors[$lecturer]['topics'] as $topic) {
                $sum += $topicFree[(int)$topic] ?? 0;
            }
            $usableFree += min($sum, $lecturerFree[$lecturer]);
        }

        // BFS trên đồ thị dư từ nguồn; ghi nhận thành phần liên thông qua các bước duyệt.
        $parent = [];
        $find = function (string $x) use (&$parent, &$find): string {
            if (!isset($parent[$x])) {
                $parent[$x] = $x;
            }
            return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };
        $union = function (string $a, string $b) use (&$parent, $find): void {
            $parent[$find($a)] = $find($b);
        };
        $seen = [];
        $queue = [];
        foreach ($options as $student => $choices) {
            if ($choices && !isset($match[$student])) {
                $seen['s' . $student] = true;
                $queue[] = 's' . $student;
                $find('s' . $student);
            }
        }
        $topicsOfLecturer = [];
        foreach ($owner as $topic => $lecturer) {
            $topicsOfLecturer[$lecturer][] = $topic;
        }
        while ($queue) {
            $node = array_shift($queue);
            $id = (int)substr($node, 1);
            $next = [];
            if ($node[0] === 's') {
                foreach ($options[$id] ?? [] as $topic => $_) {
                    if (isset($topicCap[$topic]) && ($match[$id] ?? null) !== $topic) {
                        $next[] = 't' . $topic;
                    }
                }
            } elseif ($node[0] === 't') {
                foreach ($byTopic[$id] ?? [] as $student) {
                    $next[] = 's' . $student; // cạnh ngược của luồng sinh viên → đề tài
                }
                if (($topicFree[$id] ?? 0) > 0 && isset($owner[$id])) {
                    $next[] = 'l' . $owner[$id];
                }
            } else {
                foreach ($topicsOfLecturer[$id] ?? [] as $topic) {
                    if (($topicUsed[$topic] ?? 0) > 0) {
                        $next[] = 't' . $topic; // cạnh ngược của luồng đề tài → giảng viên
                    }
                }
            }
            foreach ($next as $to) {
                $union($node, $to);
                if (!isset($seen[$to])) {
                    $seen[$to] = true;
                    $queue[] = $to;
                }
            }
        }

        // Gom nhóm theo thành phần liên thông; cạnh cắt = đề tài đầy (đề tài ∈ R, GV ∉ R) hoặc GV đầy (GV ∈ R).
        $groups = [];
        foreach (array_keys($seen) as $node) {
            $root = $find($node);
            $groups[$root] ??= ['students' => [], 'unassigned' => [], 'topics' => [], 'full_topics' => [], 'full_lecturers' => []];
            $id = (int)substr($node, 1);
            if ($node[0] === 's') {
                $groups[$root]['students'][] = $id;
                if (!isset($match[$id])) {
                    $groups[$root]['unassigned'][] = $id;
                }
            } elseif ($node[0] === 't') {
                $groups[$root]['topics'][] = $id;
                if (($topicFree[$id] ?? 0) === 0) {
                    $groups[$root]['full_topics'][] = $id;
                }
            } else {
                $groups[$root]['full_lecturers'][] = $id;
            }
        }
        $groups = array_values(array_filter($groups, static fn(array $g): bool => $g['unassigned'] !== []));
        foreach ($groups as &$group) {
            foreach (['students', 'unassigned', 'topics', 'full_topics', 'full_lecturers'] as $key) {
                sort($group[$key]);
            }
            // Số suất tối thiểu cần thêm trên các cạnh cắt của nhóm để xếp hết nhóm (chính xác theo định lý luồng cực đại – lát cắt cực tiểu).
            $group['deficit'] = count($group['unassigned']);
        }
        unset($group);
        usort($groups, static fn(array $a, array $b): int => [$b['deficit'], $a['students']] <=> [$a['deficit'], $b['students']]);

        $demand = count(array_filter($options));
        return [
            'topic_free' => $topicFree,
            'lecturer_free' => $lecturerFree,
            'owner' => $owner,
            'usable_free' => $usableFree,
            'exact' => [
                'students_with_valid_choice' => $demand,
                'max_assignable' => count($match),
                'deficit' => $demand - count($match),
                'free_seats_total' => $usableFree,
            ],
            'groups' => $groups,
        ];
    }

    /**
     * Nguyên nhân chính và các nguyên nhân liên quan của một sinh viên chưa được phân công.
     *
     * @param string|null $status   'inactive' | 'cancelled' | 'not_eligible' | null
     * @param bool $registered      đã có nguyện vọng hoặc dự phòng
     * @param array<int,string> $staticCodes topicId => mã loại trước khi giải (rejected, requirement, incomplete, ...)
     * @param int[] $validTopics    các đề tài là cạnh hợp lệ của sinh viên
     */
    public static function classify(?string $status, bool $registered, array $staticCodes, array $validTopics, array $analysis): array
    {
        $related = [];
        if ($status !== null) {
            $primary = $status;
        } elseif (!$registered) {
            $primary = 'not_registered';
        } elseif (!$validTopics) {
            $codes = array_values($staticCodes);
            if ($codes && count(array_unique($codes)) === 1 && $codes[0] === 'rejected') {
                $primary = 'all_rejected';
            } else {
                $count = array_count_values($codes);
                $primary = 'other';
                foreach (self::STATIC_ORDER as $code) {
                    if (isset($count[$code])) {
                        $primary = $code;
                        break;
                    }
                }
            }
        } else {
            $blocks = [];
            foreach ($validTopics as $topic) {
                $lecturer = $analysis['owner'][$topic] ?? null;
                $blocks[] = ($analysis['topic_free'][$topic] ?? 0) === 0 ? 'topic_full'
                    : (($analysis['lecturer_free'][$lecturer] ?? 0) === 0 ? 'lecturer_full' : 'other');
            }
            $unique = array_values(array_unique($blocks));
            $primary = count($unique) === 1 ? $unique[0] : 'conflict';
            $related = $unique;
            $related[] = $analysis['usable_free'] > 0 ? 'conflict' : 'shortage';
        }
        foreach ($staticCodes as $code) {
            $related[] = $code;
        }
        $related = array_values(array_diff(array_unique($related), [$primary]));
        return [
            'primary' => ['code' => $primary, 'label' => self::LABELS[$primary]],
            'related' => array_map(static fn(string $c): array => ['code' => $c, 'label' => self::LABELS[$c] ?? $c], $related),
        ];
    }

    /**
     * Đề xuất cho trưởng bộ môn (cần xem xét, không tự áp dụng).
     *
     * @param array<int,string> $topicNames  topicId => tên
     * @param array<int,string> $lecturerNames lecturerId => tên
     * @param array<int,int> $choiceCount studentId => số lựa chọn hợp lệ
     */
    public static function proposals(array $analysis, array $options, array $topicNames, array $lecturerNames, array $choiceCount = []): array
    {
        $out = [];
        foreach ($analysis['groups'] as $i => $group) {
            $demand = [];
            foreach ($group['unassigned'] as $student) {
                foreach ($options[$student] ?? [] as $topic => $_) {
                    $demand[$topic] = ($demand[$topic] ?? 0) + 1;
                }
            }
            arsort($demand);
            $seats = [];
            foreach ($demand as $topic => $count) {
                $lecturer = $analysis['owner'][$topic] ?? null;
                $seats[] = [
                    'topic_id' => $topic,
                    'topic' => $topicNames[$topic] ?? ('#' . $topic),
                    'lecturer' => $lecturerNames[$lecturer] ?? ('#' . $lecturer),
                    'waiting' => $count,
                    'topic_full' => ($analysis['topic_free'][$topic] ?? 0) === 0,
                    'lecturer_full' => ($analysis['lecturer_free'][$lecturer] ?? 0) === 0,
                ];
            }
            $out['groups'][] = [
                'deficit' => $group['deficit'],
                'students' => count($group['students']),
                'full_topics' => array_map(static fn(int $t): string => $topicNames[$t] ?? ('#' . $t), $group['full_topics']),
                'full_lecturers' => array_map(static fn(int $l): string => $lecturerNames[$l] ?? ('#' . $l), $group['full_lecturers']),
                'seats' => array_slice($seats, 0, 5),
            ];
        }
        $spare = [];
        foreach ($analysis['lecturer_free'] as $lecturer => $free) {
            $topicRoom = 0;
            foreach (array_keys($analysis['owner'], $lecturer, true) as $topic) {
                $topicRoom += $analysis['topic_free'][$topic] ?? 0;
            }
            if ($free > 0) {
                $spare[] = ['lecturer' => $lecturerNames[$lecturer] ?? ('#' . $lecturer), 'free' => $free, 'open_topic_seats' => $topicRoom];
            }
        }
        usort($spare, static fn(array $a, array $b): int => $b['free'] <=> $a['free']);
        $out['spare_lecturers'] = $spare;
        $few = [];
        foreach ($analysis['groups'] as $group) {
            foreach ($group['unassigned'] as $student) {
                if (($choiceCount[$student] ?? count($options[$student] ?? [])) <= 1) {
                    $few[] = $student;
                }
            }
        }
        $out['few_choice_students'] = $few;
        return $out;
    }
}
