<?php
require_once '../config.php';
if (!isAdmin()) { http_response_code(403); exit; }
$data = json_decode(file_get_contents('php://input'), true);
$lat = $data['lat'] ?? 14.5547;
$lng = $data['lng'] ?? 121.0244;
$pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'office_lat'")->execute([$lat]);
$pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'office_lng'")->execute([$lng]);
echo json_encode(['success' => true]);
?>
