<?php
require_once '../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$otp = trim($data['otp'] ?? '');
$password = $data['password'] ?? '';
$confirmPassword = $data['confirmPassword'] ?? '';

if (empty($_SESSION['password_reset_otp'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Your session has expired. Please request a new verification code.']);
    exit;
}

$sessionData = $_SESSION['password_reset_otp'];
if (time() > $sessionData['expires']) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'The verification code has expired. Please request a new code.']);
    exit;
}

// Verify OTP if not already marked verified
if (empty($sessionData['verified'])) {
    if (empty($otp) || !hash_equals((string)$sessionData['code'], $otp)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid or unverified verification code.']);
        exit;
    }
}

if (empty($password) || empty($confirmPassword)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Both password and confirmation are required.']);
    exit;
}

if ($password !== $confirmPassword) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Passwords do not match. Please check and try again.']);
    exit;
}

// Password requirements: at least 16 characters, uppercase, lowercase, number, and special symbol
if (strlen($password) < 16 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Password must be at least 16 characters long and include an uppercase letter, lowercase letter, number, and special symbol.']);
    exit;
}

$userId = $sessionData['user_id'];
$username = $sessionData['username'];
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("UPDATE users SET password = ?, session_version = session_version + 1 WHERE id = ?");
$stmt->execute([$hashedPassword, $userId]);

auditLog('PASSWORD_RESET', "Password reset; all active user sessions invalidated for user {$username}", $userId, $username, ['session_invalidated' => true], ['session_version_incremented' => true], "users:{$userId}");

// Clear database login lockouts for this user
$pdo->prepare("DELETE FROM login_attempts WHERE username = ?")->execute([strtolower($username)]);

// Invalidate local session state
unset($_SESSION['password_reset_otp']);
unset($_SESSION['login_attempts']);
session_regenerate_id(true);

echo json_encode([
    'success' => true,
    'message' => 'Password successfully reset! All active sessions have been terminated. You can now log in with your new password.',
    'username' => $username
]);
