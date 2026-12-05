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
echo "$count PASS, 0 FAIL\n";
