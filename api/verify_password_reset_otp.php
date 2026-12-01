<?php
require_once '../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$otp = trim($data['otp'] ?? '');

if (empty($otp)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter the 6-digit verification code.']);
    exit;
}

if (empty($_SESSION['password_reset_otp'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No active password reset session found. Please request a new code.']);
    exit;
}

$sessionData = $_SESSION['password_reset_otp'];
if (time() > $sessionData['expires']) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'The verification code has expired. Please request a new one.']);
    exit;
}

if (!hash_equals((string)$sessionData['code'], $otp)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid verification code. Please check and try again.']);
    exit;
}

$_SESSION['password_reset_otp']['verified'] = true;

echo json_encode([
    'success' => true,
    'message' => 'Verification code confirmed. You may now set your new password.'
]);
