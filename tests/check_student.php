<?php
require_once __DIR__ . '/../app/Core/Database.php';

$pdo = App\Core\Database::getConnection();

$stmt = $pdo->query("SELECT u.id, u.username, u.email, u.full_name, r.name as role_name 
                     FROM users u 
                     LEFT JOIN user_roles ur ON u.id = ur.user_id 
                     LEFT JOIN roles r ON ur.role_id = r.id 
                     WHERE u.username LIKE '%nga%' OR r.name = 'student'");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

print_r($rows);
