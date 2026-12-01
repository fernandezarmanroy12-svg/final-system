<?php
require_once 'config.php';

$columns = [
    'valid_id_type' => "VARCHAR(100) DEFAULT '' AFTER `occupation`",
    'valid_id_image' => "VARCHAR(500) DEFAULT '' AFTER `valid_id_no`",
    'residence_image' => "VARCHAR(500) DEFAULT '' AFTER `valid_id_image`"
];

try {
    $existing = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($columns as $column => $definition) {
        if (!in_array($column, $existing, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN `$column` $definition");
        }
    }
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
    echo 'Registration document columns and security log are ready.';
} catch (PDOException $e) {
    http_response_code(500);
    echo 'Migration failed: ' . $e->getMessage();
}
?>
