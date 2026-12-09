<?php
declare(strict_types=1);

/**
 * Bổ sung dữ liệu nghiệp vụ cốt lõi bằng model của ứng dụng, dựa trên dữ liệu đang có.
 *
 * Phạm vi (chỉ những luồng chưa có giao diện thao tác):
 *  1. Doanh nghiệp FPT-SOFTWARE và đại diện dn001 (giữ nguyên nếu đã có).
 *  2. Vị trí thực tập gắn đề tài DT-2026-001 của đợt HK1-2026-TT, mở tiếp nhận.
 *  3. Tiếp nhận sinh viên của phân công đã công bố cho đề tài đó vào vị trí.
 *  4. (Tùy chọn --with-rubric) Bộ Rubric GVHD/GVPB theo đề xuất cho HK1-2026-TT và HK2-2026-DA,
 *     chỉ chạy sau khi bộ tiêu chí đã được chốt.
 *
 * Chạy lại an toàn: mỗi bước kiểm tra bản ghi theo mã nghiệp vụ trước khi tạo, không sửa bản ghi cũ.
 *
 *   # Trên bản sao kiểm thử
 *   $env:INTERNSHIP_TEST_DB = 'internship_roles_complete_qa'
 *   & C:/xampp/php/php.exe database/seeds/core_operational_data.php
 *   # Trên CSDL chính (cần xác nhận rõ)
 *   Remove-Item Env:INTERNSHIP_TEST_DB
 *   & C:/xampp/php/php.exe database/seeds/core_operational_data.php --confirm-main
 */

use App\Core\Database;
use App\Models\Enterprise;
use App\Models\InternshipPosition;
use App\Models\PositionPlacement;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$options = getopt('', ['confirm-main', 'with-rubric']);
$testDb = getenv('INTERNSHIP_TEST_DB') ?: '';
if ($testDb === '' && !isset($options['confirm-main'])) {
    fwrite(STDERR, "Chưa đặt INTERNSHIP_TEST_DB. Thêm --confirm-main nếu muốn ghi vào CSDL chính.\n");
    exit(1);
}

spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__, 2) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

$pdo = Database::getConnection();
$one = static function (string $sql, array $params = []) use ($pdo): ?array {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
};
$log = static fn(string $message) => print($message . PHP_EOL);
$log('CSDL: ' . $pdo->query('SELECT DATABASE()')->fetchColumn());

$admin = $one("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
               WHERE u.username = 'admin' AND r.name = 'admin'");
$actorId = $admin ? (int)$admin['id'] : null;

// 1. Doanh nghiệp và đại diện.
$enterprises = new Enterprise($pdo);
$enterprise = $one("SELECT id, status FROM enterprises WHERE code = 'FPT-SOFTWARE'");
if ($enterprise === null) {
    $enterpriseId = $enterprises->create(['code' => 'FPT-SOFTWARE', 'name' => 'FPT Software'], $actorId);
    $log("Tạo doanh nghiệp FPT-SOFTWARE #$enterpriseId");
} else {
    $enterpriseId = (int)$enterprise['id'];
    $log("Giữ doanh nghiệp FPT-SOFTWARE #$enterpriseId");
}
$representative = $one("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
                        WHERE u.username = 'dn001' AND u.status = 1 AND r.name = 'enterprise'");
if ($representative === null) {
    fwrite(STDERR, "Không có tài khoản dn001 vai trò enterprise đang hoạt động.\n");
    exit(1);
}
$representativeId = (int)$representative['id'];
if (!$enterprises->isRepresentative($enterpriseId, $representativeId)) {
    $enterprises->addRepresentative($enterpriseId, $representativeId, 'Đại diện tiếp nhận thực tập', true);
    $log("Liên kết dn001 với doanh nghiệp #$enterpriseId");
}

// 2. Vị trí thực tập gắn đề tài thực tập đã duyệt.
$period = $one("SELECT id, status FROM internship_periods WHERE code = 'HK1-2026-TT' AND type = 'internship'");
$topic = $period ? $one("SELECT id, name, description, max_students FROM topics
                         WHERE code = 'DT-2026-001' AND period_id = ? AND type = 'internship' AND status = 'approved'",
    [(int)$period['id']]) : null;
if ($period === null || $topic === null) {
    fwrite(STDERR, "Thiếu đợt HK1-2026-TT hoặc đề tài DT-2026-001 đã duyệt.\n");
    exit(1);
}
$positions = new InternshipPosition($pdo);
$positionCode = 'FPT-HK1-2026-WEB';
$position = $one('SELECT id, status FROM internship_positions WHERE period_id = ? AND code = ?', [(int)$period['id'], $positionCode]);
if ($position === null) {
    $positionId = $positions->create([
        'enterprise_id' => $enterpriseId,
        'period_id' => (int)$period['id'],
        'topic_id' => (int)$topic['id'],
        'code' => $positionCode,
        'title' => 'Phát triển ứng dụng web quản lý thực tập',
        'description' => $topic['description'],
        'requirements' => 'Nắm vững PHP, mô hình MVC và cơ sở dữ liệu quan hệ; có khả năng đọc tài liệu tiếng Anh.',
        'work_mode' => 'hybrid',
        'capacity' => max(1, (int)$topic['max_students']),
        'mentor_user_id' => $representativeId,
    ], $actorId);
    $log("Tạo vị trí $positionCode #$positionId");
    $position = ['id' => $positionId, 'status' => InternshipPosition::STATUS_DRAFT];
} else {
    $positionId = (int)$position['id'];
    $log("Giữ vị trí $positionCode #$positionId ({$position['status']})");
}
if ($position['status'] === InternshipPosition::STATUS_DRAFT) {
    $positions->transition($positionId, InternshipPosition::STATUS_OPEN);
    $log('Mở tiếp nhận vị trí');
}

// 3. Tiếp nhận các phân công đã công bố cho đề tài của vị trí, chưa có vị trí đang hoạt động.
$placements = new PositionPlacement($pdo);
$assignments = $pdo->prepare("SELECT a.id FROM topic_assignments a
    WHERE a.period_id = ? AND a.topic_id = ? AND a.status = 'published'
      AND NOT EXISTS (SELECT 1 FROM position_placements p WHERE p.assignment_id = a.id)
    ORDER BY a.id");
$assignments->execute([(int)$period['id'], (int)$topic['id']]);
foreach ($assignments->fetchAll(PDO::FETCH_COLUMN) as $assignmentId) {
    $placementId = $placements->place($positionId, (int)$assignmentId, $actorId, 'Tiếp nhận theo đề tài được phân công.');
    $log("Tiếp nhận phân công #$assignmentId vào vị trí (#$placementId)");
}

// 4. Bộ Rubric theo đề xuất, chỉ khi đã được chốt.
if (!isset($options['with-rubric'])) {
    $log('Bỏ qua Rubric (chưa có --with-rubric).');
    exit(0);
}
$rubrics = require __DIR__ . '/rubric_proposal.php';
foreach ($rubrics as $periodCode => $forms) {
    $target = $one('SELECT id FROM internship_periods WHERE code = ?', [$periodCode]);
    if ($target === null) {
        $log("Không có đợt $periodCode, bỏ qua Rubric.");
        continue;
    }
    foreach ($forms as $formType => $rubric) {
        $total = array_sum(array_map(static fn(array $c) => (int)round($c[2] * 100), $rubric['criteria']));
        if ($total !== 10000) {
            throw new RuntimeException("Tổng trọng số Rubric $periodCode/$formType khác 100%.");
        }
        if ($one("SELECT id FROM rubrics WHERE period_id = ? AND form_type = ? AND status = 'active'", [(int)$target['id'], $formType])
            || $one('SELECT id FROM rubrics WHERE period_id = ? AND form_type = ? AND name = ?', [(int)$target['id'], $formType, $rubric['name']])) {
            $log("Giữ Rubric $periodCode/$formType đang có");
            continue;
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO rubrics (period_id, form_type, name, description, max_score, status, created_by)
                           VALUES (?, ?, ?, ?, 10.00, 'active', ?)")
                ->execute([(int)$target['id'], $formType, $rubric['name'], $rubric['description'], $actorId]);
            $rubricId = (int)$pdo->lastInsertId();
            $insert = $pdo->prepare('INSERT INTO rubric_criteria (rubric_id, code, title, description, weight, max_score, sort_order)
                                     VALUES (?, ?, ?, ?, ?, 10.00, ?)');
            foreach ($rubric['criteria'] as $order => [$code, $title, $weight, $description]) {
                $insert->execute([$rubricId, $code, $title, $description, number_format($weight, 2, '.', ''), $order + 1]);
            }
            $pdo->commit();
            $log("Tạo Rubric $periodCode/$formType #$rubricId");
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
}
