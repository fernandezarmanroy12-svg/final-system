<?php

require_once __DIR__.'/../config.php';

if (! isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
$stmt->execute(['monthly_fee']);
$monthlyFee = $stmt->fetchColumn();
$monthlyFee = $monthlyFee === false ? 375 : $monthlyFee;

if (! is_numeric($monthlyFee) || round((float) $monthlyFee, 2) <= 0 || (float) $monthlyFee > 99999999.99) {
    http_response_code(500);
    echo json_encode(['error' => 'The configured monthly fee is invalid.']);
    exit;
}

echo json_encode(['monthly_fee' => round((float) $monthlyFee, 2)]);
