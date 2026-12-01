<?php
require_once '../config.php';
if (!isAdmin()) { http_response_code(403); exit; }
$data = json_decode(file_get_contents('php://input'), true);
$policies = $data['policies'] ?? '';
$stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'policies'");
$stmt->execute([$policies]);
echo json_encode(['success' => true]);
?>
