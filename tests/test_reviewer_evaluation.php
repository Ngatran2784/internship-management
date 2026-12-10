<?php
/**
 * Hồ sơ phản biện và phiếu chấm GVPB ở tầng model, trên CSDL kiểm thử riêng:
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_local_test'
 *   & C:/xampp/php/php.exe tests/test_reviewer_evaluation.php
 * Dữ liệu tạo ra được xóa ở cuối lượt chạy.
 */
$db = getenv('INTERNSHIP_TEST_DB') ?: '';
if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', $db)) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng.
");
    exit(1);
}
require_once dirname(__DIR__).'/app/Models/RubricEvaluation.php';
require_once dirname(__DIR__).'/app/Models/InternshipReport.php';
use App\Models\RubricEvaluation;
$pdo = new PDO('mysql:host=127.0.0.1;dbname='.$db.';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$tag='rv_'.bin2hex(random_bytes(5));
$users=[];$period=$topic=$assignment=$rubric=0;$fail=0;
function ins($sql,$args){global $pdo;$s=$pdo->prepare($sql);$s->execute($args);return (int)$pdo->lastInsertId();}
function check($name,$ok){global $fail;echo ($ok?'PASS':'FAIL').' '.$name.PHP_EOL;if(!$ok)$fail++;}
function rejects($fn){try{$fn();return false;}catch(DomainException $e){return true;}}
try{
foreach(['student','supervisor','reviewer'] as $role){$users[]=ins('INSERT INTO users(username,email,password,full_name) VALUES(?,?,?,?)',[$tag.$role,$tag.$role.'@example.invalid',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),$role]);}
[$sv,$gv,$pb]=$users;
$period=ins("INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES(?,?,'internship',CURRENT_DATE,DATE_ADD(CURRENT_DATE,INTERVAL 30 DAY),'active')",[$tag,$tag]);
$topic=ins("INSERT INTO topics(code,name,type,period_id,proposer_id,status) VALUES(?,?,'internship',?,?,'approved')",[$tag,$tag,$period,$gv]);
$assignment=ins("INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status) VALUES(?,?,?,?,'published')",[$period,$sv,$topic,$gv]);
ins('INSERT INTO assignment_reviewers(assignment_id,lecturer_id) VALUES(?,?)',[$assignment,$pb]);
$rubric=ins("INSERT INTO rubrics(period_id,form_type,name,status) VALUES(?,'reviewer',?,'active')",[$period,$tag]);
$c1=ins('INSERT INTO rubric_criteria(rubric_id,title,weight,max_score) VALUES(?,?,40,10)',[$rubric,'Criterion A']);
$c2=ins('INSERT INTO rubric_criteria(rubric_id,title,weight,max_score) VALUES(?,?,60,10)',[$rubric,'Criterion B']);
$m=new RubricEvaluation($pdo);
check('assigned list',count($m->reviewerDossiers($pb)['dossiers'])===1);
check('keyword filter',count($m->reviewerDossiers($pb,['keyword'=>$tag])['dossiers'])===1 && count($m->reviewerDossiers($pb,['keyword'=>'no_'.$tag])['dossiers'])===0);
check('period/status filter',count($m->reviewerDossiers($pb,['period_id'=>$period,'status'=>'not_started'])['dossiers'])===1);
check('detail access',$m->reviewerDossier($assignment,$pb)!==null && $m->reviewerDossier($assignment,$gv)===null);
check('form access',$m->reviewerForm($assignment,$pb)!==null && $m->reviewerForm($assignment,$gv)===null);
check('reject excessive score',rejects(fn()=> $m->saveReviewer($assignment,$pb,$rubric,[$c1=>'11',$c2=>'9'],null,[])));
check('reject missing criterion',rejects(fn()=> $m->saveReviewer($assignment,$pb,$rubric,[$c1=>'8'],null,[])));
check('save score',$m->saveReviewer($assignment,$pb,$rubric,[$c1=>'8',$c2=>'9'],null,[]));
check('weighted score',abs((float)$m->reviewerForm($assignment,$pb)['evaluation']['total_score']-8.6)<0.0001);
check('update score',$m->saveReviewer($assignment,$pb,$rubric,[$c1=>'9',$c2=>'9'],null,[]));
$s=$pdo->prepare("SELECT COUNT(*) FROM rubric_evaluations WHERE assignment_id=? AND form_type='reviewer'");$s->execute([$assignment]);check('no duplicate',(int)$s->fetchColumn()===1);
$s=$pdo->prepare("UPDATE rubric_evaluations SET status='locked' WHERE assignment_id=?");$s->execute([$assignment]);check('locked score',rejects(fn()=> $m->saveReviewer($assignment,$pb,$rubric,[$c1=>'8',$c2=>'9'],null,[])));
}catch(Throwable $e){$fail++;echo 'FAIL exception: '.$e->getMessage().PHP_EOL;}
finally{
try{if($pdo->inTransaction())$pdo->rollBack();
foreach([['DELETE FROM rubric_evaluation_scores WHERE evaluation_id IN (SELECT id FROM rubric_evaluations WHERE assignment_id=?)',$assignment],['DELETE FROM rubric_evaluations WHERE assignment_id=?',$assignment],['DELETE FROM assignment_reviewers WHERE assignment_id=?',$assignment],['DELETE FROM topic_assignments WHERE id=?',$assignment],['DELETE FROM rubric_criteria WHERE rubric_id=?',$rubric],['DELETE FROM rubrics WHERE id=?',$rubric],['DELETE FROM topics WHERE id=?',$topic],['DELETE FROM internship_periods WHERE id=?',$period]] as [$sql,$id]){if($id){$s=$pdo->prepare($sql);$s->execute([$id]);}}
foreach($users as $id){$s=$pdo->prepare('DELETE FROM users WHERE id=?');$s->execute([$id]);}echo "Cleanup OK\n";
}catch(Throwable $e){$fail++;echo 'FAIL cleanup: '.$e->getMessage().PHP_EOL;}}
echo $fail === 0 ? "Tất cả PASS\n" : "$fail FAIL\n";exit($fail?1:0);
