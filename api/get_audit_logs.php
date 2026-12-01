<?php
require_once __DIR__ . '/../config.php';

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$stmt = $pdo->query("SELECT id, user_id, actor_username, event_type, description, old_values, new_values, target_entity, sensitivity_level, ip_address, user_agent, created_at FROM audit_logs ORDER BY created_at DESC LIMIT 500");
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($logs);