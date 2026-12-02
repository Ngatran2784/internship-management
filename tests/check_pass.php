<?php
require_once __DIR__ . '/../app/Core/Database.php';

$pdo = App\Core\Database::getConnection();

$stmt = $pdo->prepare("SELECT id, username, password FROM users WHERE username = 'ngatran'");
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$passwords = ['Admin@123', 'password123', '123456', '12345678', 'Nga@123', 'ngatran', 'ngatran123', 'admin'];
foreach ($passwords as $p) {
    if (password_verify($p, $user['password'])) {
        echo "Password for ngatran is: {$p}\n";
        exit;
    }
}
echo "Hash: " . $user['password'] . "\n";
