<?php
declare(strict_types=1);

/**
 * Gợi ý giảng viên phản biện: tính điểm có trọng số, ràng buộc cứng, chỉ tiêu và kiểm chứng trên dữ liệu thật.
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_audit'
 *   & C:/xampp/php/php.exe tests/test_reviewer_suggestion.php
 */

use App\Core\Database;
use App\Services\ProjectMatchingService;
use App\Services\ReviewerSuggestionService;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng (internship_roles_*).\n");
    exit(1);
}
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

$pdo = Database::getConnection();
$failed = 0;
$expect = static function (bool $ok, string $label) use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};
$service = new ReviewerSuggestionService($pdo);

// 1. Jaccard dùng chung.
$expect(abs(ProjectMatchingService::jaccard(['Thuật toán', 'Tối ưu hóa'], ['thuật toán', 'cấu trúc dữ liệu']) - 1 / 3) < 1e-9, 'Jaccard: giao 1, hợp 3 = 1/3 (không phân biệt hoa thường)');
$expect(ProjectMatchingService::jaccard([], []) === 0.0, 'Jaccard: hai nhóm rỗng = 0');

// 2. Tổng trọng số = 100.
$expect(ReviewerSuggestionService::WEIGHT_FIELDS + ReviewerSuggestionService::WEIGHT_RESEARCH
    + ReviewerSuggestionService::WEIGHT_TECHNOLOGY + ReviewerSuggestionService::WEIGHT_LOAD === 100, 'Tổng trọng số gợi ý = 100');

// 3. Duyệt mọi phân công đồ án đã công bố.
$rows = $pdo->query("SELECT a.id FROM topic_assignments a JOIN internship_periods p ON p.id = a.period_id
    WHERE a.status = 'published' AND p.type = 'graduation_project' ORDER BY a.id")->fetchAll(PDO::FETCH_COLUMN);
$expect(count($rows) > 0, 'Có phân công đồ án đã công bố để kiểm chứng (' . count($rows) . ')');
$bad = ['order' => 0, 'supervisor' => 0, 'blockedFirst' => 0, 'score' => 0, 'noTopFit' => 0];
$ranksRelevant = 0;
foreach ($rows as $id) {
    $result = $service->suggest((int)$id, 0);
    $list = $result['candidates'];
    $supervisor = (int)$result['assignment']['lecturer_id'];
    $seenBlocked = false;
    $previous = 101;
    foreach ($list as $c) {
        if (!$c['selectable']) {
            $seenBlocked = true;
            continue;
        }
        if ($seenBlocked) { $bad['blockedFirst']++; }
        if ($c['score'] > $previous) { $bad['order']++; }
        if ($c['id'] === $supervisor) { $bad['supervisor']++; }
        if ($c['score'] < 0 || $c['score'] > 100) { $bad['score']++; }
        $previous = $c['score'];
    }
    $top = array_values(array_filter($list, static fn(array $c): bool => $c['selectable']))[0] ?? null;
    if ($top && ($top['parts']['fields'] > 0 || $top['parts']['research'] > 0 || $top['parts']['technology'] > 0)) {
        $ranksRelevant++;
    } else {
        $bad['noTopFit']++;
    }
}
$expect($bad['order'] === 0, 'Danh sách chọn được luôn sắp điểm giảm dần');
$expect($bad['blockedFirst'] === 0, 'Giảng viên không chọn được luôn nằm dưới cùng');
$expect($bad['supervisor'] === 0, 'Không gợi ý giảng viên hướng dẫn làm phản biện');
$expect($bad['score'] === 0, 'Điểm nằm trong 0–100');
$share = $rows ? $ranksRelevant / count($rows) : 0;
echo sprintf("INFO  %d/%d hồ sơ (%.1f%%) có gợi ý hạng 1 trùng ít nhất một nhóm chuyên môn/nghiên cứu/công nghệ với đề tài", $ranksRelevant, count($rows), $share * 100) . PHP_EOL;
$expect($share >= 0.9, 'Gợi ý hạng 1 có liên quan chuyên môn ở ít nhất 90% hồ sơ');

// 4. Ví dụ nghiệp vụ trên dữ liệu tự dựng: đề tài thuật toán → giảng viên thuật toán đứng đầu.
$pdo->beginTransaction();
try {
    $period = (int)$pdo->query("SELECT a.period_id FROM topic_assignments a JOIN internship_periods p ON p.id = a.period_id
        WHERE a.status = 'published' AND p.type = 'graduation_project' GROUP BY a.period_id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
    $lecturers = $pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
        WHERE r.name = 'lecturer' AND u.status = 1 ORDER BY u.id LIMIT 6")->fetchAll(PDO::FETCH_COLUMN);
    [$sup, $algo, $web, $proposer] = array_map('intval', array_slice($lecturers, 0, 4));
    $student = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
        WHERE r.name = 'student' AND u.id NOT IN (SELECT student_id FROM topic_assignments WHERE period_id = $period) ORDER BY u.id LIMIT 1")->fetchColumn();
    $profile = static fn(array $p): string => json_encode($p, JSON_UNESCAPED_UNICODE);
    $setProfile = $pdo->prepare("INSERT INTO project_profiles (user_id, kind, fields) VALUES (?, 'lecturer', ?) ON DUPLICATE KEY UPDATE fields = VALUES(fields)");
    $setProfile->execute([$algo, $profile(['fields' => ['thuật toán', 'tối ưu hóa'], 'research' => ['tối ưu hóa'], 'technology' => ['c++', 'python'], 'skills' => ['cấu trúc dữ liệu'], 'keywords' => []])]);
    $setProfile->execute([$web, $profile(['fields' => ['phát triển ứng dụng web'], 'research' => ['web'], 'technology' => ['php'], 'skills' => [], 'keywords' => []])]);
    $key = 'RS' . strtoupper(bin2hex(random_bytes(3)));
    $pdo->prepare("INSERT INTO topics (code, name, description, type, period_id, proposer_id, max_students, status) VALUES (?,?,?,?,?,?,1,'approved')")
        ->execute([$key, 'Tối ưu hóa thuật toán định tuyến', 'Cấu trúc dữ liệu và thuật toán', 'graduation_project', $period, $proposer]);
    $topic = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO project_topic_details (topic_id, supervisor_id, fields) VALUES (?,?,?)')
        ->execute([$topic, $sup, $profile(['fields' => ['thuật toán', 'tối ưu hóa'], 'keywords' => [], 'technology' => ['c++'], 'skills' => ['cấu trúc dữ liệu'], 'requirements' => [], 'difficulty' => []])]);
    $pdo->prepare("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status) VALUES (?,?,?,?,'manual','published')")
        ->execute([$period, $student, $topic, $sup]);
    $assignment = (int)$pdo->lastInsertId();

    $result = $service->suggest($assignment, 0);
    $top = array_values(array_filter($result['candidates'], static fn(array $c): bool => $c['selectable']))[0];
    $expect($top['id'] === $algo, 'Đề tài thuật toán: giảng viên chuyên thuật toán/tối ưu hóa đứng đầu');
    $byId = array_column($result['candidates'], null, 'id');
    $expect($byId[$web]['score'] < $byId[$algo]['score'], 'Giảng viên web có điểm thấp hơn giảng viên thuật toán');
    $expect($byId[$sup]['selectable'] === false && str_contains($byId[$sup]['blocked_reason'], 'hướng dẫn'), 'Giảng viên hướng dẫn bị chặn');
    $expect($byId[$proposer]['selectable'] === false && str_contains($byId[$proposer]['blocked_reason'], 'đề xuất'), 'Người đề xuất đề tài bị chặn (xung đột lợi ích)');
    $self = $service->suggest($assignment, $algo)['candidates'];
    $expect(array_column($self, null, 'id')[$algo]['selectable'] === false, 'Người thao tác không tự chọn mình');

    // Chỉ tiêu: đặt chỉ tiêu 1 và đã có 1 hồ sơ khác → hết chỉ tiêu.
    $pdo->prepare('INSERT INTO reviewer_quotas (period_id, lecturer_id, slots) VALUES (?,?,1)')->execute([$period, $algo]);
    $other = (int)$pdo->query("SELECT a.id FROM topic_assignments a WHERE a.period_id = $period AND a.status = 'published' AND a.id <> $assignment
        AND a.lecturer_id <> $algo ORDER BY a.id LIMIT 1")->fetchColumn();
    $expect($other > 0, 'Có phân công khác trong đợt để dùng làm hồ sơ đang phản biện');
    $pdo->prepare('DELETE FROM assignment_reviewers WHERE assignment_id = ?')->execute([$other]);
    $pdo->prepare('INSERT INTO assignment_reviewers VALUES (?,?)')->execute([$other, $algo]);
    $full = array_column($service->suggest($assignment, 0)['candidates'], null, 'id')[$algo];
    $expect($full['selectable'] === false && $full['remaining'] === 0, 'Hết chỉ tiêu phản biện thì không chọn được');
    $expect($service->quotaFor($period, $algo)['remaining'] === 0 && $service->quotaFor($period, $algo, $other)['remaining'] === 1,
        'quotaFor loại trừ chính phân công đang xét khi đổi người phản biện');
    // Khối lượng thấp hơn → điểm tải cao hơn.
    $lightWeb = array_column($service->suggest($assignment, 0)['candidates'], null, 'id')[$web];
    $expect($lightWeb['parts']['load'] > 0 && $full['parts']['load'] == 0.0, 'Điểm khối lượng: hết chỉ tiêu = 0, còn nhiều chỉ tiêu > 0');

    // Chỉ tiêu cấu hình được (không cố định 5): riêng giảng viên > mặc định của đợt > cấu hình hệ thống.
    $pdo->prepare('UPDATE internship_periods SET reviewer_default_quota = NULL WHERE id = ?')->execute([$period]);
    $system = \App\Models\SystemSetting::int('reviewer_default_quota');
    $expect($service->defaultQuota($period) === $system, "Đợt chưa đặt riêng: dùng cấu hình hệ thống ($system)");
    $pdo->prepare('UPDATE internship_periods SET reviewer_default_quota = 8 WHERE id = ?')->execute([$period]);
    $byId = array_column($service->suggest($assignment, 0)['candidates'], null, 'id');
    $expect($service->defaultQuota($period) === 8 && $byId[$web]['quota'] === 8 && $byId[$web]['custom_quota'] === false,
        'Đặt mặc định của đợt = 8: giảng viên chưa có chỉ tiêu riêng nhận 8');
    $expect($byId[$algo]['quota'] === 1 && $byId[$algo]['custom_quota'] === true, 'Chỉ tiêu riêng (1) vẫn ghi đè mặc định của đợt');
    $otherPeriod = (int)$pdo->query("SELECT id FROM internship_periods WHERE id <> $period ORDER BY id LIMIT 1")->fetchColumn();
    $expect($service->defaultQuota($otherPeriod) !== 8 || (int)$pdo->query("SELECT reviewer_default_quota FROM internship_periods WHERE id = $otherPeriod")->fetchColumn() === 8,
        'Mặc định của một đợt không ảnh hưởng đợt khác');
    $pdo->prepare('UPDATE internship_periods SET reviewer_default_quota = 0 WHERE id = ?')->execute([$period]);
    $zero = array_column($service->suggest($assignment, 0)['candidates'], null, 'id')[$web];
    $expect($zero['selectable'] === false && $zero['quota'] === 0, 'Mặc định của đợt = 0: giảng viên không có chỉ tiêu riêng không nhận phản biện');

    // Thiếu dữ liệu chuyên môn: vẫn được liệt kê và chọn được (nếu còn chỉ tiêu), điểm chuyên môn = 0, không lỗi.
    $pdo->prepare('UPDATE internship_periods SET reviewer_default_quota = 5 WHERE id = ?')->execute([$period]);
    $pdo->prepare('DELETE FROM project_profiles WHERE user_id = ?')->execute([$web]);
    $noProfile = array_column($service->suggest($assignment, 0)['candidates'], null, 'id')[$web];
    $expect($noProfile['selectable'] === true && $noProfile['expertise'] === [] && $noProfile['parts']['fields'] == 0.0,
        'Giảng viên chưa khai báo chuyên môn vẫn chọn được, điểm lĩnh vực = 0');

    // Nhiều lĩnh vực: đề tài web → giảng viên web đứng đầu (đảo ngược so với đề tài thuật toán).
    $setProfile->execute([$web, $profile(['fields' => ['phát triển ứng dụng web'], 'research' => ['web'], 'technology' => ['php'], 'skills' => [], 'keywords' => []])]);
    $pdo->prepare('UPDATE project_topic_details SET fields = ? WHERE topic_id = ?')
        ->execute([$profile(['fields' => ['phát triển ứng dụng web'], 'keywords' => [], 'technology' => ['php'], 'skills' => [], 'requirements' => [], 'difficulty' => []]), $topic]);
    $webList = array_values(array_filter($service->suggest($assignment, 0)['candidates'], static fn(array $c): bool => $c['selectable']));
    $expect($webList[0]['id'] === $web, 'Đề tài web: giảng viên web đứng đầu');
    $expect(count($webList) > 1, 'Các giảng viên hợp lệ khác vẫn có trong danh sách để chọn (' . count($webList) . ')');
} finally {
    $pdo->rollBack();
}

echo PHP_EOL . ($failed === 0 ? 'TẤT CẢ ĐẠT' : $failed . ' FAIL') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
