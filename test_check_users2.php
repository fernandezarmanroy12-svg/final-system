<?php
require_once 'config.php';
$stmt = $pdo->query("SELECT COUNT(*) FROM users");
echo "Count: " . $stmt->fetchColumn() . "\n";
$stmt = $pdo->query("SELECT id, username FROM users ORDER BY id DESC LIMIT 5");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
