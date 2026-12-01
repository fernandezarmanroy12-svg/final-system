<?php
require_once __DIR__ . '/../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$username = trim($data['username'] ?? '');
$password = $data['password'] ?? '';
$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

if (empty($username) || empty($password)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Username and password required']);
    exit;
}

// 1. Permanent Server Lockout Defense: Check database for active lockout
$lockStmt = $pdo->prepare('SELECT failed_attempts, last_attempt_at, locked_until FROM login_attempts WHERE ip_address = ? AND username = ?');
$lockStmt->execute([$ip, strtolower($username)]);
$attempt = $lockStmt->fetch();

if ($attempt && $attempt['locked_until']) {
    $lockedUntil = strtotime($attempt['locked_until']);
    $now = time();
    if ($lockedUntil > $now) {
        $remainingSeconds = $lockedUntil - $now;
        $remainingMinutes = ceil($remainingSeconds / 60);
        auditLog('LOGIN_LOCKED', "Login blocked by active lockout for username: $username", null, $username);
        http_response_code(429);
        echo json_encode([
            'success' => false,
            'locked' => true,
            'remaining_seconds' => $remainingSeconds,
            'message' => "Account locked due to 5 consecutive failed login attempts. Please try again in {$remainingMinutes} minute(s)."
        ]);
        exit;
    }
}

// 2. Query user
$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
$stmt->execute([$username]);
$user = $stmt->fetch();

if ($user && password_verify($password, $user['password'])) {
    // Password matched: reset failed login tracking for this IP & username
    $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ? AND username = ?')->execute([$ip, strtolower($username)]);

    if ($user['status'] === 'pending') {
        auditLog('LOGIN_PENDING', 'Login blocked: Account registration is pending admin verification', $user['id'], $user['username']);
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Your registration is waiting for admin verification.']);
        exit;
    }
    if ($user['status'] !== 'active') {
        auditLog('LOGIN_INACTIVE', 'Login blocked: Account is inactive or suspended', $user['id'], $user['username']);
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Your account is not active. Please contact support.']);
        exit;
    }

    // 3. Admin 2FA (TOTP) Requirement
    if ($user['role'] === 'admin') {
        $_SESSION['pending_2fa_user_id'] = $user['id'];
        $_SESSION['pending_2fa_username'] = $user['username'];
        $_SESSION['pending_2fa_role'] = 'admin';
        $_SESSION['pending_2fa_member_id'] = $user['member_id'];
        $_SESSION['pending_2fa_version'] = (int)($user['session_version'] ?? 1);

        if (empty($user['totp_secret'])) {
            // First-time 2FA setup flow
            $secret = generateTotpSecret(16);
            $_SESSION['temp_totp_secret'] = $secret;
            $qrUri = generateTotpUri($user['username'], $secret);
            echo json_encode([
                'success' => true,
                'requires_2fa_setup' => true,
                'totp_secret' => $secret,
                'totp_uri' => $qrUri,
                'message' => 'Admin Multi-Factor Authentication required. Scan the QR code or enter the key into your Authenticator app.'
            ]);
            exit;
        } else {
            // Standard 2FA verification prompt
            echo json_encode([
                'success' => true,
                'requires_2fa' => true,
                'message' => 'Please enter the 6-digit code from your Authenticator app.'
            ]);
            exit;
        }
    }

    // 4. Member successful login
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['member_id'] = $user['member_id'];
    $_SESSION['session_version'] = (int)($user['session_version'] ?? 1);
    $_SESSION['last_activity'] = time();

    auditLog('LOGIN', "Member {$user['username']} logged in successfully", $user['id'], $user['username']);

    echo json_encode([
        'success' => true,
        'role' => $user['role'],
        'member_id' => $user['member_id']
    ]);
} else {
    // Failed login tracking in database
    $currentFails = 1;
    if ($attempt) {
        // If previous lockout expired, restart count at 1, otherwise increment
        $isExpiredLock = ($attempt['locked_until'] && strtotime($attempt['locked_until']) <= time());
        $currentFails = $isExpiredLock ? 1 : ($attempt['failed_attempts'] + 1);
    }

    $isLockedNow = ($currentFails >= 5);
    $lockedUntilTime = $isLockedNow ? date('Y-m-d H:i:s', time() + 900) : null;

    $upsert = $pdo->prepare('INSERT INTO login_attempts (ip_address, username, failed_attempts, last_attempt_at, locked_until)
        VALUES (?, ?, ?, NOW(), ?)
        ON DUPLICATE KEY UPDATE
            failed_attempts = VALUES(failed_attempts),
            last_attempt_at = NOW(),
            locked_until = VALUES(locked_until)');
    $upsert->execute([$ip, strtolower($username), $currentFails, $lockedUntilTime]);

    if ($isLockedNow) {
        auditLog('LOGIN_LOCKOUT', "Account $username locked for 15 minutes after 5 failed attempts (IP: $ip)", null, $username);
        http_response_code(429);
        echo json_encode([
            'success' => false,
            'locked' => true,
            'remaining_seconds' => 900,
            'message' => 'Too many failed login attempts. Account locked for 15 minutes.'
        ]);
    } else {
        $remaining = 5 - $currentFails;
        auditLog('LOGIN_FAILED', "Failed login attempt for username: $username ($remaining attempts remaining, IP: $ip)", null, $username);
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => "Invalid credentials. {$remaining} attempt" . ($remaining === 1 ? '' : 's') . " remaining before 15-min lockout."
        ]);
    }
}