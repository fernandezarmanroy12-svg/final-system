<?php
require_once '../config.php';
if (!isLoggedIn()) { http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit; }

// Return GCash info for payment (visible to members)
$keys = ['gcash_number', 'gcash_name', 'gcash_qr_path', 'monthly_fee'];
$result = [];
foreach ($keys as $key) {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $result[$key] = $row ? $row['setting_value'] : '';
}
echo json_encode($result);
?>
