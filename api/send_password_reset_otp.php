<?php
require_once '../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$gmail = strtolower(trim($data['gmail'] ?? ''));

if (!preg_match('/^[a-z0-9._%+-]+@gmail\.com$/', $gmail)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter a valid Gmail address.']);
    exit;
}

// Find user with this Gmail
$stmt = $pdo->prepare("SELECT id, username, gmail, role, status FROM users WHERE LOWER(gmail) = ? LIMIT 1");
$stmt->execute([$gmail]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'No account found matching that Gmail address.']);
    exit;
}

if ($user['status'] === 'pending') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your account is pending admin verification.']);
    exit;
}

if ($user['status'] !== 'active') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your account is not active. Please contact support.']);
    exit;
}

// Check Rate Limits: Max 3 times a day, 60 seconds cooldown
$limitCheck = checkOtpRateLimit($pdo, $gmail, 'password_reset');
if (!$limitCheck['allowed']) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'reason' => $limitCheck['reason'],
        'remaining_seconds' => $limitCheck['remaining'] ?? 0,
        'message' => $limitCheck['message']
    ]);
    exit;
}

$now = time();

$code = (string) random_int(100000, 999999);
$subject = 'MemorialLife - Password Reset Verification Code';

$htmlMessage = "
<!DOCTYPE html>
<html>
<head>
<meta charset='UTF-8'>
<title>Password Reset</title>
</head>
<body style='font-family: Arial, sans-serif; background-color: #f4f2ed; margin: 0; padding: 30px; color: #1a1a1a;'>
  <div style='max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 12px; border: 1px solid #e5e2db; padding: 30px; box-shadow: 0 4px 12px rgba(0,0,0,0.06);'>
    <div style='text-align: center; margin-bottom: 20px;'>
      <h2 style='color: #1a2e22; margin: 0; font-size: 20px;'>MEMORIAL INFORMATION SYSTEM</h2>
      <p style='color: #6b6b6b; font-size: 13px; margin: 4px 0 0;'>Password Reset Verification</p>
    </div>
    <p style='font-size: 15px;'>Hello <strong>" . htmlspecialchars($user['username']) . "</strong>,</p>
    <p style='font-size: 14px; color: #4a4a4a; line-height: 1.5;'>We received a request to reset the password for your account. Use the following 6-digit verification code to complete your password reset:</p>
    <div style='text-align: center; margin: 25px 0;'>
      <span style='display: inline-block; font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #1a2e22; background: #f8f6f1; border: 2px dashed #c9a84c; border-radius: 8px; padding: 12px 28px;'>{$code}</span>
    </div>
    <p style='font-size: 13px; color: #6b6b6b; line-height: 1.5;'>This verification code will expire in <strong>10 minutes</strong>. If you did not request this password reset, please disregard this email or notify an administrator.</p>
    <hr style='border: none; border-top: 1px solid #e5e2db; margin: 25px 0;'>
    <p style='font-size: 12px; color: #9e9e9e; text-align: center; margin: 0;'>&copy; " . date('Y') . " Memorial Information System. All rights reserved.</p>
  </div>
</body>
</html>
";

$headers = "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: text/html; charset=UTF-8\r\n";
$headers .= "From: MemorialLife <no-reply@memoriallife.local>\r\n";
$headers .= "Reply-To: no-reply@memoriallife.local\r\n";
$headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";

$mailSent = @mail($gmail, $subject, $htmlMessage, $headers);

$_SESSION['password_reset_otp'] = [
    'user_id' => $user['id'],
    'username' => $user['username'],
    'gmail' => $gmail,
    'code' => $code,
    'expires' => $now + 600,
    'sent_at' => $now,
    'verified' => false
];

// Record OTP in rate limiter
recordOtpSent($pdo, $gmail, 'password_reset');
$attemptsUsed = ($limitCheck['current_count'] ?? 0) + 1;
$attemptsLeft = max(0, 3 - $attemptsUsed);

auditLog('PASSWORD_RESET_OTP', "Password reset OTP requested for {$user['username']} ({$gmail}) - Attempt $attemptsUsed of 3 today", $user['id'], $user['username']);

// Mask email for privacy display
$parts = explode('@', $gmail);
$name = $parts[0];
$domain = $parts[1] ?? 'gmail.com';
if (strlen($name) <= 2) {
    $maskedName = substr($name, 0, 1) . '*';
} else {
    $maskedName = substr($name, 0, 2) . str_repeat('*', max(1, strlen($name) - 3)) . substr($name, -1);
}
$maskedGmail = $maskedName . '@' . $domain;

if (!$mailSent) {
    $isLocal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1'], true) ||
               in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', 'localhost:80', '127.0.0.1:80'], true);
    if ($isLocal) {
        echo json_encode([
            'success' => true,
            'message' => "Verification code sent! (Localhost note: PHP mail server is not active in XAMPP. Your OTP code for testing is: {$code})",
            'dev_otp' => $code,
            'masked_gmail' => $maskedGmail
        ]);
        exit;
    } else {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Unable to send verification email. Please check mail settings or contact support.']);
        exit;
    }
}

echo json_encode([
    'success' => true,
    'message' => "A 6-digit verification code has been sent to {$maskedGmail}.",
    'masked_gmail' => $maskedGmail
]);
