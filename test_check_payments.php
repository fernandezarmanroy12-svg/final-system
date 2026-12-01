<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require 'config.php';

$paymentCount = $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();

echo "Payment table query completed. Rows: {$paymentCount}" . PHP_EOL;
?>
