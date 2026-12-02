<?php
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Models/Topic.php';
require_once __DIR__ . '/../app/Models/TopicWish.php';

$topics = App\Models\TopicWish::getApprovedTopicsForPeriod(11);
echo "Approved topics in period 11: " . count($topics) . "\n";
foreach ($topics as $t) {
    echo "- [{$t['id']}] {$t['code']}: {$t['name']}\n";
}
