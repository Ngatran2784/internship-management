<?php
declare(strict_types=1);

/**
 * Kiểm chứng phân công đồ án bằng Min-Cost Max-Flow trên dữ liệu tổng hợp (không cần CSDL):
 *  - Bộ dữ liệu 20/50/100/200/500 sinh viên × các kịch bản: đủ/thiếu chỉ tiêu, cạnh tranh cao, sinh viên học lực thấp
 *    (thiếu kỹ năng), nguyện vọng hai chiều, giảng viên chưa đánh giá, sinh viên không có nguyện vọng hợp lệ,
 *    phân công cố định (đã công bố), chạy lại.
 *  - Chỉ số: tỷ lệ phân công, NV1/NV2/NV3/dự phòng, độ phù hợp trung bình, số nguyện vọng hai chiều được đáp ứng,
 *    cân bằng tải (độ lệch chuẩn tỷ lệ sử dụng chỉ tiêu), số vi phạm ràng buộc, thời gian.
 *  - So sánh trước/sau trên CÙNG dữ liệu: tiêu chí cũ (độ phù hợp chỉ tính cho phương án dự phòng, phân xử theo
 *    thời điểm đăng ký, không cân bằng tải) và tiêu chí hiện hành.
 *  - Đối chiếu với vét cạn độc lập trên dữ liệu nhỏ (bộ giải vét cạn chỉ dùng để kiểm chứng).
 *  - 20 trường hợp đặc biệt (mục 4.5).
 * Dùng chung đúng đường ống của hệ thống: ProjectMatchingService::inputs() → MinCostMaxFlow::solve().
 *   & C:/xampp/php/php.exe tests/test_mcmf_scenarios.php [--json tmp/mcmf_scenarios.json]
 */

use App\Services\MinCostMaxFlow;
use App\Services\ProjectMatchingService as PMS;

spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

$failed = 0;
$passed = 0;
$expect = static function (bool $ok, string $label) use (&$failed, &$passed): void {
    $ok ? $passed++ : $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};

const PERIOD = 9001;
const FIELDS = ['trí tuệ nhân tạo', 'phát triển web', 'ứng dụng di động', 'an toàn thông tin', 'dữ liệu lớn', 'mạng máy tính',
    'hệ thống nhúng', 'thị giác máy tính'];
const SKILLS = ['python', 'php', 'java', 'kotlin', 'sql', 'linux', 'c++', 'react', 'docker', 'pytorch'];

/**
 * Sinh ảnh chụp dữ liệu đợt đồ án (đúng cấu trúc ProjectMatchingService::snapshot()).
 * $o: quota (tổng chỉ tiêu / số SV), compete (0..1: tỷ lệ SV dồn vào 20% đề tài), weak (tỷ lệ SV thiếu kỹ năng),
 *     requirement (tỷ lệ đề tài có điều kiện bắt buộc), review (tỷ lệ cặp được GV đánh giá), reject (tỷ lệ từ chối trong số đã đánh giá),
 *     nowish (tỷ lệ SV không đăng ký), fixed (tỷ lệ SV đã có phân công công bố), seed.
 */
function dataset(int $n, array $o = []): array
{
    $o += ['quota' => 1.2, 'compete' => 0.0, 'weak' => 0.0, 'requirement' => 0.0, 'review' => 0.0, 'reject' => 0.0,
        'nowish' => 0.0, 'fixed' => 0.0, 'seed' => 7, 'fallback' => 0.3];
    mt_srand($o['seed'] + $n);
    $lecturers = max(2, intdiv($n, 6));
    $topicsPerLecturer = 3;
    $totalSlots = (int)ceil($n * $o['quota']);
    $s = ['period' => [['id' => PERIOD, 'type' => 'graduation_project', 'status' => 'active', 'schedule' => null]],
        'users' => [], 'profiles' => [], 'quotas' => [], 'topics' => [], 'wishes' => [], 'fallbacks' => [], 'preferences' => [],
        'assignments' => [], 'eligible' => [], 'blocked' => []];
    $pick = static function (array $pool, int $k): array {
        $keys = (array)array_rand($pool, $k);
        return array_values(array_map(static fn($key) => $pool[$key], $keys));
    };
    $topicIds = [];
    for ($l = 1; $l <= $lecturers; $l++) {
        $lid = 100000 + $l;
        $s['users'][] = ['id' => $lid, 'username' => sprintf('gv%04d', $l), 'full_name' => "Giảng viên $l", 'status' => 1, 'role' => 'lecturer'];
        $s['profiles'][] = ['user_id' => $lid, 'kind' => 'lecturer', 'fields' => json_encode(['fields' => $pick(FIELDS, 2)], JSON_UNESCAPED_UNICODE)];
        $slots = intdiv($totalSlots, $lecturers) + ($l <= $totalSlots % $lecturers ? 1 : 0);
        $s['quotas'][] = ['lecturer_id' => $lid, 'slots' => $slots];
        for ($t = 1; $t <= $topicsPerLecturer; $t++) {
            $tid = 200000 + $l * 10 + $t;
            $topicIds[] = $tid;
            $meta = ['fields' => $pick(FIELDS, 2), 'skills' => $pick(SKILLS, 2), 'technology' => $pick(SKILLS, 1), 'keywords' => [],
                'requirements' => mt_rand() / mt_getrandmax() < $o['requirement'] ? $pick(SKILLS, 1) : []];
            $s['topics'][] = ['id' => $tid, 'code' => "DT$tid", 'name' => "Đề tài $tid", 'description' => implode(' ', $meta['fields']),
                'status' => 'approved', 'type' => 'graduation_project', 'max_students' => max(1, (int)ceil($slots / $topicsPerLecturer) + mt_rand(0, 1)),
                'supervisor_id' => $lid, 'fields' => json_encode($meta, JSON_UNESCAPED_UNICODE)];
        }
    }
    $hot = array_slice($topicIds, 0, max(1, intdiv(count($topicIds), 5)));
    for ($i = 1; $i <= $n; $i++) {
        $sid = $i;
        $s['users'][] = ['id' => $sid, 'username' => sprintf('sv%05d', $i), 'full_name' => "Sinh viên $i", 'status' => 1, 'role' => 'student'];
        $s['eligible'][] = ['student_id' => $sid];
        $weak = mt_rand() / mt_getrandmax() < $o['weak'];
        $s['profiles'][] = ['user_id' => $sid, 'kind' => 'student', 'fields' => json_encode(['fields' => $pick(FIELDS, 2),
            'skills' => $weak ? [] : $pick(SKILLS, 4), 'technology' => $weak ? [] : $pick(SKILLS, 2)], JSON_UNESCAPED_UNICODE)];
        if (mt_rand() / mt_getrandmax() < $o['nowish']) {
            continue;
        }
        $pool = mt_rand() / mt_getrandmax() < $o['compete'] ? $hot : $topicIds;
        $choices = count($pool) >= 3 ? $pick($pool, 3) : $pick($topicIds, 3);
        shuffle($choices);
        foreach ($choices as $p => $tid) {
            $s['wishes'][] = ['student_id' => $sid, 'topic_id' => $tid, 'priority' => $p + 1, 'status' => 'pending',
                'created_at' => sprintf('2026-10-%02d 08:%02d:00', 1 + $i % 20, $i % 60)];
        }
        if (mt_rand() / mt_getrandmax() < $o['fallback']) {
            $s['fallbacks'][] = ['student_id' => $sid, 'topic_id' => $topicIds[array_rand($topicIds)], 'created_at' => '2026-10-21 09:00:00'];
        }
    }
    // Nguyện vọng hai chiều: GV đánh giá một phần cặp (chấp nhận có thứ hạng / ưu tiên thấp / từ chối).
    $supervisor = array_column($s['topics'], 'supervisor_id', 'id');
    $rankCounter = [];
    foreach ($s['wishes'] as $w) {
        if (mt_rand() / mt_getrandmax() >= $o['review']) {
            continue;
        }
        $lid = (int)$supervisor[$w['topic_id']];
        $r = mt_rand() / mt_getrandmax();
        $decision = $r < $o['reject'] ? 'rejected' : ($r < $o['reject'] + 0.15 ? 'low' : 'accepted');
        $rankCounter[$w['topic_id']] = ($rankCounter[$w['topic_id']] ?? 0) + 1;
        $s['preferences'][] = ['student_id' => $w['student_id'], 'topic_id' => $w['topic_id'], 'lecturer_id' => $lid, 'decision' => $decision,
            'preference_rank' => $decision === 'accepted' ? $rankCounter[$w['topic_id']] : 0];
    }
    // Phân công đã công bố (cố định): lấy NV1 của một phần sinh viên khi còn suất.
    if ($o['fixed'] > 0) {
        $used = [];
        $nv1 = [];
        foreach ($s['wishes'] as $w) {
            if ($w['priority'] === 1) {
                $nv1[$w['student_id']] = $w['topic_id'];
            }
        }
        $cap = array_column($s['topics'], 'max_students', 'id');
        $id = 1;
        foreach ($nv1 as $sid => $tid) {
            if (mt_rand() / mt_getrandmax() < $o['fixed'] && ($used[$tid] ?? 0) < $cap[$tid]) {
                $used[$tid] = ($used[$tid] ?? 0) + 1;
                $s['assignments'][] = ['id' => $id++, 'student_id' => $sid, 'topic_id' => $tid, 'lecturer_id' => $supervisor[$tid], 'status' => 'published',
                    'assignment_method' => 'manual', 'matched_wish_priority' => 1, 'locked' => null, 'reviewer' => null, 'has_history' => 0];
            }
        }
    }
    return $s;
}

/** Tiêu chí cũ (trước khi sửa): độ phù hợp chỉ cho dự phòng, phân xử theo thời điểm đăng ký, không cân bằng tải. */
function legacy(array $input, array $s): array
{
    $time = [];
    foreach ($s['wishes'] as $w) {
        $time[$w['student_id']] = min($time[$w['student_id']] ?? '9999', $w['created_at']);
    }
    $order = array_values(array_unique($time));
    sort($order);
    $rankOf = array_flip($order);
    $options = [];
    foreach ($input['options'] as $student => $choices) {
        foreach ($choices as $topic => $cost) {
            $cost[4] = $cost[0] === 1 ? $cost[4] : 0;
            $cost[6] = $rankOf[$time[$student] ?? ''] ?? count($order);
            $cost[7] = 0;
            $options[$student][$topic] = $cost;
        }
    }
    $supervisors = array_map(static function (array $sup): array {
        unset($sup['load']);
        return $sup;
    }, $input['supervisors']);
    return [$options, $supervisors];
}

/** Chạy và đo chỉ số; kiểm tra mọi ràng buộc cứng. */
function measure(array $s, bool $old = false): array
{
    $input = PMS::inputs($s);
    [$options, $supervisors] = $old ? legacy($input, $s) : [$input['options'], $input['supervisors']];
    $start = hrtime(true);
    $match = (new MinCostMaxFlow())->solve($input['topicRemaining'], $supervisors, $options);
    $ms = (hrtime(true) - $start) / 1e6;
    $candidates = count(array_diff_key(array_flip($input['eligible']), $input['fixed']));
    $prio = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
    $fit = $accepted = $violations = 0;
    $topicUse = $lecturerUse = [];
    foreach ($input['fixed'] as $row) {
        $lecturerUse[(int)$row['lecturer_id']] = ($lecturerUse[(int)$row['lecturer_id']] ?? 0) + 1;
    }
    foreach ($match as $student => $topic) {
        $d = $input['details'][$student][$topic] ?? null;
        if ($d === null || isset($input['fixed'][$student])) {
            $violations++;          // cạnh không hợp lệ hoặc ghi đè phân công cố định
            continue;
        }
        $prio[$d['priority']]++;
        $fit += $d['score'];
        $pref = $input['preferences'][$student][$topic] ?? [];
        $accepted += (int)(($pref['decision'] ?? '') === 'accepted');
        $violations += (int)(($pref['decision'] ?? '') === 'rejected');
        $topicUse[$topic] = ($topicUse[$topic] ?? 0) + 1;
        $lecturerUse[$d['lecturer_id']] = ($lecturerUse[$d['lecturer_id']] ?? 0) + 1;
    }
    foreach ($topicUse as $topic => $used) {
        $violations += (int)($used > $input['topicRemaining'][$topic]);
    }
    $util = [];
    foreach ($input['quota'] as $lecturer => $quota) {
        $violations += (int)(($lecturerUse[$lecturer] ?? 0) > $quota);
        if ($quota > 0) {
            $util[] = ($lecturerUse[$lecturer] ?? 0) / $quota;
        }
    }
    $mean = $util ? array_sum($util) / count($util) : 0;
    $sd = $util ? sqrt(array_sum(array_map(static fn(float $u): float => ($u - $mean) ** 2, $util)) / count($util)) : 0;
    $n = count($match);
    return ['candidates' => $candidates, 'assigned' => $n, 'rate' => $candidates ? round(100 * $n / $candidates, 1) : 0.0,
        'nv1' => $prio[1], 'nv2' => $prio[2], 'nv3' => $prio[3], 'fallback' => $prio[0], 'fit' => $n ? round($fit / $n, 1) : 0.0,
        'two_way' => $accepted, 'load_sd' => round($sd, 3), 'violations' => $violations, 'ms' => round($ms, 1), 'match' => $match,
        'upper_bound' => upperBound($input)];
}

/** Cận trên độc lập của số SV có thể phân công: luồng cực đại thuần (Edmonds–Karp riêng, không dùng chi phí). */
function upperBound(array $input): int
{
    $cap = [];
    $add = static function (string $a, string $b, int $c) use (&$cap): void {
        $cap[$a][$b] = ($cap[$a][$b] ?? 0) + $c;
        $cap[$b][$a] ??= 0;
    };
    foreach ($input['options'] as $student => $choices) {
        $add('S', "s$student", 1);
        foreach ($choices as $topic => $_) {
            $add("s$student", "t$topic", 1);
        }
    }
    foreach ($input['supervisors'] as $lecturer => $sup) {
        foreach ($sup['topics'] as $topic) {
            $add("t$topic", "l$lecturer", max(0, $input['topicRemaining'][$topic] ?? 0));
        }
        $add("l$lecturer", 'T', max(0, $sup['capacity']));
    }
    $flow = 0;
    while (true) {
        $parent = ['S' => null];
        $queue = ['S'];
        while ($queue && !isset($parent['T'])) {
            $u = array_shift($queue);
            foreach ($cap[$u] ?? [] as $v => $c) {
                if ($c > 0 && !array_key_exists($v, $parent)) {
                    $parent[$v] = $u;
                    $queue[] = $v;
                }
            }
        }
        if (!isset($parent['T'])) {
            return $flow;
        }
        for ($v = 'T'; $parent[$v] !== null; $v = $parent[$v]) {
            $cap[$parent[$v]][$v]--;
            $cap[$v][$parent[$v]]++;
        }
        $flow++;
    }
}

$report = ['scale' => [], 'scenarios' => [], 'edge_cases' => []];

// ===== 1. Quy mô 20–500, đủ và thiếu chỉ tiêu =====
echo "== Quy mô ==\n";
printf("%-28s %5s %5s %6s %4s %4s %4s %4s %5s %5s %6s %3s %8s\n", 'bộ dữ liệu', 'cand', 'asgn', 'tỷ lệ', 'NV1', 'NV2', 'NV3', 'DP', 'fit', '2 ch', 'σ tải', 'vp', 'ms');
$row = static function (string $label, array $m): void {
    printf("%-28s %5d %5d %5.1f%% %4d %4d %4d %4d %5.1f %5d %6.3f %3d %8.1f\n", $label, $m['candidates'], $m['assigned'], $m['rate'],
        $m['nv1'], $m['nv2'], $m['nv3'], $m['fallback'], $m['fit'], $m['two_way'], $m['load_sd'], $m['violations'], $m['ms']);
};
foreach ([20, 50, 100, 200, 500] as $n) {
    foreach (['đủ chỉ tiêu' => 1.2, 'thiếu chỉ tiêu' => 0.8] as $label => $q) {
        $s = dataset($n, ['quota' => $q, 'review' => 0.5, 'reject' => 0.1]);
        $m = measure($s);
        $row("$n SV, $label", $m);
        $expect($m['violations'] === 0, "$n SV $label: 0 vi phạm ràng buộc");
        $expect($m['assigned'] === $m['upper_bound'], "$n SV $label: số phân công = luồng cực đại độc lập ({$m['upper_bound']})");
        if ($q < 1) {
            $expect($m['assigned'] <= (int)ceil($n * $q), "$n SV $label: không vượt tổng chỉ tiêu, không ép 100%");
        }
        $again = measure($s);
        $expect($again['match'] === $m['match'], "$n SV $label: chạy lại cho cùng kết quả (tất định)");
        unset($m['match']);
        $report['scale'][] = ['n' => $n, 'case' => $label] + $m;
    }
}

// ===== 2. Kịch bản nghiệp vụ, so sánh trước/sau trên cùng dữ liệu =====
echo "\n== Kịch bản (trước = tiêu chí cũ, sau = tiêu chí hiện hành) ==\n";
$scenarios = [
    'Cạnh tranh cao' => ['compete' => 0.7, 'review' => 0.4, 'reject' => 0.1],
    'Sinh viên học lực thấp' => ['weak' => 0.35, 'requirement' => 0.4, 'review' => 0.3],
    'Nguyện vọng hai chiều' => ['review' => 0.9, 'reject' => 0.15],
    'Giảng viên chưa đánh giá' => ['review' => 0.0],
    'SV không có NV hợp lệ' => ['nowish' => 0.15, 'fallback' => 0.0, 'review' => 0.5, 'reject' => 0.3],
    'Phân công cố định' => ['fixed' => 0.3, 'review' => 0.4],
    'Thiếu chỉ tiêu + cạnh tranh' => ['quota' => 0.7, 'compete' => 0.6, 'review' => 0.5, 'reject' => 0.1],
];
foreach ($scenarios as $label => $opts) {
    $s = dataset(200, $opts);
    $before = measure($s, true);
    $after = measure($s);
    $row("$label · trước", $before);
    $row("$label · sau", $after);
    $expect($after['violations'] === 0 && $before['violations'] === 0, "$label: 0 vi phạm cả hai tiêu chí");
    $expect($after['assigned'] === $before['assigned'], "$label: cùng số SV được phân công (luồng cực đại không đổi)");
    $expect([$after['fallback'], -$after['nv1'], -$after['nv2']] <= [$before['fallback'], -$before['nv1'], -$before['nv2']],
        "$label: thứ tự NV không kém hơn (dự phòng {$before['fallback']}→{$after['fallback']}, NV1 {$before['nv1']}→{$after['nv1']})");
    if ($label === 'Phân công cố định') {
        $input = PMS::inputs($s);
        $expect(array_intersect_key($after['match'], $input['fixed']) === [], 'Phân công cố định: không SV đã công bố nào bị phân lại');
    }
    unset($before['match'], $after['match']);
    $report['scenarios'][] = ['case' => $label, 'before' => $before, 'after' => $after];
}

// ===== 3. Vét cạn độc lập trên dữ liệu nhỏ (qua đúng đường ống inputs → solve) =====
$bruteOk = true;
$trials = 60;
for ($trial = 0; $trial < $trials; $trial++) {
    $s = dataset(6, ['seed' => 1000 + $trial, 'quota' => [0.6, 0.9, 1.3][$trial % 3], 'review' => 0.6, 'reject' => 0.2, 'compete' => 0.4]);
    $input = PMS::inputs($s);
    $students = array_keys($input['options']);
    $best = null;
    $evaluate = static function (array $assign) use ($input): ?array {
        $topicUse = $lecUse = [];
        $sum = array_fill(0, 8, 0);
        foreach ($assign as $student => $topic) {
            $topicUse[$topic] = ($topicUse[$topic] ?? 0) + 1;
            if ($topicUse[$topic] > $input['topicRemaining'][$topic]) {
                return null;
            }
            $lecturer = $input['details'][$student][$topic]['lecturer_id'];
            $lecUse[$lecturer] = ($lecUse[$lecturer] ?? 0) + 1;
            if ($lecUse[$lecturer] > $input['supervisors'][$lecturer]['capacity']) {
                return null;
            }
            foreach ($input['options'][$student][$topic] as $i => $v) {
                $sum[$i] += $v;
            }
        }
        foreach ($lecUse as $lecturer => $k) {
            $load = $input['supervisors'][$lecturer]['load'];
            for ($j = 1; $j <= $k; $j++) {
                $sum[MinCostMaxFlow::LOAD_DIMENSION] += intdiv(100 * ($load['base'] + $j), max(1, $load['quota']));
            }
        }
        return array_merge([-count($assign)], $sum);
    };
    $search = static function (int $i, array $assign) use (&$search, &$best, $students, $input, $evaluate): void {
        if ($i === count($students)) {
            $value = $evaluate($assign);
            if ($value !== null && ($best === null || $value < $best)) {
                $best = $value;
            }
            return;
        }
        $search($i + 1, $assign);
        foreach ($input['options'][$students[$i]] as $topic => $_) {
            $search($i + 1, $assign + [$students[$i] => $topic]);
        }
    };
    $search(0, []);
    $actual = (new MinCostMaxFlow())->solve($input['topicRemaining'], $input['supervisors'], $input['options']);
    $bruteOk = $bruteOk && $evaluate($actual) === $best;
}
$expect($bruteOk, "Vét cạn độc lập: $trials bộ dữ liệu nhỏ, MCMF đạt đúng tối ưu từ điển (số phân công, NV, phù hợp, nguyện vọng GV, tải)");

// ===== 4. 20 trường hợp đặc biệt (mục 4.5) =====
echo "\n== 20 trường hợp đặc biệt ==\n";
$base = static function (): array {
    return ['period' => [['id' => PERIOD, 'type' => 'graduation_project', 'status' => 'active', 'schedule' => null]],
        'users' => [], 'profiles' => [], 'quotas' => [], 'topics' => [], 'wishes' => [], 'fallbacks' => [], 'preferences' => [],
        'assignments' => [], 'eligible' => [], 'blocked' => []];
};
$student = static function (array &$s, int $id, array $profile = ['skills' => ['python', 'sql']]): void {
    $s['users'][] = ['id' => $id, 'username' => sprintf('sv%03d', $id), 'full_name' => "SV $id", 'status' => 1, 'role' => 'student'];
    $s['profiles'][] = ['user_id' => $id, 'kind' => 'student', 'fields' => json_encode($profile, JSON_UNESCAPED_UNICODE)];
    $s['eligible'][] = ['student_id' => $id];
};
$lecturer = static function (array &$s, int $id, int $quota): void {
    $s['users'][] = ['id' => $id, 'username' => "gv$id", 'full_name' => "GV $id", 'status' => 1, 'role' => 'lecturer'];
    $s['quotas'][] = ['lecturer_id' => $id, 'slots' => $quota];
};
$topic = static function (array &$s, int $id, int $lec, int $max, array $meta = []): void {
    $s['topics'][] = ['id' => $id, 'code' => "T$id", 'name' => "Đề tài $id", 'description' => '', 'status' => 'approved',
        'type' => 'graduation_project', 'max_students' => $max, 'supervisor_id' => $lec, 'fields' => json_encode($meta + ['fields' => []], JSON_UNESCAPED_UNICODE)];
};
$wish = static function (array &$s, int $st, array $topics, string $at = '2026-10-01 08:00:00'): void {
    foreach (array_values($topics) as $i => $t) {
        $s['wishes'][] = ['student_id' => $st, 'topic_id' => $t, 'priority' => $i + 1, 'status' => 'pending', 'created_at' => $at];
    }
};
$pref = static function (array &$s, int $st, int $t, int $lec, string $decision, int $rank = 0): void {
    $s['preferences'][] = ['student_id' => $st, 'topic_id' => $t, 'lecturer_id' => $lec, 'decision' => $decision, 'preference_rank' => $rank];
};
$solve = static function (array $s): array {
    $input = PMS::inputs($s);
    $match = (new MinCostMaxFlow())->solve($input['topicRemaining'], $input['supervisors'], $input['options']);
    return [$match, $input, PMS::diagnose($input, $match)['diagnosis']];
};
$edge = static function (int $no, string $name, bool $ok, string $detail) use ($expect, &$report): void {
    $expect($ok, sprintf('TH%02d %s — %s', $no, $name, $detail));
    $report['edge_cases'][] = ['no' => $no, 'name' => $name, 'pass' => $ok, 'detail' => $detail];
};

// 1. Nhiều SV cùng chọn một đề tài (1 suất) → đúng 1 SV nhận, SV còn lại sang NV2.
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 1); $topic($s, 2, 900, 3);
foreach ([1, 2, 3] as $i) { $student($s, $i); $wish($s, $i, [1, 2]); }
[$m] = $solve($s);
$edge(1, 'Nhiều SV cùng chọn một đề tài', count(array_keys($m, 1)) === 1 && count($m) === 3, 'đề tài 1 suất nhận đúng 1 SV, 2 SV còn lại vào NV2');
// 2. Nhiều đề tài thuộc cùng một GV → giới hạn bởi chỉ tiêu GV.
$s = $base(); $lecturer($s, 900, 2); foreach ([1, 2, 3] as $t) { $topic($s, $t, 900, 2); }
foreach ([1, 2, 3, 4] as $i) { $student($s, $i); $wish($s, $i, [($i % 3) + 1]); }
[$m] = $solve($s);
$edge(2, 'Nhiều đề tài cùng một GV', count($m) === 2, 'GV chỉ tiêu 2, ba đề tài còn suất → chỉ 2 SV');
// 3. Nguyện vọng hai chiều: GV xếp hạng SV2 cao hơn SV1 trên cùng NV1 → SV2 nhận.
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 1); $topic($s, 2, 900, 2);
foreach ([1, 2] as $i) { $student($s, $i); $wish($s, $i, [1, 2]); }
$pref($s, 1, 1, 900, 'accepted', 2); $pref($s, 2, 1, 900, 'accepted', 1);
[$m] = $solve($s);
$edge(3, 'Nguyện vọng hai chiều', ($m[2] ?? 0) === 1 && ($m[1] ?? 0) === 2, 'GV xếp hạng 1 cho SV2 → SV2 nhận đề tài, SV1 sang NV2');
// 4. SV học lực thấp (thiếu kỹ năng ưu tiên) vẫn được phân công, không bị loại vì điểm/học lực.
$s = $base(); $lecturer($s, 900, 3); $topic($s, 1, 900, 2, ['skills' => ['pytorch', 'python']]);
$student($s, 1, ['skills' => []]); $student($s, 2, ['skills' => ['pytorch', 'python']]); $wish($s, 1, [1]); $wish($s, 2, [1]);
[$m] = $solve($s);
$edge(4, 'Sinh viên học lực thấp', isset($m[1], $m[2]), 'SV thiếu kỹ năng ưu tiên vẫn được phân công khi còn suất (không loại theo điểm)');
// 5. Đăng ký sớm/muộn không quyết định: cùng NV1, đổi thời điểm đăng ký không đổi kết quả.
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 1); $topic($s, 2, 900, 1);
$student($s, 1); $student($s, 2); $wish($s, 1, [1, 2], '2026-10-01 08:00:00'); $wish($s, 2, [1, 2], '2026-10-09 08:00:00');
[$m1] = $solve($s);
foreach ($s['wishes'] as &$w) { $w['created_at'] = $w['student_id'] === 1 ? '2026-10-09 08:00:00' : '2026-10-01 08:00:00'; } unset($w);
[$m2] = $solve($s);
$edge(5, 'Đăng ký sớm hoặc muộn', $m1 === $m2 && count($m1) === 2, 'đảo thời điểm đăng ký không đổi phương án (phân xử bằng băm tất định)');
// 6. SV chưa đăng ký nguyện vọng → không phân công, lý do "chưa đăng ký".
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 2); $student($s, 1); $student($s, 2); $wish($s, 1, [1]);
[$m, , $diag] = $solve($s);
$edge(6, 'SV chưa đăng ký nguyện vọng', !isset($m[2]) && ($diag[2]['primary']['code'] ?? '') !== '', 'không phân công, chẩn đoán: ' . ($diag[2]['primary']['label'] ?? '?'));
// 7. SV không được nguyện vọng nào (đề tài đã đầy) → có chẩn đoán và gợi ý đề tài còn suất.
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 1); $topic($s, 2, 900, 2);
$student($s, 1); $student($s, 2); $wish($s, 1, [1]); $wish($s, 2, [1]); $pref($s, 1, 1, 900, 'accepted', 1);
[$m, $in, $diag] = $solve($s);
$sugg = PMS::diagnose($in, $m)['suggestions'][2] ?? [];
$edge(7, 'SV không được NV nào', ($m[1] ?? 0) === 1 && !isset($m[2]) && ($sugg[0]['topic_id'] ?? 0) === 2, 'chẩn đoán "' . ($diag[2]['primary']['label'] ?? '?') . '", gợi ý đề tài 2 còn suất');
// 8. SV bị GV từ chối → cạnh bị loại, không phân công vào đề tài đó.
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 3); $topic($s, 2, 900, 3);
$student($s, 1); $wish($s, 1, [1, 2]); $pref($s, 1, 1, 900, 'rejected');
[$m] = $solve($s);
$edge(8, 'SV bị GV từ chối', ($m[1] ?? 0) === 2, 'không vào đề tài bị từ chối dù là NV1; nhận NV2');
// 9. GV chưa đánh giá → cạnh hợp lệ với hạng trung lập (không coi là từ chối).
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 1); $student($s, 1); $student($s, 2); $wish($s, 1, [1]); $wish($s, 2, [1]);
$pref($s, 2, 1, 900, 'accepted', 1);
[$m] = $solve($s);
$edge(9, 'GV chưa đánh giá nguyện vọng', ($m[2] ?? 0) === 1 && count($m) === 1, 'SV được GV chấp nhận ưu tiên hơn SV chưa đánh giá; chưa đánh giá không bị loại');
// 10. Thiếu kỹ năng ưu tiên nhưng đủ điều kiện bắt buộc → hợp lệ; thiếu điều kiện bắt buộc → loại.
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 2, ['skills' => ['react', 'docker'], 'requirements' => ['php']]);
$student($s, 1, ['skills' => ['php']]); $student($s, 2, ['skills' => ['react', 'docker']]); $wish($s, 1, [1]); $wish($s, 2, [1]);
[$m, $in] = $solve($s);
$edge(10, 'Thiếu kỹ năng ưu tiên, đủ điều kiện bắt buộc', isset($m[1]) && !isset($m[2]) && ($in['codes'][2][1] ?? '') === 'requirement',
    'SV có kỹ năng bắt buộc được nhận; SV thiếu kỹ năng bắt buộc bị loại cạnh (mã requirement)');
// 11. Đề tài còn suất nhưng GV hết chỉ tiêu.
$s = $base(); $lecturer($s, 900, 1); $topic($s, 1, 900, 5); $student($s, 1); $student($s, 2); $wish($s, 1, [1]); $wish($s, 2, [1]);
[$m, , $diag] = $solve($s);
$edge(11, 'Đề tài còn suất, GV hết chỉ tiêu', count($m) === 1, 'chỉ 1 SV; chẩn đoán: ' . (current($diag)['primary']['label'] ?? '?'));
// 12. GV còn chỉ tiêu nhưng đề tài hết suất.
$s = $base(); $lecturer($s, 900, 9); $topic($s, 1, 900, 1); $student($s, 1); $student($s, 2); $wish($s, 1, [1]); $wish($s, 2, [1]);
[$m, , $diag] = $solve($s);
$edge(12, 'GV còn chỉ tiêu, đề tài hết suất', count($m) === 1, 'chỉ 1 SV; chẩn đoán: ' . (current($diag)['primary']['label'] ?? '?'));
// 13. Tổng chỉ tiêu nhỏ hơn số SV → phân công đúng bằng tổng chỉ tiêu, không vượt.
$s = dataset(40, ['quota' => 0.5]);
$mm = measure($s);
$edge(13, 'Tổng chỉ tiêu nhỏ hơn số SV', $mm['assigned'] <= 20 && $mm['assigned'] === $mm['upper_bound'] && $mm['violations'] === 0,
    "40 SV, 20 chỉ tiêu → {$mm['assigned']} SV (= luồng cực đại), 0 vi phạm");
// 14. Tổng chỉ tiêu đủ nhưng phân bố NV lệch → luồng cực đại tận dụng NV2/NV3 và đường tăng luồng ngược.
$s = $base(); $lecturer($s, 900, 2); $lecturer($s, 901, 2); $topic($s, 1, 900, 2); $topic($s, 2, 901, 2);
foreach ([1, 2, 3] as $i) { $student($s, $i); $wish($s, $i, [1]); }
$student($s, 4); $wish($s, 4, [1, 2]);
[$m] = $solve($s);
$edge(14, 'Đủ chỉ tiêu, NV phân bố lệch', count($m) === 3 && ($m[4] ?? 0) === 2, 'SV4 có NV2 được chuyển sang đề tài 2 để tối đa số SV (3/4; SV thứ 3 chỉ chọn đề tài 1 đã đầy)');
// 15. Các SV cùng mức ưu tiên → kết quả tất định, không phụ thuộc thứ tự đầu vào.
$s = $base(); $lecturer($s, 900, 5); $topic($s, 1, 900, 1); foreach ([1, 2, 3] as $i) { $student($s, $i); $wish($s, $i, [1]); }
[$m1] = $solve($s);
$s['wishes'] = array_reverse($s['wishes']); $s['users'] = array_reverse($s['users']);
[$m2] = $solve($s);
$edge(15, 'Các SV cùng mức ưu tiên', $m1 === $m2 && count($m1) === 1, 'đảo thứ tự đầu vào cho cùng người được chọn (SV ' . key($m1) . ')');
// 16. SV đã được phân công thủ công (bản nháp) → giữ nguyên, chiếm chỉ tiêu.
$s = $base(); $lecturer($s, 900, 2); $topic($s, 1, 900, 2); foreach ([1, 2, 3] as $i) { $student($s, $i); $wish($s, $i, [1]); }
$s['assignments'][] = ['id' => 1, 'student_id' => 3, 'topic_id' => 1, 'lecturer_id' => 900, 'status' => 'draft', 'assignment_method' => 'manual',
    'matched_wish_priority' => null, 'locked' => null, 'reviewer' => null, 'has_history' => 0];
[$m, $in] = $solve($s);
$edge(16, 'SV đã được phân công thủ công', isset($in['fixed'][3]) && !isset($m[3]) && count($m) === 1, 'bản nháp thủ công giữ nguyên, chiếm 1 suất; còn 1 suất cho SV khác');
// 17. Phân công đã khóa hoặc đã công bố → không bị ghi đè (kể cả khi giải phóng bản nháp thủ công).
$s['assignments'][0]['status'] = 'published';
$in = PMS::inputs($s, true);
$m = (new MinCostMaxFlow())->solve($in['topicRemaining'], $in['supervisors'], $in['options']);
$edge(17, 'Phân công đã khóa hoặc công bố', isset($in['fixed'][3], $in['protected'][3]) && !isset($m[3]), 'đã công bố vẫn cố định khi chọn tái tối ưu bản nháp thủ công');
// 18. Chạy lại sau khi bổ sung chỉ tiêu/đề tài → tăng số phân công, phân công cũ không bị xáo trộn ngoài cần thiết.
$s = dataset(60, ['quota' => 0.7, 'review' => 0.4]);
$before = measure($s);
foreach ($s['quotas'] as &$q) { $q['slots'] += 2; } unset($q);
foreach ($s['topics'] as &$t) { $t['max_students'] += 1; } unset($t);
$after = measure($s);
$edge(18, 'Chạy lại sau khi bổ sung chỉ tiêu', $after['assigned'] > $before['assigned'] && $after['violations'] === 0,
    "bổ sung chỉ tiêu: {$before['assigned']} → {$after['assigned']} SV, 0 vi phạm");
// 19. Không có đề tài hoặc GV hợp lệ → không lỗi, không phân công, có chẩn đoán.
$s = $base(); $student($s, 1); $student($s, 2); $wish($s, 1, [77]);
[$m, , $diag] = $solve($s);
$edge(19, 'Không có đề tài/GV hợp lệ', $m === [] && count($diag) === 2, 'không phân công, 2 SV có chẩn đoán, không lỗi');
// 20. Nhiều người thao tác cùng lúc: mã băm ảnh chụp đổi khi dữ liệu đổi → duyệt/công bố phương án cũ bị từ chối
//     (ProjectMatchingService::transition so khớp hash; khóa dòng đợt FOR UPDATE trong transaction()).
$s = dataset(20);
$h1 = PMS::hash($s);
$s2 = $s; $s2['wishes'][0]['priority'] = 3;
$edge(20, 'Nhiều người thao tác cùng lúc', $h1 === PMS::hash($s) && $h1 !== PMS::hash($s2),
    'mã băm ảnh chụp ổn định và đổi khi dữ liệu đổi → phương án lỗi thời bị từ chối khi duyệt (xem thêm test_project_matching_http.py)');

if (($argv[1] ?? '') === '--json' && !empty($argv[2])) {
    file_put_contents($argv[2], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
echo PHP_EOL . "$passed PASS, $failed FAIL" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
