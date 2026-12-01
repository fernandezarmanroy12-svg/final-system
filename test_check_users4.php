<?php
require_once 'config.php';
$stmt = $pdo->query("SELECT * FROM users ORDER BY id DESC");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
