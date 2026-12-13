<?php
declare(strict_types=1);
/** Ghi kích thước tệp PDF thật vào report_submissions. Dùng: php finalize_reports.php <pdfmap.json> */
if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) { exit(1); }
require dirname(__DIR__, 3) . '/public/index.php';
$pdo = App\Core\Database::getConnection();
$map = json_decode((string)file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$up = $pdo->prepare('UPDATE report_submissions SET file_size=?, file_path=? WHERE id=?');
$n = 0;
foreach ($map as $sid => $f) {
    if (!preg_match('#^uploads/reports/seed/(TT|DA)2\d{3}-#', $f['path'])) { continue; }   // chỉ bộ hồ sơ mới
    $full = dirname(__DIR__, 3) . '/public/' . $f['path'];
    if (!is_file($full) || filesize($full) !== (int)$f['size'] || substr((string)file_get_contents($full, false, null, 0, 5), 0, 5) !== '%PDF-') { throw new RuntimeException("Tệp PDF không hợp lệ: {$f['path']}"); }
    $up->execute([(int)$f['size'], $f['path'], (int)$sid]);
    $n++;
}
$bad = (int)$pdo->query("SELECT COUNT(*) FROM report_submissions WHERE file_size <= 1")->fetchColumn();
echo "$n tệp PDF đã đối chiếu; còn $bad lượt nộp chưa có kích thước.\n";
