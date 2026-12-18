<?php
declare(strict_types=1);
require dirname(__DIR__) . '/public/index.php';

use App\Services\MinCostMaxFlow;

$solver = new MinCostMaxFlow();
$count = 0;
function checkFlow(bool $ok, string $description): void {
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $description);
    }
    $GLOBALS['count']++;
    echo "PASS $description\n";
}
function cost(int $priority, int $rank = 0, int $time = 0, bool $fallback = false, int $suitabilityCost = 0): array {
    return [(int)$fallback,(int)($priority!==1),(int)($priority!==2),(int)($priority!==3),$suitabilityCost,$rank,$time,0];
}
$topics = [1=>1,2=>1];
$sup = [1=>['capacity'=>2,'topics'=>[1,2]]];
$result = $solver->solve($topics,$sup,[1=>[1=>cost(1,2)],2=>[1=>cost(1,1),2=>cost(2,1)]]);
checkFlow($result === [1=>1,2=>2], 'Residual reverse edge: An obtains X, Binh obtains Y');
checkFlow($solver->solve([1=>1], [1=>['capacity'=>1,'topics'=>[1]]], [1=>[1=>cost(1,2)],2=>[1=>cost(1,1,20)]]) === [2=>1], 'Rank prevails over submission time');
checkFlow($solver->solve([1=>1], [1=>['capacity'=>1,'topics'=>[1]]], [1=>[1=>cost(1,1,7)],2=>[1=>cost(1,1,1)]]) === [2=>1], 'Equal rank uses submission time');
checkFlow($solver->solve($topics, $sup, [1=>[1=>cost(0,0,0,true,1),2=>cost(0,0,0,true,5)]]) === [1=>1], 'Best suitable fallback');
checkFlow(count($solver->solve($topics, [1=>['capacity'=>1,'topics'=>[1,2]]], [1=>[1=>cost(1)],2=>[2=>cost(1)]]))===1, 'Shared supervisor capacity');
checkFlow($solver->solve([],[],[])===[] && $solver->solve($topics,$sup,[1=>[]])===[], 'Empty data and no valid options');
$many = array_fill(1,10,[1=>cost(1)]);
checkFlow(count($solver->solve([1=>8], [1=>['capacity'=>20,'topics'=>[1]]], $many))===8, 'Bottleneck leaves two students unassigned');
try {
    $solver->solve([1=>1],[1=>['capacity'=>1,'topics'=>[1]]],[1=>[1=>[PHP_INT_MAX,0,0,0,0,0,0,0]]]);
    checkFlow(false, 'Overflow guard');
} catch (InvalidArgumentException) {
    checkFlow(true, 'Overflow guard');
}
mt_srand(42);
$start = array_fill(0,9,0);
$trialOk = true;
for ($trial=0; $trial<100; $trial++) {
    $options = [];
    foreach (range(1,4) as $student) {
        foreach ([1,2] as $topic) {
            if (mt_rand(0,2)) $options[$student][$topic] = cost(mt_rand(1,3),mt_rand(0,5),mt_rand(0,8));
        }
    }
    $optimum = $start;
    $metric = static function (array $assignment) use ($options,$start): array {
        $sum = $start;
        $sum[0] = -count($assignment);
        foreach ($assignment as $student=>$topic) {
            foreach ($options[$student][$topic] as $i=>$value) $sum[$i+1] += $value;
        }
        return $sum;
    };
    $search = static function (int $student,array $chosen) use (&$search,&$optimum,$options,$metric): void {
        if ($student===5) {
            $optimum=min($optimum,$metric($chosen));
            return;
        }
        $search($student+1,$chosen);
        foreach ($options[$student] ?? [] as $topic=>$cost) {
            if (!in_array($topic,$chosen,true)) $search($student+1,$chosen+[$student=>$topic]);
        }
    };
    $search(1,[]);
    $actual = $solver->solve($topics,$sup,$options);
    $reversed = array_map(static fn(array $choices): array => array_reverse($choices,true), array_reverse($options,true));
    $trialOk = $trialOk && $optimum === $metric($actual) && $actual === $solver->solve($topics,$sup,$reversed);
}
checkFlow($trialOk, '100 exhaustive comparisons and input-order stability');
// --- Cân bằng tải: so sánh với vét cạn độc lập (bộ giải vét cạn chỉ dùng để kiểm chứng, không thuộc sản phẩm) ---
$loadCost = static fn(int $base, int $quota, int $k): int => intdiv(100 * ($base + $k), max(1, $quota));
$equalProfile = static fn(int $a, int $b): array => [$a, $b];
// Hai giảng viên cùng quota 4, mỗi đề tài 4 suất, 4 sinh viên không ưu tiên: cân bằng 2-2.
$balanceSup = [1 => ['capacity' => 4, 'topics' => [1], 'load' => ['base' => 0, 'quota' => 4]],
               2 => ['capacity' => 4, 'topics' => [2], 'load' => ['base' => 0, 'quota' => 4]]];
$flat = [];
foreach (range(1, 4) as $student) {
    $flat[$student] = [1 => cost(1), 2 => cost(1)];
}
$balanced = $solver->solve([1 => 4, 2 => 4], $balanceSup, $flat);
$perTopic = array_count_values($balanced);
checkFlow(count($balanced) === 4 && $perTopic[1] === 2 && $perTopic[2] === 2, 'Load balancing splits equal-cost students 2-2 between equal supervisors');
// Giảng viên quota 6 gánh nhiều hơn giảng viên quota 3 theo tỷ lệ.
$ratioSup = [1 => ['capacity' => 6, 'topics' => [1], 'load' => ['base' => 0, 'quota' => 6]],
             2 => ['capacity' => 3, 'topics' => [2], 'load' => ['base' => 0, 'quota' => 3]]];
$nine = [];
foreach (range(1, 6) as $student) {
    $nine[$student] = [1 => cost(1), 2 => cost(1)];
}
$ratio = array_count_values($solver->solve([1 => 6, 2 => 3], $ratioSup, $nine));
checkFlow(($ratio[1] ?? 0) === 4 && ($ratio[2] ?? 0) === 2, 'Load is proportional to quota (6 students → 4 and 2)');
// Ưu tiên nguyện vọng vẫn đứng trước cân bằng tải.
$priorityFirst = $solver->solve([1 => 3, 2 => 3], $balanceSup, [1 => [1 => cost(1), 2 => cost(2)], 2 => [1 => cost(1), 2 => cost(2)], 3 => [1 => cost(1), 2 => cost(2)]]);
checkFlow(array_count_values($priorityFirst) === [1 => 3], 'NV1 satisfaction prevails over load balancing');
// Vét cạn 100 tình huống nhỏ có chi phí tải.
mt_srand(7);
$loadOk = true;
for ($trial = 0; $trial < 100; $trial++) {
    $quota = [1 => mt_rand(1, 3), 2 => mt_rand(1, 3)];
    $base = [1 => mt_rand(0, 2), 2 => mt_rand(0, 2)];
    $sup2 = [];
    foreach ([1, 2] as $l) {
        $sup2[$l] = ['capacity' => $quota[$l], 'topics' => [$l], 'load' => ['base' => $base[$l], 'quota' => $base[$l] + $quota[$l]]];
    }
    $opts = [];
    foreach (range(1, 4) as $student) {
        foreach ([1, 2] as $topic) {
            if (mt_rand(0, 3)) {
                $opts[$student][$topic] = cost(mt_rand(1, 3), mt_rand(0, 3), 0, false, mt_rand(0, 5));
            }
        }
    }
    $caps = [1 => mt_rand(1, 3), 2 => mt_rand(1, 3)];
    $metric = static function (array $assignment) use ($opts, $base, $quota, $loadCost): array {
        $sum = array_fill(0, 9, 0);
        $sum[0] = -count($assignment);
        foreach ($assignment as $student => $topic) {
            foreach ($opts[$student][$topic] as $i => $value) {
                $sum[$i + 1] += $value;
            }
        }
        foreach ([1, 2] as $l) {
            $n = count(array_filter($assignment, static fn(int $t): bool => $t === $l));
            for ($k = 1; $k <= $n; $k++) {
                $sum[1 + MinCostMaxFlow::LOAD_DIMENSION] += $loadCost($base[$l], $base[$l] + $quota[$l], $k);
            }
        }
        return $sum;
    };
    $best = null;
    $enumerate = static function (int $student, array $chosen) use (&$enumerate, &$best, $opts, $caps, $quota, $metric): void {
        if ($student === 5) {
            $perTopic = array_count_values($chosen);
            foreach ([1, 2] as $t) {
                if (($perTopic[$t] ?? 0) > min($caps[$t], $quota[$t])) return;
            }
            $m = $metric($chosen);
            if ($best === null || $m < $best) $best = $m;
            return;
        }
        $enumerate($student + 1, $chosen);
        foreach ($opts[$student] ?? [] as $topic => $_) {
            $enumerate($student + 1, $chosen + [$student => $topic]);
        }
    };
    $enumerate(1, []);
    $actual = $solver->solve($caps, $sup2, $opts);
    $loadOk = $loadOk && $metric($actual) === $best;
}
checkFlow($loadOk, '100 exhaustive comparisons including the load-balancing cost');
// Quy mô lớn: 600 sinh viên, 120 đề tài, 40 giảng viên.
mt_srand(11);
$bigTopics = [];
$bigSup = [];
for ($t = 1; $t <= 120; $t++) {
    $bigTopics[$t] = 5;
    $l = intdiv($t - 1, 3) + 1;
    $bigSup[$l]['topics'][] = $t;
    $bigSup[$l]['capacity'] = 15;
    $bigSup[$l]['load'] = ['base' => 0, 'quota' => 15];
}
$bigOptions = [];
for ($student = 1; $student <= 600; $student++) {
    foreach ([1, 2, 3] as $priority) {
        $topic = mt_rand(1, 120);
        $bigOptions[$student][$topic] = cost($priority, mt_rand(0, 9), 0, false, mt_rand(0, 100));
    }
}
$started = microtime(true);
$bigResult = $solver->solve($bigTopics, $bigSup, $bigOptions);
$elapsed = microtime(true) - $started;
$topicUse = array_count_values($bigResult);
$supUse = [];
foreach ($bigResult as $topic) {
    $l = intdiv($topic - 1, 3) + 1;
    $supUse[$l] = ($supUse[$l] ?? 0) + 1;
}
checkFlow(max($topicUse) <= 5 && max($supUse) <= 15, 'Large case respects topic and supervisor capacity');
echo sprintf("INFO  600 students/120 topics/40 supervisors: %d assigned in %.2fs (maximum feasible = 600)\n", count($bigResult), $elapsed);
checkFlow($elapsed < 60, 'Large case finishes within 60 seconds');
echo "$count PASS, 0 FAIL\n";
