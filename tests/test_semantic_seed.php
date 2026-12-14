<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!preg_match('/^internship_roles_[a-z0-9_]+$/D',getenv('INTERNSHIP_TEST_DB')?:''))exit(1);
require dirname(__DIR__).'/public/index.php';
use App\Core\Database;
use App\Services\ProjectMatchingService;
$p=Database::getConnection();$bank=require __DIR__.'/seeds/enrich/bank_topics.php';require __DIR__.'/seeds/enrich/text.php';$passed=0;
function semanticCheck(string $label,bool $ok):void{global $passed;if(!$ok)throw new RuntimeException('FAIL '.$label);$passed++;echo "PASS $label\n";}
$canonical=[];foreach($bank['subjects'] as $domain=>$subjects)foreach($subjects as $subject)$canonical[mb_strtolower($subject)]=$domain;
$checked=$badDomain=$badTech=$badTeacher=0;
foreach($p->query("SELECT t.name,t.code,d.fields,d.supervisor_id,l.fields lecturer_profile FROM topics t JOIN project_topic_details d ON d.topic_id=t.id LEFT JOIN project_profiles l ON l.user_id=d.supervisor_id AND l.kind='lecturer' WHERE t.code REGEXP '^(TT|DA)(2526|2627)-'")->fetchAll() as $t){
    $key=mb_strtolower(topicSubject($t['name']));$domain=$canonical[$key]??null;
    if(!$domain)continue;$checked++;$m=json_decode($t['fields'],true,512,JSON_THROW_ON_ERROR);$d=$bank['domains'][$domain];$l=json_decode($t['lecturer_profile']??'{}',true,512,JSON_THROW_ON_ERROR);
    if(!in_array($d['label'],$m['fields']??[],true))$badDomain++;
    if(array_diff($m['technology']??[],$d['tech']))$badTech++;
    if(!in_array($d['label'],$l['fields']??[],true))$badTeacher++;
}
semanticCheck('Every structured seeded topic reviewed against the subject bank', $checked===189);
semanticCheck('Topic subject agrees with its domain for all 189 structured topics',$badDomain===0);
semanticCheck('Technologies are from the matching actual domain catalog',$badTech===0);
semanticCheck('Fictitious supervisor profile covers the supervised discipline',$badTeacher===0);
semanticCheck('Generator honors an explicit Cypress topic',topicTechnologies($bank['domains']['testing'],'Khung kiểm thử giao diện bằng Cypress',['junit','jmeter'])===['cypress','selenium']);
semanticCheck('Generator honors a VPN subject',topicTechnologies($bank['domains']['network'],'Mạng riêng ảo VPN',['zabbix'])===['wireguard','pfsense']);
semanticCheck('A single suitable technology is not artificially replaced',topicTechnologies($bank['domains']['database'],'Kho dữ liệu',['mysql'])===['mysql']);
// Bộ cài hiện hành giữ ba mã ví dụ của người dùng. Trình sinh mới không cố giữ tên theo mã
// khi đã bỏ lỗi mượn chủ đề; vẫn kiểm tra toàn bộ 189 tên/metadata ở trên trong cả hai chế độ.
if(!in_array('--generated-fixture',$argv,true))foreach(['01','02','03'] as $suffix){$s=$p->prepare("SELECT d.fields FROM topics t JOIN project_topic_details d ON d.topic_id=t.id WHERE t.code=?");$s->execute(['DA2627-HK2B-'.$suffix]);$m=json_decode($s->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    semanticCheck("DA2627-HK2B-$suffix is networking, not database/mobile/AI",$m['fields']===['mạng máy tính']&&in_array('định tuyến và chuyển mạch',$bank['domains']['network']['skills'],true)&&!array_intersect($m['technology'],['mongodb','redis','kotlin','opencv']));
}
$svc=new ProjectMatchingService($p);$scores=[];$pairs=0;
foreach($p->query("SELECT id FROM internship_periods WHERE type='graduation_project'")->fetchAll(PDO::FETCH_COLUMN) as $period){$s=$svc->snapshot((int)$period);$in=ProjectMatchingService::inputs($s);
    foreach($in['eligible'] as $student)foreach($in['topics'] as $topic){[$score]=ProjectMatchingService::similarity($in['profiles']['student'][$student]??[],$topic['metadata'],$in['profiles']['lecturer'][(int)$topic['supervisor_id']]??[],$topic);if($score<0||$score>100)throw new RuntimeException('Score out of range');$scores[]=$score;$pairs++;}
}
semanticCheck('Every eligible student/topic pair has a score in 0..100',$pairs>1000);
semanticCheck('Profiles remain diverse, with zero, low and higher matches',min($scores)===0&&max($scores)>15&&count(array_filter($scores,fn($s)=>$s>0&&$s<=15))>0);
echo "$passed PASS, 0 FAIL; $pairs score pairs, range ".min($scores).'..'.max($scores)."\n";
