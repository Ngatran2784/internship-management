<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\Role;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Chọn một cơ sở dữ liệu trình bày riêng bằng INTERNSHIP_TEST_DB.\n");
    exit(1);
}
require dirname(__DIR__, 2) . '/public/index.php';
require __DIR__ . '/academic_comparison.php';

$pdo = Database::getConnection();
$db = getenv('INTERNSHIP_TEST_DB');
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $db) {
    throw new RuntimeException('Kết nối không trỏ tới cơ sở dữ liệu đã chọn.');
}
$roleIds = $pdo->query('SELECT name,id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
if (count($roleIds) !== 5 || array_diff_key(Role::LABELS, $roleIds)) {
    throw new RuntimeException('Cơ sở dữ liệu phải có đúng năm vai trò chuẩn.');
}

$execute = static function (string $sql, array $params = []) use ($pdo): PDOStatement {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
};
$insert = static function (string $table, array $fields) use ($execute, $pdo): int {
    // Table and column names are constants from this seed.
    $columns = implode(',', array_keys($fields));
    $marks = implode(',', array_fill(0, count($fields), '?'));
    $execute("INSERT INTO $table ($columns) VALUES ($marks)", array_values($fields));
    return (int)$pdo->lastInsertId();
};
$day = static fn(int $offset): string => (new DateTimeImmutable('today'))->modify(sprintf('%+d days', $offset))->format('Y-m-d');
$json = static fn(mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$hash = substr(hash('sha256', $db), 0, 12);
$lockName = 'academic-seed-' . $hash;
if ((int)$execute('SELECT GET_LOCK(?, 5)', [$lockName])->fetchColumn() !== 1) {
    throw new RuntimeException('Bộ dữ liệu đang được tạo ở tiến trình khác.');
}

$schoolYear = (int)date('n') >= 8 ? (int)date('Y') : (int)date('Y')-1;
$year = $schoolYear . '–' . ($schoolYear+1);
$previousYear = ($schoolYear-1) . '–' . $schoolYear;
$semester = (int)date('n') >= 8 ? 'I' : 'II';
$periods = [
    'selection'=>['DA-TUYEN-CNTT','Đồ án tốt nghiệp – Học kỳ ' . $semester . ', năm học ' . $year,'graduation_project','active',-21,56,22,0,30],
    'projects'=>['DA-THUCHIEN-CNTT','Đồ án tốt nghiệp – Đợt thực hiện, năm học ' . $year,'graduation_project','active',-70,44,22,30,55],
    'internship'=>['TT-CHUYENMON-CNTT','Thực tập tốt nghiệp – Học kỳ ' . $semester . ', năm học ' . $year,'internship','active',-66,35,26,85,55],
    'archive'=>['TT-LUUTRU-CNTT','Thực tập tốt nghiệp – Học kỳ II, năm học ' . $previousYear,'internship','closed',-220,-120,10,0,10],
    'planning'=>['DA-CHUANBI-CNTT','Đồ án tốt nghiệp – Đợt chuẩn bị, năm học ' . $year,'graduation_project','draft',35,151,8,0,0],
    'allocation'=>['DA-PHANCONG-CNTT','Đồ án tốt nghiệp – Đợt phân công, năm học ' . $year,'graduation_project','active',-28,70,12,140,10],
];
$areas = [
    ['Thuật toán và cấu trúc dữ liệu','python','đồ thị','tối ưu lộ trình giao hàng','tìm đường trên mạng giao thông'],
    ['Trí tuệ nhân tạo','python','mô hình tri thức','phát triển trợ lý tra cứu học vụ','lập kế hoạch học tập cá nhân'],
    ['Học máy','python','phân tích dữ liệu','dự báo nhu cầu mượn sách','phân loại phản hồi môn học'],
    ['Thị giác máy tính','python','xử lý ảnh','nhận diện bệnh trên lá cây','phân loại ảnh rác tái chế'],
    ['Xử lý ngôn ngữ tự nhiên','python','xử lý văn bản','phân loại thư rác tiếng Việt','tóm tắt thông báo học vụ'],
    ['Phát triển website','php','web','quản lý thư viện điện tử','đặt lịch tư vấn sinh viên'],
    ['Phát triển ứng dụng di động','kotlin','ứng dụng di động','quản lý lịch học cá nhân','tìm tuyến xe buýt'],
    ['Cơ sở dữ liệu','mysql','cơ sở dữ liệu','quản lý kho hàng thông minh','đối soát chứng từ nhập kho'],
    ['An ninh mạng','python','bảo mật','giám sát cấu hình tài khoản','phân loại cảnh báo đăng nhập'],
    ['Điện toán đám mây','docker','triển khai','giám sát tài nguyên ứng dụng','sao lưu học liệu theo lịch'],
    ['Internet vạn vật','esp32','cảm biến','giám sát độ ẩm nhà kính','đo chất lượng không khí phòng học'],
    ['Khai phá dữ liệu','python','thống kê','phân tích nhu cầu sử dụng phòng học','phân nhóm phản hồi dịch vụ'],
    ['Hệ thống thông tin','php','nghiệp vụ','quản lý hồ sơ thực tập','quản lý lịch sử tư vấn sinh viên'],
];
$milestoneTitles = ['Khảo sát bài toán','Phân tích yêu cầu','Thiết kế hệ thống và cơ sở dữ liệu',
    'Xây dựng chức năng chính','Kiểm tra và hoàn thiện sản phẩm','Hoàn thiện báo cáo'];
$work = [
    'Phỏng vấn người phụ trách và tổng hợp quy trình hiện hành',
    'Đối chiếu yêu cầu giữa các nhóm sử dụng và mô tả tình huống ngoại lệ',
    'Hoàn thiện mô hình dữ liệu và kiểm tra khóa liên kết',
    'Xây dựng luồng xử lý chính và đối chiếu dữ liệu đầu vào',
    'Hoàn thiện giao diện, rà soát quyền truy cập và các trường hợp biên',
    'So sánh kết quả với tiêu chí ban đầu và tổng hợp các điểm cần cải tiến',
];
$notes = [
    ['Chưa thống nhất cách ghi nhận tình huống ngoại lệ.','Bổ sung minh họa và xin xác nhận từ người phụ trách.'],
    ['Hai biểu mẫu có cách đặt tên trường khác nhau.','Chuẩn hóa từ điển dữ liệu.'],
    ['Cần bổ sung tiêu chí nghiệm thu.','Chuẩn bị tình huống kiểm tra và ghi lại kết quả.'],
    ['Dữ liệu hiện tại chưa bao quát đủ trường hợp.','Bổ sung ví dụ và đối chiếu với phương án ban đầu.'],
    ['Công việc diễn ra theo kế hoạch.','Hoàn thiện tài liệu cho buổi trao đổi tiếp theo.'],
];
$root = dirname(__DIR__, 2);
$accountDir = (getenv('LOCALAPPDATA') ?: sys_get_temp_dir()) . '/InternshipManagement/Presentation';
$accountFile = $accountDir . '/academic-accounts-' . $hash . '.md';
$manifest = null;
$reports = $submissions = [];
$committed = false;
$exitCode = 0;

try {
    $marks = implode(',', array_fill(0, count($periods), '?'));
    $count = (int)$execute("SELECT COUNT(*) FROM internship_periods WHERE code IN ($marks)", array_column($periods,0))->fetchColumn();
    if ($count === count($periods)) {
        $pdo->beginTransaction();
        $added = seedComparisonCohort($pdo, $insert, $day, $json);
        $pdo->commit();
        echo $added ? "Đã bổ sung đợt chuyên đề; giữ nguyên sáu đợt trước.\n" : "Bộ hồ sơ học tập đã tồn tại; giữ nguyên dữ liệu.\n";
        return;
    }
    if ($count || file_exists($accountFile) || is_dir($root.'/public/uploads/reports/hoc-vu-'.$hash)) {
        throw new RuntimeException('Có dấu hiệu bộ hồ sơ đã tồn tại một phần. Dừng trước khi ghi dữ liệu.');
    }
    $password=bin2hex(random_bytes(8)).'Aa9!';
    $passwordHash=password_hash($password,PASSWORD_BCRYPT);
    $surname=['Nguyễn','Trần','Lê','Phạm','Hoàng','Phan','Vũ','Đặng','Bùi','Đỗ','Hồ','Ngô','Dương','Đinh','Võ'];
    $middle=['Minh','Thanh','Quang','Thu','Ngọc','Gia','Hải','Phương','Khánh','Hồng','Đức','Trọng','Lan','Bảo','Hoài'];
    $given=['An','Bình','Chi','Duy','Hạnh','Giang','Hiếu','Hương','Khoa','Linh','Nam','My','Quân','Trang','Việt','Yến','Trí'];
    $groups=['admin'=>['QT',2],'department_head'=>['BM',3],'lecturer'=>['GV',25],'student'=>['SV',150],'enterprise'=>['DN',12]];
    $users=$accounts=[];
    $pdo->beginTransaction();
    foreach ($groups as $role=>[$prefix,$total]) {
        for($i=0;$i<$total;$i++) {
            $n=count($accounts);
            $fullName=$surname[$n%15].' '.$middle[intdiv($n,15)%15].' '.$given[($n+$i*3)%17];
            $username=$prefix.sprintf('%05d',$i+24001);
            $active=!(($role==='lecturer'&&$i===24)||($role==='student'&&$i>=148)||($role==='enterprise'&&$i===11));
            $id=$insert('users',['username'=>$username,'email'=>strtolower($username).'@cnpm.example.invalid',
                'password'=>$passwordHash,'full_name'=>$fullName,'status'=>(int)$active]);
            $insert('user_roles',['user_id'=>$id,'role_id'=>$roleIds[$role]]);
            $dual=$role==='department_head'&&$i===0;
            if($dual) $insert('user_roles',['user_id'=>$id,'role_id'=>$roleIds['lecturer']]);
            $user=compact('id','username','fullName','active');
            $users[$role][]=$user;
            $accounts[]=$user+['role'=>Role::LABELS[$role].($dual?' và Giảng viên':'')];
            if(in_array($role,['student','lecturer'],true)) {
                $area=$areas[$i%13];
                $insert('project_profiles',['user_id'=>$id,'kind'=>$role,'fields'=>$json([
                    'fields'=>[mb_strtolower($area[0])],'technology'=>[$area[1]],'skills'=>[$area[2],'phân tích yêu cầu'],
                    'keywords'=>explode(' ',$area[3]),'research'=>[$area[3]],
                ])]);
            }
        }
    }

    $topicNo=0;
    foreach($periods as $key=>[$code,$name,$type,$status,$start,$end,$size,$first,$total]) {
        $pid=$insert('internship_periods',['code'=>$code,'name'=>$name,'type'=>$type,'status'=>$status,'start_date'=>$day($start),
            'end_date'=>$day($end),'description'=>'Kế hoạch hướng dẫn và theo dõi của ngành Công nghệ thông tin.']);
        $project=$type==='graduation_project';
        $approved=[];
        for($i=0;$i<$size;$i++) {
            $area=$areas[$i%13];
            $theme=$area[3+intdiv($i,13)%2];
            $supervisor=$users['lecturer'][$i%24]['id'];
            $enterprise=!$project && $i%3===0;
            $proposer=$enterprise?$users['enterprise'][$i%11]['id']:$supervisor;
            $state=$i<$size-3?'approved':['draft','pending','rejected'][$i-($size-3)];
            $verb=['selection'=>'Nghiên cứu giải pháp','projects'=>'Xây dựng hệ thống','internship'=>'Triển khai nghiệp vụ',
                'archive'=>'Khảo sát quy trình','planning'=>'Đề xuất kiến trúc cho bài toán','allocation'=>'Phát triển nguyên mẫu'][$key];
            $title="$verb $theme";
            $id=$insert('topics',['code'=>sprintf('CNTT-%03d',++$topicNo),'name'=>$title,
                'description'=>"Lĩnh vực {$area[0]}. Khảo sát bài toán {$theme}, thiết kế giải pháp bằng {$area[1]} và đối chiếu với tiêu chí nghiệp vụ.",
                'type'=>$type,'period_id'=>$pid,'proposer_id'=>$proposer,'max_students'=>4,'status'=>$state,
                'created_at'=>$day(min(0,$start-3)).' 08:00:00','updated_at'=>$day(min(0,$start)).' 09:00:00']);
            if(in_array($state,['approved','rejected'],true)) {
                $insert('topic_approvals',['topic_id'=>$id,'reviewer_id'=>$users['department_head'][$i%3]['id'],'decision'=>$state,
                    'comments'=>$state==='approved'?'Phạm vi, công cụ và sản phẩm bàn giao phù hợp với đợt.':'Cần thu hẹp mục tiêu và bổ sung tiêu chí đánh giá trước khi gửi lại.',
                    'created_at'=>$day(min(0,$start)).' 09:00:00']);
            }
            if($project) {
                $insert('project_topic_details',['topic_id'=>$id,'supervisor_id'=>$supervisor,'fields'=>$json([
                    'fields'=>[mb_strtolower($area[0])],'keywords'=>explode(' ',$theme),'technology'=>[$area[1]],
                    'skills'=>[$area[2]],'requirements'=>[],'difficulty'=>[$i%4===0?'nâng cao':'trung bình'],
                ])]);
                if($state==='approved') $insert('project_supervisor_quotas',['period_id'=>$pid,'lecturer_id'=>$supervisor,'slots'=>$key==='selection'&&$i===0?1:5]);
            }
            if($state==='approved') $approved[]=compact('id','title','theme','area','supervisor','proposer','enterprise');
        }
        $milestones=[];
        foreach($milestoneTitles as $i=>$title) {
            $scheduled = ['selection'=>7,'allocation'=>10];
            if (isset($scheduled[$key])) {
                $from=$scheduled[$key]+$i*7;
                $due=$from+6;
            } else {
                $from=$start+($i<4?$i*10:($i===4?63:79));
                $due=$from+9;
            }
            $mState=$from>0?'pending':($due>=0?'active':($i===2&&$status!=='closed'?'overdue':'completed'));
            $mid=$insert('milestones',['period_id'=>$pid,'title'=>$title,'description'=>$work[$i].' và ghi nhận kết quả để người phụ trách phản hồi.',
                'start_date'=>$day($from),'due_date'=>$day($due).' 23:59:59','order_index'=>$i+1,'status'=>$mState,'created_by'=>$users['admin'][0]['id']]);
            $milestones[]=['id'=>$mid,'title'=>$title,'due'=>$due];
        }

        for($i=0;$i<$total;$i++) {
            $student=$users['student'][$first+$i];
            if(!$student['active']) continue;
            if($project) $insert('project_eligible_students',['period_id'=>$pid,'student_id'=>$student['id']]);
            if($key==='selection'&&$i>=27) continue;
            $published=in_array($key,['projects','internship','archive'],true);
            $draft=$key==='allocation'&&$i<2;
            $slot=($key==='selection'&&$i<9)?0:$i%count($approved);
            $lead=$approved[$slot];
            $choices=[$lead,$approved[($slot+1)%count($approved)],$approved[($slot+3)%count($approved)]];
            $wishCount=$i%13===0?1:($i%13===1?2:3);
            $sent=$day($start+1+($i%7)).' 08:'.sprintf('%02d',$i%60).':00';
            foreach(array_slice($choices,0,$wishCount) as $n=>$choice) {
                $insert('topic_wishes',['student_id'=>$student['id'],'topic_id'=>$choice['id'],'period_id'=>$pid,'priority'=>$n+1,
                    'status'=>$n===0&&$published?'approved':'pending','created_at'=>$sent]);
                if($project&&($n===0||$i%7!==0)) {
                    $decision=($published||$draft||$i%11!==4)?($i%7===2?'low':'accepted'):'rejected';
                    $insert('project_preferences',['topic_id'=>$choice['id'],'student_id'=>$student['id'],'lecturer_id'=>$choice['supervisor'],
                        'decision'=>$decision,'preference_rank'=>1+$i%5,
                        'reason'=>$decision==='rejected'?'Đề tài cần kinh nghiệm xử lý dữ liệu chuyên sâu hơn.':'Đã đối chiếu hướng nghiên cứu và kế hoạch thực hiện.']);
                }
            }
            if($key==='selection'&&$i%4===0) {
                $backup=$approved[($slot+6)%count($approved)];
                $insert('project_fallbacks',['period_id'=>$pid,'student_id'=>$student['id'],'topic_id'=>$backup['id'],'created_at'=>$sent]);
                $insert('project_preferences',['topic_id'=>$backup['id'],'student_id'=>$student['id'],'lecturer_id'=>$backup['supervisor'],
                    'decision'=>'confirmed','reason'=>'Bộ môn đã xác nhận lựa chọn dự phòng của sinh viên.']);
            }
            if(!$published&&!$draft) continue;
            $aid=$insert('topic_assignments',['period_id'=>$pid,'student_id'=>$student['id'],'topic_id'=>$lead['id'],'lecturer_id'=>$lead['supervisor'],
                'matched_wish_priority'=>1,'assignment_method'=>'manual','status'=>$published?'published':'draft',
                'assigned_by'=>$users['department_head'][0]['id'],'notes'=>'Phân công theo nguyện vọng thứ nhất đã được xác nhận.',
                'assigned_at'=>$day($start+8).' 09:00:00']);
            if($key==='allocation'&&$i===0) $insert('project_assignment_locks',['assignment_id'=>$aid]);
            if($project&&($published||$i===0)) $insert('assignment_reviewers',['assignment_id'=>$aid,'lecturer_id'=>$users['lecturer'][($slot+7)%24]['id']]);
            if(!$published) continue;
            $reviewer=$lead['enterprise']&&$i%2===0?$lead['proposer']:$lead['supervisor'];
            foreach(array_slice($work,0,$key==='archive'?2:6) as $week=>$task) {
                [$difficulty,$next]=$notes[($i+$week)%5];
                $date=$day($start+12+$week*7+($i%3));
                $logStatus=$week<4?'confirmed':($week===4&&$i%7===0?'rejected':($week===5&&$i%4===0?'draft':'submitted'));
                $reviewed=in_array($logStatus,['confirmed','rejected'],true);
                $insert('internship_logs',['assignment_id'=>$aid,'student_id'=>$student['id'],'period_id'=>$pid,'week_number'=>$week+1,
                    'log_date'=>$date,'work_done'=>"$task cho nội dung {$lead['theme']}. Đã tổng hợp kết quả liên quan đến {$lead['area'][2]}.",
                    'difficulties'=>$difficulty,'plan_next_week'=>$next,'status'=>$logStatus,'created_at'=>$date.' 17:00:00','updated_at'=>$date.' 18:00:00',
                    'supervisor_comment'=>$reviewed?($logStatus==='confirmed'?'Đã đối chiếu với kế hoạch tuần.':'Hãy bổ sung dẫn chứng và nêu rõ đầu việc tuần tới.'):null,
                    'confirmed_by'=>$reviewed?$reviewer:null,'confirmed_at'=>$reviewed?$date.' 18:00:00':null]);
            }
            $reportCount=$key==='archive'?1:2+($i%10===0?1:0);
            for($n=0;$n<$reportCount;$n++) {
                $phase=$milestones[$n+1];
                $offset=$phase['due']+(($i+$n)%6===0?2:-2);
                $date=$day($offset);
                $variant=($i+$n)%11;
                $state=$key==='archive'?'approved':($variant===0?'submitted':($variant<=2?'resubmit_required':($variant<=4?'reviewing':'approved')));
                $version=$variant===5?2:1;
                $title=$phase['title'].' – '.$student['username'];
                $report=$insert('internship_reports',['milestone_id'=>$phase['id'],'assignment_id'=>$aid,'student_id'=>$student['id'],'period_id'=>$pid,
                    'title'=>$title,'current_version'=>$version,'status'=>$state,'submitted_at'=>$date.' 16:30:00',
                    'created_at'=>$day($offset-($version-1)).' 16:30:00','updated_at'=>$date.' 18:00:00']);
                for($v=1;$v<=$version;$v++) {
                    $file='Ho-so-'.$student['username'].'-'.($n+1).'-'.$v.'.pdf';
                    $relative='uploads/reports/hoc-vu-'.$hash.'/'.$code.'/'.$file;
                    $fileDate=$day($offset-($version-$v));
                    $reports[]=['path'=>$root.'/public/'.$relative,'title'=>$title,'period'=>$name,
                        'student'=>'Sinh viên: '.$student['fullName'].' · '.$student['username'],'topic'=>'Đề tài: '.$lead['title'],
                        'date'=>"Ngày nộp: $fileDate · Phiên bản $v",'scope'=>'Khảo sát bài toán '.$lead['theme'].' và đối chiếu với quy trình hiện hành.',
                        'result'=>$work[$n+1].'. '.$notes[($i+$n)%5][0],'next'=>$notes[($i+$n)%5][1]];
                    $submissions[]=['report'=>$report,'version'=>$v,'file'=>$file,'path'=>$relative,'date'=>$fileDate,
                        'late'=>(int)(($offset-($version-$v))>$phase['due']),'reviewer'=>$reviewer,'state'=>$v<$version?'resubmit_required':$state,
                        'phase'=>$phase['title']];
                }
            }
        }
    }
    seedComparisonCohort($pdo, $insert, $day, $json);
    $manifest=tempnam(sys_get_temp_dir(),'academic-reports-');
    file_put_contents($manifest,$json($reports));
    $python=getenv('INTERNSHIP_PYTHON') ?: 'python';
    $process=proc_open([$python,__DIR__.'/render_academic_reports.py',$manifest],[1=>STDOUT,2=>STDERR],$pipes);
    if(!is_resource($process)||proc_close($process)!==0) {
        throw new RuntimeException('Không tạo được PDF. Kiểm tra Python và thư viện reportlab.');
    }
    foreach($submissions as $item) {
        $size=filesize($root.'/public/'.$item['path']);
        if(!$size) throw new RuntimeException('Thiếu tệp báo cáo đã tạo.');
        $submission=$insert('report_submissions',['report_id'=>$item['report'],'version'=>$item['version'],'file_name'=>$item['file'],
            'file_path'=>$item['path'],'file_size'=>$size,'file_mime'=>'application/pdf','file_ext'=>'pdf','is_late'=>$item['late'],
            'submitted_at'=>$item['date'].' 16:30:00','student_note'=>$item['version']===1?'Đính kèm kết quả của mốc '.$item['phase'].'.':'Đã bổ sung phạm vi và dẫn chứng theo góp ý.']);
        if($item['state']==='submitted') continue;
        $decision=$item['state']==='reviewing'?'comment_only':$item['state'];
        $comment=match($decision) {
            'approved'=>'Kết quả mốc '.$item['phase'].' đáp ứng kế hoạch. Tiếp tục duy trì dữ liệu minh chứng.',
            'resubmit_required'=>'Bổ sung căn cứ lựa chọn phương án và mô tả trường hợp ngoại lệ của mốc '.$item['phase'].'.',
            default=>'Đã đọc nội dung mốc '.$item['phase'].'. Cần làm rõ tiêu chí so sánh cho buổi trao đổi tiếp theo.',
        };
        $insert('report_reviews',['report_id'=>$item['report'],'submission_id'=>$submission,'reviewer_id'=>$item['reviewer'],
            'decision'=>$decision,'comments'=>$comment,'edit_requirements'=>$decision==='resubmit_required'?'Bổ sung minh chứng, cập nhật phạm vi và nộp lại.':null,
            'reviewed_at'=>$item['date'].' 18:00:00','created_at'=>$item['date'].' 18:00:00']);
    }
    if(!is_dir($accountDir)&&!mkdir($accountDir,0700,true)) throw new RuntimeException('Không tạo được thư mục lưu tài khoản.');
    $lines=['# Tài khoản trình bày','','Cơ sở dữ liệu: '.$db,'','Mật khẩu chung: '.$password,'',
        '| Vai trò | Tài khoản | Họ tên | Trạng thái |','|---|---|---|---|'];
    foreach($accounts as $account) {
        $lines[]='| '.$account['role'].' | '.$account['username'].' | '.$account['fullName'].' | '.($account['active']?'Hoạt động':'Đã khóa').' |';
    }
    if(file_put_contents($accountFile,implode(PHP_EOL,$lines).PHP_EOL,LOCK_EX)===false) {
        throw new RuntimeException('Không lưu được danh sách tài khoản.');
    }
    $pdo->commit();
    $committed=true;
    echo 'Đã tạo '.count($accounts).' tài khoản, '.(count($periods)+1).' đợt và '.count($submissions)." tệp báo cáo.\n";
    echo "Danh sách tài khoản: $accountFile\n";
} catch(Throwable $exception) {
    if($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR,$exception->getMessage().PHP_EOL);
    $exitCode=1;
} finally {
    if($manifest!==null) {
        unlink($manifest);
        if(!$committed) {
            $directories = [];
            foreach($reports as $report) {
                if(is_file($report['path'])) unlink($report['path']);
                $directories[dirname($report['path'])] = true;
            }
            $directories[$root.'/public/uploads/reports/hoc-vu-'.$hash] = true;
            foreach(array_keys($directories) as $directory) {
                if(is_dir($directory) && scandir($directory) === ['.','..']) rmdir($directory);
            }
            if(is_file($accountFile)) unlink($accountFile);
        }
    }
    $execute('SELECT RELEASE_LOCK(?)',[$lockName]);
}
exit($exitCode);
