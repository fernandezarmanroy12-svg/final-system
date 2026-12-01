<?php
require_once __DIR__ . '/../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$code = trim($data['code'] ?? '');
$userId = $_SESSION['pending_2fa_user_id'] ?? null;

if (!$userId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No pending 2FA login session found. Please sign in again.']);
    exit;
}

if (empty($code) || !preg_match('/^\d{6}$/', $code)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter a valid 6-digit Authenticator code.']);
    exit;
}

$stmt = $pdo->prepare('SELECT id, username, role, status, member_id, totp_secret, session_version FROM users WHERE id = ? AND role = "admin" LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user || $user['status'] !== 'active') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Admin account is not authorized or inactive.']);
    exit;
}

// Check if verifying newly enrolled secret or existing secret
$secret = $user['totp_secret'];
$isInitialSetup = false;

if (empty($secret)) {
    $secret = $_SESSION['temp_totp_secret'] ?? null;
    $isInitialSetup = true;
}

if (empty($secret)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'TOTP secret not initialized. Please sign in again.']);
    exit;
}

// Verify the 6-digit TOTP code
if (!verifyTotpCode($secret, $code, 1)) {
    auditLog('ADMIN_2FA_FAILED', "Failed 2FA code verification for admin {$user['username']}", $user['id'], $user['username']);
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Invalid or expired 6-digit code. Please check your Authenticator app and try again.']);
    exit;
}

// If this was initial setup, save the TOTP secret to users table permanently
if ($isInitialSetup) {
    $saveStmt = $pdo->prepare('UPDATE users SET totp_secret = ? WHERE id = ?');
    $saveStmt->execute([$secret, $user['id']]);
    unset($_SESSION['temp_totp_secret']);
    auditLog('ADMIN_2FA_ENROLLED', "Admin {$user['username']} successfully enrolled TOTP Authenticator", $user['id'], $user['username']);
}

// Finalize Admin Session
session_regenerate_id(true);
unset($_SESSION['pending_2fa_user_id']);
unset($_SESSION['pending_2fa_username']);
unset($_SESSION['pending_2fa_role']);
unset($_SESSION['pending_2fa_member_id']);
unset($_SESSION['pending_2fa_version']);

$_SESSION['user_id'] = $user['id'];
$_SESSION['role'] = 'admin';
$_SESSION['username'] = $user['username'];
$_SESSION['member_id'] = $user['member_id'];
$_SESSION['session_version'] = (int)($user['session_version'] ?? 1);
$_SESSION['last_activity'] = time();

auditLog('ADMIN_2FA_SUCCESS', "Admin {$user['username']} completed 2FA authentication", $user['id'], $user['username']);

echo json_encode([
    'success' => true,
    'role' => 'admin',
    'member_id' => $user['member_id'],
    'message' => 'Authentication successful!'
]);
