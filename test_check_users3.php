<?php
require_once 'config.php';
$stmt = $pdo->query("SELECT id, username FROM users WHERE username LIKE 'freshuser%' OR username LIKE 'testuser%'");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
