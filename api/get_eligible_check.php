<?php

require_once '../config.php';
if (! isLoggedIn() || $_SESSION['role'] !== 'member') {
    http_response_code(403);
    echo json_encode(['eligible' => false, 'endDate' => null, 'error' => 'Unauthorized']);
    exit;
}
$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT contestability_end, membership_date, status FROM users WHERE id = ?');
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (! $user) {
    echo json_encode(['eligible' => false, 'endDate' => null, 'error' => 'User not found']);
    exit;
}
$contestabilityEndTimestamp = $user['contestability_end'] ? strtotime($user['contestability_end']) : false;
$membershipDateTimestamp = $user['membership_date'] ? strtotime($user['membership_date']) : false;
$eligible = $user['status'] === 'active'
    && $contestabilityEndTimestamp !== false
    && $contestabilityEndTimestamp <= time();
echo json_encode([
    'eligible' => $eligible,
    'endDate' => $user['contestability_end'],
    'contestability_end_timestamp' => $contestabilityEndTimestamp ?: null,
    'membership_date_timestamp' => $membershipDateTimestamp ?: null,
    'status' => $user['status'],
]);
