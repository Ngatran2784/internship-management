<?php
/**
 * KIỂM THỬ NHẬT KÝ THỰC TẬP, NỘP BÁO CÁO NHIỀU PHIÊN BẢN VÀ NHẬN XÉT
 * Chạy: C:\xampp\php\php.exe tests/test_internship_reports.php
 *
 * Yêu cầu: MySQL đang chạy và đã import migration create_milestones_and_reports_tables.sql
 * (cùng các bảng topics, topic_assignments, internship_periods).
 * Dữ liệu nằm trong 1 transaction và được ROLLBACK ở cuối; tệp thử được ghi vào thư mục tạm và xóa khi xong.
 */

$root = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($root) {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

use App\Controllers\AuthController;
use App\Controllers\InternshipLogController;
use App\Controllers\InternshipReportController;
use App\Controllers\ReportReviewController;
use App\Core\Database;
use App\Models\InternshipLog;
use App\Models\InternshipReport;
use App\Models\ReportReview;
use App\Models\Role;
use App\Models\User;
use App\Services\ReportUploadService;

$pass = 0;
$fail = 0;

function t(string $desc, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    echo ($cond ? '[ PASS ] ' : '[ FAIL ] ') . $desc . (!$cond && $detail !== '' ? " -> {$detail}" : '') . "\n";
    $cond ? $pass++ : $fail++;
}

/** Gọi $fn; trả về [lớp ngoại lệ, thông báo] hoặc [null, ''] nếu không ném */
function thrown(callable $fn): array
{
    try {
        $fn();
    } catch (Throwable $e) {
        return [get_class($e), $e->getMessage()];
    }
    return [null, ''];
}

function throwsInvalid(callable $fn, string $contains = ''): bool
{
    [$class, $message] = thrown($fn);
    return $class === InvalidArgumentException::class && ($contains === '' || str_contains($message, $contains));
}

function hasError(array $errors, string $needle): bool
{
    foreach ($errors as $e) {
        if (str_contains((string)$e, $needle)) {
            return true;
        }
    }
    return false;
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
}

echo "\n==== KIỂM THỬ NHẬT KÝ THỰC TẬP, NỘP BÁO CÁO VÀ NHẬN XÉT ====\n\n";

try {
    $pdo = Database::getConnection();
} catch (Throwable $e) {
    echo "Không kết nối được CSDL: " . $e->getMessage() . "\n";
    exit(1);
}

foreach (['topics', 'topic_assignments', 'internship_periods', 'milestones', 'internship_logs', 'internship_reports', 'report_submissions', 'report_reviews'] as $table) {
    if ($pdo->query("SHOW TABLES LIKE '{$table}'")->fetchColumn() === false) {
        echo "Thiếu bảng `{$table}`. Hãy import các file trong database/migrations bằng phpMyAdmin.\n";
        exit(1);
    }
}

$sfx     = bin2hex(random_bytes(3));
$tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'report_test_' . $sfx;
$tmpDir  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'report_src_' . $sfx;
@mkdir($tmpDir, 0777, true);

$pdo->beginTransaction();

try {
    foreach (['admin', 'department_head', 'lecturer', 'student', 'enterprise'] as $roleName) {
        if (Role::findByName($roleName) === null) {
            $pdo->prepare('INSERT INTO roles (name, display_name) VALUES (:n, :d)')
                ->execute(['n' => $roleName, 'd' => $roleName]);
        }
    }
    $roleId = fn(string $name) => (int)Role::findByName($name)['id'];

    $mkUser = function (string $label, string $role) use ($sfx, $roleId): int {
        $id = User::create([
            'username'  => "{$label}_{$sfx}",
            'email'     => "{$label}_{$sfx}@example.com",
            'password'  => 'Matkhau123',
            'full_name' => "Nguoi {$label}",
        ]);
        User::assignRoles($id, [$roleId($role)]);
        return $id;
    };

    $ad   = $mkUser('ad', 'admin');
    $dh   = $mkUser('dh', 'department_head');
    $lec1 = $mkUser('gv1', 'lecturer');
    $lec2 = $mkUser('gv2', 'lecturer');
    $st1  = $mkUser('sv1', 'student');
    $st2  = $mkUser('sv2', 'student');
    $st3  = $mkUser('sv3', 'student');
    $st4  = $mkUser('sv4', 'student');
    $comp = $mkUser('dn', 'enterprise');

    $today = date('Y-m-d');
    $mkPeriod = function (string $label, string $status, string $start, string $end) use ($pdo, $sfx): int {
        $pdo->prepare(
            "INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
             VALUES (:c, :n, 'internship', :s, :e, :st)"
        )->execute(['c' => "R{$label}{$sfx}", 'n' => "Dot test {$label}", 's' => $start, 'e' => $end, 'st' => $status]);
        return (int)$pdo->lastInsertId();
    };
    $pA = $mkPeriod('A', 'active', date('Y-m-d', strtotime('-30 days')), date('Y-m-d', strtotime('+60 days')));
    $pC = $mkPeriod('C', 'closed', date('Y-m-d', strtotime('-200 days')), date('Y-m-d', strtotime('-100 days')));

    $n = 0;
    $mkTopic = function (int $periodId, int $proposer) use ($pdo, $sfx, &$n): int {
        $n++;
        $pdo->prepare(
            "INSERT INTO topics (code, name, type, period_id, proposer_id, max_students, status)
             VALUES (:c, :n, 'internship', :p, :u, 5, 'approved')"
        )->execute(['c' => "RT{$sfx}{$n}", 'n' => "De tai bao cao {$n}", 'p' => $periodId, 'u' => $proposer]);
        return (int)$pdo->lastInsertId();
    };
    $mkAssign = function (int $periodId, int $student, int $topic, int $lecturer, string $status) use ($pdo): int {
        $pdo->prepare(
            "INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status)
             VALUES (:p, :s, :t, :l, 'manual', :st)"
        )->execute(['p' => $periodId, 's' => $student, 't' => $topic, 'l' => $lecturer, 'st' => $status]);
        return (int)$pdo->lastInsertId();
    };

    $tA = $mkTopic($pA, $lec1);
    $tC = $mkTopic($pC, $lec1);
    $a1 = $mkAssign($pA, $st1, $tA, $lec1, 'published');
    $a2 = $mkAssign($pA, $st2, $tA, $lec1, 'published');
    $a3 = $mkAssign($pA, $st3, $tA, $lec2, 'draft');
    $aC = $mkAssign($pC, $st1, $tC, $lec1, 'published');

    $mkMilestone = function (int $periodId, string $title, string $start, string $due, string $status) use ($pdo, $ad): int {
        $pdo->prepare(
            "INSERT INTO milestones (period_id, title, start_date, due_date, order_index, status, is_mandatory, created_by)
             VALUES (:p, :t, :s, :d, 1, :st, 1, :u)"
        )->execute(['p' => $periodId, 't' => $title, 's' => $start, 'd' => $due, 'st' => $status, 'u' => $ad]);
        return (int)$pdo->lastInsertId();
    };
    $mOpen   = $mkMilestone($pA, 'Nop de cuong', date('Y-m-d', strtotime('-10 days')), date('Y-m-d H:i:s', strtotime('+10 days')), 'active');
    $mLate   = $mkMilestone($pA, 'Bao cao giua ky', date('Y-m-d', strtotime('-20 days')), date('Y-m-d H:i:s', strtotime('-5 days')), 'overdue');
    $mCancel = $mkMilestone($pA, 'Moc da huy', date('Y-m-d', strtotime('-10 days')), date('Y-m-d H:i:s', strtotime('+10 days')), 'cancelled');
    $mClosed = $mkMilestone($pC, 'Moc dot da dong', date('Y-m-d', strtotime('-190 days')), date('Y-m-d H:i:s', strtotime('-110 days')), 'active');

    $countRows = function (string $table, string $where) use ($pdo): int {
        return (int)$pdo->query("SELECT COUNT(*) FROM {$table} WHERE {$where}")->fetchColumn();
    };

    // ---------------- Cấu trúc, route và việc dùng các hàm kiểm tra an toàn ----------------
    foreach ([
        InternshipLogController::class => ['index', 'create', 'store', 'show', 'edit', 'update', 'delete', 'confirm', 'reject'],
        InternshipReportController::class => ['index', 'create', 'submit', 'show', 'download'],
        ReportReviewController::class => ['index', 'create', 'store'],
    ] as $class => $methods) {
        foreach ($methods as $m) {
            t(basename(str_replace('\\', '/', $class)) . "::{$m}() là hàm public",
                method_exists($class, $m) && (new ReflectionMethod($class, $m))->isPublic());
        }
    }
    $indexSrc = (string)file_get_contents($root . '/public/index.php');
    foreach ([
        ['get', '/internship-logs'], ['post', '/internship-logs/store'], ['post', '/internship-logs/update'],
        ['get', '/internship-reports'], ['post', '/internship-reports/submit'], ['get', '/internship-reports/download'],
        ['get', '/report-reviews'], ['post', '/report-reviews/store'],
    ] as [$verb, $uri]) {
        t("Đã đăng ký route {$verb} {$uri}",
            (bool)preg_match('/\$router->' . $verb . '\(\'' . preg_quote($uri, '/') . '\'/', $indexSrc));
    }
    $routeCounts = [];
    preg_match_all('/\$router->(get|post)\(\'([^\']+)\'/', $indexSrc, $mm, PREG_SET_ORDER);
    foreach ($mm as $row) {
        $key = $row[1] . ' ' . $row[2];
        $routeCounts[$key] = ($routeCounts[$key] ?? 0) + 1;
    }
    t('Không có route bị khai báo trùng', max($routeCounts) === 1);

    $logCtl    = (string)file_get_contents($root . '/app/Controllers/InternshipLogController.php');
    $reportCtl = (string)file_get_contents($root . '/app/Controllers/InternshipReportController.php');
    $reviewCtl = (string)file_get_contents($root . '/app/Controllers/ReportReviewController.php');
    t('Controller nhật ký dùng kiểm tra phạm vi phân công (validateInput)', str_contains($logCtl, 'InternshipLog::validateInput('));
    t('Controller nhật ký sửa nhật ký có khóa dòng (updateEditable)', str_contains($logCtl, 'InternshipLog::updateEditable('));
    t('Controller báo cáo nộp an toàn (submitChecked)', str_contains($reportCtl, 'InternshipReport::submitChecked('));
    t('Controller nhận xét dùng nhận xét theo phiên bản mới nhất (reviewLatest)', str_contains($reviewCtl, 'ReportReview::reviewLatest('));

    // ---------------- Nhật ký: kiểm tra dữ liệu ----------------
    $okLog = [
        'assignment_id' => $a1, 'week_number' => '1', 'log_date' => $today,
        'work_done' => 'Hoàn thành module đăng nhập', 'difficulties' => 'Chưa có', 'plan_next_week' => 'Làm báo cáo', 'status' => 'draft',
    ];
    $r = InternshipLog::validateInput($st1, $okLog);
    t('Nhật ký hợp lệ: không có lỗi', $r['errors'] === []);
    t('Nhật ký hợp lệ: đợt lấy từ phân công, không tin dữ liệu gửi lên', $r['data']['period_id'] === $pA && $r['data']['student_id'] === $st1);

    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['assignment_id' => '']));
    t('Thiếu phân công bị từ chối', hasError($r['errors'], 'chọn phân công'));
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['assignment_id' => $a2]));
    t('Dùng phân công của sinh viên khác bị từ chối (đúng phạm vi phân công)', hasError($r['errors'], 'không hợp lệ'));
    $r = InternshipLog::validateInput($st3, array_merge($okLog, ['assignment_id' => $a3]));
    t('Phân công chưa công bố (dự thảo) bị từ chối', hasError($r['errors'], 'chưa được công bố'));
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['assignment_id' => $aC, 'log_date' => date('Y-m-d', strtotime('-150 days'))]));
    t('Đợt đã kết thúc không cho viết nhật ký', hasError($r['errors'], 'đã kết thúc'));
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['assignment_id' => 999999999]));
    t('Phân công không tồn tại bị từ chối', $r['errors'] !== []);
    foreach (['0', '53', 'abc', ''] as $badWeek) {
        $r = InternshipLog::validateInput($st1, array_merge($okLog, ['week_number' => $badWeek]));
        t("Tuần thực tập '{$badWeek}' bị từ chối", hasError($r['errors'], 'Tuần thực tập'));
    }
    foreach (['', 'abc', '2026-13-45', '2026/01/05'] as $badDate) {
        $r = InternshipLog::validateInput($st1, array_merge($okLog, ['log_date' => $badDate]));
        t("Ngày ghi nhật ký '{$badDate}' bị từ chối", hasError($r['errors'], 'Ngày ghi nhật ký') || hasError($r['errors'], 'ngày ghi nhật ký'));
    }
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['log_date' => '2000-01-01']));
    t('Ngày nằm ngoài thời gian của đợt bị từ chối', hasError($r['errors'], 'nằm trong thời gian'));
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['work_done' => '']));
    t('Thiếu nội dung công việc bị từ chối', hasError($r['errors'], 'nội dung công việc'));
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['work_done' => 'ngắn']));
    t('Nội dung công việc quá ngắn bị từ chối', hasError($r['errors'], 'Nội dung công việc phải'));
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['work_done' => str_repeat('a', 5001)]));
    t('Nội dung công việc quá dài bị từ chối', hasError($r['errors'], 'Nội dung công việc phải'));
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['difficulties' => str_repeat('b', 5001)]));
    t('Khó khăn quá dài bị từ chối', hasError($r['errors'], 'tối đa'));
    foreach (['confirmed', 'rejected', 'abc'] as $badStatus) {
        $r = InternshipLog::validateInput($st1, array_merge($okLog, ['status' => $badStatus]));
        t("Sinh viên không được tự đặt trạng thái '{$badStatus}'", hasError($r['errors'], 'Trạng thái'));
    }
    $r = InternshipLog::validateInput($st1, array_merge($okLog, ['assignment_id' => [1], 'work_done' => ['x']]));
    t('Dữ liệu dạng mảng giả mạo chỉ báo lỗi, không gây lỗi PHP', $r['errors'] !== []);

    // ---------------- Nhật ký: thêm, trùng tuần, sửa ----------------
    $l1 = InternshipLog::createValidated($st1, $okLog);
    $row = InternshipLog::findById($l1);
    t('Thêm nhật ký hợp lệ thành công', $l1 > 0 && $row !== null);
    t('Nhật ký mới lưu đúng sinh viên, phân công, đợt, tuần và trạng thái nháp',
        (int)$row['student_id'] === $st1 && (int)$row['assignment_id'] === $a1 && (int)$row['period_id'] === $pA
        && (int)$row['week_number'] === 1 && $row['status'] === 'draft');
    t('Thêm trùng tuần bị từ chối', throwsInvalid(fn() => InternshipLog::createValidated($st1, $okLog), 'đã tồn tại'));
    t('Trùng tuần không tạo thêm bản ghi', $countRows('internship_logs', "assignment_id = {$a1} AND week_number = 1") === 1);
    $l3 = InternshipLog::createValidated($st2, array_merge($okLog, ['assignment_id' => $a2]));
    t('Sinh viên khác cùng tuần vẫn thêm được', $l3 > 0);
    $l2 = InternshipLog::createValidated($st1, array_merge($okLog, ['week_number' => '2', 'status' => 'submitted']));
    t('Gửi nhật ký ngay khi tạo (status submitted)', InternshipLog::findById($l2)['status'] === 'submitted');
    t('Thêm nhật ký bằng phân công của người khác bị từ chối', throwsInvalid(fn() => InternshipLog::createValidated($st1, array_merge($okLog, ['assignment_id' => $a2, 'week_number' => '9']))));

    InternshipLog::updateEditable($l1, $st1, array_merge($okLog, ['work_done' => 'Đã sửa nội dung công việc', 'status' => 'submitted']));
    $row = InternshipLog::findById($l1);
    t('Sửa bản nháp thành công, đổi nội dung và gửi duyệt', $row['work_done'] === 'Đã sửa nội dung công việc' && $row['status'] === 'submitted');
    t('Sửa nhật ký giữ nguyên tuần và phân công', (int)$row['week_number'] === 1 && (int)$row['assignment_id'] === $a1);
    t('Nhật ký đã gửi duyệt không sửa được', throwsInvalid(fn() => InternshipLog::updateEditable($l1, $st1, $okLog), 'Bản nháp'));
    InternshipLog::reject($l1, $lec1, 'Viết lại chi tiết hơn');
    InternshipLog::updateEditable($l1, $st1, array_merge($okLog, ['work_done' => 'Đã viết lại chi tiết hơn', 'status' => 'draft']));
    t('Nhật ký bị yêu cầu viết lại thì sửa được', InternshipLog::findById($l1)['work_done'] === 'Đã viết lại chi tiết hơn');
    t('Sinh viên khác không sửa được nhật ký của người khác', throwsInvalid(fn() => InternshipLog::updateEditable($l1, $st2, $okLog), 'không có quyền'));
    t('Sửa với trạng thái confirmed bị từ chối', throwsInvalid(fn() => InternshipLog::updateEditable($l1, $st1, array_merge($okLog, ['status' => 'confirmed']))));
    t('Sửa nhật ký không tồn tại bị từ chối', throwsInvalid(fn() => InternshipLog::updateEditable(999999999, $st1, $okLog), 'không tồn tại'));
    InternshipLog::confirm($l2, $lec1, 'Tốt');
    t('Nhật ký đã xác nhận không sửa được', throwsInvalid(fn() => InternshipLog::updateEditable($l2, $st1, $okLog)));
    t('Nhật ký đã xác nhận giữ nguyên nội dung', InternshipLog::findById($l2)['status'] === 'confirmed');

    // ---------------- Nhật ký: quyền xem và danh sách ----------------
    $log1 = InternshipLog::findById($l1);
    t('Sinh viên chủ nhật ký xem được', InternshipLog::canView($log1, $st1, ['student']) === true);
    t('Sinh viên khác không xem được', InternshipLog::canView($log1, $st2, ['student']) === false);
    t('Giảng viên hướng dẫn xem được', InternshipLog::canView($log1, $lec1, ['lecturer']) === true);
    t('Giảng viên không hướng dẫn không xem được', InternshipLog::canView($log1, $lec2, ['lecturer']) === false);
    t('Quản trị viên xem được', InternshipLog::canView($log1, $ad, ['admin']) === true);
    t('Trưởng bộ môn xem được', InternshipLog::canView($log1, $dh, ['department_head']) === true);
    t('Doanh nghiệp không xem được', InternshipLog::canView($log1, $comp, ['enterprise']) === false);
    t('getByStudent trả đúng 2 nhật ký của sinh viên 1', count(InternshipLog::getByStudent($st1, $pA)) === 2);
    t('getByPeriod trả nhật ký của cả đợt', count(InternshipLog::getByPeriod($pA)) === 3);
    t('getByPeriod lọc theo trạng thái confirmed', count(InternshipLog::getByPeriod($pA, 'confirmed')) === 1);
    t('getByLecturer chỉ trả sinh viên do giảng viên hướng dẫn', count(InternshipLog::getByLecturer($lec1, $pA)) === 3 && InternshipLog::getByLecturer($lec2, $pA) === []);

    // ---------------- Tệp báo cáo ----------------
    $mkFile = function (string $name, string $content, ?int $size = null, int $error = UPLOAD_ERR_OK) use ($tmpDir): array {
        $path = $tmpDir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($path, $content);
        return ['name' => $name, 'type' => 'application/octet-stream', 'tmp_name' => $path, 'error' => $error, 'size' => $size ?? filesize($path)];
    };
    $pdfBody = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

    t('Tệp PDF hợp lệ được chấp nhận', ReportUploadService::validateFile($mkFile('bao_cao.pdf', $pdfBody)) === []);
    t('Tệp DOCX hợp lệ về phần mở rộng được chấp nhận', ReportUploadService::validateFile($mkFile('bao_cao.docx', 'PK-test')) === []);
    t('Tệp .exe bị từ chối', ReportUploadService::validateFile($mkFile('virus.exe', 'MZ')) !== []);
    t('Tệp .php bị từ chối', ReportUploadService::validateFile($mkFile('shell.php', '<?php echo 1;')) !== []);
    t('Tệp không có phần mở rộng bị từ chối', ReportUploadService::validateFile($mkFile('baocao', 'abc')) !== []);
    t('Tệp vượt 20MB bị từ chối', ReportUploadService::validateFile($mkFile('lon.pdf', $pdfBody, ReportUploadService::MAX_FILE_SIZE + 1)) !== []);
    t('Tệp rỗng bị từ chối', ReportUploadService::validateFile($mkFile('rong.pdf', '', 0)) !== []);
    t('Không chọn tệp bị từ chối', ReportUploadService::validateFile(['error' => UPLOAD_ERR_NO_FILE]) !== []);
    t('Tệp mã PHP đổi tên thành .pdf bị từ chối', ReportUploadService::validateFile($mkFile('gia_mao.pdf', '<?php system($_GET["c"]); ?>')) !== []);

    $evil = ReportUploadService::processAndStore($mkFile('../../evil.pdf', $pdfBody), $pA, $st1, $mOpen, 1, $tmpBase);
    t('Tên tệp lưu không chứa ký tự đường dẫn nguy hiểm', !str_contains($evil['file_path'], '..') && str_starts_with($evil['file_path'], 'uploads/reports/period_'));
    t('Tệp được lưu đúng thư mục theo đợt và sinh viên',
        is_file($tmpBase . "/period_{$pA}/student_{$st1}/" . basename($evil['file_path'])));
    t('Tên tệp gốc vẫn được ghi nhận để hiển thị', $evil['file_name'] === '../../evil.pdf' && $evil['file_ext'] === 'pdf');

    // ---------------- Nộp báo cáo: kiểm tra điều kiện ----------------
    $okSub = ['milestone_id' => $mOpen, 'title' => 'Báo cáo đề cương', 'student_note' => 'Bản đầu tiên'];
    $r = InternshipReport::validateSubmission($st1, $okSub);
    t('Điều kiện nộp hợp lệ: không có lỗi', $r['errors'] === []);
    t('Phân công được suy ra từ mốc tiến độ (không tin dữ liệu gửi lên)', $r['data']['assignment_id'] === $a1 && $r['data']['period_id'] === $pA);
    t('Nộp lần đầu là phiên bản 1 và mốc còn hạn', $r['next_version'] === 1 && $r['is_late'] === false);
    $r = InternshipReport::validateSubmission($st1, array_merge($okSub, ['milestone_id' => '']));
    t('Thiếu mốc tiến độ bị từ chối', hasError($r['errors'], 'chọn mốc'));
    $r = InternshipReport::validateSubmission($st1, array_merge($okSub, ['milestone_id' => 999999999]));
    t('Mốc không tồn tại bị từ chối', hasError($r['errors'], 'không tồn tại'));
    $r = InternshipReport::validateSubmission($st1, array_merge($okSub, ['milestone_id' => $mCancel]));
    t('Mốc đã hủy bị từ chối', hasError($r['errors'], 'đã bị hủy'));
    $r = InternshipReport::validateSubmission($st1, array_merge($okSub, ['milestone_id' => $mClosed]));
    t('Mốc thuộc đợt đã kết thúc bị từ chối', hasError($r['errors'], 'đã kết thúc'));
    $r = InternshipReport::validateSubmission($st4, $okSub);
    t('Sinh viên chưa có phân công bị từ chối', hasError($r['errors'], 'chưa có phân công'));
    $r = InternshipReport::validateSubmission($st3, $okSub);
    t('Phân công chưa công bố không được nộp báo cáo', hasError($r['errors'], 'chưa có phân công'));
    $r = InternshipReport::validateSubmission($st1, array_merge($okSub, ['title' => '']));
    t('Thiếu tiêu đề bị từ chối', hasError($r['errors'], 'tiêu đề'));
    $r = InternshipReport::validateSubmission($st1, array_merge($okSub, ['title' => 'ab']));
    t('Tiêu đề quá ngắn bị từ chối', hasError($r['errors'], 'Tiêu đề'));
    $r = InternshipReport::validateSubmission($st1, array_merge($okSub, ['student_note' => str_repeat('n', 2001)]));
    t('Ghi chú quá dài bị từ chối', hasError($r['errors'], 'Ghi chú'));

    // ---------------- Nộp báo cáo: phiên bản 1 ----------------
    $file1 = ReportUploadService::processAndStore($mkFile('de_cuong_v1.pdf', $pdfBody), $pA, $st1, $mOpen, 1, $tmpBase);
    $res1  = InternshipReport::submitChecked($st1, $okSub, $file1);
    $rep   = InternshipReport::findById($res1['report_id']);
    t('Nộp lần đầu thành công, phiên bản 1', $res1['version'] === 1 && (int)$rep['current_version'] === 1);
    t('Báo cáo mới ở trạng thái submitted, đúng sinh viên, phân công, đợt, mốc',
        $rep['status'] === 'submitted' && (int)$rep['student_id'] === $st1 && (int)$rep['assignment_id'] === $a1
        && (int)$rep['period_id'] === $pA && (int)$rep['milestone_id'] === $mOpen);
    t('Nộp đúng hạn không bị gắn cờ trễ', (int)$res1['is_late'] === 0);
    t('Lưu thông tin tệp của phiên bản 1', count($rep['submissions']) === 1 && $rep['submissions'][0]['file_name'] === 'de_cuong_v1.pdf'
        && $rep['submissions'][0]['file_ext'] === 'pdf' && (int)$rep['submissions'][0]['file_size'] === $file1['file_size']);
    t('Nộp lại khi báo cáo đang chờ xem xét bị từ chối', throwsInvalid(fn() => InternshipReport::submitChecked($st1, $okSub, $file1), 'đang chờ'));
    t('Bị từ chối nên không tạo thêm phiên bản', $countRows('report_submissions', "report_id = {$res1['report_id']}") === 1);
    t('Mỗi sinh viên chỉ có 1 báo cáo cho mỗi mốc', $countRows('internship_reports', "student_id = {$st1} AND milestone_id = {$mOpen}") === 1);

    // ---------------- Nhận xét: dữ liệu sai ----------------
    $rid = $res1['report_id'];
    foreach ([
        'Quyết định không hợp lệ' => ['decision' => 'maybe', 'comments' => 'Tốt'],
        'Thiếu nội dung nhận xét' => ['decision' => 'approved', 'comments' => '   '],
        'Yêu cầu nộp lại thiếu nội dung chỉnh sửa' => ['decision' => 'resubmit_required', 'comments' => 'Cần sửa', 'edit_requirements' => ''],
        'Điểm lớn hơn 10' => ['decision' => 'approved', 'comments' => 'Tốt', 'score' => '11'],
        'Điểm âm' => ['decision' => 'approved', 'comments' => 'Tốt', 'score' => '-1'],
        'Điểm không phải số' => ['decision' => 'approved', 'comments' => 'Tốt', 'score' => 'abc'],
        'Nhận xét quá dài' => ['decision' => 'approved', 'comments' => str_repeat('c', 3001)],
    ] as $label => $input) {
        t("{$label} bị từ chối", throwsInvalid(fn() => ReportReview::reviewLatest($rid, $lec1, $input)));
    }
    t('Nhận xét sai không đổi trạng thái báo cáo', InternshipReport::findById($rid, false)['status'] === 'submitted');
    t('Nhận xét sai không ghi lịch sử nhận xét', $countRows('report_reviews', "report_id = {$rid}") === 0);
    t('Nhận xét báo cáo không tồn tại bị từ chối', throwsInvalid(fn() => ReportReview::reviewLatest(999999999, $lec1, ['decision' => 'approved', 'comments' => 'Tốt']), 'không tồn tại'));

    // ---------------- Nhận xét: yêu cầu nộp lại ----------------
    $rv1 = ReportReview::reviewLatest($rid, $lec1, [
        'decision' => 'resubmit_required', 'comments' => 'Thiếu phần phương pháp', 'edit_requirements' => 'Bổ sung mục 2.3', 'score' => '',
    ]);
    $repAfter = InternshipReport::findById($rid);
    t('Yêu cầu nộp lại: trạng thái chuyển sang resubmit_required', $repAfter['status'] === 'resubmit_required');
    t('Nhận xét gắn với phiên bản 1 (phiên bản mới nhất lúc đó)', (int)$repAfter['reviews'][0]['submission_id'] === (int)$repAfter['submissions'][0]['id']);
    t('Nhận xét lưu đúng người, quyết định, nội dung và yêu cầu chỉnh sửa',
        (int)$repAfter['reviews'][0]['reviewer_id'] === $lec1 && $repAfter['reviews'][0]['decision'] === 'resubmit_required'
        && $repAfter['reviews'][0]['comments'] === 'Thiếu phần phương pháp' && $repAfter['reviews'][0]['edit_requirements'] === 'Bổ sung mục 2.3');
    t('Báo cáo đang chờ sinh viên nộp lại thì không nhận xét thêm được', throwsInvalid(fn() => ReportReview::reviewLatest($rid, $lec1, ['decision' => 'approved', 'comments' => 'Tốt'])));
    t('Không có nhận xét trùng', $countRows('report_reviews', "report_id = {$rid}") === 1);

    // ---------------- Nộp lại phiên bản 2 ----------------
    $r2 = InternshipReport::validateSubmission($st1, array_merge($okSub, ['title' => 'Báo cáo đề cương (đã sửa)']));
    t('Sau yêu cầu nộp lại, điều kiện nộp hợp lệ và là phiên bản 2', $r2['errors'] === [] && $r2['next_version'] === 2);
    $file2 = ReportUploadService::processAndStore($mkFile('de_cuong_v2.pdf', $pdfBody . "\n%v2"), $pA, $st1, $mOpen, 2, $tmpBase);
    $res2  = InternshipReport::submitChecked($st1, array_merge($okSub, ['title' => 'Báo cáo đề cương (đã sửa)']), $file2);
    $rep2  = InternshipReport::findById($rid);
    t('Nộp lại thành công, phiên bản 2', $res2['version'] === 2 && (int)$rep2['current_version'] === 2 && $rep2['status'] === 'submitted');
    t('Nộp lại cập nhật tiêu đề báo cáo', $rep2['title'] === 'Báo cáo đề cương (đã sửa)');
    t('Lịch sử giữ đủ 2 lần nộp, không ghi đè', count($rep2['submissions']) === 2);
    $byVersion = [];
    foreach ($rep2['submissions'] as $s) {
        $byVersion[(int)$s['version']] = $s;
    }
    t('Hai phiên bản có tên và đường dẫn tệp khác nhau', $byVersion[1]['file_name'] === 'de_cuong_v1.pdf' && $byVersion[2]['file_name'] === 'de_cuong_v2.pdf'
        && $byVersion[1]['file_path'] !== $byVersion[2]['file_path']);
    t('Tệp của phiên bản 1 vẫn còn nguyên trên đĩa', is_file($tmpBase . "/period_{$pA}/student_{$st1}/" . basename($byVersion[1]['file_path'])));
    t('Nhận xét cũ vẫn được giữ sau khi nộp lại', count($rep2['reviews']) === 1 && $rep2['reviews'][0]['comments'] === 'Thiếu phần phương pháp');

    // ---------------- Nhận xét: duyệt ----------------
    ReportReview::reviewLatest($rid, $lec1, ['decision' => 'approved', 'comments' => 'Đạt yêu cầu', 'score' => '8,5']);
    $rep3 = InternshipReport::findById($rid);
    t('Duyệt: trạng thái approved và lưu điểm 8.50', $rep3['status'] === 'approved' && (float)$rep3['grade'] === 8.5);
    $approvedReview = null;
    foreach ($rep3['reviews'] as $reviewRow) {
        if ($reviewRow['decision'] === 'approved') {
            $approvedReview = $reviewRow;
        }
    }
    t('Nhận xét duyệt gắn với phiên bản 2 (mới nhất)', $approvedReview !== null && (int)$approvedReview['submission_id'] === (int)$byVersion[2]['id']);
    t('Lịch sử nhận xét giữ đủ 2 bản ghi', count($rep3['reviews']) === 2);
    t('Báo cáo đã duyệt không nộp lại được', throwsInvalid(fn() => InternshipReport::submitChecked($st1, $okSub, $file2), 'đã được duyệt'));
    t('Duyệt lặp bị từ chối', throwsInvalid(fn() => ReportReview::reviewLatest($rid, $lec1, ['decision' => 'approved', 'comments' => 'Duyệt lần nữa'])));
    t('Từ chối báo cáo đã duyệt bị từ chối', throwsInvalid(fn() => ReportReview::reviewLatest($rid, $lec1, ['decision' => 'rejected', 'comments' => 'Đổi ý'])));
    t('Các lần thử lặp không làm thay đổi trạng thái và nhận xét', InternshipReport::findById($rid)['status'] === 'approved' && $countRows('report_reviews', "report_id = {$rid}") === 2);
    t('Thông báo chặn nộp lại theo trạng thái',
        InternshipReport::resubmitBlockedMessage('approved') !== null && InternshipReport::resubmitBlockedMessage('submitted') !== null
        && InternshipReport::resubmitBlockedMessage('reviewing') !== null && InternshipReport::resubmitBlockedMessage('rejected') === null
        && InternshipReport::resubmitBlockedMessage('resubmit_required') === null);

    // ---------------- Nộp sau hạn, chỉ nhận xét, từ chối ----------------
    $okLate = ['milestone_id' => $mLate, 'title' => 'Báo cáo giữa kỳ', 'student_note' => ''];
    $rLate  = InternshipReport::validateSubmission($st2, $okLate);
    t('Mốc đã quá hạn vẫn cho nộp nhưng được báo là nộp trễ', $rLate['errors'] === [] && $rLate['is_late'] === true);
    $fileLate = ReportUploadService::processAndStore($mkFile('giua_ky.zip', 'PK-zip-test'), $pA, $st2, $mLate, 1, $tmpBase);
    $resLate  = InternshipReport::submitChecked($st2, $okLate, $fileLate);
    t('Nộp sau hạn được ghi nhận và gắn cờ is_late', (int)$resLate['is_late'] === 1
        && (int)InternshipReport::findById($resLate['report_id'])['submissions'][0]['is_late'] === 1);
    $lid = $resLate['report_id'];
    ReportReview::reviewLatest($lid, $lec1, ['decision' => 'comment_only', 'comments' => 'Đang xem']);
    t('Chỉ nhận xét: trạng thái chuyển sang reviewing', InternshipReport::findById($lid, false)['status'] === 'reviewing');
    t('Báo cáo đang được xem xét thì chưa nộp lại được', throwsInvalid(fn() => InternshipReport::submitChecked($st2, $okLate, $fileLate), 'đang chờ'));
    ReportReview::reviewLatest($lid, $lec1, ['decision' => 'rejected', 'comments' => 'Chưa đạt, làm lại']);
    t('Từ chối từ trạng thái đang xem xét: trạng thái rejected', InternshipReport::findById($lid, false)['status'] === 'rejected');
    t('Báo cáo bị từ chối được phép nộp lại', InternshipReport::validateSubmission($st2, $okLate)['errors'] === []);
    t('Chuỗi nhận xét của báo cáo trễ giữ đủ 2 bản ghi', $countRows('report_reviews', "report_id = {$lid}") === 2);

    // ---------------- Phân quyền nhận xét và xem ----------------
    $repView = InternshipReport::findById($rid, false);
    t('Giảng viên hướng dẫn có quyền nhận xét', ReportReview::canReview($repView, $lec1, ['lecturer']) === true);
    t('Giảng viên không hướng dẫn KHÔNG có quyền nhận xét', ReportReview::canReview($repView, $lec2, ['lecturer']) === false);
    t('Quản trị viên có quyền nhận xét', ReportReview::canReview($repView, $ad, ['admin']) === true);
    t('Trưởng bộ môn có quyền nhận xét', ReportReview::canReview($repView, $dh, ['department_head']) === true);
    t('Sinh viên KHÔNG có quyền nhận xét', ReportReview::canReview($repView, $st1, ['student']) === false);
    t('Doanh nghiệp KHÔNG có quyền nhận xét', ReportReview::canReview($repView, $comp, ['enterprise']) === false);
    t('Sinh viên chủ báo cáo xem được', InternshipReport::canView($repView, $st1, ['student']) === true);
    t('Sinh viên khác không xem được báo cáo', InternshipReport::canView($repView, $st2, ['student']) === false);
    t('Giảng viên hướng dẫn xem được báo cáo', InternshipReport::canView($repView, $lec1, ['lecturer']) === true);
    t('Giảng viên không hướng dẫn không xem được báo cáo', InternshipReport::canView($repView, $lec2, ['lecturer']) === false);
    t('Quản trị viên xem được báo cáo', InternshipReport::canView($repView, $ad, ['admin']) === true);
    t('Doanh nghiệp không xem được báo cáo', InternshipReport::canView($repView, $comp, ['enterprise']) === false);

    $allRep = InternshipReport::getByPeriod($pA);
    t('getByPeriod trả báo cáo của cả đợt', count($allRep) === 2);
    t('getByPeriod theo giảng viên hướng dẫn chỉ trả sinh viên của họ', count(InternshipReport::getByPeriod($pA, $lec1)) === 2 && InternshipReport::getByPeriod($pA, $lec2) === []);
    t('getByPeriod lọc theo trạng thái approved', count(InternshipReport::getByPeriod($pA, null, 'approved')) === 1);

    // ---------------- CSRF ----------------
    $_SESSION = [];
    $token = AuthController::csrfToken();
    $_POST = ['_csrf' => 'sai'];
    t('POST với CSRF token sai bị từ chối', AuthController::verifyCsrf() === false);
    $_POST = ['_csrf' => $token];
    t('POST với CSRF token đúng được chấp nhận', AuthController::verifyCsrf() === true);
} catch (Throwable $e) {
    echo "\n[ LỖI ] " . get_class($e) . ': ' . $e->getMessage() . ' (dòng ' . $e->getLine() . ")\n";
    $fail++;
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    rrmdir($tmpBase);
    rrmdir($tmpDir);
}

echo "\n----------------------------------------------\n";
echo "KẾT QUẢ: {$pass} PASS, {$fail} FAIL.\n";
echo "(Dữ liệu test đã được rollback, tệp thử đã được xóa)\n\n";
exit($fail > 0 ? 1 : 0);
