<?php
require_once '../config.php';
$stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'policies'");
$stmt->execute();
$policies = $stmt->fetchColumn();
echo json_encode(['policies' => $policies ?: 'No policies set yet.']);
?>
