<?php
require_once '../config.php';
if (!isAdmin()) { http_response_code(403); exit; }
$data = json_decode(file_get_contents('php://input'), true);
$memberId = $data['memberId'] ?? '';
$stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role='member'");
$stmt->execute([$memberId]);
echo json_encode(['success' => true]);
?>