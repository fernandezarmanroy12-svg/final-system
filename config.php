<?php

use Dotenv\Dotenv;

require_once __DIR__.'/vendor/autoload.php';
Dotenv::createImmutable(__DIR__)->safeLoad();

// Production error masking & private error logging
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$logDir = __DIR__.'/storage/logs';
if (! is_dir($logDir)) {
    @mkdir($logDir, 0700, true);
}
ini_set('error_log', $logDir.'/app_errors.log');
error_reporting(E_ALL);

// Hardened Cookie Directives (HttpOnly, SameSite=Strict, Secure when HTTPS, Strict Session Mode)
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

// Require security core engine
require_once __DIR__.'/security.php';

if (
    ! defined('LARAVEL_START')
    && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true)
    && ! verifyCsrfToken()
) {
    http_response_code(419);
    echo json_encode(['error' => 'The security token is invalid or expired. Refresh the page and try again.']);
    exit;
}

// Check inactivity timeout (15 min admin, 30 min member)
checkInactivityTimeout();

// Content Security Policy (CSP) & Security Headers
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://unpkg.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://unpkg.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob: https://server.arcgisonline.com https://*.tile.openstreetmap.org https://api.qrserver.com; connect-src 'self'; frame-ancestors 'self';");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');

// Set JSON and CORS for API endpoints
$isApi = (strpos($_SERVER['SCRIPT_FILENAME'] ?? '', '/api/') !== false || strpos($_SERVER['SCRIPT_FILENAME'] ?? '', '\\api\\') !== false);
if ($isApi) {
    header('Content-Type: application/json; charset=utf-8');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && ! preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin)) {
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden origin']);
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        exit;
    }
    header('Access-Control-Allow-Origin: '.($origin ?: 'http://localhost'));
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
}

date_default_timezone_set('Asia/Manila');

// Database settings are shared with Laravel through the environment file.
$readEnvironmentValue = static function (string $key): ?string {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

    return is_string($value) ? $value : null;
};

$host = $readEnvironmentValue('DB_HOST');
$port = $readEnvironmentValue('DB_PORT') ?? '3306';
$dbname = $readEnvironmentValue('DB_DATABASE');
$username = $readEnvironmentValue('DB_USERNAME');
$password = $readEnvironmentValue('DB_PASSWORD') ?? '';
$appEnvironment = $readEnvironmentValue('APP_ENV') ?? 'production';

if ($host === null || $dbname === null || $username === null) {
    throw new RuntimeException('Database configuration is incomplete. Set DB_HOST, DB_DATABASE, and DB_USERNAME.');
}

if ($appEnvironment === 'production' && (strtolower($username) === 'root' || $password === '')) {
    throw new RuntimeException('Production must use a dedicated database account with a password.');
}

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+08:00'");
    $GLOBALS['pdo'] = $pdo;
} catch (PDOException $e) {
    error_log('Database connection error: '.$e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'A secure service error occurred. Please try again later.']);
    exit;
}

// Session Invalidation & Account Status Enforcement
if (isset($_SESSION['user_id'])) {
    try {
        $sessStmt = $pdo->prepare('SELECT session_version, status, role FROM users WHERE id = ? LIMIT 1');
        $sessStmt->execute([$_SESSION['user_id']]);
        $currUser = $sessStmt->fetch();

        if (! $currUser || $currUser['status'] !== 'active' ||
            (isset($_SESSION['session_version']) && (int) $currUser['session_version'] !== (int) $_SESSION['session_version'])) {
            // Terminate session immediately
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            }
            session_destroy();

            if ($isApi) {
                http_response_code(401);
                echo json_encode([
                    'error' => 'Your session has been invalidated or expired. Please sign in again.',
                    'session_invalidated' => true,
                ]);
                exit;
            }
        }
    } catch (Exception $e) {
        error_log('Session check error: '.$e->getMessage());
    }
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

function isAdmin(): bool
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Immutable Audit Logging Helper
 */
function auditLog(
    string $eventType,
    string $description,
    ?int $userId = null,
    ?string $actorUsername = null,
    mixed $oldValues = null,
    mixed $newValues = null,
    ?string $targetEntity = null,
    string $sensitivity = 'standard'
): void {
    global $pdo;
    try {
        $oldJson = ($oldValues !== null) ? (is_string($oldValues) ? $oldValues : json_encode($oldValues, JSON_UNESCAPED_UNICODE)) : null;
        $newJson = ($newValues !== null) ? (is_string($newValues) ? $newValues : json_encode($newValues, JSON_UNESCAPED_UNICODE)) : null;

        $stmt = $pdo->prepare('INSERT INTO audit_logs (user_id, actor_username, event_type, description, old_values, new_values, target_entity, sensitivity_level, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $userId,
            $actorUsername ?? ($_SESSION['username'] ?? 'system'),
            $eventType,
            $description,
            $oldJson,
            $newJson,
            $targetEntity,
            $sensitivity,
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        ]);
    } catch (PDOException $e) {
        error_log('Audit log failed: '.$e->getMessage());
    }
}
