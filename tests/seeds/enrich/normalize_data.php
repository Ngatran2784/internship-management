<?php
declare(strict_types=1);
/** Read-only semantic plan by default. Apply only on a backed-up, explicitly named database.
 * php normalize_data.php <database> <plan.json> [--apply] [--confirm-main-db]
 * Does not alter IDs, assignments, wishes, quotas, dates, grades, users or real profiles.
 */
if (PHP_SAPI !== 'cli' || !preg_match('/^(internship_management|internship_roles_[a-z0-9_]+)$/D',$argv[1]??'') || empty($argv[2])) exit(1);
$db=$argv[1];$apply=in_array('--apply',$argv,true);
if($apply&&$db==='internship_management'&&!in_array('--confirm-main-db',$argv,true))exit("Back up first and explicitly confirm the primary database.\n");
$pdo=new PDO("mysql:host=127.0.0.1;port=3306;dbname=$db;charset=utf8mb4",'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$bank=require __DIR__.'/bank_topics.php';require __DIR__.'/text.php';
$seed=(string)file_get_contents(dirname(__DIR__,3).'/database/02_seed_data.sql');
preg_match_all('/INSERT INTO `topics` .*?VALUES \((\d+),/',$seed,$matches);$seedIds=array_flip(array_map('intval',$matches[1]));
preg_match_all('/INSERT INTO `users` .*?VALUES \((\d+),/',$seed,$matches);$seedUsers=array_flip(array_map('intval',$matches[1]));
preg_match_all('/INSERT INTO `internship_logs` .*?VALUES \((\d+),/',$seed,$matches);$seedLogs=array_flip(array_map('intval',$matches[1]));
preg_match_all('/INSERT INTO `internship_positions` .*?VALUES \((\d+),/',$seed,$matches);$seedPositions=array_flip(array_map('intval',$matches[1]));
$q=function(string $sql,array $params=[])use($pdo){$s=$pdo->prepare($sql);$s->execute($params);return $s->fetchAll();};
$plan=['database'=>$db,'reviewed_topics'=>0,'seed_topics'=>0,'domain_mismatches'=>0,'topics'=>[],'updates'=>[],'lecturers'=>[],'student_profiles_changed'=>0];
$byTopic=[];$lecturerDomains=[];
foreach($q('SELECT t.*,d.fields metadata,d.supervisor_id FROM topics t LEFT JOIN project_topic_details d ON d.topic_id=t.id ORDER BY t.id') as $t){
    $plan['reviewed_topics']++;$id=(int)$t['id'];$domain=null;$subject=topicSubject($t['name']);
    foreach($bank['subjects'] as $dk=>$subjects)foreach($subjects as $s){if(mb_strtolower($s)===mb_strtolower($subject))$domain=$dk;}
    $legacyDomains=['DT-2026-001'=>'web','DT-2026-002'=>'nlp','DT-2026-003'=>'mobile','DT-2026-004'=>'security','DT-2026-005'=>'web',
        'DA-2026-001'=>'ai','DA-2026-002'=>'data','DA-2026-003'=>'iot','DA-2026-004'=>'security','DA-2026-005'=>'nlp','DT05'=>'web','DT01'=>'web'];
    if(!$domain&&isset($legacyDomains[$t['code']]))$domain=$legacyDomains[$t['code']];
    // Six hand-authored counterexample titles stay in their explicitly identified discipline.
    if($domain===null&&preg_match('/thuật toán|Min-Cost Max-Flow|bài toán phân công|tối ưu bố trí|tối ưu hóa tổ hợp/iu',$t['name']))$domain='algo';
    if($domain===null&&preg_match('/kiểm thử/iu',$t['name']))$domain='testing';
    $old=$t['metadata']!==null?json_decode($t['metadata'],true,512,JSON_THROW_ON_ERROR):null;
    $isSeed=isset($seedIds[$id]);if($isSeed)$plan['seed_topics']++;
    $mismatch=$isSeed&&$domain!==null&&$old!==null&&!in_array($bank['domains'][$domain]['label'],$old['fields']??[],true);
    if($mismatch)$plan['domain_mismatches']++;
    $plan['topics'][]=['id'=>$id,'code'=>$t['code'],'name'=>$t['name'],'domain'=>$domain,'old_fields'=>$old['fields']??[],
        'mismatch'=>$mismatch,'seed'=>$isSeed,'metadata_present'=>$old!==null,'type'=>$t['type'],'status'=>$t['status']];
    if(!$isSeed||$domain===null)continue;
    $d=$bank['domains'][$domain];
    $tech=topicTechnologies($d,$t['name'],$old['technology']??[]);
    $meta=$old??[];
    $meta['fields']=[$d['label']];$meta['technology']=$tech;
    $meta['skills']=$mismatch||!$old?array_slice($d['skills'],0,2):($old['skills']??array_slice($d['skills'],0,2));
    $meta['requirements']=$mismatch&&!empty($old['requirements'])?[$d['skills'][0]]:($old['requirements']??[]);
    $meta['keywords']=array_values(array_slice(array_filter(preg_split('/\s+/u',$subject),fn($w)=>mb_strlen($w)>=4),0,4));
    $meta['difficulty']=$old['difficulty']??['trung bình'];
    $metadataChanged=$old!==null&&$meta!==$old;
    if($metadataChanged)$plan['updates'][]=['table'=>'project_topic_details','key'=>['topic_id'=>$id],'values'=>['fields'=>json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
    // Rewrite only fabricated descriptions that contradict their subject/technology; keep the topic title.
    $badDescription=$mismatch||!$old||array_diff($old['technology']??[],$tech)||count($old['technology']??[])<2;
    if($badDescription){
        $company='';if(preg_match('/ Đề tài thực hiện tại .+$/u',$t['description'],$m))$company=$m[0];
        $description='Đề tài tập trung vào '.$subject.'. Sinh viên khảo sát yêu cầu, thiết kế và cài đặt giải pháp bằng '.implode(' và ',$tech)
            .', sau đó kiểm tra và đánh giá kết quả. Sản phẩm gồm: '.implode('; ',array_slice($d['artifacts'],0,3)).', kèm tài liệu kỹ thuật.'.$company;
        if($description!==$t['description'])$plan['updates'][]=['table'=>'topics','key'=>['id'=>$id],'values'=>['description'=>$description]];
    }
    $byTopic[$id]=['topic'=>$t,'domain'=>$d,'metadata'=>$meta,'changed'=>$metadataChanged||$badDescription];
    if($t['supervisor_id']&&isset($seedUsers[(int)$t['supervisor_id']]))$lecturerDomains[(int)$t['supervisor_id']][$domain]=true;
}
foreach($lecturerDomains as $id=>$domains){
    $row=$q("SELECT fields FROM project_profiles WHERE user_id=? AND kind='lecturer'",[$id])[0]??null;if(!$row)continue;
    $old=json_decode($row['fields'],true,512,JSON_THROW_ON_ERROR);$meta=$old;
    foreach(array_keys($domains) as $dk){$d=$bank['domains'][$dk];
        if(in_array($d['label'],$meta['fields']??[],true))continue;
        foreach(['fields'=>[$d['label']],'technology'=>array_slice($d['tech'],0,2),'skills'=>array_slice($d['skills'],0,2)] as $key=>$values){$meta[$key]=array_values(array_unique(array_merge($meta[$key]??[],$values)));}
    }
    if($old!==$meta){$plan['lecturers'][]=$id;$plan['updates'][]=['table'=>'project_profiles','key'=>['user_id'=>$id,'kind'=>'lecturer'],'values'=>['fields'=>json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];}
}
foreach($byTopic as $id=>$info){
    if(!$info['changed'])continue;$t=$info['topic'];$d=$info['domain'];$d['tech']=$info['metadata']['technology'];
    foreach($q('SELECT l.* FROM internship_logs l JOIN topic_assignments a ON a.id=l.assignment_id WHERE a.topic_id=?',[$id]) as $log){
        // Only the seed log IDs are selected by the topic's exact seed identity; preserve status and confirmations.
        if(!isset($seedLogs[(int)$log['id']]))continue;
        $max=(int)$q('SELECT MAX(week_number) n FROM internship_logs WHERE assignment_id=?',[$log['assignment_id']])[0]['n'];
        [$work,$diff,$next]=logContent($d,$t['name'],(int)$log['week_number'],max(1,$max),(int)$log['student_id']);
        $values=['work_done'=>$work,'difficulties'=>$diff,'plan_next_week'=>$next];
        if($log['work_done']!==$work||$log['difficulties']!==$diff||$log['plan_next_week']!==$next)$plan['updates'][]=['table'=>'internship_logs','key'=>['id'=>(int)$log['id']],'values'=>$values];
    }
    foreach($q('SELECT id,description,requirements FROM internship_positions WHERE topic_id=?',[$id]) as $position){
        if(!isset($seedPositions[(int)$position['id']]))continue;
        $values=['description'=>'Tham gia thực hiện: '.topicSubject($t['name']).'.',
            'requirements'=>'Kiến thức nền tảng: '.implode(', ',$info['metadata']['skills']).'; công nghệ: '.implode(', ',$info['metadata']['technology']).'. Được hướng dẫn bổ sung trong quá trình thực tập.'];
        if($position['description']!==$values['description']||$position['requirements']!==$values['requirements'])
            $plan['updates'][]=['table'=>'internship_positions','key'=>['id'=>(int)$position['id']],'values'=>$values];
    }
}
$plan['update_counts']=array_count_values(array_column($plan['updates'],'table'));
file_put_contents($argv[2],json_encode($plan,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
if($apply){$pdo->beginTransaction();try{foreach($plan['updates'] as $u){
    $set=implode(',',array_map(fn($c)=>"`$c`=?",array_keys($u['values'])));$where=implode(' AND ',array_map(fn($c)=>"`$c`=?",array_keys($u['key'])));
    $pdo->prepare("UPDATE `{$u['table']}` SET $set WHERE $where")->execute([...array_values($u['values']),...array_values($u['key'])]);
}$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}}
echo json_encode(['topics'=>$plan['reviewed_topics'],'seed'=>$plan['seed_topics'],'mismatched_domains'=>$plan['domain_mismatches'],'updates'=>$plan['update_counts'],'applied'=>$apply],JSON_UNESCAPED_UNICODE)."\n";
