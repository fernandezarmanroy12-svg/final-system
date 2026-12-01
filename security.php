<?php
/**
 * MemorialLife - Security Core Engine
 * Implements Defense-in-Depth controls:
 * - Field-level authenticated encryption (AES-256-CBC + HMAC)
 * - Dynamic screen masking
 * - Deep binary image inspection
 * - RFC 6238 TOTP Multi-Factor Authentication
 * - CSRF token lifecycle
 * - Inactivity session validation
 */

define('KEY_FILE_PATH', __DIR__ . '/storage/keys/encryption.key');

/**
 * Get or initialize master cryptographic key (AES-256)
 */
function getEncryptionKey(): string {
    static $cachedKey = null;
    if ($cachedKey !== null) {
        return $cachedKey;
    }

    $keyDir = dirname(KEY_FILE_PATH);
    if (!is_dir($keyDir)) {
        @mkdir($keyDir, 0700, true);
    }

    if (file_exists(KEY_FILE_PATH)) {
        $raw = file_get_contents(KEY_FILE_PATH);
        if (strlen($raw) === 32) {
            $cachedKey = $raw;
            return $cachedKey;
        }
        if (strlen($raw) === 64 && ctype_xdigit(trim($raw))) {
            $cachedKey = hex2bin(trim($raw));
            return $cachedKey;
        }
    }

    // Generate new 256-bit (32 bytes) secure key
    $newKey = random_bytes(32);
    @file_put_contents(KEY_FILE_PATH, $newKey, LOCK_EX);
    @chmod(KEY_FILE_PATH, 0600);
    $cachedKey = $newKey;
    return $cachedKey;
}

/**
 * Field-Level Encryption: Encrypt plaintext using AES-256-CBC with HMAC-SHA256 integrity
 */
function encryptField(?string $plaintext): ?string {
    if ($plaintext === null || $plaintext === '') {
        return $plaintext;
    }
    // Don't re-encrypt if already encrypted
    if (str_starts_with($plaintext, 'enc:')) {
        return $plaintext;
    }

    $key = getEncryptionKey();
    $iv = random_bytes(16);
    $ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($ciphertext === false) {
        throw new RuntimeException('Field encryption failed.');
    }

    // Encrypt-then-MAC (HMAC-SHA256)
    $hmac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
    return 'enc:' . base64_encode($iv . $hmac . $ciphertext);
}

/**
 * Field-Level Decryption: Transparently decrypts or returns raw plaintext if not encrypted
 */
function decryptField(?string $data): ?string {
    if ($data === null || $data === '') {
        return $data;
    }
    if (!str_starts_with($data, 'enc:')) {
        // Plaintext backward compatibility
        return $data;
    }

    $payload = base64_decode(substr($data, 4), true);
    if ($payload === false || strlen($payload) < 48) {
        return $data; // Malformed, return as-is
    }

    $iv = substr($payload, 0, 16);
    $hmac = substr($payload, 16, 32);
    $ciphertext = substr($payload, 48);

    $key = getEncryptionKey();
    $calculatedHmac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
    if (!hash_equals($hmac, $calculatedHmac)) {
        return '[Encrypted: Integrity verification failed]';
    }

    $decrypted = openssl_decrypt($ciphertext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return $decrypted !== false ? $decrypted : $data;
}

/**
 * Dynamic Screen Masking for Phone Numbers (e.g., 0917-***-5678)
 */
function maskPhone(?string $phone): string {
    $clean = trim(decryptField($phone) ?? '');
    if ($clean === '') return '—';
    $digits = preg_replace('/\D/', '', $clean);
    if (strlen($digits) === 11) {
        return substr($digits, 0, 4) . '-***-' . substr($digits, 7);
    }
    if (strlen($digits) >= 7) {
        return substr($digits, 0, 3) . '-***-' . substr($digits, -3);
    }
    return '***-***-' . substr($digits, -2);
}

/**
 * Dynamic Screen Masking for Government IDs (e.g., ****-****-1234)
 */
function maskId(?string $id): string {
    $clean = trim(decryptField($id) ?? '');
    if ($clean === '') return '—';
    $len = strlen($clean);
    if ($len <= 4) {
        return str_repeat('*', $len);
    }
    $last4 = substr($clean, -4);
    $maskedPrefix = str_repeat('*', max(4, $len - 4));
    // Format nicely with dashes
    if ($len >= 12) {
        return '****-****-' . $last4;
    }
    return $maskedPrefix . $last4;
}

/**
 * Dynamic Screen Masking for Date of Birth (e.g., ****-**-15)
 */
function maskDob(?string $dob): string {
    $clean = trim(decryptField($dob) ?? '');
    if ($clean === '') return '—';
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $clean, $m)) {
        return '****-**-' . $m[3];
    }
    return '****-**-**';
}

/**
 * Deep Binary Inspection for genuine image uploads
 */
function inspectImageBinary(string $data): array {
    $len = strlen($data);
    if ($len === 0) {
        return ['valid' => false, 'error' => 'Empty file data received.'];
    }
    if ($len > 5 * 1024 * 1024) {
        return ['valid' => false, 'error' => 'File exceeds 5 MB maximum allowed size.'];
    }

    // 1. Magic byte validation
    $isJpeg = (substr($data, 0, 3) === "\xFF\xD8\xFF");
    $isPng  = (substr($data, 0, 8) === "\x89\x50\x4E\x47\x0D\x0A\x1A\x0A");
    $isWebp = (substr($data, 0, 4) === "RIFF" && substr($data, 8, 4) === "WEBP");

    if (!$isJpeg && !$isPng && !$isWebp) {
        return ['valid' => false, 'error' => 'Binary signature mismatch: File is not a genuine image.'];
    }

    // 2. MIME type verification via Fileinfo
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_buffer($finfo, $data);
    finfo_close($finfo);

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowedMimes[$mime])) {
        return ['valid' => false, 'error' => "Disallowed MIME type: $mime. Only JPG, PNG, or WebP allowed."];
    }

    // 3. Image dimensions & integrity check
    $imageInfo = @getimagesizefromstring($data);
    if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
        return ['valid' => false, 'error' => 'Corrupt or malformed image data.'];
    }

    // Check for PHP or executable script code embedded inside image
    if (stripos($data, '<?php') !== false || stripos($data, '<?=') !== false || stripos($data, '<script') !== false) {
        return ['valid' => false, 'error' => 'Security alert: Prohibited executable script detected inside image.'];
    }

    return [
        'valid' => true,
        'extension' => $allowedMimes[$mime],
        'mime' => $mime,
        'width' => $imageInfo[0],
        'height' => $imageInfo[1]
    ];
}

/**
 * Base32 Alphabet for RFC 6238 TOTP
 */
const BASE32_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

/**
 * Generate 16-character Base32 Secret Key for TOTP
 */
function generateTotpSecret(int $length = 16): string {
    $secret = '';
    $max = strlen(BASE32_CHARS) - 1;
    for ($i = 0; $i < $length; $i++) {
        $secret .= BASE32_CHARS[random_int(0, $max)];
    }
    return $secret;
}

/**
 * Decode Base32 string to binary
 */
function base32Decode(string $b32): string {
    $b32 = strtoupper($b32);
    $lut = array_flip(str_split(BASE32_CHARS));
    $buffer = 0;
    $bitsLeft = 0;
    $output = '';

    for ($i = 0, $len = strlen($b32); $i < $len; $i++) {
        $char = $b32[$i];
        if (!isset($lut[$char])) continue; // Skip padding or invalid
        $buffer = ($buffer << 5) | $lut[$char];
        $bitsLeft += 5;
        if ($bitsLeft >= 8) {
            $bitsLeft -= 8;
            $output .= chr(($buffer >> $bitsLeft) & 0xFF);
        }
    }
    return $output;
}

/**
 * Compute 6-digit TOTP for a given 30-second time slice
 */
function computeTotp(string $secret, ?int $timeSlice = null): string {
    if ($timeSlice === null) {
        $timeSlice = (int) floor(time() / 30);
    }
    $secretKey = base32Decode($secret);
    // Pack time slice as 64-bit big-endian integer
    $timePacked = pack('N*', 0) . pack('N*', $timeSlice);
    $hash = hash_hmac('sha1', $timePacked, $secretKey, true);
    $offset = ord($hash[19]) & 0x0F;
    $binary = ((ord($hash[$offset]) & 0x7F) << 24) |
              ((ord($hash[$offset + 1]) & 0xFF) << 16) |
              ((ord($hash[$offset + 2]) & 0xFF) << 8) |
              (ord($hash[$offset + 3]) & 0xFF);
    $otp = $binary % 1000000;
    return str_pad((string)$otp, 6, '0', STR_PAD_LEFT);
}

/**
 * Verify 6-digit TOTP code with time drift window tolerance
 */
function verifyTotpCode(string $secret, string $code, int $discrepancy = 1): bool {
    $code = trim($code);
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    $currentTimeSlice = (int) floor(time() / 30);
    for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
        if (hash_equals(computeTotp($secret, $currentTimeSlice + $i), $code)) {
            return true;
        }
    }
    return false;
}

/**
 * Format TOTP Key URI for Google Authenticator QR Code
 */
function generateTotpUri(string $username, string $secret, string $issuer = 'MemorialLife'): string {
    return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($username) .
           '?secret=' . rawurlencode($secret) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
}

/**
 * CSRF Protection Helpers
 */
function getCsrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(): bool {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($sessionToken === '') {
        return false;
    }

    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($headerToken !== '' && hash_equals($sessionToken, $headerToken)) {
        return true;
    }

    $postToken = $_POST['csrf_token'] ?? '';
    if ($postToken !== '' && hash_equals($sessionToken, $postToken)) {
        return true;
    }

    // Check JSON body if applicable
    $rawInput = file_get_contents('php://input');
    if ($rawInput) {
        $json = json_decode($rawInput, true);
        if (is_array($json) && !empty($json['csrf_token']) && hash_equals($sessionToken, $json['csrf_token'])) {
            return true;
        }
    }

    return false;
}

/**
 * Enforce Inactivity Session Timeout
 * Admin: 15 minutes (900s), Member: 30 minutes (1800s)
 */
function checkInactivityTimeout(): void {
    if (session_status() === PHP_SESSION_NONE) {
        return;
    }
    if (!isset($_SESSION['user_id'])) {
        return;
    }

    $role = $_SESSION['role'] ?? 'member';
    $timeoutSeconds = ($role === 'admin') ? 900 : 1800;
    $now = time();

    if (isset($_SESSION['last_activity']) && ($now - $_SESSION['last_activity'] > $timeoutSeconds)) {
        $userId = $_SESSION['user_id'] ?? null;
        $username = $_SESSION['username'] ?? 'User';
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();

        if (str_contains($_SERVER['SCRIPT_FILENAME'] ?? '', '/api/') || str_contains($_SERVER['SCRIPT_FILENAME'] ?? '', '\\api\\')) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'session_expired' => true,
                'message' => 'Session expired due to inactivity. Please log in again.'
            ]);
            exit;
        }
    }

    $_SESSION['last_activity'] = $now;
}

/**
 * Check OTP Rate Limit: Max 3 times a day, 60 seconds cooldown
 * Enforced on both Email identifier and Client IP address
 */
function checkOtpRateLimit(PDO $pdo, string $identifier, string $actionType): array {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $targets = [
        ['key' => strtolower(trim($identifier)), 'desc' => 'email'],
        ['key' => $ip, 'desc' => 'IP address']
    ];

    $today = date('Y-m-d');
    $now = time();

    foreach ($targets as $t) {
        $stmt = $pdo->prepare('SELECT daily_count, last_requested_at FROM otp_rate_limits WHERE identifier = ? AND action_type = ? AND request_date = ?');
        $stmt->execute([$t['key'], $actionType, $today]);
        $row = $stmt->fetch();

        if ($row) {
            // 1. Check 60-second cooldown
            $lastTime = strtotime($row['last_requested_at']);
            $elapsed = $now - $lastTime;
            if ($elapsed < 60) {
                $remainingSeconds = 60 - $elapsed;
                return [
                    'allowed' => false,
                    'reason' => 'cooldown',
                    'remaining' => $remainingSeconds,
                    'message' => "Please wait {$remainingSeconds} seconds before requesting another verification code."
                ];
            }

            // 2. Check maximum 3 per day limit
            if ((int)$row['daily_count'] >= 3) {
                return [
                    'allowed' => false,
                    'reason' => 'daily_limit',
                    'daily_count' => (int)$row['daily_count'],
                    'message' => "Daily limit reached. OTP can only be sent 3 times per day. Please try again tomorrow."
                ];
            }
        }
    }

    $emailStmt = $pdo->prepare('SELECT daily_count FROM otp_rate_limits WHERE identifier = ? AND action_type = ? AND request_date = ?');
    $emailStmt->execute([strtolower(trim($identifier)), $actionType, $today]);
    $existing = $emailStmt->fetch();
    $currentCount = $existing ? (int)$existing['daily_count'] : 0;
    $remainingQuota = max(0, 3 - $currentCount);

    return [
        'allowed' => true,
        'current_count' => $currentCount,
        'remaining_quota' => $remainingQuota
    ];
}

/**
 * Record OTP Sent in database tracker
 */
function recordOtpSent(PDO $pdo, string $identifier, string $actionType): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $targets = array_unique([strtolower(trim($identifier)), $ip]);
    $today = date('Y-m-d');

    foreach ($targets as $target) {
        $stmt = $pdo->prepare('INSERT INTO otp_rate_limits (identifier, action_type, request_date, daily_count, last_requested_at)
            VALUES (?, ?, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE
                daily_count = daily_count + 1,
                last_requested_at = NOW()');
        $stmt->execute([$target, $actionType, $today]);
    }
}

