<?php

require_once __DIR__.'/../config.php';

if (! isLoggedIn() || ! isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$paymentId = filter_var($data['paymentId'] ?? null, FILTER_VALIDATE_INT);
$action = $data['action'] ?? 'verify';

if ($paymentId === false || $paymentId < 1 || ! in_array($action, ['verify', 'paid', 'reject'], true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid payment verification request.']);
    exit;
}

// Fetch existing payment snapshot
$pStmt = $pdo->prepare('SELECT p.*, u.first_name, u.last_name, u.member_id FROM payments p JOIN users u ON p.user_id = u.id WHERE p.id = ?');
$pStmt->execute([$paymentId]);
$oldPayment = $pStmt->fetch();

if (! $oldPayment) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Payment record not found.']);
    exit;
}

if ($oldPayment['payment_method'] === 'gcash') {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'This GCash payment cannot be verified in the system until a provider confirms the transaction directly.',
    ]);
    exit;
}

if ($oldPayment['status'] !== 'pending') {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Only pending payments can be verified or rejected.']);
    exit;
}

if (in_array($action, ['verify', 'paid'], true)) {
    $stmt = $pdo->prepare("UPDATE payments SET status = 'paid' WHERE id = ?");
    $stmt->execute([$paymentId]);

    auditLog(
        'PAYMENT_VERIFIED',
        "Admin verified ₱{$oldPayment['amount']} ({$oldPayment['payment_method']}) payment for member {$oldPayment['member_id']} ({$oldPayment['first_name']} {$oldPayment['last_name']}) covering {$oldPayment['month_covered']}",
        $oldPayment['user_id'],
        $_SESSION['username'] ?? 'admin',
        ['status' => $oldPayment['status'], 'amount' => $oldPayment['amount'], 'month_covered' => $oldPayment['month_covered']],
        ['status' => 'paid', 'verified_by' => $_SESSION['username'] ?? 'admin'],
        "payments:{$paymentId}",
        'standard'
    );

    echo json_encode(['success' => true, 'message' => 'Payment verified and marked as paid.']);
} else {
    $stmt = $pdo->prepare("UPDATE payments SET status = 'rejected' WHERE id = ? AND status = 'pending'");
    $stmt->execute([$paymentId]);

    if ($stmt->rowCount() !== 1) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Only pending payments can be rejected.']);
        exit;
    }

    auditLog(
        'PAYMENT_REJECTED',
        "Admin rejected pending payment of ₱{$oldPayment['amount']} for member {$oldPayment['member_id']} covering {$oldPayment['month_covered']}",
        $oldPayment['user_id'],
        $_SESSION['username'] ?? 'admin',
        ['status' => $oldPayment['status'], 'amount' => $oldPayment['amount'], 'reference_no' => $oldPayment['reference_no']],
        ['status' => 'rejected'],
        "payments:{$paymentId}",
        'standard'
    );

    echo json_encode(['success' => true, 'message' => 'Payment rejected. The record was retained for audit history.']);
}
