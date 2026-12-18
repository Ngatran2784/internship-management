<?php
declare(strict_types=1);

/**
 * Quy trình Rubric đầy đủ cho ba loại phiếu (GVHD, GVPB, doanh nghiệp):
 * quản lý bộ tiêu chí (100%, kích hoạt, khóa sửa khi đã dùng, phiên bản mới), lưu nháp / hoàn thành,
 * quyền chấm từng tác nhân, khóa & công bố gồm phiếu doanh nghiệp, sinh viên chỉ thấy khi công bố, điểm lịch sử giữ nguyên.
 * Toàn bộ chạy trong một giao dịch và được hoàn tác — không để lại dữ liệu.
 */

use App\Core\Database;
use App\Models\Rubric;
use App\Models\RubricEvaluation;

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
$model = new RubricEvaluation($pdo);
$passed = 0;
$failed = 0;
$check = static function (string $label, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $ok ? $passed++ : $failed++;
};
$rejects = static function (callable $f, string $needle = ''): bool {
    try {
        $f();
    } catch (DomainException $e) {
        return $needle === '' || str_contains($e->getMessage(), $needle);
    }
    return false;
};
$insert = static function (string $sql, array $params = []) use ($pdo): int {
    $pdo->prepare($sql)->execute($params);
    return (int)$pdo->lastInsertId();
};
$value = static function (string $sql, array $params = []) use ($pdo): mixed {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return $s->fetchColumn();
};

$tag = 'RW' . bin2hex(random_bytes(4));
$pdo->beginTransaction();
try {
    $u = [];
    foreach (['student', 'supervisor', 'reviewer', 'rep', 'other_rep', 'head'] as $name) {
        $u[$name] = $insert('INSERT INTO users (username, email, password, full_name) VALUES (?, ?, ?, ?)',
            [$tag . $name, $tag . $name . '@example.invalid', 'x', $name]);
    }
    $period = $insert("INSERT INTO internship_periods (code, name, type, start_date, end_date, status) VALUES (?, ?, 'internship', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 60 DAY), 'active')", [$tag, $tag]);
    $project = $insert("INSERT INTO internship_periods (code, name, type, start_date, end_date, status) VALUES (?, ?, 'graduation_project', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 60 DAY), 'active')", [$tag . 'D', $tag]);
    $topic = $insert("INSERT INTO topics (code, name, type, period_id, proposer_id, status) VALUES (?, ?, 'internship', ?, ?, 'approved')", [$tag, $tag, $period, $u['supervisor']]);
    $assignment = $insert("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status) VALUES (?, ?, ?, ?, 'published')", [$period, $u['student'], $topic, $u['supervisor']]);
    $pdo->prepare('INSERT INTO assignment_reviewers (assignment_id, lecturer_id) VALUES (?, ?)')->execute([$assignment, $u['reviewer']]);
    $ent = $insert("INSERT INTO enterprises (code, name, status) VALUES (?, ?, 'active')", [$tag, $tag]);
    $other = $insert("INSERT INTO enterprises (code, name, status) VALUES (?, ?, 'active')", [$tag . 'O', $tag]);
    $pdo->prepare("INSERT INTO enterprise_representatives (enterprise_id, user_id, status) VALUES (?, ?, 'active'), (?, ?, 'active')")->execute([$ent, $u['rep'], $other, $u['other_rep']]);
    $position = $insert("INSERT INTO internship_positions (enterprise_id, period_id, code, title, status) VALUES (?, ?, ?, ?, 'open')", [$ent, $period, $tag, $tag]);

    // ---- Quản lý bộ tiêu chí ----
    $check('phiếu doanh nghiệp không áp dụng cho đợt đồ án', $rejects(fn() => Rubric::create($project, 'enterprise', 'X', '10', $u['head']), 'chỉ áp dụng'));
    $check('loại phiếu ngoài danh mục bị từ chối', $rejects(fn() => Rubric::create($period, 'council', 'X', '10', $u['head'])));
    $ids = [];
    foreach (['supervisor', 'reviewer', 'enterprise'] as $type) {
        $ids[$type] = Rubric::create($period, $type, "$type $tag", '10', $u['head']);
    }
    $check('kích hoạt bị chặn khi chưa có tiêu chí', $rejects(fn() => Rubric::activate($ids['enterprise']), 'chưa có tiêu chí'));
    Rubric::saveCriteria($ids['enterprise'], 'DN', '', [['title' => 'Kỷ luật', 'weight' => '30'], ['title' => 'Hoàn thành', 'weight' => '60']]);
    $check('lưu nháp khi tổng 90% được phép (đang soạn)', (int)$value('SELECT COUNT(*) FROM rubric_criteria WHERE rubric_id = ?', [$ids['enterprise']]) === 2);
    $check('kích hoạt bị chặn khi tổng trọng số 90%', $rejects(fn() => Rubric::activate($ids['enterprise']), '100%'));
    $check('trọng số âm / sai định dạng bị từ chối', $rejects(fn() => Rubric::saveCriteria($ids['enterprise'], 'DN', '', [['title' => 'A', 'weight' => '-5']]))
        && $rejects(fn() => Rubric::saveCriteria($ids['enterprise'], 'DN', '', [['title' => 'A', 'weight' => 'abc']])));
    Rubric::saveCriteria($ids['enterprise'], 'DN', '', [['title' => 'Kỷ luật', 'weight' => '30'], ['title' => 'Hoàn thành', 'weight' => '50'], ['title' => 'Kỹ năng', 'weight' => '20.00', 'max_score' => '10']]);
    foreach (['supervisor', 'reviewer'] as $type) {
        Rubric::saveCriteria($ids[$type], $type, '', [['title' => 'Nội dung', 'weight' => '60'], ['title' => 'Trình bày', 'weight' => '40']]);
    }
    foreach ($ids as $id) {
        Rubric::activate($id);
    }
    $check('kích hoạt đủ ba bộ khi tổng đúng 100%', (int)$value("SELECT COUNT(*) FROM rubrics WHERE period_id = ? AND status = 'active'", [$period]) === 3);
    $second = Rubric::duplicate($ids['enterprise'], $u['head']);
    Rubric::activate($second);
    $check('mỗi (đợt, loại) chỉ một bộ đang áp dụng: bộ cũ tự lưu trữ',
        $value('SELECT status FROM rubrics WHERE id = ?', [$ids['enterprise']]) === 'archived' && $value('SELECT status FROM rubrics WHERE id = ?', [$second]) === 'active');
    $ids['enterprise'] = $second;
    $crit = static fn(int $rid): array => array_map('intval', $pdo->query('SELECT id FROM rubric_criteria WHERE rubric_id = ' . $rid . ' ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN));
    $ec = $crit($ids['enterprise']);
    $sc = $crit($ids['supervisor']);
    $rc = $crit($ids['reviewer']);

    // ---- Quyền chấm phiếu doanh nghiệp ----
    $check('doanh nghiệp chưa tiếp nhận sinh viên thì không có phiếu', $model->enterpriseForm($assignment, $u['rep']) === null);
    $insert("INSERT INTO position_placements (position_id, assignment_id, status) VALUES (?, ?, 'active')", [$position, $assignment]);
    $form = $model->enterpriseForm($assignment, $u['rep']);
    $check('đại diện doanh nghiệp tiếp nhận mở được phiếu doanh nghiệp', $form !== null && (int)$form['rubric']['id'] === $ids['enterprise']);
    $check('đại diện doanh nghiệp khác không mở được', $model->enterpriseForm($assignment, $u['other_rep']) === null);
    $check('doanh nghiệp không chấm thay GVHD / GVPB', $model->supervisorForm($assignment, $u['rep']) === null && $model->reviewerForm($assignment, $u['rep']) === null);
    $check('giảng viên không mở phiếu doanh nghiệp', $model->enterpriseForm($assignment, $u['supervisor']) === null);
    $check('GVPB không chấm phiếu GVHD và ngược lại', $model->supervisorForm($assignment, $u['reviewer']) === null && $model->reviewerForm($assignment, $u['supervisor']) === null);

    // ---- Nháp / hoàn thành / tự tính điểm ----
    $model->saveEnterprise($assignment, $u['rep'], $ids['enterprise'], [$ec[0] => '8'], 'Đang theo dõi', [], false);
    $check('lưu nháp cho phép thiếu điểm, trạng thái draft', $value("SELECT status FROM rubric_evaluations WHERE assignment_id = ? AND form_type = 'enterprise'", [$assignment]) === 'draft');
    $check('hoàn thành bắt buộc đủ điểm', $rejects(fn() => $model->saveEnterprise($assignment, $u['rep'], $ids['enterprise'], [$ec[0] => '8'], null, [], true), 'đủ điểm'));
    $check('điểm vượt thang bị từ chối', $rejects(fn() => $model->saveEnterprise($assignment, $u['rep'], $ids['enterprise'], [$ec[0] => '11', $ec[1] => '8', $ec[2] => '8'], null, [])));
    $check('tiêu chí lạ bị từ chối', $rejects(fn() => $model->saveEnterprise($assignment, $u['rep'], $ids['enterprise'], [$ec[0] => '8', $ec[1] => '8', $ec[2] => '8', 999999 => '1'], null, [])));
    $model->saveEnterprise($assignment, $u['rep'], $ids['enterprise'], [$ec[0] => '8', $ec[1] => '9', $ec[2] => '7.5'], 'Tốt', [$ec[1] => 'Chủ động'], true);
    $check('điểm doanh nghiệp tự tính theo trọng số 30/50/20 = 8.40',
        $value("SELECT total_score FROM rubric_evaluations WHERE assignment_id = ? AND form_type = 'enterprise'", [$assignment]) === '8.40');
    $check('hoàn thành chuyển trạng thái submitted', $value("SELECT status FROM rubric_evaluations WHERE assignment_id = ? AND form_type = 'enterprise'", [$assignment]) === 'submitted');
    $check('bộ tiêu chí đã dùng để chấm không sửa được', $rejects(fn() => Rubric::saveCriteria($ids['enterprise'], 'X', '', [['title' => 'A', 'weight' => '100']]), 'không sửa'));

    // ---- Khóa / công bố ----
    $model->saveSupervisor($assignment, $u['supervisor'], $ids['supervisor'], [$sc[0] => '8', $sc[1] => '7'], 'GVHD', []);
    $model->saveReviewer($assignment, $u['reviewer'], $ids['reviewer'], [$rc[0] => '7', $rc[1] => '9'], 'GVPB', [], false);
    $check('không khóa khi phiếu GVPB còn nháp', $rejects(fn() => $model->lockResult($assignment, $u['head'])));
    $model->saveReviewer($assignment, $u['reviewer'], $ids['reviewer'], [$rc[0] => '7', $rc[1] => '9'], 'GVPB', []);
    $pdo->prepare("UPDATE rubric_evaluations SET status = 'draft' WHERE assignment_id = ? AND form_type = 'enterprise'")->execute([$assignment]);
    $check('không khóa khi phiếu doanh nghiệp đã lập nhưng còn nháp', $rejects(fn() => $model->lockResult($assignment, $u['head']), 'doanh nghiệp'));
    $pdo->prepare("UPDATE rubric_evaluations SET status = 'submitted' WHERE assignment_id = ? AND form_type = 'enterprise'")->execute([$assignment]);
    $check('sinh viên chưa thấy điểm trước khi công bố', $model->studentResult($u['student'], $period)['isPublished'] === false);
    $model->lockResult($assignment, $u['head']);
    $check('khóa đồng thời cả ba phiếu', (int)$value("SELECT COUNT(*) FROM rubric_evaluations WHERE assignment_id = ? AND status = 'locked'", [$assignment]) === 3);
    $check('phiếu đã khóa không sửa được', $rejects(fn() => $model->saveEnterprise($assignment, $u['rep'], $ids['enterprise'], [$ec[0] => '1', $ec[1] => '1', $ec[2] => '1'], null, []), 'khóa'));
    $check('sinh viên chưa thấy điểm khi mới khóa', $model->studentResult($u['student'], $period)['isPublished'] === false);
    $model->publishResult($assignment);
    $result = $model->studentResult($u['student'], $period);
    $check('công bố: sinh viên thấy điểm GVHD/GVPB/doanh nghiệp', $result['isPublished'] && $result['publishedResult']['enterprise_score'] === '8.40'
        && $result['publishedResult']['enterprise_comment'] === 'Tốt');
    $check('điểm tổng hợp vẫn theo quy định 50% GVHD + 50% GVPB (7.60 & 7.80 → 7.70)', $result['publishedResult']['final_score'] === '7.70');

    // ---- Lịch sử: sửa bộ tiêu chí qua phiên bản mới không đổi điểm cũ ----
    $v2 = Rubric::duplicate($ids['enterprise'], $u['head']);
    $v2c = $crit($v2);
    Rubric::saveCriteria($v2, 'DN v2', '', [['title' => 'Kỷ luật', 'weight' => '10'], ['title' => 'Hoàn thành', 'weight' => '90']]);
    Rubric::activate($v2);
    $form = $model->enterpriseForm($assignment, $u['rep']);
    $check('phiếu cũ vẫn trỏ bộ cũ, trọng số chụp lại không đổi, tổng 8.40 giữ nguyên',
        (int)$form['rubric']['id'] === $ids['enterprise'] && $form['evaluation']['total_score'] === '8.40'
        && array_column($form['criteria'], 'weight') === ['30.00', '50.00', '20.00']);
    $check('bộ cũ đã lưu trữ, bộ mới đang áp dụng', $value('SELECT status FROM rubrics WHERE id = ?', [$ids['enterprise']]) === 'archived' && count($v2c) === 3);

    // ---- Hồ sơ không có phiếu doanh nghiệp vẫn khóa được (phiếu DN không bắt buộc) ----
    $student2 = $insert('INSERT INTO users (username, email, password, full_name) VALUES (?, ?, ?, ?)', [$tag . 's2', $tag . 's2@example.invalid', 'x', 's2']);
    $a2 = $insert("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, status) VALUES (?, ?, ?, ?, 'published')", [$period, $student2, $topic, $u['supervisor']]);
    $pdo->prepare('INSERT INTO assignment_reviewers (assignment_id, lecturer_id) VALUES (?, ?)')->execute([$a2, $u['reviewer']]);
    $model->saveSupervisor($a2, $u['supervisor'], $ids['supervisor'], [$sc[0] => '6', $sc[1] => '6'], null, []);
    $model->saveReviewer($a2, $u['reviewer'], $ids['reviewer'], [$rc[0] => '6', $rc[1] => '6'], null, []);
    $model->lockResult($a2, $u['head']);
    $check('hồ sơ không có phiếu doanh nghiệp vẫn khóa được với hai phiếu GV', (int)$value("SELECT COUNT(*) FROM rubric_evaluations WHERE assignment_id = ? AND status = 'locked'", [$a2]) === 2);
    $insert("INSERT INTO position_placements (position_id, assignment_id, status) VALUES (?, ?, 'active')", [$position, $a2]);
    $check('không tạo phiếu doanh nghiệp sau khi hồ sơ đã khóa',
        $rejects(fn() => $model->saveEnterprise($a2, $u['rep'], $ids['enterprise'], [$ec[0] => '8', $ec[1] => '8', $ec[2] => '8'], null, []), 'khóa'));
    $model->publishResult($a2);
    $check('không tạo phiếu doanh nghiệp sau khi công bố điểm',
        $rejects(fn() => $model->saveEnterprise($a2, $u['rep'], $ids['enterprise'], [$ec[0] => '8', $ec[1] => '8', $ec[2] => '8'], null, []), 'khóa'));
    $check('chặn phiếu muộn không đổi hai phiếu đã công bố',
        (int)$value("SELECT COUNT(*) FROM rubric_evaluations WHERE assignment_id = ? AND status = 'published'", [$a2]) === 2);
    $enterpriseStudents = \App\Models\TopicAssignment::getByEnterprise($u['rep'], $period, true);
    $check('danh sách doanh nghiệp trả đúng trạng thái phiếu đã công bố',
        (array_column($enterpriseStudents, 'enterprise_eval_status', 'id')[$assignment] ?? null) === 'published');
    $rows = array_column($model->results(['period_id' => $period]), null, 'assignment_id');
    $check('trang kết quả có điểm doanh nghiệp theo hồ sơ', $rows[$assignment]['enterprise_score'] === '8.40' && $rows[$a2]['enterprise_score'] === null);
} catch (Throwable $e) {
    $failed++;
    echo 'FAIL exception ' . get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getLine() . PHP_EOL;
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
echo "$passed PASS, $failed FAIL" . PHP_EOL;
exit($failed ? 1 : 0);
