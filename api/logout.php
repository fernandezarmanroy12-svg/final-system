<?php
require_once '../config.php';

if (isset($_SESSION['user_id'])) {
    $roleName = strtoupper($_SESSION['role'] ?? 'USER');
    $uname = $_SESSION['username'] ?? 'User';
    auditLog('LOGOUT', "User $uname ($roleName) logged out", $_SESSION['user_id'], $uname);
}

$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();

echo json_encode(['success' => true]);
?>