<?php
declare(strict_types=1);
/** Read-only audit: php tests/audit_preferred_lecturers.php. No names/contact data are exported. */
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/public/index.php';
use App\Core\Database;
use App\Services\ProjectMatchingService;
use App\Models\TopicWish;
$p=Database::getConnection();$svc=new ProjectMatchingService($p);
$profiles=$svc->rows("SELECT fields FROM project_profiles WHERE kind='student'");
$legacy=0;$scoped=0;
foreach($profiles as $r){$f=json_decode($r['fields'],true,512,JSON_THROW_ON_ERROR);if(!empty($f['preferred_lecturer']))$legacy++;if(!empty($f['preferred_lecturers_by_period']))$scoped++;}
$out=['database'=>Database::databaseName(),'student_profiles'=>count($profiles),'general_preferences'=>$legacy,'profiles_with_period_preferences'=>$scoped,'periods'=>[]];
$invalidOpenStudents=[];$invalidOpenPairs=0;
foreach($svc->rows("SELECT id,code,status,start_date,end_date FROM internship_periods WHERE type='graduation_project' AND status<>'draft' ORDER BY id") as $period){
    $s=$svc->snapshot((int)$period['id']);$lecturers=ProjectMatchingService::preferredLecturers($s);$eligible=array_flip(array_map('intval',array_column($s['eligible'],'student_id')));
    $n=$invalid=0;
    foreach($s['profiles'] as $r){if($r['kind']!=='student'||!isset($eligible[(int)$r['user_id']]))continue;
        $f=json_decode($r['fields'],true,512,JSON_THROW_ON_ERROR);$state=ProjectMatchingService::preferredLecturerState($f,(int)$period['id'],$lecturers);
        if($state['selected']||$state['invalid'])$n++;if($state['invalid']){
            $invalid++;
            if(TopicWish::isPeriodRowOpen($period)){$invalidOpenStudents[(int)$r['user_id']]=true;$invalidOpenPairs++;}
        }
    }
    $out['periods'][]=['code'=>$period['code'],'registration_open'=>TopicWish::isPeriodRowOpen($period),'eligible_students'=>count($eligible),'valid_lecturers'=>count($lecturers),'saved_preferences'=>$n,'invalid_for_period'=>$invalid];
}
$out['invalid_open_period_pairs']=$invalidOpenPairs;
$out['invalid_open_period_unique_students']=count($invalidOpenStudents);
echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
