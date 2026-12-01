<?php
require_once '../config.php';
if (!isLoggedIn()) { http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit; }

$total = $pdo->query("SELECT COUNT(*) FROM users WHERE role='member'")->fetchColumn();
$active = $pdo->query("SELECT COUNT(*) FROM users WHERE role='member' AND status='active'")->fetchColumn();
$pending = $pdo->query("SELECT COUNT(*) FROM users WHERE role='member' AND status='pending'")->fetchColumn();
$eligible = $pdo->query("SELECT COUNT(*) FROM users WHERE role='member' AND status='active' AND contestability_end <= CURDATE()")->fetchColumn();

echo json_encode(['total' => $total, 'active' => $active, 'pending' => $pending, 'eligible' => $eligible]);
?>