<?php
require_once 'config.php';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `audit_logs` (
        `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT DEFAULT NULL,
        `actor_username` VARCHAR(100) DEFAULT '',
        `event_type` VARCHAR(50) NOT NULL,
        `description` VARCHAR(500) NOT NULL,
        `ip_address` VARCHAR(45) DEFAULT '',
        `user_agent` VARCHAR(500) DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (`created_at`), INDEX (`event_type`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo 'Audit log table is ready.';
} catch (PDOException $e) {
    http_response_code(500);
    echo 'Migration failed: ' . $e->getMessage();
}
?>