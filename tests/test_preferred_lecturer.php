<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) exit(1);
require dirname(__DIR__) . '/public/index.php';
use App\Services\{ProjectMatchingService, MinCostMaxFlow};
use App\Core\Database;
$passed = 0;
function verifyPreferred(string $label, bool $ok): void {
    global $passed;
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    echo "PASS $label\n"; $passed++;
}
$s = [
    'period' => [['id'=>10,'type'=>'graduation_project','status'=>'active','start_date'=>date('Y-m-d'),'end_date'=>date('Y-m-d',strtotime('+1 day'))]],
    'users' => [
        ['id'=>1,'username'=>'SV1','full_name'=>'Sinh viên','status'=>1,'role'=>'student'],
        ['id'=>2,'username'=>'GV2','full_name'=>'Nguyễn An','status'=>1,'role'=>'lecturer'],
        ['id'=>3,'username'=>'GV3','full_name'=>'Trần Bình','status'=>1,'role'=>'lecturer'],
    ],
    'profiles' => [['user_id'=>1,'kind'=>'student','fields'=>json_encode(['preferred_lecturer'=>2])]],
    'quotas' => [['lecturer_id'=>2,'slots'=>0],['lecturer_id'=>3,'slots'=>1]],
    'eligible' => [['student_id'=>1]],
    'topics' => [
        ['id'=>20,'code'=>'DA20','name'=>'Đề tài 20','description'=>'','status'=>'approved','type'=>'graduation_project','max_students'=>1,'supervisor_id'=>2,'fields'=>'{}'],
        ['id'=>21,'code'=>'DA21','name'=>'Đề tài 21','description'=>'','status'=>'approved','type'=>'graduation_project','max_students'=>1,'supervisor_id'=>3,'fields'=>'{}'],
    ],
    'wishes'=>[['student_id'=>1,'topic_id'=>21,'priority'=>1,'status'=>'pending','created_at'=>'2026-01-01 00:00:00']],
    'fallbacks'=>[['student_id'=>1,'topic_id'=>20,'created_at'=>'2026-01-01 00:00:00']],
    'preferences'=>[
        ['student_id'=>1,'topic_id'=>20,'lecturer_id'=>2,'decision'=>'accepted','preference_rank'=>1],
        ['student_id'=>1,'topic_id'=>21,'lecturer_id'=>3,'decision'=>'accepted','preference_rank'=>1],
    ], 'assignments'=>[],
];
$input = ProjectMatchingService::inputs($s);
$matched = (new MinCostMaxFlow())->solve($input['topicRemaining'],$input['supervisors'],$input['options']);
verifyPreferred('Preferred supervisor with no quota does not prevent assignment to another lecturer', $matched === [1=>21]);
verifyPreferred('Invalid legacy preference ignored only in effective profile', $input['profiles']['student'][1]['preferred_lecturer'] === 0 && json_decode($s['profiles'][0]['fields'],true)['preferred_lecturer'] === 2);
$s['quotas'][0]['slots']=1;
$s['profiles'][0]['fields']=json_encode(['preferred_lecturer'=>2,'preferred_lecturers_by_period'=>['10'=>3,'11'=>2]]);
$input=ProjectMatchingService::inputs($s);
verifyPreferred('Correct period override used by suggestions and allocator', $input['profiles']['student'][1]['preferred_lecturer'] === 3);
$s['profiles'][0]['fields']=json_encode(['preferred_lecturer'=>2,'preferred_lecturers_by_period'=>['10'=>0]]);
$input=ProjectMatchingService::inputs($s);
verifyPreferred('Explicit period clear does not fall back to general preference', $input['profiles']['student'][1]['preferred_lecturer'] === 0);
$s['profiles'][0]['fields']=json_encode(['preferred_lecturer'=>2]);
$s['wishes']=[];
$s['fallbacks'][]=['student_id'=>1,'topic_id'=>21,'created_at'=>'2026-01-01 00:00:00'];
$input=ProjectMatchingService::inputs($s);
verifyPreferred('Valid general preference retains existing +5 soft bonus', $input['options'][1][20][4] === 95 && $input['options'][1][21][4] === 100);
$matched=(new MinCostMaxFlow())->solve($input['topicRemaining'],$input['supervisors'],$input['options']);
verifyPreferred('Soft preference affects fallback tie when both are available', $matched === [1=>20]);
$s['users'][1]['status']=0;
$input=ProjectMatchingService::inputs($s);
verifyPreferred('Locked supervisor invalidates preference without rewriting original JSON', $input['profiles']['student'][1]['preferred_lecturer']===0 && !isset(ProjectMatchingService::preferredLecturers($s)[2]));
$pdo=Database::getConnection();
[$score]=ProjectMatchingService::similarity(['fields'=>['a','b']],['fields'=>['a','b','c','d','e']],[],[]);
verifyPreferred('12 percent follows 30 * Jaccard(2/5), without arbitrary normalization', $score===12);
[$score]=ProjectMatchingService::similarity(['preferred_lecturer'=>2],[],[],['supervisor_id'=>2]);
verifyPreferred('Preferred supervisor alone contributes exactly 5 percent', $score===5);
[$score,$why]=ProjectMatchingService::similarity([],[],[],[]);
verifyPreferred('No evidence yields zero score and no invented reasons', $score===0&&$why===[]);
$s['topics'][1]['fields']=json_encode(['requirements'=>['python']]);
$s['profiles'][0]['fields']=json_encode(['technology'=>['python']]);
$input=ProjectMatchingService::inputs($s);
verifyPreferred('Known technology satisfies a mandatory label, as the UI indicates',isset($input['options'][1][21]));
$diagnosis=ProjectMatchingService::diagnose($input,[]);
verifyPreferred('Diagnostic suggestions use the same mandatory labels as allocation and UI',in_array(21,array_column($diagnosis['suggestions'][1]??[],'topic_id'),true));
$s['profiles'][0]['fields']='{}';
$input=ProjectMatchingService::inputs($s);
verifyPreferred('Missing mandatory label still excludes the edge',!isset($input['options'][1][21]));
// Model-level checks complement HTTP deadline checks; roll back all fixture rows.
$pdo->beginTransaction();
try {
    $lecturer=(int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name='lecturer' AND u.status=1 LIMIT 1")->fetchColumn();
    $pdo->exec("INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES('PREF-EXPIRED-MODEL','Đợt hết hạn','graduation_project',CURDATE()-INTERVAL 10 DAY,CURDATE()-INTERVAL 1 DAY,'active')");
    $period=(int)$pdo->lastInsertId();
    $denied=false;
    try { \App\Models\Topic::create(['code'=>'PREF-EXPIRED-TOPIC','name'=>'Đề tài quá hạn','description'=>'Mô tả','type'=>'graduation_project','period_id'=>$period,'proposer_id'=>$lecturer,'max_students'=>1]); }
    catch (InvalidArgumentException $e) { $denied=str_contains($e->getMessage(),'kết thúc'); }
    verifyPreferred('Model rejects direct proposal creation after period end', $denied);
} finally { $pdo->rollBack(); }
echo "$passed PASS, 0 FAIL\n";
