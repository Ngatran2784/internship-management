<?php
declare(strict_types=1);

/** Additive plan: historical participation + explicitly selected fictional cohorts for empty demo periods. */
function periodEligibilityPlan(PDO $pdo): array
{
    $periods=$pdo->query('SELECT id,code,type,status FROM internship_periods ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $existing=[];foreach($pdo->query('SELECT period_id,student_id FROM project_eligible_students')->fetchAll(PDO::FETCH_ASSOC) as $e)$existing[$e['period_id']][$e['student_id']]=true;
    $people=[];foreach($pdo->query("SELECT u.id,u.username,u.status,p.fields FROM users u LEFT JOIN project_profiles p ON p.user_id=u.id AND p.kind='student'
        WHERE EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name='student') ORDER BY u.username")->fetchAll(PDO::FETCH_ASSOC) as $u)$people[(int)$u['id']]=$u;
    $plan=['periods'=>[],'additions'=>[]];$chosen=[];
    foreach($periods as $p){
        $id=(int)$p['id'];$before=count($existing[$id]??[]);$add=[];
        foreach(['topic_wishes','topic_assignments','project_fallbacks','internship_logs','internship_reports'] as $table){
            $s=$pdo->prepare("SELECT DISTINCT student_id FROM `$table` WHERE period_id=?");$s->execute([$id]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $sid)if(isset($people[$sid])&&!isset($existing[$id][$sid]))$add[(int)$sid]='Đã có dữ liệu tham gia đợt; bổ sung liên kết lịch sử';
        }
        $s=$pdo->prepare('SELECT DISTINCT pr.student_id FROM project_preferences pr JOIN topics t ON t.id=pr.topic_id WHERE t.period_id=?');$s->execute([$id]);
        foreach($s->fetchAll(PDO::FETCH_COLUMN) as $sid)if(isset($people[$sid])&&!isset($existing[$id][$sid]))$add[(int)$sid]='Đã có xét duyệt nguyện vọng trong đợt';
        if($before===0&&!$add&&in_array($p['code'],['DA2627-HK2B','TT2627-HK2B','TT2026-02'],true)){
            $cohort=$p['type']==='graduation_project'?'K22':'K23';
            foreach($people as $sid=>$u){
                if(!preg_match('/^SV[0-9]{5}$/D',$u['username'])||(int)$u['status']!==1||isset($chosen[$p['type']][$sid]))continue;
                $profile=json_decode($u['fields']??'{}',true,512,JSON_THROW_ON_ERROR);
                if(($profile['cohort']??'')!==$cohort)continue;
                if($p['type']==='graduation_project'&&!in_array('mạng máy tính',$profile['fields']??[],true))continue;
                $s=$pdo->prepare("SELECT 1 FROM topic_assignments a JOIN internship_periods ap ON ap.id=a.period_id
                    WHERE a.student_id=? AND ap.type=? AND ap.status='active' AND ap.end_date>=CURDATE() AND a.status<>'cancelled' LIMIT 1");
                $s->execute([$sid,$p['type']]);if($s->fetchColumn())continue;
                $add[$sid]='Sinh viên seed '.$cohort.($p['type']==='graduation_project'?', quan tâm mạng máy tính':'').', chưa có phân công cùng loại đang hoạt động';
                $chosen[$p['type']][$sid]=true;if(count($add)>=12)break;
            }
        }
        foreach($add as $sid=>$reason){$plan['additions'][]=['period_id'=>$id,'code'=>$p['code'],'student_id'=>$sid,'username'=>$people[$sid]['username'],'reason'=>$reason];$existing[$id][$sid]=true;}
        $plan['periods'][]=['code'=>$p['code'],'status'=>$p['status'],'before'=>$before,'added'=>count($add),'after'=>count($existing[$id]??[])];
    }
    return $plan;
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    if(PHP_SAPI!=='cli'||!preg_match('/^(internship_management|internship_roles_[a-z0-9_]+)$/D',$argv[1]??'')||empty($argv[2]))exit(1);
    $apply=in_array('--apply',$argv,true);
    if($apply&&$argv[1]==='internship_management'&&!in_array('--confirm-main-db',$argv,true))exit('Back up and confirm the primary database first.');
    $pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname='.$argv[1].';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->beginTransaction();try{
        $pdo->query('SELECT id FROM internship_periods ORDER BY id FOR UPDATE')->fetchAll();
        $plan=periodEligibilityPlan($pdo);file_put_contents($argv[2],json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
        if($apply){$s=$pdo->prepare('INSERT IGNORE INTO project_eligible_students(period_id,student_id) VALUES(?,?)');foreach($plan['additions'] as $a)$s->execute([$a['period_id'],$a['student_id']]);$pdo->commit();}else{$pdo->rollBack();}
        echo count($plan['periods']).' periods; '.count($plan['additions']).' additions; applied='.($apply?'yes':'no')."\n";
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
