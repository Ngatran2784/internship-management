<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\RubricEvaluation;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng.\n");
    exit(1);
}

require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Models/RubricEvaluation.php';
$pdo = Database::getConnection();
$model = new RubricEvaluation($pdo);

function expect(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException("FAIL $label");
    }
    echo "PASS $label\n";
}

function rejects(callable $operation, string $label): void
{
    try {
        $operation();
    } catch (DomainException) {
        expect(true, $label);
        return;
    }
    expect(false, $label);
}

function write(PDO $pdo, string $sql, array $params = []): int
{
    $pdo->prepare($sql)->execute($params);
    return (int)$pdo->lastInsertId();
}

$key = bin2hex(random_bytes(4));
$users = $pdo->query("SELECT username, id FROM users WHERE username IN ('sv001','gv001','tbm_gv')")->fetchAll(PDO::FETCH_KEY_PAIR);
if (count($users) !== 3) {
    throw new RuntimeException('Chạy tests/seed_dev.php trên CSDL kiểm thử trước.');
}
[$student, $supervisor, $reviewer] = array_map('intval', [$users['sv001'], $users['gv001'], $users['tbm_gv']]);
$period = write($pdo, "INSERT INTO internship_periods (code,name,type,start_date,end_date,status)
    VALUES (?, 'Đợt bảo vệ đồ án Công nghệ thông tin', 'graduation_project', '2026-09-01', '2027-01-30', 'active')", ["DA-$key"]);
$topic = write($pdo, "INSERT INTO topics (code,name,type,period_id,proposer_id,status)
    VALUES (?, 'Hệ thống theo dõi tiến độ nghiên cứu', 'graduation_project', ?, ?, 'approved')", ["NC-$key", $period, $supervisor]);
$assignment = write($pdo, "INSERT INTO topic_assignments (period_id,student_id,topic_id,lecturer_id,status)
    VALUES (?,?,?,?, 'published')", [$period, $student, $topic, $supervisor]);
write($pdo, 'INSERT INTO assignment_reviewers (assignment_id,lecturer_id) VALUES (?,?)', [$assignment, $reviewer]);
$rubric = write($pdo, "INSERT INTO rubrics (period_id,form_type,name,status)
    VALUES (?, 'supervisor', 'Đánh giá hướng dẫn đồ án', 'active')", [$period]);
$reviewRubric = write($pdo, "INSERT INTO rubrics (period_id,form_type,name,status)
    VALUES (?, 'reviewer', 'Đánh giá phản biện đồ án', 'active')", [$period]);
$c1 = write($pdo, "INSERT INTO rubric_criteria (rubric_id,title,weight) VALUES (?, 'Phân tích yêu cầu', 60)", [$rubric]);
$c2 = write($pdo, "INSERT INTO rubric_criteria (rubric_id,title,weight) VALUES (?, 'Xác minh kết quả', 39.99)", [$rubric]);
$save = fn(array $scores, mixed $remark = null, array $comments = []) =>
    $model->saveSupervisor($assignment, $supervisor, $rubric, $scores, $remark, $comments);
$get = fn() => $model->supervisorForm($assignment, $supervisor);

rejects($get, 'GET từ chối tổng trọng số 99.99%');
rejects(fn() => $save([$c1 => '10', $c2 => '0']), 'POST từ chối tổng trọng số 99.99%');
write($pdo, 'UPDATE rubric_criteria SET weight = 40 WHERE id = ?', [$c2]);
expect(count($get()['criteria']) === 2, 'tổng trọng số đúng 100%');
expect($model->supervisorForm($assignment, $reviewer) === null
    && !$model->saveSupervisor($assignment, $reviewer, $rubric, [$c1 => '10', $c2 => '10'], null, []),
    'giảng viên phản biện không đọc hoặc lưu phiếu hướng dẫn');
write($pdo, "UPDATE topic_assignments SET status = 'draft' WHERE id = ?", [$assignment]);
expect($get() === null && !$save([$c1 => '10', $c2 => '10']), 'phân công chưa công bố');
write($pdo, "UPDATE topic_assignments SET status = 'published' WHERE id = ?", [$assignment]);
rejects(fn() => $model->saveSupervisor($assignment, $supervisor, $reviewRubric, [$c1 => '10', $c2 => '10'], null, []), 'sai bộ tiêu chí');
foreach (['', '1e1', '3.141', '-1', '10.01', ['0']] as $bad) {
    rejects(fn() => $save([$c1 => $bad, $c2 => '0']), 'điểm không hợp lệ ' . json_encode($bad));
}
rejects(fn() => $save([$c1 => '1']), 'thiếu điểm');
rejects(fn() => $save([$c1 => '1', $c2 => '0', 0 => '1']), 'thừa tiêu chí');
rejects(fn() => $save([$c1 => '1', $c2 => '0'], null, [0 => 'Sai tiêu chí']), 'nhận xét sai tiêu chí');
expect($get()['evaluation'] === null, 'không tạo phiếu khi đầu vào sai');
expect($save([$c1 => '0', $c2 => '10'], 'Giải thích thêm kết quả đo.', [$c1 => 'Thiếu minh chứng.']), 'lưu điểm 0 và điểm tối đa');
$form = $get();
expect($form['evaluation']['total_score'] === '4.00'
    && $form['evaluation']['general_comment'] === 'Giải thích thêm kết quả đo.'
    && $form['criteria'][0]['score'] === '0.00'
    && $form['criteria'][0]['comment'] === 'Thiếu minh chứng.', 'đọc lại chi tiết, nhận xét và tổng 4.00');
expect($save([$c1 => '10', $c2 => '10']) && $get()['evaluation']['total_score'] === '10.00', 'điểm tối đa 10.00');
expect($save([$c1 => '8,11', $c2 => '9.32']) && $get()['evaluation']['total_score'] === '8.59', 'làm tròn tổng một lần');
rejects(fn() => $save([$c1 => '11', $c2 => '0']), 'từ chối cập nhật sai điểm');
expect($get()['evaluation']['total_score'] === '8.59', 'phiếu cũ giữ nguyên sau cập nhật bị từ chối');

write($pdo, "UPDATE rubrics SET status = 'archived' WHERE id = ?", [$rubric]);
write($pdo, "INSERT INTO rubrics (period_id,form_type,name,status)
    VALUES (?, 'supervisor', 'Đánh giá hướng dẫn đồ án phiên bản mới', 'active')", [$period]);
expect($get()['criteria'][0]['weight'] === '60.00' && (int)$get()['rubric']['id'] === $rubric, 'giữ phiên bản và trọng số của phiếu cũ');
write($pdo, "INSERT INTO rubric_evaluations (assignment_id,rubric_id,form_type,evaluator_id)
    VALUES (?, ?, 'reviewer', ?)", [$assignment, $reviewRubric, $reviewer]);
expect($get()['evaluation']['form_type'] === 'supervisor', 'phiếu hướng dẫn và phản biện tồn tại riêng biệt');
foreach (['locked', 'published'] as $status) {
    write($pdo, 'UPDATE rubric_evaluations SET status = ? WHERE id = ?', [$status, $form['evaluation']['id']]);
    expect(!$get()['editable'], "chỉ đọc khi $status");
    rejects(fn() => $save([$c1 => '0', $c2 => '0']), "từ chối lưu khi $status");
}
write($pdo, "UPDATE rubrics SET status = IF(id = ?, 'active', 'archived')
    WHERE period_id = ? AND form_type = 'supervisor'", [$rubric, $period]);
write($pdo, "UPDATE rubric_evaluations SET status = 'submitted' WHERE id = ?", [$form['evaluation']['id']]);
echo "CSDL kiểm thử, phân công $assignment, rubric $rubric, tiêu chí $c1 và $c2.\n";
