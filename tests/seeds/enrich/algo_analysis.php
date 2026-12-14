<?php
/**
 * Phân tích thuật toán phân công trên cơ sở dữ liệu cách ly (INTERNSHIP_TEST_DB), không ghi dữ liệu.
 *  1) Chạy Min-Cost Max-Flow của hệ thống và thuật toán tham lam cũ.
 *  2) Kiểm chứng độc lập bằng bộ giải riêng (Bellman-Ford + bcmath, chi phí từ điển 8 chiều):
 *     - số sinh viên xếp được phải bằng luồng cực đại;
 *     - tổng chi phí phải bằng chi phí nhỏ nhất của bộ giải độc lập.
 *  3) Với từng sinh viên không được xếp: phân loại nguyên nhân.
 * Dùng: INTERNSHIP_TEST_DB=internship_roles_xxx php algo_analysis.php [mã_đợt ...]
 */
if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/', (string)getenv('INTERNSHIP_TEST_DB'))) { fwrite(STDERR, "Chỉ chạy trên CSDL cách ly.\n"); exit(1); }
$root = dirname(__DIR__, 3);
spl_autoload_register(function ($c) use ($root) { if (str_starts_with($c, 'App\\')) { $f = $root . '/app/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($f)) require $f; } });
require $root . '/tests/support/LegacyGreedyMatching.php';
use App\Core\Database;
use Tests\Support\LegacyGreedyMatching;
use App\Services\{TopicMatchingService, ProjectMatchingService, MinCostMaxFlow};
$pdo = Database::getConnection();
$codes = array_slice($argv, 1) ?: ['TT2627-HK1C', 'TT2627-HK2A', 'TT2627-HK1D', 'DA2627-HK2A'];

/** Bộ giải độc lập: luồng cực đại chi phí nhỏ nhất; chi phí là số nguyên lớn (bcmath). */
function independent(array $topicCap, array $supervisors, array $options): array {
    $B = '1000000'; $nodes = 2; $edges = []; $adj = [];
    $add = function ($u, $v, $cap, $cost) use (&$edges, &$adj) { $adj[$u][] = count($edges); $edges[] = [$v, $cap, $cost]; $adj[$v][] = count($edges); $edges[] = [$u, 0, bcsub('0', $cost)]; };
    $scalar = function (array $vec) use ($B) { $s = '0'; foreach ($vec as $c) { $s = bcadd(bcmul($s, $B), (string)$c); } return $s; };
    $supNode = []; $topNode = []; $topicSup = [];
    foreach ($supervisors as $lid => $sv) { foreach ($sv['topics'] as $t) { $topicSup[$t] = $lid; } }
    foreach ($supervisors as $lid => $sv) { $supNode[$lid] = $nodes++; $add($supNode[$lid], 1, max(0, $sv['capacity']), '0'); }
    foreach ($topicCap as $t => $cap) { if (!isset($topicSup[$t])) continue; $topNode[$t] = $nodes++; $add($topNode[$t], $supNode[$topicSup[$t]], max(0, $cap), '0'); }
    foreach ($options as $sid => $ch) { $sn = $nodes++; $add(0, $sn, 1, '0'); foreach ($ch as $t => $vec) { if (isset($topNode[$t])) $add($sn, $topNode[$t], 1, $scalar($vec)); } }
    $flow = 0; $total = '0';
    while (true) {
        $dist = [0 => '0']; $prev = []; $queue = [0]; $inq = [0 => true];
        while ($queue) { $u = array_shift($queue); $inq[$u] = false;
            foreach ($adj[$u] ?? [] as $id) { [$v, $cap, $cost] = $edges[$id]; if ($cap <= 0) continue; $nd = bcadd($dist[$u], $cost);
                if (!isset($dist[$v]) || bccomp($nd, $dist[$v]) < 0) { $dist[$v] = $nd; $prev[$v] = $id; if (empty($inq[$v])) { $queue[] = $v; $inq[$v] = true; } } } }
        if (!isset($dist[1])) break;
        $v = 1; while ($v !== 0) { $id = $prev[$v]; $edges[$id][1]--; $edges[$id ^ 1][1]++; $v = $edges[$id ^ 1][0]; }
        $flow++; $total = bcadd($total, $dist[1]);
    }
    return ['flow' => $flow, 'cost' => $total];
}
function costOf(array $match, array $options): string { $s = '0'; foreach ($match as $sid => $t) { $v = '0'; foreach ($options[$sid][$t] as $c) { $v = bcadd(bcmul($v, '1000000'), (string)$c); } $s = bcadd($s, $v); } return $s; }

function classify(array $match, array $topicCap, array $supervisors, array $options, array $students, array $reasonFor): array {
    $topicUsed = $lecUsed = [];
    $topicSup = []; foreach ($supervisors as $lid => $sv) foreach ($sv['topics'] as $t) $topicSup[$t] = $lid;
    foreach ($match as $sid => $t) { $topicUsed[$t] = ($topicUsed[$t] ?? 0) + 1; $lecUsed[$topicSup[$t]] = ($lecUsed[$topicSup[$t]] ?? 0) + 1; }
    $out = [];
    foreach ($students as $sid => $label) {
        if (isset($match[$sid])) continue;
        if (isset($reasonFor[$sid])) { $out[$sid] = [$reasonFor[$sid], $label]; continue; }
        if (empty($options[$sid])) { $out[$sid] = ['Nguyện vọng không hợp lệ', $label]; continue; }
        $parts = []; $freeElsewhere = false;
        foreach ($options[$sid] as $t => $_) {
            $topicFull = ($topicUsed[$t] ?? 0) >= ($topicCap[$t] ?? 0);
            $lecFull = ($lecUsed[$topicSup[$t]] ?? 0) >= ($supervisors[$topicSup[$t]]['capacity'] ?? 0);
            $parts[] = $topicFull ? 'đề tài hết chỉ tiêu' : ($lecFull ? 'giảng viên đạt giới hạn' : 'còn chỗ nhưng nhường người ưu tiên hơn');
        }
        $u = array_unique($parts);
        if ($u === ['đề tài hết chỉ tiêu']) $r = 'Nghẽn do lựa chọn đề tài (mọi đề tài đã chọn đều đầy)';
        elseif ($u === ['giảng viên đạt giới hạn']) $r = 'Giới hạn giảng viên';
        elseif (count($u) === 1) $r = 'Nhường người ưu tiên hơn: ' . $u[0];
        else $r = 'Nghẽn hỗn hợp: ' . implode(' / ', $u);
        $out[$sid] = [$r, $label];
    }
    return $out;
}
function report(string $code, array $topicCap, array $supervisors, array $options, array $students, array $reasonFor, array $systemMatch, ?array $greedy, int $extraNoWish = 0): void {
    $ind = independent($topicCap, $supervisors, $options);
    $sysCost = costOf($systemMatch, $options);
    $totalCap = 0; foreach ($supervisors as $sv) { $totalCap += min($sv['capacity'], array_sum(array_map(fn($t) => $topicCap[$t] ?? 0, $sv['topics']))); }
    printf("\n=== %s ===\nSinh viên xét: %d (kèm %d chưa có nguyện vọng) | tổng suất khả dụng (giới hạn giảng viên/đề tài): %d\n", $code, count($students), $extraNoWish, $totalCap);
    printf("MCMF hệ thống xếp: %d | luồng cực đại độc lập: %d | %s\n", count($systemMatch), $ind['flow'], count($systemMatch) === $ind['flow'] ? 'KHỚP' : 'LỆCH');
    printf("Tổng chi phí từ điển: hệ thống = độc lập? %s\n", bccomp($sysCost, $ind['cost']) === 0 ? 'KHỚP (chi phí nhỏ nhất)' : 'LỆCH: ' . $sysCost . ' vs ' . $ind['cost']);
    printf("Chi phí vô hướng (cơ số 1000000): hệ thống %s | độc lập %s\n", $sysCost, $ind['cost']);
    if ($greedy) printf("Tham lam cũ xếp: %d (kém %d)\n", $greedy['total_assigned'], count($systemMatch) - $greedy['total_assigned']);
    $why = classify($systemMatch, $topicCap, $supervisors, $options, $students, $reasonFor);
    $cnt = []; foreach ($why as [$r]) $cnt[$r] = ($cnt[$r] ?? 0) + 1; arsort($cnt);
    echo "Nguyên nhân không xếp được:\n"; foreach ($cnt as $r => $n) echo "  - $r: $n\n";
    foreach ($why as $sid => [$r, $label]) echo "      $label — $r\n";
}

foreach ($codes as $code) {
    $st = $pdo->prepare('SELECT id,type FROM internship_periods WHERE code=?'); $st->execute([$code]); $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) { echo "Không có đợt $code\n"; continue; }
    $pid = (int)$p['id'];
    if ($p['type'] === 'internship') {
        $svc = new TopicMatchingService($pdo);
        $m = new ReflectionMethod($svc, 'buildInput'); $m->setAccessible(true);
        $in = $m->invoke($svc, $pid, 5, [], false);
        $res = $svc->matchPeriod($pid, ['dry_run' => true, 'max_per_lecturer' => 5]);
        $match = []; foreach ($res['assigned'] as $a) $match[(int)$a['student_id']] = (int)$a['topic_id'];
        $students = []; $reasonFor = [];
        foreach ($in['students'] as $sid => $s) { if (isset($in['fixed'][$sid])) continue; $students[$sid] = $s['student_code'] . ' ' . $s['student_name'];
            if (!isset($match[$sid]) && empty($in['options'][$sid])) { $rej = array_filter($in['wishCode'][$sid] ?? [], fn($c) => $c === 'rejected');
                $reasonFor[$sid] = count($rej) === count($s['wishes']) && $rej ? 'Toàn bộ nguyện vọng bị từ chối' : 'Nguyện vọng không hợp lệ (đề tài/vị trí không còn khả dụng)'; } }
        $greedy = (new LegacyGreedyMatching($pdo))->matchPeriod($pid, ['dry_run' => true, 'max_per_lecturer' => 5]);
        report($code, $in['topicCapacity'], $in['supervisors'], $in['options'], $students, $reasonFor, $match, $greedy);
    } else {
        $svc = new ProjectMatchingService($pdo);
        $in = ProjectMatchingService::inputs($svc->snapshot($pid));
        $match = (new MinCostMaxFlow())->solve($in['topicRemaining'], $in['supervisors'], $in['options']);
        $students = []; $reasonFor = [];
        $names = $pdo->query('SELECT id,username,full_name FROM users')->fetchAll(PDO::FETCH_ASSOC); $nm = []; foreach ($names as $n) $nm[(int)$n['id']] = $n['username'] . ' ' . $n['full_name'];
        $noWish = 0;
        $wished = array_map('intval', $pdo->query("SELECT DISTINCT student_id FROM topic_wishes WHERE period_id=$pid")->fetchAll(PDO::FETCH_COLUMN));
        foreach ($in['eligible'] as $sid) { $sid = (int)$sid; $students[$sid] = $nm[$sid] ?? (string)$sid;
            if (!isset($in['options'][$sid])) {
                if (!in_array($sid, $wished, true)) { $reasonFor[$sid] = 'Không có nguyện vọng'; $noWish++; }
                else { $reasonFor[$sid] = 'Nguyện vọng không hợp lệ (giảng viên chưa chấp nhận hoặc đề tài không đạt yêu cầu)'; } } }
        report($code, $in['topicRemaining'], $in['supervisors'], $in['options'], $students, $reasonFor, $match, null, $noWish);
    }
}
