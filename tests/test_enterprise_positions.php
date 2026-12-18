<?php
declare(strict_types=1);

/**
 * Ràng buộc doanh nghiệp, đại diện, vị trí, đợt và tiếp nhận sinh viên.
 * Chạy trên CSDL kiểm thử riêng đã nạp full SQL + migration + tests/seed_dev.php:
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_enterprise_qa'
 *   & C:/xampp/php/php.exe tests/test_enterprise_positions.php
 */

use App\Core\Database;
use App\Models\Enterprise;
use App\Models\InternshipPosition;
use App\Models\PositionPlacement;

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
$enterprises = new Enterprise($pdo);
$positions = new InternshipPosition($pdo);
$placements = new PositionPlacement($pdo);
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

function rejects(callable $operation, string $label, string $type = DomainException::class): void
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

function account(PDO $pdo, string $username, string $role): int
{
    $id = insert($pdo, "INSERT INTO users (username, email, password, full_name) VALUES (?, ?, 'x', ?)",
        [$username, "$username@example.test", "Người dùng $username"]);
    insert($pdo, 'INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE name = ?', [$id, $role]);
    return $id;
}

$key = bin2hex(random_bytes(3));
$lecturer = (int)$pdo->query("SELECT id FROM users WHERE username = 'gv001'")->fetchColumn();
$student = (int)$pdo->query("SELECT id FROM users WHERE username = 'sv001'")->fetchColumn();
if (!$lecturer || !$student) {
    throw new RuntimeException('Chạy tests/seed_dev.php trên CSDL kiểm thử trước.');
}
$rep = account($pdo, "dn1_$key", 'enterprise');
$rep2 = account($pdo, "dn_$key", 'enterprise');
$students = [$student];
for ($i = 1; $i <= 4; $i++) {
    $students[] = account($pdo, "sv_{$key}_$i", 'student');
}
$period = insert($pdo, "INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
    VALUES (?, 'Đợt thực tập kiểm tra vị trí', 'internship', '2026-09-01', '2027-01-15', 'active')", ["TT-$key"]);
$otherPeriod = insert($pdo, "INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
    VALUES (?, 'Đợt thực tập khác', 'internship', '2027-02-01', '2027-06-01', 'active')", ["TT2-$key"]);
$projectPeriod = insert($pdo, "INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
    VALUES (?, 'Đợt đồ án', 'graduation_project', '2026-09-01', '2027-01-15', 'active')", ["DA-$key"]);
$topicA = insert($pdo, "INSERT INTO topics (code, name, type, period_id, proposer_id, max_students, status)
    VALUES (?, 'Xây dựng API quản lý kho', 'internship', ?, ?, 5, 'approved')", ["TA-$key", $period, $rep]);
$topicB = insert($pdo, "INSERT INTO topics (code, name, type, period_id, proposer_id, max_students, status)
    VALUES (?, 'Kiểm thử tự động giao diện', 'internship', ?, ?, 5, 'approved')", ["TB-$key", $period, $lecturer]);
$topicOther = insert($pdo, "INSERT INTO topics (code, name, type, period_id, proposer_id, max_students, status)
    VALUES (?, 'Đề tài đợt khác', 'internship', ?, ?, 2, 'approved')", ["TO-$key", $otherPeriod, $lecturer]);
$assign = [];
foreach (array_slice($students, 0, 4) as $i => $sid) {
    $assign[$i] = insert($pdo, "INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status)
        VALUES (?, ?, ?, ?, 'published')", [$period, $sid, $i < 3 ? $topicA : $topicB, $lecturer]);
}
$cancelled = insert($pdo, "INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status)
    VALUES (?, ?, ?, ?, 'cancelled')", [$period, $students[4], $topicA, $lecturer]);
$otherAssign = insert($pdo, "INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status)
    VALUES (?, ?, ?, ?, 'published')", [$otherPeriod, $students[0], $topicOther, $lecturer]);

// ---------------- Doanh nghiệp ----------------
$valid = ['code' => "dn-$key", 'name' => 'Công ty Cổ phần Phần mềm Sông Lam', 'tax_code' => '2900' . random_int(100000, 999999),
    'contact_email' => 'lienhe@songlam.test', 'website' => 'https://songlam.test'];
$ent = $enterprises->create($valid, null);
expect($enterprises->find($ent)['code'] === strtoupper("dn-$key") && $enterprises->find($ent)['status'] === 'active', 'tạo hồ sơ, mã chuẩn hóa chữ hoa, mặc định active');
rejects(fn() => $enterprises->create($valid, null), 'từ chối trùng mã doanh nghiệp');
rejects(fn() => $enterprises->create(['code' => "X-$key", 'name' => 'A', 'tax_code' => $valid['tax_code']], null), 'từ chối trùng mã số thuế');
rejects(fn() => $enterprises->create(['code' => "Y-$key", 'name' => 'A', 'tax_code' => '12AB'], null), 'từ chối mã số thuế sai định dạng');
rejects(fn() => $enterprises->create(['code' => "Z-$key", 'name' => 'A', 'contact_email' => 'khong-hop-le'], null), 'từ chối email sai');
rejects(fn() => $enterprises->create(['code' => "W-$key", 'name' => ''], null), 'từ chối thiếu tên');
rejects(fn() => $enterprises->create(['code' => 'có dấu', 'name' => 'A'], null), 'từ chối mã có ký tự đặc biệt');
$ent2 = $enterprises->create(['code' => "dn2-$key", 'name' => 'Công ty TNHH Bến Thủy'], null);
$enterprises->update($ent2, ['code' => "dn2-$key", 'name' => 'Công ty TNHH Bến Thủy Mới']);
expect($enterprises->find($ent2)['name'] === 'Công ty TNHH Bến Thủy Mới', 'cập nhật hồ sơ giữ mã của chính nó');

// ---------------- Đại diện ----------------
rejects(fn() => $enterprises->addRepresentative($ent, $student, 'Sinh viên'), 'từ chối tài khoản không có vai trò enterprise');
$enterprises->addRepresentative($ent, $rep, 'Trưởng phòng Kỹ thuật', true);
expect($enterprises->enterpriseIdsForUser($rep) === [$ent], 'liên kết tài khoản đại diện với doanh nghiệp');
rejects(fn() => $enterprises->addRepresentative($ent2, $rep), 'một tài khoản không đại diện hai doanh nghiệp đang hoạt động');
rejects(fn() => insert($pdo, "INSERT INTO enterprise_representatives (enterprise_id, user_id) VALUES (?, ?)", [$ent2, $rep]),
    'CSDL chặn đại diện active thứ hai (UNIQUE active_user_key)', PDOException::class);
$enterprises->addRepresentative($ent2, $rep2, 'Chuyên viên nhân sự');
$enterprises->endRepresentative($ent2, $rep2);
$enterprises->addRepresentative($ent, $rep2, 'Mentor');
expect(count($enterprises->representatives($ent)) === 2 && count($enterprises->representatives($ent2, true)) === 1
    && $enterprises->representatives($ent2, true)[0]['status'] === 'inactive', 'kết thúc đại diện giữ lịch sử, chuyển sang doanh nghiệp khác');

// ---------------- Vị trí ----------------
$base = ['enterprise_id' => $ent, 'period_id' => $period, 'code' => 'be-php', 'title' => 'Thực tập sinh Backend PHP',
    'requirements' => 'PHP 8, MySQL, Git', 'capacity' => 2, 'topic_id' => $topicA, 'mentor_user_id' => $rep2];
rejects(fn() => $positions->create(['period_id' => $projectPeriod] + $base, null), 'vị trí không áp dụng cho đợt đồ án');
rejects(fn() => $positions->create(['topic_id' => $topicOther] + $base, null), 'đề tài phải cùng đợt với vị trí');
rejects(fn() => $positions->create(['mentor_user_id' => $student] + $base, null), 'người hướng dẫn phải là đại diện doanh nghiệp');
foreach (['0', '501', 'abc', '1.5', ''] as $bad) {
    rejects(fn() => $positions->create(['capacity' => $bad] + $base, null), "từ chối chỉ tiêu '$bad'");
}
rejects(fn() => $positions->create(['work_mode' => 'office'] + $base, null), 'từ chối hình thức làm việc sai');
$posA = $positions->create($base, $rep);
expect($positions->find($posA)['status'] === 'draft' && (int)$positions->find($posA)['remaining'] === 2, 'tạo vị trí draft, còn 2 chỉ tiêu');
rejects(fn() => $positions->create(['topic_id' => null] + $base, null), 'mã vị trí duy nhất trong đợt');
rejects(fn() => $positions->create(['code' => 'khac'] + $base, null), 'một đề tài chỉ gắn một vị trí');
$posOther = $positions->create(['period_id' => $otherPeriod, 'topic_id' => null, 'mentor_user_id' => null] + $base, null);
expect($posOther > 0, 'cùng mã vị trí được dùng ở đợt khác');
$posB = $positions->create(['code' => 'qa', 'title' => 'Thực tập sinh Kiểm thử', 'topic_id' => null, 'capacity' => 1] + $base, null);
rejects(fn() => insert($pdo, 'UPDATE internship_positions SET capacity = 0 WHERE id = ?', [$posB]),
    'CSDL chặn chỉ tiêu 0 (CHECK)', PDOException::class);

// ---------------- Trạng thái ----------------
rejects(fn() => $positions->transition($posA, 'closed'), 'draft không chuyển thẳng sang closed');
rejects(fn() => $placements->place($posA, $assign[0], null), 'không tiếp nhận khi vị trí draft');
// Doanh nghiệp đăng vị trí -> nhà trường xét duyệt: doanh nghiệp không tự mở lần đầu.
rejects(fn() => $positions->transition($posA, 'open', false), 'doanh nghiệp không tự mở vị trí chưa được nhà trường duyệt');
expect($positions->find($posA)['status'] === 'draft', 'vị trí vẫn chờ duyệt sau khi doanh nghiệp tự mở bị chặn');
$positions->transition($posA, 'open');
$positions->transition($posB, 'open');
rejects(fn() => $positions->transition($posA, 'draft'), 'open không quay về draft');
$positions->transition($posA, 'closed', false);
$positions->transition($posA, 'open', false);
expect($positions->find($posA)['status'] === 'open', 'vị trí đã được duyệt: doanh nghiệp tự đóng/mở lại được');
expect(InternshipPosition::canTransition('closed', 'open') && !InternshipPosition::canTransition('inactive', 'open'), 'bảng chuyển trạng thái');

// ---------------- Tiếp nhận ----------------
expect(in_array($assign[0], array_column($placements->assignableForPosition($posB, true), 'assignment_id')),
    'vị trí không gắn đề tài vẫn cho chọn sinh viên của doanh nghiệp');
expect(in_array($assign[3], array_column($placements->assignableForPosition($posB, true), 'assignment_id')),
    'vị trí không gắn đề tài có thể tiếp nhận sinh viên thực tập đã được phân công, miễn đề tài chưa gắn vị trí doanh nghiệp khác');
expect(!in_array($otherAssign, array_column($placements->assignableForPosition($posB, true), 'assignment_id')),
    'phạm vi tiếp nhận: không liệt kê phân công của đợt khác');
rejects(fn() => $placements->place($posB, $otherAssign, $rep, null, true),
    'doanh nghiệp không thể tiếp nhận sinh viên ngoài phạm vi (đợt khác) bằng ID trực tiếp');
$p0 = $placements->place($posA, $assign[0], $rep, 'Nhận từ tuần 1');
$p1 = $placements->place($posA, $assign[1], $rep);
rejects(fn() => $placements->place($posA, $assign[2], $rep), 'chặn vượt chỉ tiêu');
rejects(fn() => $placements->place($posB, $assign[0], $rep), 'một phân công chỉ một vị trí active');
rejects(fn() => insert($pdo, "INSERT INTO position_placements (position_id, assignment_id) VALUES (?, ?)", [$posB, $assign[0]]),
    'CSDL chặn tiếp nhận active trùng (UNIQUE active_assignment_key)', PDOException::class);
rejects(fn() => $placements->place($posA, $cancelled, $rep), 'không tiếp nhận phân công đã hủy');
rejects(fn() => $placements->place($posB, $otherAssign, $rep), 'phân công và vị trí phải cùng đợt');
rejects(fn() => $placements->place($posA, $assign[3], $rep), 'vị trí gắn đề tài chỉ nhận phân công của đề tài đó');
rejects(fn() => $positions->update($posA, ['capacity' => 1] + $base), 'không giảm chỉ tiêu dưới số đã tiếp nhận');
expect(array_column($placements->assignableForPosition($posA), 'assignment_id') == [$assign[2]], 'danh sách phân công còn có thể tiếp nhận vào vị trí');

$placements->end($p1, 'completed', $rep, 'Hoàn thành');
rejects(fn() => $placements->place($posA, $assign[2], $rep), 'completed vẫn chiếm chỉ tiêu');
rejects(fn() => $placements->end($p1, 'withdrawn', $rep), 'không kết thúc lại bản ghi đã kết thúc');
rejects(fn() => $placements->end($p0, 'active', $rep), 'trạng thái kết thúc không hợp lệ');
$moved = $placements->move($assign[0], $posB, $rep, 'Đổi sang kiểm thử');
$history = $placements->history(['assignment_id' => $assign[0]]);
expect(count($history) === 2 && $history[0]['status'] === 'active' && (int)$history[0]['position_id'] === $posB
    && $history[1]['status'] === 'withdrawn', 'chuyển vị trí giữ lịch sử withdrawn');
expect((int)$placements->currentForAssignment($assign[0])['id'] === $moved, 'tiếp nhận hiện tại sau khi chuyển');
$placements->place($posA, $assign[2], $rep);
expect((int)$positions->find($posA)['remaining'] === 0 && (int)$positions->find($posA)['occupied'] === 2, 'withdrawn giải phóng chỉ tiêu');

// ---------------- Ngừng hoạt động và lịch sử ----------------
$positions->transition($posB, 'closed');
$enterprises->setStatus($ent, 'inactive');
rejects(fn() => $positions->transition($posB, 'open'), 'không mở vị trí khi doanh nghiệp ngừng hợp tác');
rejects(fn() => $positions->create(['code' => 'moi'] + $base, null), 'không tạo vị trí mới cho doanh nghiệp ngừng hợp tác');
$positions->transition($posB, 'inactive');
rejects(fn() => $positions->transition($posB, 'open'), 'inactive là trạng thái cuối');
rejects(fn() => $positions->update($posB, ['code' => 'qa', 'title' => 'Đổi tên', 'capacity' => 1] + $base), 'vị trí inactive chỉ đọc');
expect(count($placements->history(['enterprise_id' => $ent])) === 4
    && (int)$placements->currentForAssignment($assign[0])['position_id'] === $posB, 'lịch sử và tiếp nhận hiện tại còn nguyên khi ngừng hoạt động');
rejects(fn() => $pdo->prepare('DELETE FROM enterprises WHERE id = ?')->execute([$ent]), 'FK chặn xóa cứng doanh nghiệp có vị trí', PDOException::class);
rejects(fn() => $pdo->prepare('DELETE FROM internship_positions WHERE id = ?')->execute([$posA]), 'FK chặn xóa vị trí có tiếp nhận', PDOException::class);
rejects(fn() => $pdo->prepare('DELETE FROM topic_assignments WHERE id = ?')->execute([$assign[2]]), 'FK chặn xóa phân công có tiếp nhận', PDOException::class);
$enterprises->setStatus($ent, 'active');

// ---------------- Khóa đồng thời khi kiểm tra chỉ tiêu ----------------
$enterprises->setStatus($ent2, 'active');
$posC = $positions->create(['enterprise_id' => $ent2, 'code' => 'lock', 'topic_id' => null, 'mentor_user_id' => null, 'capacity' => 1] + $base, null);
$positions->transition($posC, 'open');
$second = new PDO('mysql:host=127.0.0.1;dbname=' . getenv('INTERNSHIP_TEST_DB') . ';charset=utf8mb4', 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$second->exec('SET SESSION innodb_lock_wait_timeout = 1');
$pdo->beginTransaction();
$pdo->prepare('SELECT id FROM internship_positions WHERE id = ? FOR UPDATE')->execute([$posC]);
rejects(fn() => (new PositionPlacement($second))->place($posC, $assign[3], null), 'phiên thứ hai phải chờ khóa dòng vị trí khi kiểm tra chỉ tiêu', PDOException::class);
$pdo->rollBack();
(new PositionPlacement($second))->place($posC, $assign[3], null);
expect((int)$positions->find($posC)['remaining'] === 0, 'sau khi nhả khóa, tiếp nhận thành công');

echo "$passed PASS, 0 FAIL\n";
echo "Dữ liệu kiểm thử: doanh nghiệp $ent/$ent2, vị trí $posA/$posB/$posC, đợt $period.\n";
