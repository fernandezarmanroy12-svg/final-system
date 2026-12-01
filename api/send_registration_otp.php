<?php
require_once __DIR__ . '/../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$gmail = strtolower(trim($data['gmail'] ?? ''));

if (!preg_match('/^[a-z0-9._%+-]+@gmail\.com$/', $gmail)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter a valid Gmail address (must end with @gmail.com).']);
    exit;
}

// Check Rate Limits: Max 3 times a day, 60 seconds cooldown
$limitCheck = checkOtpRateLimit($pdo, $gmail, 'registration');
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
$subject = 'MemorialLife - Registration Verification Code';
$message = "Your MemorialLife verification code is: $code\n\nThis code expires in 10 minutes.\nSecurity note: You can request up to 3 OTP codes per day.";
$headers = "From: MemorialLife <no-reply@memoriallife.local>\r\n" . "Content-Type: text/plain; charset=UTF-8\r\n";

$mailSent = @mail($gmail, $subject, $message, $headers);
$_SESSION['registration_otp'] = [
    'email' => $gmail,
    'code' => $code,
    'expires' => $now + 600,
    'sent_at' => $now
];

// Record OTP dispatch in rate limiter
recordOtpSent($pdo, $gmail, 'registration');
$attemptsUsed = ($limitCheck['current_count'] ?? 0) + 1;
$attemptsLeft = max(0, 3 - $attemptsUsed);

auditLog('REGISTRATION_OTP_SENT', "Registration OTP sent to $gmail (Attempt $attemptsUsed of 3 today)", null, $gmail);

if (!$mailSent) {
    $isLocal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1'], true) ||
               in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', 'localhost:80', '127.0.0.1:80'], true);
    if ($isLocal) {
        echo json_encode([
            'success' => true,
            'message' => "OTP sent! ($attemptsLeft of 3 attempts remaining today. Localhost test OTP: $code)",
            'dev_otp' => $code,
            'remaining_quota' => $attemptsLeft
        ]);
        exit;
    }
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'The verification email could not be sent. Please check mail server settings.']);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => "Verification code sent to $gmail! ($attemptsLeft of 3 attempts remaining today)",
    'remaining_quota' => $attemptsLeft
]);