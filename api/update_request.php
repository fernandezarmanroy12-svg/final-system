<?php
require_once __DIR__ . '/../config.php';

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$requestId = trim($data['requestId'] ?? '');
$newStatus = trim($data['status'] ?? '');

$validStatuses = ['pending', 'approved', 'completed', 'declined'];
if (!in_array($newStatus, $validStatuses, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request status.']);
    exit;
}

// Fetch old record
$fetchStmt = $pdo->prepare("SELECT * FROM service_requests WHERE request_id = ? LIMIT 1");
$fetchStmt->execute([$requestId]);
$oldReq = $fetchStmt->fetch();

if (!$oldReq) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Service request not found.']);
    exit;
}

$oldStatus = $oldReq['status'];

$stmt = $pdo->prepare("UPDATE service_requests SET status = ? WHERE request_id = ?");
$stmt->execute([$newStatus, $requestId]);

auditLog(
    'REQUEST_STATUS_UPDATED',
    "Admin updated service request {$requestId} ({$oldReq['service_type']}) from '{$oldStatus}' to '{$newStatus}'",
    $oldReq['member_id'],
    $_SESSION['username'] ?? 'admin',
    ['status' => $oldStatus],
    ['status' => $newStatus],
    "service_requests:{$requestId}",
    'standard'
);

echo json_encode(['success' => true, 'message' => "Service request {$requestId} updated to {$newStatus}."]);