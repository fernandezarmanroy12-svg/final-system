<?php
require_once 'config.php';

try {
    $stmt = $pdo->prepare("UPDATE settings SET setting_value = '375' WHERE setting_key = 'monthly_fee'");
    $stmt->execute();
    echo "Fee updated to 375.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
