<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\MinCostMaxFlow;
use App\Services\ProjectMatchingService;
use Tests\Support\LegacyGreedyMatching;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    exit(1);
}
require dirname(__DIR__) . '/public/index.php';
require_once __DIR__ . '/support/LegacyGreedyMatching.php';
$pdo=Database::getConnection();
$service=new ProjectMatchingService($pdo);
$solver=new MinCostMaxFlow();
$source=(int)$service->rows("SELECT id FROM internship_periods WHERE code='DA-TUYEN-CNTT'")[0]['id'];
$comparison=(int)$service->rows("SELECT id FROM internship_periods WHERE code='DA-TOIUU-CNTT'")[0]['id'];

$s=$service->snapshot($source);
$input=ProjectMatchingService::inputs($s);
$matching=$solver->solve($input['topicRemaining'],$input['supervisors'],$input['options']);
assertAcademic(count($matching)===25 && count($input['eligible'])===30,'Đợt thiếu suất tái lập đúng 25/30');
$counts=array_count_values($matching);
foreach(array_diff($input['eligible'],array_keys($matching)) as $student) {
    $id=$input['users']['student'][$student]['username'];
    $wishes=array_values(array_filter($s['wishes'],static fn(array $w):bool=>(int)$w['student_id']===$student));
    $fallbacks=array_values(array_filter($s['fallbacks'],static fn(array $w):bool=>(int)$w['student_id']===$student));
    printf("%s: %d nguyện vọng, %d dự phòng\n",$id,count($wishes),count($fallbacks));
    foreach(array_merge($wishes,$fallbacks) as $row) {
        $topic=(int)$row['topic_id'];
        $record=$input['topics'][$topic];
        $lecturer=(int)$record['supervisor_id'];
        printf("  %s %s: %s; xếp %d/%d suất đề tài; GV %d/%d suất\n",
            isset($row['priority'])?'NV'.$row['priority']:'DP',$record['code'],
            $input['preferences'][$student][$topic]['decision']??'chưa đánh giá',
            $counts[$topic]??0,$input['topicRemaining'][$topic],
            count(array_filter($matching,static fn(int $t):bool=>(int)$input['topics'][$t]['supervisor_id']===$lecturer)),
            $input['remaining'][$lecturer]);
    }
}
$changed=$input['supervisors'];
foreach($changed as &$supervisor) $supervisor['capacity']++;
unset($supervisor);
printf("Đối chứng tăng một suất cho mỗi GV: %d\n",count($solver->solve($input['topicRemaining'],$changed,$input['options'])));
$moreTopics=array_map(static fn(int $n):int=>$n+1,$input['topicRemaining']);
printf("Đối chứng tăng một suất cho mỗi đề tài: %d\n",count($solver->solve($moreTopics,$input['supervisors'],$input['options'])));

$confirmed = $s;
$blocked = [];
foreach (array_diff($input['eligible'], array_keys($matching)) as $student) {
    if (isset($input['registered'][$student]) && !isset($input['options'][$student])) {
        $blocked[$student] = true;
    }
}
foreach ($confirmed['preferences'] as &$preference) {
    if (isset($blocked[(int)$preference['student_id']]) && $preference['decision'] === 'rejected') {
        $preference['decision'] = 'accepted';
    }
}
unset($preference);
$counterfactual = ProjectMatchingService::inputs($confirmed);
printf("Đối chứng đổi đánh giá của hai sinh viên trong bộ nhớ: %d\n",
    count($solver->solve($counterfactual['topicRemaining'],$counterfactual['supervisors'],$counterfactual['options'])));

$input=ProjectMatchingService::inputs($service->snapshot($comparison));
$new=$solver->solve($input['topicRemaining'],$input['supervisors'],$input['options']);
$old=(new LegacyGreedyMatching($pdo))->matchPeriod($comparison,['max_per_lecturer'=>2,'dry_run'=>true]);
assertAcademic(count($input['eligible'])===36 && count($new)===36 && $old['total_assigned']===35,'So sánh thực tế: thuật toán cũ 35/36, Min-Cost Max-Flow 36/36');
foreach($input['eligible'] as $student) {
    $code=$input['users']['student'][$student]['username'];
    if(in_array($code,['SV24051','SV24052'],true)) {
        printf("%s -> %s (Min-Cost Max-Flow)\n",$code,$input['topics'][$new[$student]]['code']);
    }
}
assertAcademic(!$service->snapshot($comparison)['assignments'],'Hai phép đối chứng không ghi kết quả phân công');

function assertAcademic(bool $condition,string $message):void
{
    if(!$condition) throw new RuntimeException('FAIL '.$message);
    echo 'PASS '.$message.PHP_EOL;
}
