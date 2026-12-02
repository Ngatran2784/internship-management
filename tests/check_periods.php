<?php
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Models/InternshipPeriod.php';
require_once __DIR__ . '/../app/Models/TopicWish.php';

$pdo = App\Core\Database::getConnection();

$stmt = $pdo->query("SELECT id, code, name, status, start_date, end_date FROM internship_periods");
$periods = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Hôm nay: " . date('Y-m-d') . "\n";
foreach ($periods as $p) {
    $isOpen = App\Models\TopicWish::isPeriodOpenForRegistration((int)$p['id']) ? 'OPEN' : 'CLOSED';
    echo "[{$p['id']}] {$p['code']} | {$p['status']} | {$p['start_date']} -> {$p['end_date']} | {$isOpen}\n";
}
