<?php
/**
 * MemorialLife Security Controls Migration
 * Creates tables, adds security columns, and establishes database triggers for append-only audit logs.
 */

require_once __DIR__ . '/config.php';

echo "=== MemorialLife Security Controls Database Migration ===\n\n";

try {
    // 1. Table: login_attempts (Permanent Server Lockout)
    $pdo->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `ip_address` VARCHAR(45) NOT NULL,
        `username` VARCHAR(100) NOT NULL,
        `failed_attempts` INT NOT NULL DEFAULT 1,
        `last_attempt_at` DATETIME NOT NULL,
        `locked_until` DATETIME DEFAULT NULL,
        UNIQUE KEY `uk_ip_user` (`ip_address`, `username`),
        INDEX `idx_locked` (`locked_until`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "✅ Table `login_attempts` verified/created.\n";

    // 2. Table: otp_rate_limits (3 per day & 60s cooldown)
    $pdo->exec("CREATE TABLE IF NOT EXISTS `otp_rate_limits` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `identifier` VARCHAR(191) NOT NULL,
        `action_type` VARCHAR(50) NOT NULL,
        `request_date` DATE NOT NULL,
        `daily_count` INT NOT NULL DEFAULT 1,
        `last_requested_at` DATETIME NOT NULL,
        UNIQUE KEY `uk_rate_limit` (`identifier`, `action_type`, `request_date`),
        INDEX `idx_req_time` (`last_requested_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "✅ Table `otp_rate_limits` verified/created.\n";

    // 3. Columns for `users`: session_version and totp_secret
    $userCols = [
        'session_version' => "INT NOT NULL DEFAULT 1 AFTER `role`",
        'totp_secret' => "VARCHAR(64) DEFAULT NULL AFTER `session_version`"
    ];
    foreach ($userCols as $col => $def) {
        try {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `$col` $def");
            echo "✅ Column `users.$col` added.\n";
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate column')) {
                echo "ℹ️ Column `users.$col` already exists.\n";
            } else {
                throw $e;
            }
        }
    }

    // 4. Columns for `audit_logs`: old_values, new_values, target_entity, sensitivity_level
    $auditCols = [
        'old_values' => "LONGTEXT DEFAULT NULL AFTER `description`",
        'new_values' => "LONGTEXT DEFAULT NULL AFTER `old_values`",
        'target_entity' => "VARCHAR(100) DEFAULT NULL AFTER `new_values`",
        'sensitivity_level' => "ENUM('standard','high_sensitivity') NOT NULL DEFAULT 'standard' AFTER `target_entity`"
    ];
    foreach ($auditCols as $col => $def) {
        try {
            $pdo->exec("ALTER TABLE `audit_logs` ADD COLUMN `$col` $def");
            echo "✅ Column `audit_logs.$col` added.\n";
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate column')) {
                echo "ℹ️ Column `audit_logs.$col` already exists.\n";
            } else {
                throw $e;
            }
        }
    }

    // 5. Permanent evidence for deletions performed through the admin workflow
    $pdo->exec("CREATE TABLE IF NOT EXISTS `audit_log_deletion_records` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `audit_log_id` BIGINT NOT NULL,
        `deleted_by_user_id` BIGINT UNSIGNED DEFAULT NULL,
        `deleted_by_username` VARCHAR(100) NOT NULL,
        `reason` VARCHAR(1000) NOT NULL,
        `target_event_type` VARCHAR(50) NOT NULL,
        `target_actor_username` VARCHAR(100) DEFAULT NULL,
        `target_created_at` TIMESTAMP NULL DEFAULT NULL,
        `ip_address` VARCHAR(45) DEFAULT NULL,
        `user_agent` VARCHAR(500) DEFAULT NULL,
        `deleted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_audit_log_deletion_target` (`audit_log_id`),
        INDEX `idx_audit_log_deletion_date` (`deleted_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "✅ Table `audit_log_deletion_records` verified/created.\n";

    // 6. Append-only triggers; deletes require a permanent deletion record
    $pdo->exec("DROP TRIGGER IF EXISTS `trg_audit_logs_no_update`");
    $pdo->exec("CREATE TRIGGER `trg_audit_logs_no_update`
        BEFORE UPDATE ON `audit_logs`
        FOR EACH ROW
        BEGIN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Security Policy Violation: Audit log entries are immutable and cannot be updated.';
        END;");
    echo "✅ Trigger `trg_audit_logs_no_update` installed.\n";

    $pdo->exec("DROP TRIGGER IF EXISTS `trg_audit_logs_no_delete`");
    $pdo->exec("CREATE TRIGGER `trg_audit_logs_no_delete`
        BEFORE DELETE ON `audit_logs`
        FOR EACH ROW
        BEGIN
            IF NOT EXISTS (
                SELECT 1
                FROM `audit_log_deletion_records`
                WHERE `audit_log_id` = OLD.`id`
            ) THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Security Policy Violation: Audit log deletion requires a permanent deletion record.';
            END IF;
        END;");
    echo "✅ Trigger `trg_audit_logs_no_delete` installed.\n";

    $pdo->exec("DROP TRIGGER IF EXISTS `trg_audit_log_deletion_records_no_update`");
    $pdo->exec("CREATE TRIGGER `trg_audit_log_deletion_records_no_update`
        BEFORE UPDATE ON `audit_log_deletion_records`
        FOR EACH ROW
        BEGIN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Security Policy Violation: Audit log deletion records are immutable.';
        END;");
    echo "✅ Trigger `trg_audit_log_deletion_records_no_update` installed.\n";

    $pdo->exec("DROP TRIGGER IF EXISTS `trg_audit_log_deletion_records_no_delete`");
    $pdo->exec("CREATE TRIGGER `trg_audit_log_deletion_records_no_delete`
        BEFORE DELETE ON `audit_log_deletion_records`
        FOR EACH ROW
        BEGIN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Security Policy Violation: Audit log deletion records are immutable.';
        END;");
    echo "✅ Trigger `trg_audit_log_deletion_records_no_delete` installed.\n";

    echo "\n🎉 Database security migration completed successfully!\n";
} catch (Exception $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
