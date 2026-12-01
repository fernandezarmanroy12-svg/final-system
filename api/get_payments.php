<?php

require_once '../config.php';
if (! isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Admin can view all or filter by user_id; member sees own only
if ($role === 'admin') {
    $filterUserId = $_GET['user_id'] ?? null;
    if ($filterUserId) {
        $stmt = $pdo->prepare('SELECT p.*, u.first_name, u.last_name, u.member_id FROM payments p JOIN users u ON p.user_id = u.id WHERE p.user_id = ? ORDER BY p.payment_date DESC');
        $stmt->execute([$filterUserId]);
    } else {
        $stmt = $pdo->prepare('SELECT p.*, u.first_name, u.last_name, u.member_id FROM payments p JOIN users u ON p.user_id = u.id ORDER BY p.payment_date DESC');
        $stmt->execute();
    }
} else {
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE user_id = ? ORDER BY payment_date DESC');
    $stmt->execute([$userId]);
}

$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($payments as &$payment) {
    if (! empty($payment['receipt_path'])) {
        $payment['receipt_path'] = 'api/view_document.php?file='
            .urlencode(basename($payment['receipt_path']))
            .'&user_id='.(int) $payment['user_id']
            .'&type=payment_receipt';
    }
}
unset($payment);

echo json_encode($payments);
