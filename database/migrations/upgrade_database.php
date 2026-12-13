<?php
declare(strict_types=1);

/**
 * Nâng cấp CƠ SỞ DỮ LIỆU CŨ lên cấu trúc của database/01_schema.sql (cài mới không cần tệp này).
 *
 * Thay thế toàn bộ migration SQL cũ (tạo bảng, thêm cột avatar_path, đồng bộ trạng thái báo cáo,
 * nhật ký/cấu hình/khóa đăng nhập, Rubric, doanh nghiệp, ...). Chỉ THÊM, không xóa dữ liệu:
 *   1. Tạo bảng còn thiếu.
 *   2. Thêm cột còn thiếu.
 *   3. Thêm chỉ mục còn thiếu (kể cả UNIQUE; nếu dữ liệu đang trùng thì báo lỗi và bỏ qua).
 *   4. Mở rộng ENUM khi dữ liệu hiện có vẫn hợp lệ; không tự đổi kiểu dữ liệu khác.
 *   5. Gỡ 4 chỉ mục dư thừa đã được kiểm chứng (cột đầu trùng chỉ mục khác, không ảnh hưởng khóa ngoại).
 * Khóa ngoại, ràng buộc CHECK và khác biệt kiểu dữ liệu chỉ được BÁO CÁO để người vận hành quyết định.
 * Vai trò cũ (training_dept...) xử lý riêng bằng database/migrations/standardize_roles.php.
 *
 * Mặc định chỉ chạy thử (không ghi). Cách dùng, trên bản sao trước:
 *   php database/migrations/upgrade_database.php                # chạy thử, in kế hoạch
 *   php database/migrations/upgrade_database.php --apply        # áp dụng (CSDL kiểm thử INTERNSHIP_TEST_DB)
 *   php database/migrations/upgrade_database.php --apply --confirm-main-db   # áp dụng lên CSDL chính, cần sao lưu trước
 * Chạy lại nhiều lần an toàn (idempotent).
 */

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/public/index.php';

$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
if ($apply && !Database::isTestMode() && !in_array('--confirm-main-db', $args, true)) {
    fwrite(STDERR, 'Đang trỏ tới CSDL chính "' . Database::databaseName() . "\". Sao lưu trước, rồi thêm --confirm-main-db để áp dụng, hoặc đặt INTERNSHIP_TEST_DB để thử trên bản sao.\n");
    exit(2);
}

$pdo = Database::getConnection();
$pdo->exec('SET NAMES utf8mb4');
$schema = file_get_contents(dirname(__DIR__) . '/01_schema.sql');
if ($schema === false) {
    fwrite(STDERR, "Không đọc được database/01_schema.sql.\n");
    exit(1);
}
preg_match_all('/CREATE TABLE IF NOT EXISTS `([^`]+)` \((.*?)\n\) ENGINE=[^;]+;/s', $schema, $tables, PREG_SET_ORDER);
if (count($tables) < 30) {
    fwrite(STDERR, "01_schema.sql không đủ bảng để đối chiếu.\n");
    exit(1);
}

$plan = [];
$warnings = [];
$run = static function (string $sql, string $label) use ($pdo, $apply, &$plan, &$warnings): void {
    $plan[] = $label;
    if (!$apply) {
        return;
    }
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        $warnings[] = "$label — không áp dụng được: " . $e->getMessage();
    }
};

$existing = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN);
$existing = array_flip($existing);

// Hợp nhất cột trùng users.avatar vào users.avatar_path (cùng một mục đích: đường dẫn ảnh đại diện).
// Chỉ gỡ cột cũ khi không còn giá trị nào chưa được chuyển sang avatar_path.
if (isset($existing['users'])) {
    $userColumns = array_column($pdo->query('SHOW COLUMNS FROM `users`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (in_array('avatar', $userColumns, true)) {
        if (!in_array('avatar_path', $userColumns, true)) {
            $run('ALTER TABLE `users` ADD COLUMN `avatar_path` VARCHAR(255) DEFAULT NULL COMMENT \'Đường dẫn ảnh đại diện người dùng\'', 'Thêm cột users.avatar_path');
            $userColumns[] = 'avatar_path';
        }
        $conflicts = in_array('avatar_path', $userColumns, true)
            ? (int)$pdo->query('SELECT COUNT(*) FROM `users` WHERE `avatar` IS NOT NULL AND `avatar_path` IS NOT NULL AND `avatar` <> `avatar_path`')->fetchColumn()
            : 0;
        if ($conflicts > 0) {
            $warnings[] = "users.avatar và users.avatar_path khác nhau ở $conflicts dòng; kiểm tra ảnh đang dùng rồi xử lý thủ công trước khi gỡ users.avatar.";
        } else {
            if (in_array('avatar_path', $userColumns, true)) {
                $run('UPDATE `users` SET `avatar_path` = `avatar` WHERE `avatar_path` IS NULL AND `avatar` IS NOT NULL', 'Chuyển giá trị users.avatar sang users.avatar_path');
            }
            $run('ALTER TABLE `users` DROP COLUMN `avatar`', 'Gỡ cột trùng users.avatar');
        }
    }
}

foreach ($tables as [$full, $table, $body]) {
    if (!isset($existing[$table])) {
        $run($full, "Tạo bảng $table");
        continue;
    }
    $currentColumns = [];
    foreach ($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $currentColumns[$c['Field']] = $c;
    }
    $currentIndexes = [];
    foreach ($pdo->query("SHOW INDEX FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $i) {
        $currentIndexes[$i['Key_name']][(int)$i['Seq_in_index']] = $i['Column_name'];
    }
    foreach (preg_split('/,\n/', trim($body)) as $line) {
        $line = trim($line);
        if (preg_match('/^`([^`]+)` (.+)$/s', $line, $m)) {
            [$all, $name, $definition] = $m;
            if (!isset($currentColumns[$name])) {
                $run("ALTER TABLE `$table` ADD COLUMN `$name` $definition", "Thêm cột $table.$name");
                continue;
            }
            // So khớp kiểu: chỉ tự xử lý ENUM được mở rộng; khác biệt khác chỉ báo cáo.
            if (preg_match('/^enum\((.+?)\)/i', $definition, $e) && str_starts_with($currentColumns[$name]['Type'], 'enum(')) {
                $target = str_getcsv($e[1], ',', "'", '\\');
                preg_match('/^enum\((.+)\)$/i', $currentColumns[$name]['Type'], $cur);
                $current = str_getcsv($cur[1], ',', "'", '\\');
                if (array_diff($target, $current) || array_diff($current, $target)) {
                    $used = $pdo->query("SELECT DISTINCT `$name` FROM `$table` WHERE `$name` IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
                    if (array_diff($used, $target)) {
                        $warnings[] = "$table.$name đang có giá trị (" . implode(',', array_diff($used, $target)) . ") không thuộc ENUM mới; cần chuyển đổi dữ liệu trước.";
                    } else {
                        $nulls = (int)$pdo->query("SELECT COUNT(*) FROM `$table` WHERE `$name` IS NULL")->fetchColumn();
                        if ($nulls > 0 && str_contains($definition, 'NOT NULL')) {
                            $warnings[] = "$table.$name còn $nulls dòng NULL; bổ sung dữ liệu trước khi đổi sang NOT NULL.";
                        } else {
                            $run("ALTER TABLE `$table` MODIFY `$name` $definition", "Đồng bộ ENUM $table.$name");
                        }
                    }
                }
            }
            continue;
        }
        if (preg_match('/^(UNIQUE )?KEY `([^`]+)` \((.+)\)$/s', $line, $m)) {
            [$all, $unique, $name, $columnList] = $m;
            if (!isset($currentIndexes[$name])) {
                $run("ALTER TABLE `$table` ADD {$unique}KEY `$name` ($columnList)", "Thêm chỉ mục $table.$name");
            }
            continue;
        }
        if (preg_match('/^CONSTRAINT `([^`]+)` (FOREIGN KEY|CHECK)/', $line, $m)) {
            $constraint = $pdo->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = ? AND constraint_name = ?');
            $constraint->execute([$table, $m[1]]);
            if ((int)$constraint->fetchColumn() === 0) {
                $warnings[] = "Thiếu ràng buộc $table.{$m[1]} ({$m[2]}); không tự thêm để tránh lỗi dữ liệu cũ. Kiểm tra dữ liệu rồi thêm thủ công theo 01_schema.sql.";
            }
        }
    }
}

// Chỉ mục dư thừa đã kiểm chứng: cột đầu của chỉ mục thay thế trùng hoàn toàn, khóa ngoại vẫn có chỉ mục hỗ trợ.
$redundant = [
    ['milestones', 'idx_milestones_period', 'idx_milestones_period_status'],
    ['report_submissions', 'idx_submissions_report', 'uq_report_version'],
    ['topic_assignments', 'idx_topic_assignments_period', 'uk_period_student'],
    ['topic_wishes', 'idx_topic_wishes_student_id', 'uk_student_period_priority'],
];
foreach ($redundant as [$table, $index, $replacement]) {
    if (!isset($existing[$table])) {
        continue;
    }
    $names = array_unique(array_column($pdo->query("SHOW INDEX FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), 'Key_name'));
    if (in_array($index, $names, true) && in_array($replacement, $names, true)) {
        $run("ALTER TABLE `$table` DROP INDEX `$index`", "Gỡ chỉ mục dư thừa $table.$index (đã có $replacement)");
    }
}

echo ($apply ? 'ÁP DỤNG' : 'CHẠY THỬ') . ' trên CSDL ' . Database::databaseName() . ': ' . count($plan) . " thay đổi\n";
foreach ($plan as $item) {
    echo '  - ' . $item . "\n";
}
foreach ($warnings as $item) {
    echo '  ! ' . $item . "\n";
}
echo "Vai trò cũ (training_dept...): chạy database/migrations/standardize_roles.php.\n";
exit($warnings && $apply ? 1 : 0);
