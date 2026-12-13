<?php
declare(strict_types=1);
// Công cụ nội bộ (không phải tệp cài đặt): bổ sung doanh nghiệp, vị trí, Rubric, chấm điểm, nhật ký hệ thống
// vào DB cách ly trước khi xuất 02_seed_data.sql.
use App\Core\Database;
use App\Models\{Enterprise,InternshipPosition,PositionPlacement,RubricEvaluation};
if (PHP_SAPI !== 'cli' || !getenv('INTERNSHIP_TEST_DB')) { exit(1); }
require dirname(__DIR__, 2) . '/public/index.php';
$pdo = Database::getConnection();
$one = fn(string $s, array $p = []) => (function() use ($pdo,$s,$p){ $st=$pdo->prepare($s); $st->execute($p); return $st->fetch(PDO::FETCH_ASSOC) ?: null; })();
$all = fn(string $s, array $p = []) => (function() use ($pdo,$s,$p){ $st=$pdo->prepare($s); $st->execute($p); return $st->fetchAll(PDO::FETCH_ASSOC); })();
$admin = (int)$one("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name='admin' ORDER BY u.id LIMIT 1")['id'];

// 1. Doanh nghiệp (hư cấu) và đại diện.
$ents = [
 ['DN-SAOVIET','Công ty TNHH Giải pháp Phần mềm Sao Việt','Phát triển phần mềm','Quận 1, Thành phố Hồ Chí Minh'],
 ['DN-HAIDANG','Công ty Cổ phần Công nghệ Hải Đăng','Hệ thống thông tin','Quận Hải Châu, Đà Nẵng'],
 ['DN-BENTHANH','Công ty TNHH Dữ liệu và Trí tuệ nhân tạo Bến Thành','Dữ liệu và AI','Quận 3, Thành phố Hồ Chí Minh'],
 ['DN-LACHONG','Công ty Cổ phần Giải pháp Số Lạc Hồng','Chuyển đổi số','Thành phố Thủ Đức'],
];
$E = new Enterprise($pdo); $entIds = [];
foreach ($ents as $i => [$code,$name,$industry,$addr]) {
  $id = $E->create(['code'=>$code,'name'=>$name,'industry'=>$industry,'address'=>$addr,'contact_email'=>strtolower($code).'@cnpm.example.invalid','contact_phone'=>'0280000'.sprintf('%04d',$i+1),'description'=>'Doanh nghiệp tiếp nhận sinh viên thực tập chuyên ngành công nghệ thông tin.'], $admin);
  $entIds[$i] = $id;
}
$reps = $all("SELECT u.id,u.username,u.status FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name='enterprise' ORDER BY u.username");
$repEnt = [];
foreach ($reps as $i => $r) { $e = $entIds[$i % 4]; $repEnt[(int)$r['id']] = $e;
  if ((int)$r['status'] === 1) $E->addRepresentative($e, (int)$r['id'], 'Đại diện tiếp nhận thực tập', $i < 4); }
echo count($entIds)." doanh nghiệp, ".count($reps)." đại diện\n";

// 2. Vị trí thực tập theo đề tài do đại diện doanh nghiệp đề xuất, và tiếp nhận sinh viên đã công bố.
$P = new InternshipPosition($pdo); $PL = new PositionPlacement($pdo);
$topics = $all("SELECT t.id,t.code,t.name,t.description,t.max_students,t.period_id,t.proposer_id,p.status pstatus FROM topics t JOIN internship_periods p ON p.id=t.period_id JOIN users u ON u.id=t.proposer_id WHERE p.type='internship' AND p.status='active' AND t.status='approved' AND u.username LIKE 'DN%' ORDER BY t.id");
$modes = ['hybrid','onsite','remote']; $n=0; $placed=0;
foreach ($topics as $i => $t) {
  $e = $repEnt[(int)$t['proposer_id']] ?? null; if (!$e) continue;
  $pid = $P->create(['enterprise_id'=>$e,'period_id'=>(int)$t['period_id'],'topic_id'=>(int)$t['id'],'code'=>'VT-'.$t['code'],'title'=>$t['name'],'description'=>$t['description'],'requirements'=>'Nắm vững kiến thức nền tảng chuyên ngành, đọc hiểu tài liệu kỹ thuật tiếng Anh, làm việc nhóm.','work_location'=>'Theo địa chỉ doanh nghiệp','work_mode'=>$modes[$i%3],'capacity'=>max(1,(int)$t['max_students']),'mentor_user_id'=>(int)$t['proposer_id']], $admin);
  $P->transition($pid, InternshipPosition::STATUS_OPEN); $n++;
  foreach ($all("SELECT a.id FROM topic_assignments a WHERE a.topic_id=? AND a.status='published' ORDER BY a.id",[(int)$t['id']]) as $a) { $PL->place($pid,(int)$a['id'],$admin,'Tiếp nhận theo đề tài được phân công.'); $placed++; }

}
echo "$n vị trí, $placed tiếp nhận\n";

// 3. Rubric cho đợt đang thực hiện.
$prop = require __DIR__.'/rubric_proposal.php';
$map = ['TT-CHUYENMON-CNTT'=>$prop['HK1-2026-TT'],'DA-THUCHIEN-CNTT'=>$prop['HK2-2026-DA']];
foreach ($map as $code=>$forms) { $per=(int)$one('SELECT id FROM internship_periods WHERE code=?',[$code])['id'];
  foreach ($forms as $type=>$ru) {
    $pdo->prepare("INSERT INTO rubrics (period_id,form_type,name,description,max_score,status,created_by) VALUES (?,?,?,?,10.00,'active',?)")->execute([$per,$type,$ru['name'],$ru['description'],$admin]);
    $rid=(int)$pdo->lastInsertId();
    foreach ($ru['criteria'] as $o=>[$c,$ti,$w,$d]) $pdo->prepare('INSERT INTO rubric_criteria (rubric_id,code,title,description,weight,max_score,sort_order) VALUES (?,?,?,?,?,10.00,?)')->execute([$rid,$c,$ti,$d,number_format($w,2,'.',''),$o+1]);
  } }
echo "rubric ok\n";

// 4. Chấm điểm bằng model: hướng dẫn và phản biện cho một phần phân công đã công bố.
$RE = new RubricEvaluation($pdo); $sup=$rev=$locked=0; $errs=[];
foreach (['TT-CHUYENMON-CNTT','DA-THUCHIEN-CNTT'] as $code) {
  $rows = $all("SELECT a.id,a.lecturer_id,(SELECT r.lecturer_id FROM assignment_reviewers r WHERE r.assignment_id=a.id LIMIT 1) reviewer_id FROM topic_assignments a JOIN internship_periods p ON p.id=a.period_id WHERE p.code=? AND a.status='published' ORDER BY a.id LIMIT 12",[$code]);
  foreach ($rows as $k=>$a) {
    try {
      $f = $RE->supervisorForm((int)$a['id'],(int)$a['lecturer_id']);
      if ($f && $f['editable']) { $sc=$cm=[]; foreach ($f['criteria'] as $c){ $sc[$c['id']]=(string)(6.5+(($k+$c['id'])%7)*0.5); $cm[$c['id']]='Đáp ứng yêu cầu của tiêu chí.'; }
        $RE->saveSupervisor((int)$a['id'],(int)$a['lecturer_id'],(int)$f['rubric']['id'],$sc,'Hoàn thành nhiệm vụ theo kế hoạch.',$cm); $sup++; }
      if ($a['reviewer_id']) { $f = $RE->reviewerForm((int)$a['id'],(int)$a['reviewer_id']);
        if ($f && $f['editable']) { $sc=$cm=[]; foreach ($f['criteria'] as $c){ $sc[$c['id']]=(string)(6+(($k*2+$c['id'])%8)*0.5); $cm[$c['id']]='Nội dung phù hợp với yêu cầu.'; }
          $RE->saveReviewer((int)$a['id'],(int)$a['reviewer_id'],(int)$f['rubric']['id'],$sc,'Báo cáo đạt yêu cầu phản biện.',$cm); $rev++; } }
      if ($k < 6) { $RE->lockResult((int)$a['id'],$admin); $locked++; if ($k < 3) $RE->publishResult((int)$a['id']); }
    } catch (Throwable $e) { $errs[$e->getMessage()] = ($errs[$e->getMessage()] ?? 0) + 1; }
  } }
echo "chấm: hướng dẫn $sup, phản biện $rev, khóa $locked\n"; print_r($errs);

// 5. Nhật ký hệ thống mẫu.
$ins=$pdo->prepare("INSERT INTO audit_logs (actor_id,actor_name,actor_role,action,target_type,target_id,result,description,ip_address,created_at) VALUES (?,?,?,?,?,?, 'success', ?, '127.0.0.1', ?)");
$au=$one('SELECT id,full_name FROM users WHERE id=?',[$admin]);
foreach ([['login','user',$admin,'Đăng nhập thành công','-3 day'],['create','period',(int)$one("SELECT id FROM internship_periods WHERE code='DA-CHUANBI-CNTT'")['id'],'Tạo đợt đồ án chuẩn bị','-2 day'],['settings','system_settings',null,'Lưu cấu hình hệ thống','-1 day']] as [$a,$tt,$tid,$d,$off]) $ins->execute([$admin,$au['full_name'],'admin',$a,$tt,$tid,$d,(new DateTime($off))->format('Y-m-d H:i:s')]);
echo "xong\n";
