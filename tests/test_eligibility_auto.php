<?php
declare(strict_types=1);

/**
 * Tự động xét điều kiện tham gia đợt: bộ xét thuần, dữ liệu học tập chính thức, nhập Excel nguyên tử,
 * xác nhận hàng loạt/ngoại lệ, xét lại không làm mất danh sách đã xác nhận (drift).
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_audit'
 *   & C:/xampp/php/php.exe tests/test_eligibility_auto.php
 * Mọi ghi chạy trong một giao dịch và được hoàn tác ở cuối.
 */

use App\Core\Database;
use App\Models\AcademicRecord;
use App\Models\PeriodEligibility;
use App\Services\EligibilityEvaluator as E;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng (internship_roles_*).\n");
    exit(1);
}
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) require $file;
});
$failed = 0;
$expect = static function (bool $ok, string $label) use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};
$throws = static function (callable $f): bool { try { $f(); return false; } catch (InvalidArgumentException) { return true; } };

// 1. Bộ xét thuần.
$rules = E::normalizeRules(['majors' => 'CNTT', 'min_credits' => '100', 'program_credits' => '130', 'min_credit_ratio' => '75', 'min_gpa' => '2,0', 'prerequisites' => 'INT1', 'allowed_statuses' => 'studying']);
$stu = ['active' => true, 'major' => 'CNTT', 'cohort' => 'K20', 'class' => 'A'];
$good = ['credits_earned' => 110, 'gpa' => 2.5, 'academic_status' => 'studying', 'completed_courses' => ['INT1']];
$r = E::evaluate($rules, $stu, $good);
$expect($r['status'] === E::ELIGIBLE && $r['reasons'] !== [], 'Đạt mọi điều kiện → eligible');
$r = E::evaluate($rules, $stu, ['credits_earned' => 90] + $good);
$expect($r['status'] === E::INELIGIBLE && $r['reasons'] !== [], 'Thiếu tín chỉ → ineligible, có lý do cụ thể');
$ratioRules = E::normalizeRules(['min_credits' => '90', 'program_credits' => '130', 'min_credit_ratio' => '75']);
$expect(E::evaluate($ratioRules, $stu, ['credits_earned' => 95] + $good)['status'] === E::INELIGIBLE, 'Đủ tín chỉ tối thiểu nhưng dưới tỷ lệ 75% (95/130) → ineligible');
$expect(E::evaluate($ratioRules, $stu, ['credits_earned' => 98] + $good)['status'] === E::ELIGIBLE, 'Tỷ lệ 98/130 ≥ 75% → eligible');
$r = E::evaluate($rules, $stu, ['gpa' => 1.5] + $good);
$expect($r['status'] === E::INELIGIBLE, 'GPA thấp → ineligible');
$r = E::evaluate($rules, $stu, ['completed_courses' => []] + $good);
$expect($r['status'] === E::INELIGIBLE, 'Thiếu học phần tiên quyết → ineligible');
$r = E::evaluate($rules, $stu, ['academic_status' => 'suspended'] + $good);
$expect($r['status'] === E::INELIGIBLE, 'Bảo lưu → ineligible');
$r = E::evaluate($rules, $stu, null);
$expect($r['status'] === E::MISSING, 'Chưa có dữ liệu học tập → missing_data (không kết luận trượt)');
$r = E::evaluate($rules, ['major' => 'Kinh tế'] + $stu, $good);
$expect(!$r['in_scope'], 'Sai ngành → ngoài phạm vi đợt');
$r = E::evaluate($rules, ['active' => false] + $stu, $good);
$expect($r['status'] !== E::ELIGIBLE, 'Tài khoản khóa không đủ điều kiện');
$expect($throws(static fn() => E::normalizeRules(['min_gpa' => '5'])), 'GPA > 4 bị từ chối');
$expect($throws(static fn() => E::normalizeRules(['min_credit_ratio' => '50'])), 'Tỷ lệ tín chỉ cần tổng tín chỉ chương trình');
$expect($throws(static fn() => E::normalizeRules(['min_credits' => '200', 'program_credits' => '130'])), 'Tín chỉ tối thiểu > tổng chương trình bị từ chối');
$expect(E::evaluate(E::normalizeRules([]), $stu, null)['status'] === E::ELIGIBLE, 'Đợt không đặt quy tắc dữ liệu học tập: không đòi dữ liệu');

// 2–5. Dữ liệu thật trong giao dịch.
$pdo = Database::getConnection();
$pdo->beginTransaction();
try {
    $students = $pdo->query("SELECT u.id,u.username FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='student' WHERE u.status=1 ORDER BY u.id LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
    $actor = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.name='admin' LIMIT 1")->fetchColumn();
    [$a, $b, $c, $d] = array_column($students, 'id');
    $pdo->prepare("INSERT INTO internship_periods (code,name,type,start_date,end_date,status,eligibility_rules) VALUES ('ELIG-TEST','Đợt thử xét điều kiện','graduation_project',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 30 DAY),'draft',?)")
        ->execute([json_encode(['min_credits' => 100, 'min_gpa' => 2.0, 'allowed_statuses' => ['studying']])]);
    $period = (int)$pdo->lastInsertId();
    $pdo->prepare('DELETE FROM student_academic_records WHERE student_id IN (?,?,?,?)')->execute([$a, $b, $c, $d]);

    $csv = [['Mã sinh viên', 'Số tín chỉ tích lũy', 'GPA', 'Trạng thái học tập'],
        [$students[0]['username'], '120', '3.1', 'Đang học'], [$students[1]['username'], '60', '3.0', 'Đang học']];
    $expect(AcademicRecord::importRows($csv, $actor)['saved'] === 2, 'Nhập Excel hợp lệ: ghi 2 dòng');
    $bad = $csv;
    $bad[] = [$students[2]['username'], '120', '9.9', 'Đang học'];
    $before = (int)$pdo->query('SELECT COUNT(*) FROM student_academic_records')->fetchColumn();
    $expect($throws(static fn() => AcademicRecord::importRows($bad, $actor)), 'Nhập Excel có dòng sai (GPA 9.9) bị từ chối');
    $expect($before === (int)$pdo->query('SELECT COUNT(*) FROM student_academic_records')->fetchColumn(), 'Nhập lỗi không ghi dòng nào (nguyên tử)');
    $expect($throws(static fn() => AcademicRecord::importRows([['Mã sinh viên', 'Số tín chỉ tích lũy'], ['khong_ton_tai', '10']], $actor)), 'Mã sinh viên không tồn tại bị từ chối');

    $by = static fn(array $rows): array => array_column($rows, null, 'id');
    $rows = $by(PeriodEligibility::evaluate($period, ['scope' => 'everyone']));
    $expect($rows[$a]['evaluation'] === E::ELIGIBLE, 'SV đủ tín chỉ/GPA → đủ điều kiện');
    $expect($rows[$b]['evaluation'] === E::INELIGIBLE && str_contains(implode(' ', $rows[$b]['reasons']), '60'), 'SV thiếu tín chỉ → không đạt, lý do nêu số tín chỉ');
    $expect($rows[$c]['evaluation'] === E::MISSING, 'SV chưa có dữ liệu → thiếu dữ liệu');
    $expect(!PeriodEligibility::contains($period, $a), 'Chưa xác nhận: chưa vào danh sách chính thức');
    $expect(PeriodEligibility::notEligibleMessage($period, $b) !== '' && str_contains(PeriodEligibility::notEligibleMessage($period, $b), 'chưa đủ điều kiện'), 'Sinh viên được báo trạng thái và lý do');

    $res = PeriodEligibility::confirmEligible($period, null, $actor);
    $expect($res['confirmed'] >= 1 && PeriodEligibility::contains($period, $a), 'Xác nhận hàng loạt thêm SV đủ điều kiện');
    $expect(!PeriodEligibility::contains($period, $b) && !PeriodEligibility::contains($period, $c), 'Xác nhận hàng loạt không thêm SV không đạt/thiếu dữ liệu');
    $expect($throws(static fn() => PeriodEligibility::confirmException($period, $b, 'ngắn', $actor)), 'Ngoại lệ thiếu lý do bị từ chối');
    PeriodEligibility::confirmException($period, $b, 'Được Hội đồng bộ môn đồng ý theo biên bản số 12', $actor);
    $expect(PeriodEligibility::contains($period, $b), 'Ngoại lệ có lý do được thêm vào danh sách');
    $reason = $pdo->prepare('SELECT exception_reason,confirmed_by FROM project_eligible_students WHERE period_id=? AND student_id=?');
    $reason->execute([$period, $b]);
    $row = $reason->fetch(PDO::FETCH_ASSOC);
    $expect($row && $row['exception_reason'] !== null && (int)$row['confirmed_by'] === $actor, 'Lưu lý do và người xác nhận ngoại lệ');

    // Xét lại: dữ liệu học tập đổi, danh sách đã xác nhận KHÔNG bị xóa, chỉ đánh dấu drift.
    AcademicRecord::save($a, ['major' => '', 'cohort' => '', 'class_name' => '', 'credits_earned' => '40', 'gpa' => '3.0', 'academic_status' => 'studying', 'completed_courses' => ''], $actor);
    $rows = $by(PeriodEligibility::evaluate($period, ['scope' => 'everyone']));
    $expect(PeriodEligibility::contains($period, $a) && $rows[$a]['drift'] === true, 'Xét lại không xóa SV đã xác nhận, chỉ cảnh báo lệch');
    $expect($rows[$b]['drift'] === false, 'SV ngoại lệ có lý do không bị coi là lệch');
    $expect(count(PeriodEligibility::evaluate($period, ['scope' => 'drift'])) === 1, 'Bộ lọc "lệch" trả đúng 1 SV');
    $expect($throws(static fn() => AcademicRecord::save($a, ['credits_earned' => '-5', 'gpa' => '3'] + ['major' => '', 'cohort' => '', 'class_name' => '', 'academic_status' => 'studying', 'completed_courses' => ''], $actor)), 'Tín chỉ âm bị từ chối');
} finally {
    $pdo->rollBack();
}
echo ($failed ? "FAILED: $failed" : 'ALL PASS') . PHP_EOL;
exit($failed ? 1 : 0);
