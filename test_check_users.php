<?php
require_once 'config.php';
$stmt = $pdo->query("SELECT id, username, first_name, status, role FROM users");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
