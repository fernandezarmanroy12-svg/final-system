<?php
require_once '../config.php';
$lat = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'office_lat'")->fetchColumn();
$lng = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'office_lng'")->fetchColumn();
echo json_encode(['lat' => (float)($lat ?: 14.5547), 'lng' => (float)($lng ?: 121.0244)]);
?>
