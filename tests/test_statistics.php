<?php
declare(strict_types=1);

/**
 * Số liệu thống kê, phạm vi theo vai trò, bộ lọc và xuất Excel.
 * Dựng bộ dữ liệu đối chứng có số liệu tính tay, đối chiếu thêm với truy vấn độc lập,
 * rồi ghi tệp .xlsx và mở lại để so nội dung.
 *
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_enterprise_qa'
 *   $env:INTERNSHIP_TEST_LEGACY_DB = 'internship_roles_xxx'   # tùy chọn; nếu bỏ trống, test tự tạo và tự xóa CSDL cũ cách ly
 *   & C:/xampp/php/php.exe tests/test_statistics.php
 *
 * Ghi tmp/statistics_fixture.json cho tests/test_statistics_http.py.
 */

use App\Controllers\StatisticsController;
use App\Core\Database;
use App\Models\Enterprise;
use App\Models\InternshipPosition;
use App\Models\PositionPlacement;
use App\Services\StatisticsAccessException;
use App\Services\StatisticsFilterException;
use App\Services\StatisticsService;
use App\Services\XlsxWriter;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng.\n");
    exit(1);
}
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

$pdo = Database::getConnection();
$passed = 0;

function expect(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException("FAIL $label");
    }
    $passed++;
    echo "PASS $label\n";
}

function rejects(callable $operation, string $type, string $label): void
{
    try {
        $operation();
    } catch (Throwable $exception) {
        expect($exception instanceof $type, $label . ' (' . $exception->getMessage() . ')');
        return;
    }
    expect(false, $label);
}

function insert(PDO $pdo, string $sql, array $params = []): int
{
    $pdo->prepare($sql)->execute($params);
    return (int)$pdo->lastInsertId();
}

function account(PDO $pdo, string $username, string $role, string $password, string $name): int
{
    $id = insert($pdo, 'INSERT INTO users (username, email, password, full_name) VALUES (?, ?, ?, ?)',
        [$username, "$username@example.test", password_hash($password, PASSWORD_BCRYPT), $name]);
    insert($pdo, 'INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE name = ?', [$id, $role]);
    return $id;
}

function pick(array $data, string $column): array
{
    return array_column($data['rows'], $column);
}

$key = bin2hex(random_bytes(3));
$ids = $pdo->query("SELECT username, id FROM users WHERE username IN ('gv001','tbm_gv','admin')")->fetchAll(PDO::FETCH_KEY_PAIR);
if (count($ids) !== 3) {
    throw new RuntimeException('Chạy tests/seed_dev.php trên CSDL kiểm thử trước.');
}
$lecturer = (int)$ids['gv001'];
$lecturer2 = (int)$ids['tbm_gv'];
$admin = (int)$ids['admin'];

// ---------------- Bộ dữ liệu đối chứng ----------------
$rep = account($pdo, "dnstat_$key", 'enterprise', 'DnStat@123', 'Đại diện Thống kê');
$rep2 = account($pdo, "dnkhac_$key", 'enterprise', 'DnKhac@123', 'Đại diện Doanh nghiệp khác');
$s = [];
$names = [1 => '=HYPERLINK("http://x.test","bấm")', 'Trần Thị Bình', 'Lê Văn Cường', 'Phạm Dũng', 'Hoàng Em', 'Vũ Giang', '+Nguyễn Hòa'];
foreach ($names as $i => $name) {
    $s[$i] = account($pdo, "svstat_{$key}_$i", 'student', 'Sv@12345', $name);
}
$period = insert($pdo, "INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
    VALUES (?, 'Đợt thống kê <script>alert(1)</script> Nghệ An', 'internship', '2026-09-01', '2027-12-31', 'active')", ["STAT-$key"]);
$emptyPeriod = insert($pdo, "INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
    VALUES (?, 'Đợt rỗng', 'internship', '2028-01-01', '2028-06-01', 'draft')", ["EMPTY-$key"]);
$topic = static fn(string $code, string $name, int $proposer, int $max, string $status) => insert($pdo,
    "INSERT INTO topics (code, name, type, period_id, proposer_id, max_students, status) VALUES (?, ?, 'internship', ?, ?, ?, ?)",
    ["$code-$key", $name, $period, $proposer, $max, $status]);
$t1 = $topic('T1', 'Hệ thống đặt lịch khám', $lecturer, 5, 'approved');
$t2 = $topic('T2', 'Ứng dụng quản lý kho', $lecturer2, 2, 'approved');
$t3 = $topic('T3', 'Cổng thông tin doanh nghiệp', $rep, 3, 'approved');
$topic('T4', 'Đề tài chờ duyệt', $lecturer, 1, 'pending');
$topic('T5', 'Đề tài bị từ chối', $lecturer2, 1, 'rejected');
foreach ([1, 2, 3, 4, 5, 6] as $i) {
    insert($pdo, 'INSERT INTO topic_wishes (student_id, topic_id, period_id, priority) VALUES (?, ?, ?, 1)', [$s[$i], $t1, $period]);
}
$assign = static fn(int $i, int $topicId, int $lecturerId, string $status) => insert($pdo,
    'INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status) VALUES (?, ?, ?, ?, ?)',
    [$period, $s[$i], $topicId, $lecturerId, $status]);
$a1 = $assign(1, $t1, $lecturer, 'published');
$a2 = $assign(2, $t1, $lecturer, 'published');
$a3 = $assign(3, $t3, $lecturer, 'published');
$assign(4, $t1, $lecturer, 'draft');
$assign(5, $t1, $lecturer, 'cancelled');
$a7 = $assign(7, $t2, $lecturer2, 'published');

$enterpriseModel = new Enterprise($pdo);
$positionModel = new InternshipPosition($pdo);
$placementModel = new PositionPlacement($pdo);
$ent = $enterpriseModel->create(['code' => "STAT-$key", 'name' => 'Công ty Thống kê & Dữ liệu'], $admin);
$ent2 = $enterpriseModel->create(['code' => "KHAC-$key", 'name' => 'Công ty Khác'], $admin);
$enterpriseModel->addRepresentative($ent, $rep, 'Trưởng nhóm');
$enterpriseModel->addRepresentative($ent2, $rep2);
$pos = $positionModel->create(['enterprise_id' => $ent, 'period_id' => $period, 'code' => 'dev', 'title' => 'Lập trình viên', 'capacity' => 3], $rep);
$pos2 = $positionModel->create(['enterprise_id' => $ent, 'period_id' => $period, 'code' => 'kho', 'title' => 'Phân tích kho', 'capacity' => 2, 'topic_id' => $t2], $rep);
$positionModel->create(['enterprise_id' => $ent, 'period_id' => $period, 'code' => 'nhap', 'title' => 'Vị trí nháp', 'capacity' => 5], $rep);
$positionModel->transition($pos, 'open');
$positionModel->transition($pos2, 'open');
$placementModel->place($pos, $a1, $rep);
$placementModel->place($pos, $a2, $rep);
$p7 = $placementModel->place($pos2, $a7, $rep);
$placementModel->end($p7, 'completed', $rep, 'Hoàn thành');
$positionModel->transition($pos2, 'closed');

$milestone = static fn(string $title, string $due, string $status) => insert($pdo,
    "INSERT INTO milestones (period_id, title, start_date, due_date, order_index, status, created_by) VALUES (?, ?, '2026-09-01', ?, 1, ?, ?)",
    [$period, $title, $due, $status, $admin]);
$m1 = $milestone('Nộp đề cương', '2026-10-01 23:59:00', 'active');
$m2 = $milestone('Nộp báo cáo cuối', '2027-12-30 23:59:00', 'active');
$milestone('Mốc đã hủy', '2026-10-15 23:59:00', 'cancelled');
$report = static function (int $milestoneId, int $assignmentId, int $student, string $status, array $lateFlags) use ($pdo, $period): void {
    $id = insert($pdo, 'INSERT INTO internship_reports (milestone_id, assignment_id, student_id, period_id, title, current_version, status)
        VALUES (?, ?, ?, ?, ?, ?, ?)', [$milestoneId, $assignmentId, $student, $period, 'Báo cáo', max(1, count($lateFlags)), $status]);
    foreach ($lateFlags as $v => $late) {
        insert($pdo, "INSERT INTO report_submissions (report_id, version, file_name, file_path, file_size, file_mime, file_ext, is_late)
            VALUES (?, ?, 'bc.pdf', 'x/bc.pdf', 10, 'application/pdf', 'pdf', ?)", [$id, $v + 1, $late]);
    }
};
$report($m1, $a1, $s[1], 'approved', [0, 1]);   // hai phiên bản: đúng hạn rồi nộp lại trễ -> 1 lượt đúng hạn
$report($m1, $a2, $s[2], 'submitted', [1]);      // trễ hạn
$report($m1, $a3, $s[3], 'draft', [0]);          // nháp -> tính là chưa nộp
$report($m2, $a1, $s[1], 'submitted', [0]);

$rubric = insert($pdo, "INSERT INTO rubrics (period_id, form_type, name, status) VALUES (?, 'supervisor', 'Rubric GVHD', 'active')", [$period]);
$reviewRubric = insert($pdo, "INSERT INTO rubrics (period_id, form_type, name, status) VALUES (?, 'reviewer', 'Rubric GVPB', 'active')", [$period]);
$evaluation = static fn(int $a, int $rubricId, string $type, int $evaluator, string $score, string $status) => insert($pdo,
    'INSERT INTO rubric_evaluations (assignment_id, rubric_id, form_type, evaluator_id, total_score, status) VALUES (?, ?, ?, ?, ?, ?)',
    [$a, $rubricId, $type, $evaluator, $score, $status]);
$evaluation($a1, $rubric, 'supervisor', $lecturer, '0.00', 'published');
$evaluation($a1, $reviewRubric, 'reviewer', $lecturer2, '8.50', 'submitted');
$evaluation($a2, $rubric, 'supervisor', $lecturer, '7.25', 'published');
$evaluation($a2, $reviewRubric, 'reviewer', $lecturer2, '8.50', 'published');
$evaluation($a7, $rubric, 'supervisor', $lecturer2, '9.00', 'locked');

$now = new DateTimeImmutable('2026-12-09 12:00:00');
$service = new StatisticsService($pdo, $now);
$scopes = [
    'admin' => ['all' => true, 'roles' => ['admin'], 'user_id' => $admin, 'enterprise_ids' => []],
    'lecturer' => ['all' => false, 'roles' => ['lecturer'], 'user_id' => $lecturer, 'enterprise_ids' => []],
    'enterprise' => ['all' => false, 'roles' => ['enterprise'], 'user_id' => $rep, 'enterprise_ids' => [$ent]],
    'enterprise2' => ['all' => false, 'roles' => ['enterprise'], 'user_id' => $rep2, 'enterprise_ids' => [$ent2]],
    'student' => ['all' => false, 'roles' => ['student'], 'user_id' => $s[1], 'enterprise_ids' => []],
];
$run = static function (string $report, string $who, array $query = []) use ($service, $scopes, $period): array {
    $query += ['period_id' => (string)$period];
    $filters = $service->normalizeFilters($report, $query, $scopes[$who]);
    return $service->run($report, $filters, $scopes[$who]);
};
$first = static fn(array $data): array => $data['rows'][0] ?? [];
$subset = static fn(array $row, array $expected): bool => array_intersect_key($row, $expected) === $expected;

// ---------------- Sinh viên theo đợt ----------------
$students = $run('students', 'admin');
expect(count($students['rows']) === 1 && $subset($first($students), [
    'participants' => 7, 'published' => 4, 'draft' => 1, 'cancelled' => 1, 'unassigned' => 1, 'placed' => 2,
]), 'admin: 7 tham gia = 4 công bố + 1 dự thảo + 1 hủy + 1 chưa phân công, 2 đang thực tập');
$independent = $pdo->prepare('SELECT COUNT(*) FROM (SELECT student_id FROM topic_wishes WHERE period_id = ?
    UNION SELECT student_id FROM topic_assignments WHERE period_id = ?) x');
$independent->execute([$period, $period]);
expect((int)$independent->fetchColumn() === $first($students)['participants'], 'đối chiếu số sinh viên tham gia với truy vấn UNION độc lập');
expect($first($students)['published'] + $first($students)['draft'] + $first($students)['cancelled'] + $first($students)['unassigned']
    === $first($students)['participants'], 'các nhóm tình trạng phân công loại trừ nhau, cộng đúng tổng');
expect($subset($first($run('students', 'lecturer')), ['participants' => 5, 'published' => 3, 'draft' => 1, 'cancelled' => 1, 'unassigned' => null, 'placed' => 2]),
    'giảng viên: chỉ 5 sinh viên mình hướng dẫn, chưa phân công để trống (không phải 0)');
expect($subset($first($run('students', 'enterprise')), ['participants' => 3, 'published' => 3, 'placed' => 2]),
    'doanh nghiệp: chỉ sinh viên được tiếp nhận vào vị trí của mình (kể cả đã hoàn thành); đề tài mình từng đề xuất không còn cấp quyền');
expect($subset($first($run('students', 'admin', ['enterprise_id' => (string)$ent])), ['participants' => 3, 'unassigned' => null, 'placed' => 2]),
    'lọc doanh nghiệp: chỉ sinh viên đang/đã thực tập tại doanh nghiệp');
expect($run('students', 'enterprise2')['rows'] === [] && $run('students', 'enterprise2')['state'] === 'empty',
    'doanh nghiệp khác không thấy sinh viên, báo cáo rỗng');

// ---------------- Đề tài ----------------
expect($subset($first($run('topics', 'admin')), ['topics_total' => 5, 'approved' => 3, 'pending' => 1, 'draft' => 0, 'rejected' => 1,
    'approved_capacity' => 10, 'assigned' => 5, 'remaining' => 5]), 'admin: đề tài theo trạng thái, chỉ tiêu 10, đã phân công 5 (không tính hủy)');
expect($subset($first($run('topics', 'lecturer')), ['topics_total' => 2, 'approved' => 1, 'pending' => 1, 'approved_capacity' => 5, 'assigned' => 3, 'remaining' => 2]),
    'giảng viên: chỉ đề tài mình đề xuất');
expect($subset($first($run('topics', 'enterprise')), ['topics_total' => 1, 'approved_capacity' => 2, 'assigned' => 1, 'remaining' => 1]),
    'doanh nghiệp: chỉ đề tài gắn vị trí của mình (không còn theo người đề xuất)');

// ---------------- Vị trí ----------------
expect($subset($first($run('positions', 'admin')), ['positions_total' => 3, 'open' => 1, 'closed' => 1, 'draft_inactive' => 1,
    'capacity' => 5, 'occupied' => 3, 'active_students' => 2, 'remaining_open' => 1]), 'vị trí: chỉ tiêu 5, đã nhận 3 (gồm hoàn thành), còn 1');
expect(count($run('positions', 'enterprise')['rows']) === 1 && $run('positions', 'enterprise2')['rows'] === [],
    'doanh nghiệp chỉ thấy vị trí của mình');
rejects(fn() => $run('positions', 'lecturer'), StatisticsAccessException::class, 'giảng viên không xem báo cáo vị trí');

// ---------------- Báo cáo nộp ----------------
$submissions = $run('submissions', 'admin');
$byTitle = array_column($submissions['rows'], null, 'milestone_title');
expect(count($submissions['rows']) === 2 && !isset($byTitle['Mốc đã hủy']), 'bỏ mốc đã hủy');
expect($subset($byTitle['Nộp đề cương'], ['required' => 4, 'submitted' => 2, 'on_time' => 1, 'late' => 1, 'missing_overdue' => 2, 'missing_not_due' => 0, 'approved' => 1]),
    'mốc quá hạn: 2 phiên bản không đếm trùng, báo cáo nháp tính chưa nộp');
expect($subset($byTitle['Nộp báo cáo cuối'], ['required' => 4, 'submitted' => 1, 'on_time' => 1, 'missing_overdue' => 0, 'missing_not_due' => 3]),
    'mốc chưa đến hạn: 3 lượt chưa nộp chưa quá hạn');
$versions = $pdo->prepare('SELECT COUNT(*) FROM report_submissions rs JOIN internship_reports r ON r.id = rs.report_id WHERE r.milestone_id = ?');
$versions->execute([$m1]);
expect((int)$versions->fetchColumn() === 4 && $byTitle['Nộp đề cương']['submitted'] === 2, 'đối chiếu: 4 phiên bản trong CSDL nhưng chỉ 2 lượt đã nộp');
expect(array_sum(pick($run('submissions', 'lecturer'), 'required')) === 6, 'giảng viên: 3 phân công công bố × 2 mốc');

// ---------------- Kết quả ----------------
$results = array_column($run('results', 'admin')['rows'], null, 'student_code');
expect($results["svstat_{$key}_1"]['supervisor_score'] === 0.0 && $results["svstat_{$key}_1"]['supervisor_status'] === 'Đã công bố',
    'điểm 0 đã công bố hiển thị 0');
expect($results["svstat_{$key}_1"]['reviewer_score'] === null && $results["svstat_{$key}_1"]['reviewer_status'] === 'Chưa công bố',
    'phiếu phản biện chưa công bố không lộ điểm 8.50');
expect($results["svstat_{$key}_2"]['supervisor_score'] === 7.25, 'điểm đã công bố 7.25');
expect($results["svstat_{$key}_3"]['supervisor_score'] === null && $results["svstat_{$key}_3"]['supervisor_status'] === 'Chưa chấm',
    'chưa chấm khác điểm 0');
expect($results["svstat_{$key}_7"]['supervisor_score'] === null && $results["svstat_{$key}_7"]['supervisor_status'] === 'Chưa công bố',
    'phiếu đã khóa nhưng chưa công bố không lộ điểm');
expect(count($results) === 4, 'kết quả chỉ gồm phân công đã công bố');
expect($results["svstat_{$key}_1"]['final_score'] === null, 'mới một phiếu công bố thì chưa có điểm tổng kết');
expect($results["svstat_{$key}_2"]['final_score'] === 7.88, 'điểm tổng kết 50/50: (7.25 + 8.50) / 2 làm tròn 7.88');
expect($results["svstat_{$key}_3"]['final_score'] === null, 'chưa chấm thì không có điểm tổng kết');
expect(count($run('results', 'lecturer')['rows']) === 3, 'giảng viên chỉ xem kết quả sinh viên mình hướng dẫn');
rejects(fn() => $run('results', 'enterprise'), StatisticsAccessException::class, 'doanh nghiệp không xem điểm');
rejects(fn() => $run('students', 'student'), StatisticsAccessException::class, 'sinh viên không xem thống kê');

// ---------------- Bộ lọc ----------------
foreach (['abc', '0', '-1', '1.5', '01', '#', ' 1', '99999999999'] as $bad) {
    rejects(fn() => $run('students', 'admin', ['period_id' => $bad]), StatisticsFilterException::class, "từ chối period_id '$bad'");
}
rejects(fn() => $run('students', 'admin', ['period_id' => '999999']), StatisticsFilterException::class, 'từ chối đợt không tồn tại');
rejects(fn() => $run('students', 'admin', ['enterprise_id' => '999999']), StatisticsFilterException::class, 'từ chối doanh nghiệp không tồn tại');
rejects(fn() => $run('students', 'enterprise', ['enterprise_id' => (string)$ent2]), StatisticsAccessException::class,
    'doanh nghiệp không lọc sang doanh nghiệp khác');
$all = $service->run('students', $service->normalizeFilters('students', [], $scopes['admin']), $scopes['admin']);
expect(count($all['rows']) >= 2 && in_array("STAT-$key", pick($all, 'period_code'), true), 'không lọc đợt: một dòng mỗi đợt');
$empty = $run('positions', 'admin', ['period_id' => (string)$emptyPeriod]);
expect($empty['state'] === 'empty' && $empty['rows'] === [] && $empty['summary']['capacity'] === 0, 'báo cáo rỗng có trạng thái empty');

// ---------------- Excel ----------------
function readSheet(string $path, int $sheet): array
{
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Không mở được tệp Excel.');
    }
    $xml = $zip->getFromName("xl/worksheets/sheet$sheet.xml");
    $workbook = $zip->getFromName('xl/workbook.xml');
    $zip->close();
    $doc = simplexml_load_string($xml);
    $doc->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $rows = [];
    foreach ($doc->sheetData->row as $row) {
        $cells = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $value = (string)$c['t'] === 'inlineStr' ? (string)$c->is->t : ((string)$c->v === '' ? null : (string)$c->v);
            $cells[preg_replace('/\d+/', '', $ref)] = ['v' => $value, 's' => (string)$c['s'], 'f' => isset($c->f)];
        }
        $rows[(int)$row['r']] = $cells;
    }
    return ['rows' => $rows, 'raw' => $xml, 'workbook' => $workbook];
}

$file = tempnam(sys_get_temp_dir(), 'stat_') . '.xlsx';
$resultData = $run('results', 'admin');
StatisticsController::workbook($resultData)->save($file);
$sheet = readSheet($file, 1);
expect(str_contains($sheet['workbook'], 'name="Báo cáo"') && str_contains($sheet['workbook'], 'name="Định nghĩa"'), 'tệp .xlsx mở lại được, có 2 sheet tiếng Việt');
expect($sheet['rows'][1]['A']['v'] === 'Kết quả đánh giá đã công bố' && str_contains($sheet['rows'][2]['B']['v'], "STAT-$key"),
    'tiêu đề và bộ lọc đang dùng ghi trong tệp');
$header = array_column($sheet['rows'][7], 'v');
expect($header === array_column($resultData['columns'], 'label'), 'tiêu đề cột khớp dữ liệu xem');
$excelRows = [];
foreach ($sheet['rows'] as $n => $cells) {
    if ($n > 7 && isset($cells['B']) && str_starts_with((string)$cells['B']['v'], 'svstat_')) {
        $excelRows[$cells['B']['v']] = $cells;
    }
}
expect(count($excelRows) === count($resultData['rows']), 'số dòng Excel khớp số dòng dữ liệu cùng bộ lọc');
$r1 = $excelRows["svstat_{$key}_1"];
expect($r1['F']['v'] === '0' && $r1['F']['s'] === '5' && !isset($r1['H']), 'điểm 0 là số 0.00, điểm chưa công bố là ô trống');
expect($r1['C']['v'] === $names[1] && $r1['C']['s'] === '2' && !$r1['C']['f'] && !str_contains($sheet['raw'], '<f>'),
    'ô văn bản bắt đầu bằng = được giữ là văn bản (quotePrefix), không có công thức');
expect($excelRows["svstat_{$key}_2"]['F']['v'] === '7.25' && $excelRows["svstat_{$key}_7"]['C']['s'] === '2', 'điểm 7.25 đúng kiểu số; ô bắt đầu bằng + được bảo vệ');
expect($excelRows["svstat_{$key}_2"]['C']['v'] === 'Trần Thị Bình', 'giữ đúng tiếng Việt có dấu');

$subData = $run('submissions', 'admin');
StatisticsController::workbook($subData)->save($file);
$sheet = readSheet($file, 1);
expect($sheet['rows'][8]['D']['s'] === '4' && abs((float)$sheet['rows'][8]['D']['v'] - 46296.99930555) < 0.0001, 'hạn chót ghi dạng ngày giờ Excel');
expect((int)$sheet['rows'][8]['E']['v'] === $subData['rows'][0]['required'] && (int)$sheet['rows'][10]['E']['v'] === $subData['summary']['required'],
    'giá trị số và dòng tổng khớp dữ liệu xem');

StatisticsController::workbook($empty)->save($file);
$sheet = readSheet($file, 1);
expect($sheet['rows'][8]['A']['v'] === 'Không có dữ liệu phù hợp bộ lọc.', 'xuất báo cáo rỗng có dòng thông báo');
$definitions = readSheet($file, 2);
expect(count($definitions['rows']) === count(StatisticsService::DEFINITIONS['positions']) + 1, 'sheet định nghĩa đủ chỉ số');
@unlink($file);
expect(XlsxWriter::looksLikeFormula('@SUM(A1)') && XlsxWriter::looksLikeFormula('-2+3') && !XlsxWriter::looksLikeFormula('Nguyễn'), 'nhận diện chuỗi nguy cơ công thức');

// ---------------- CSDL chưa có migration (tùy chọn) ----------------
$legacyDb = getenv('INTERNSHIP_TEST_LEGACY_DB') ?: '';
$legacyCreated = false;
if ($legacyDb === '') {
    // Tự tạo CSDL cách ly thiếu các bảng doanh nghiệp/Rubric từ 01_schema.sql và tự xóa sau khi kiểm tra.
    $legacyDb = 'internship_roles_stat_legacy_' . getmypid();
    $legacyAdmin = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $legacyAdmin->exec("CREATE DATABASE `$legacyDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $legacyCreated = true;
    register_shutdown_function(static function () use ($legacyDb): void {
        // Dọn CSDL cách ly kể cả khi một kiểm tra thất bại giữa chừng.
        (new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]))->exec("DROP DATABASE IF EXISTS `$legacyDb`");
    });
    $legacyAdmin->exec("USE `$legacyDb`");
    $legacyAdmin->exec('SET FOREIGN_KEY_CHECKS = 0');
    $skip = ['internship_positions', 'position_placements', 'rubrics', 'rubric_criteria', 'rubric_evaluations', 'rubric_evaluation_scores'];
    foreach (preg_split('/;\r?\n/', file_get_contents(dirname(__DIR__) . '/database/01_schema.sql')) as $statement) {
        if (!preg_match('/^\s*CREATE TABLE IF NOT EXISTS `([a-z_]+)`/m', $statement, $mt) || in_array($mt[1], $skip, true)) {
            continue;
        }
        $legacyAdmin->exec($statement);
    }
    // Một đợt và một sinh viên để báo cáo có dòng dữ liệu trên CSDL cũ.
    $legacyAdmin->exec("INSERT INTO internship_periods (id, code, name, type, start_date, end_date, status) VALUES (1, 'CU-TT', 'Đợt cũ', 'internship', CURDATE() - INTERVAL 10 DAY, CURDATE() + INTERVAL 20 DAY, 'active')");
    $legacyAdmin->exec("INSERT INTO roles (id, name, display_name) VALUES (1, 'student', 'Sinh viên')");
    $legacyAdmin->exec("INSERT INTO users (id, username, email, password, full_name, status) VALUES (1, 'sv_cu', 'sv_cu@example.com', 'x', 'Sinh viên CSDL cũ', 1)");
    $legacyAdmin->exec('INSERT INTO user_roles (user_id, role_id) VALUES (1, 1)');
    $legacyAdmin = null;
}
if (preg_match('/^internship_roles_[a-z0-9_]+$/D', $legacyDb)) {
    $legacy = new PDO("mysql:host=127.0.0.1;dbname=$legacyDb;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $legacyService = new StatisticsService($legacy, $now);
    $none = ['period_id' => null, 'enterprise_id' => null, 'period' => null, 'enterprise' => null];
    expect($legacyService->run('positions', $none, $scopes['admin'])['state'] === 'pending_dependency', 'CSDL cũ: báo cáo vị trí chờ migration');
    expect($legacyService->run('results', $none, $scopes['admin'])['state'] === 'pending_dependency', 'CSDL cũ: kết quả chờ bảng Rubric');
    $legacyStudents = $legacyService->run('students', $none, $scopes['admin']);
    expect(array_unique(pick($legacyStudents, 'placed')) === [null], 'CSDL cũ: cột đang thực tập để trống, không phải 0');
    rejects(fn() => $legacyService->normalizeFilters('students', ['enterprise_id' => '1'], $scopes['admin']),
        StatisticsFilterException::class, 'CSDL cũ: lọc doanh nghiệp báo chưa cài đặt');
    $legacy = null;
    if ($legacyCreated) {
        $cleanup = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $cleanup->exec("DROP DATABASE IF EXISTS `$legacyDb`");
    }
} else {
    echo "PENDING CSDL cũ: đặt INTERNSHIP_TEST_LEGACY_DB để kiểm tra trạng thái chờ phụ thuộc\n";
}

@mkdir(dirname(__DIR__) . '/tmp', 0777, true);
file_put_contents(dirname(__DIR__) . '/tmp/statistics_fixture.json', json_encode([
    'database' => getenv('INTERNSHIP_TEST_DB'), 'period_id' => $period, 'empty_period_id' => $emptyPeriod, 'enterprise_id' => $ent, 'other_enterprise_id' => $ent2,
    'enterprise_user' => "dnstat_$key", 'enterprise_password' => 'DnStat@123', 'student_codes' => array_map(
        static fn(int $i): string => "svstat_{$key}_$i", array_keys($names)),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "$passed PASS, 0 FAIL\n";
