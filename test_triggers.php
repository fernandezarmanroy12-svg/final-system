<?php
require_once 'config.php';
$stmt = $pdo->query("SHOW TRIGGERS");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
