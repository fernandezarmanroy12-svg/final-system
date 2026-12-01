<?php
require_once __DIR__ . '/../config.php';

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$memberId = isset($data['memberId']) ? (int)$data['memberId'] : 0;
$newStatus = trim($data['status'] ?? '');

if (!in_array($newStatus, ['active', 'declined'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid status decision. Must be active or declined.']);
    exit;
}

// Fetch existing record snapshot
$fetchStmt = $pdo->prepare("SELECT id, member_id, first_name, last_name, status FROM users WHERE id = ? AND role = 'member'");
$fetchStmt->execute([$memberId]);
$oldUser = $fetchStmt->fetch();

if (!$oldUser) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Member not found.']);
    exit;
}

$oldStatus = $oldUser['status'];

$stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'member' AND status = 'pending'");
$stmt->execute([$newStatus, $memberId]);

if ($stmt->rowCount() === 1) {
    auditLog(
        $newStatus === 'active' ? 'MEMBER_ACCEPTED' : 'MEMBER_DECLINED',
        "Admin updated registration status to '{$newStatus}' for member {$oldUser['member_id']} ({$oldUser['first_name']} {$oldUser['last_name']})",
        $oldUser['id'],
        $_SESSION['username'] ?? 'admin',
        ['status' => $oldStatus],
        ['status' => $newStatus],
        "users:{$memberId}",
        'standard'
    );
    echo json_encode(['success' => true, 'message' => "Member {$oldUser['member_id']} status updated to {$newStatus}."]);
} else {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'This registration was already decided or is not pending.']);
}