<?php
declare(strict_types=1);

/** Add the comparison cohort without editing existing academic records. */
function seedComparisonCohort(PDO $pdo, callable $insert, callable $day, callable $json): bool
{
    $code = 'DA-TOIUU-CNTT';
    $probe = $pdo->prepare('SELECT id FROM internship_periods WHERE code=?');
    $probe->execute([$code]);
    if ($probe->fetchColumn()) {
        return false;
    }
    $find = $pdo->prepare('SELECT id FROM users WHERE username=? AND status=1');
    $account = static function (string $username) use ($find): int {
        $find->execute([$username]);
        $id = (int)$find->fetchColumn();
        if (!$id) {
            throw new RuntimeException('Thiếu tài khoản hồ sơ học tập: '.$username);
        }
        return $id;
    };
    $period=$insert('internship_periods',['code'=>$code,'name'=>'Đồ án tốt nghiệp – Đợt đăng ký chuyên đề',
        'type'=>'graduation_project','status'=>'active','start_date'=>$day(-14),'end_date'=>$day(56),
        'description'=>'Sinh viên đăng ký hướng nghiên cứu và phương án đồ án theo chỉ tiêu đã được bộ môn xác nhận.']);
    $head=$account('BM24001');
    $areas=[
        ['thuật toán và cấu trúc dữ liệu','python','đồ thị','Tối ưu lộ trình xe giao hàng'],
        ['thuật toán và cấu trúc dữ liệu','python','đồ thị','Tìm đường trong mạng giao thông đô thị'],
        ['trí tuệ nhân tạo','python','mô hình tri thức','Trợ lý tra cứu quy chế học vụ'],
        ['học máy','python','phân tích dữ liệu','Dự báo nhu cầu học phần tự chọn'],
        ['thị giác máy tính','python','xử lý ảnh','Nhận diện sâu bệnh trên cây lúa'],
        ['xử lý ngôn ngữ tự nhiên','python','xử lý văn bản','Tóm tắt văn bản hành chính tiếng Việt'],
        ['phát triển website','php','web','Quản lý đăng ký lịch tư vấn học tập'],
        ['phát triển ứng dụng di động','kotlin','ứng dụng di động','Theo dõi tuyến xe buýt theo thời gian'],
        ['cơ sở dữ liệu','mysql','cơ sở dữ liệu','Đối soát luân chuyển sách thư viện'],
        ['an ninh mạng','python','bảo mật','Phân loại cảnh báo đăng nhập trong phòng máy'],
        ['điện toán đám mây','docker','triển khai','Giám sát tài nguyên dịch vụ học tập'],
        ['internet vạn vật','esp32','cảm biến','Theo dõi độ ẩm đất trong vườn ươm'],
        ['khai phá dữ liệu','python','thống kê','Phân nhóm nhu cầu sử dụng phòng học'],
        ['hệ thống thông tin','php','nghiệp vụ','Điều phối yêu cầu hỗ trợ thiết bị'],
        ['thuật toán và cấu trúc dữ liệu','python','lập lịch','Tối ưu lịch sử dụng phòng thí nghiệm'],
        ['học máy','python','phân tích dữ liệu','Dự báo nhu cầu mượn thiết bị học tập'],
        ['phát triển website','php','web','Quản lý lịch sử tư vấn nghề nghiệp'],
        ['cơ sở dữ liệu','mysql','cơ sở dữ liệu','Tra cứu học liệu qua chỉ mục toàn văn'],
        ['internet vạn vật','esp32','cảm biến','Cảnh báo rò rỉ nước tại phòng thực hành'],
    ];
    $topics=[];
    foreach($areas as $n=>[$field,$technology,$skill,$name]) {
        $lecturer=$account('GV'.(24001+$n));
        $slots=$n<2?1:2;
        $topic=$insert('topics',['code'=>sprintf('CD-CNTT-%02d',$n+1),'name'=>$name,
            'description'=>"Lĩnh vực $field. Khảo sát nguồn dữ liệu, thiết kế phương án bằng $technology và đối chiếu kết quả theo tiêu chí nghiệp vụ.",
            'period_id'=>$period,'type'=>'graduation_project','proposer_id'=>$lecturer,'max_students'=>$slots,
            'status'=>'approved','created_at'=>$day(-15).' 08:00:00','updated_at'=>$day(-14).' 09:00:00']);
        $insert('topic_approvals',['topic_id'=>$topic,'reviewer_id'=>$head,'decision'=>'approved',
            'comments'=>'Phạm vi và sản phẩm bàn giao phù hợp với chuyên đề.','created_at'=>$day(-14).' 09:00:00']);
        $insert('project_supervisor_quotas',['period_id'=>$period,'lecturer_id'=>$lecturer,'slots'=>$slots]);
        $insert('project_topic_details',['topic_id'=>$topic,'supervisor_id'=>$lecturer,'fields'=>$json([
            'fields'=>[$field],'technology'=>[$technology],'skills'=>[$skill],
            'keywords'=>explode(' ',mb_strtolower($name)),'difficulty'=>['trung bình'],
        ])]);
        $topics[]=[$topic,$lecturer];
    }
    for($n=0;$n<36;$n++) {
        $student=$account('SV'.(24051+$n));
        $insert('project_eligible_students',['period_id'=>$period,'student_id'=>$student]);
        // The earlier student can take either topic. The next student can only take the first.
        $options=$n===0?[0,1]:($n===1?[0]:[2+intdiv($n-2,2)]);
        foreach($options as $priority=>$index) {
            [$topic,$lecturer]=$topics[$index];
            $insert('topic_wishes',['period_id'=>$period,'student_id'=>$student,'topic_id'=>$topic,'priority'=>$priority+1,
                'status'=>'pending','created_at'=>$day($n===0?-12:-11).' 08:00:00']);
            $insert('project_preferences',['topic_id'=>$topic,'student_id'=>$student,'lecturer_id'=>$lecturer,
                'decision'=>'accepted','preference_rank'=>$n===0?1:2,'reason'=>'Nội dung đăng ký phù hợp với hướng chuyên đề.']);
        }
    }
    return true;
}
