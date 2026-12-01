<?php

/**
 * Database Setup Script for MemorialLife
 * Run this once via browser: http://localhost/memorial_life/setup_database.php
 * Creates the database, tables, and default admin user.
 */
$host = '127.0.0.1';
$port = '3307';
$username = 'root';
$password = '';
$dbname = 'finalsiaproject';

header('Content-Type: text/html; charset=utf-8');
set_time_limit(60);

echo '<h2>MemorialLife Database Setup</h2>';
ob_flush();
flush();

try {
    // Connect without selecting a database
    $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8", $username, $password, [
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "<p>✅ Database <strong>$dbname</strong> created/verified.</p>";

    // Select the database
    $pdo->exec("USE `$dbname`");

    // Create users table
    $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `member_id` VARCHAR(20) DEFAULT NULL,
        `first_name` VARCHAR(100) DEFAULT '',
        `last_name` VARCHAR(100) DEFAULT '',
        `middle_name` VARCHAR(100) DEFAULT '',
        `nickname` VARCHAR(100) DEFAULT '',
        `sex` VARCHAR(10) DEFAULT '',
        `civil_status` VARCHAR(20) DEFAULT '',
        `contact` VARCHAR(20) DEFAULT '',
        `cellphone` VARCHAR(20) DEFAULT '',
        `date_of_birth` DATE DEFAULT NULL,
        `gmail` VARCHAR(200) DEFAULT '',
        `address` TEXT,
        `residence_purok` VARCHAR(200) DEFAULT '',
        `residence_barangay` VARCHAR(200) DEFAULT '',
        `residence_mun_city` VARCHAR(200) DEFAULT '',
        `residence_province` VARCHAR(200) DEFAULT '',
        `birth_place_purok` VARCHAR(200) DEFAULT '',
        `birth_place_barangay` VARCHAR(200) DEFAULT '',
        `birth_place_mun_city` VARCHAR(200) DEFAULT '',
        `birth_place_province` VARCHAR(200) DEFAULT '',
        `payor_name` VARCHAR(200) DEFAULT '',
        `religion` VARCHAR(100) DEFAULT '',
        `collection_address` TEXT,
        `occupation` VARCHAR(200) DEFAULT '',
        `valid_id_type` VARCHAR(100) DEFAULT '',
        `valid_id_no` VARCHAR(100) DEFAULT '',
        `valid_id_image` VARCHAR(500) DEFAULT '',
        `residence_image` VARCHAR(500) DEFAULT '',
        `plan_holder_contact` VARCHAR(20) DEFAULT '',
        `beneficiary_contact` VARCHAR(20) DEFAULT '',
        `membership_date` DATE DEFAULT NULL,
        `contestability_end` DATE DEFAULT NULL,
        `insurance_avail_date` DATE DEFAULT NULL,
        `beneficiary` VARCHAR(200) DEFAULT '',
        `membership_type` VARCHAR(50) DEFAULT 'regular',
        `preferred_payment_method` VARCHAR(20) DEFAULT 'cash',
        `entry_amount` DECIMAL(10,2) DEFAULT 0.00,
        `status` VARCHAR(20) DEFAULT 'active',
        `username` VARCHAR(100) NOT NULL UNIQUE,
        `password` VARCHAR(255) NOT NULL,
        `role` ENUM('admin', 'member') DEFAULT 'member',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo '<p>✅ Table <strong>users</strong> created/verified.</p>';

    // Add new columns if they don't exist (for existing installations)
    $newCols = [
        'middle_name' => "VARCHAR(100) DEFAULT '' AFTER `last_name`",
        'cellphone' => "VARCHAR(20) DEFAULT '' AFTER `contact`",
        'date_of_birth' => 'DATE DEFAULT NULL AFTER `cellphone`',
        'gmail' => "VARCHAR(200) DEFAULT '' AFTER `date_of_birth`",
        'insurance_avail_date' => 'DATE DEFAULT NULL AFTER `contestability_end`',
        'nickname' => "VARCHAR(100) DEFAULT '' AFTER `middle_name`",
        'sex' => "VARCHAR(10) DEFAULT '' AFTER `nickname`",
        'civil_status' => "VARCHAR(20) DEFAULT '' AFTER `sex`",
        'residence_purok' => "VARCHAR(200) DEFAULT '' AFTER `address`",
        'residence_barangay' => "VARCHAR(200) DEFAULT '' AFTER `residence_purok`",
        'residence_mun_city' => "VARCHAR(200) DEFAULT '' AFTER `residence_barangay`",
        'residence_province' => "VARCHAR(200) DEFAULT '' AFTER `residence_mun_city`",
        'birth_place_purok' => "VARCHAR(200) DEFAULT '' AFTER `residence_province`",
        'birth_place_barangay' => "VARCHAR(200) DEFAULT '' AFTER `birth_place_purok`",
        'birth_place_mun_city' => "VARCHAR(200) DEFAULT '' AFTER `birth_place_barangay`",
        'birth_place_province' => "VARCHAR(200) DEFAULT '' AFTER `birth_place_mun_city`",
        'payor_name' => "VARCHAR(200) DEFAULT '' AFTER `birth_place_province`",
        'religion' => "VARCHAR(100) DEFAULT '' AFTER `payor_name`",
        'collection_address' => 'TEXT AFTER `religion`',
        'occupation' => "VARCHAR(200) DEFAULT '' AFTER `collection_address`",
        'valid_id_type' => "VARCHAR(100) DEFAULT '' AFTER `occupation`",
        'valid_id_no' => "VARCHAR(100) DEFAULT '' AFTER `valid_id_type`",
        'valid_id_image' => "VARCHAR(500) DEFAULT '' AFTER `valid_id_no`",
        'residence_image' => "VARCHAR(500) DEFAULT '' AFTER `valid_id_image`",
        'profile_image' => "VARCHAR(500) DEFAULT '' AFTER `residence_image`",
        'plan_holder_contact' => "VARCHAR(20) DEFAULT '' AFTER `valid_id_no`",
        'beneficiary_contact' => "VARCHAR(20) DEFAULT '' AFTER `plan_holder_contact`",
        'preferred_payment_method' => "VARCHAR(20) DEFAULT 'cash' AFTER `membership_type`",
        'entry_amount' => 'DECIMAL(10,2) DEFAULT 0.00 AFTER `preferred_payment_method`',
    ];
    foreach ($newCols as $col => $def) {
        try {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `$col` $def");
            echo "<p>✅ Column <strong>$col</strong> added to users.</p>";
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'Duplicate column') !== false) {
                echo "<p>ℹ️ Column <strong>$col</strong> already exists, skipped.</p>";
            } else {
                throw $e;
            }
        }
    }

    // Create beneficiaries table
    $pdo->exec("CREATE TABLE IF NOT EXISTS `beneficiaries` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL,
        `first_name` VARCHAR(100) DEFAULT '',
        `last_name` VARCHAR(100) DEFAULT '',
        `middle_name` VARCHAR(100) DEFAULT '',
        `cellphone` VARCHAR(20) DEFAULT '',
        `date_of_birth` DATE DEFAULT NULL,
        `gmail` VARCHAR(200) DEFAULT '',
        `relation` VARCHAR(50) DEFAULT '',
        `civil_status` VARCHAR(20) DEFAULT '',
        `beneficiary_order` TINYINT DEFAULT 1,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo '<p>✅ Table <strong>beneficiaries</strong> created/verified.</p>';

    // Add new beneficiary columns for existing installations
    $bNewCols = [
        'relation' => "VARCHAR(50) DEFAULT '' AFTER `gmail`",
        'civil_status' => "VARCHAR(20) DEFAULT '' AFTER `relation`",
    ];
    foreach ($bNewCols as $col => $def) {
        try {
            $pdo->exec("ALTER TABLE `beneficiaries` ADD COLUMN `$col` $def");
            echo "<p>✅ Column <strong>$col</strong> added to beneficiaries.</p>";
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'Duplicate column') !== false) {
                echo "<p>ℹ️ Column <strong>$col</strong> already exists in beneficiaries, skipped.</p>";
            } else {
                throw $e;
            }
        }
    }

    // Create payments table
    $pdo->exec("CREATE TABLE IF NOT EXISTS `payments` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL,
        `amount` DECIMAL(10,2) NOT NULL DEFAULT 200.00,
        `payment_method` ENUM('cash', 'gcash', 'other') NOT NULL DEFAULT 'cash',
        `payment_method_details` VARCHAR(100) DEFAULT NULL,
        `payment_mode` ENUM('face_to_face', 'online') NOT NULL DEFAULT 'face_to_face',
        `payment_date` DATE NOT NULL,
        `month_covered` VARCHAR(7) NOT NULL,
        `status` ENUM('paid', 'pending', 'verified') DEFAULT 'paid',
        `recorded_by` INT DEFAULT NULL,
        `notes` TEXT,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo '<p>✅ Table <strong>payments</strong> created/verified.</p>';

    // Create settings table
    $pdo->exec('CREATE TABLE IF NOT EXISTS `settings` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `setting_key` VARCHAR(100) NOT NULL UNIQUE,
        `setting_value` TEXT,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    echo '<p>✅ Table <strong>settings</strong> created/verified.</p>';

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
    echo '<p>✅ Table <strong>audit_logs</strong> created/verified.</p>';

    // Create map_images table
    $pdo->exec('CREATE TABLE IF NOT EXISTS `map_images` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `title` VARCHAR(200) NOT NULL,
        `description` TEXT,
        `image_path` VARCHAR(500) NOT NULL,
        `lat` DOUBLE NOT NULL,
        `lng` DOUBLE NOT NULL,
        `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    echo '<p>✅ Table <strong>map_images</strong> created/verified.</p>';

    // Create service_requests table
    $pdo->exec("CREATE TABLE IF NOT EXISTS `service_requests` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `request_id` VARCHAR(50) NOT NULL UNIQUE,
        `member_id` INT DEFAULT NULL,
        `member_name` VARCHAR(200) DEFAULT '',
        `service_type` VARCHAR(200) DEFAULT '',
        `request_date` DATE DEFAULT NULL,
        `submitted_at` DATETIME DEFAULT NULL,
        `death_certificate` VARCHAR(500) DEFAULT '',
        `status` VARCHAR(30) DEFAULT 'pending',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo '<p>✅ Table <strong>service_requests</strong> created/verified.</p>';

    try {
        $pdo->exec("ALTER TABLE `service_requests` ADD COLUMN `death_certificate` VARCHAR(500) DEFAULT '' AFTER `request_date`");
    } catch (PDOException $e) {
    }

    $submittedAtColumn = $pdo->query("SHOW COLUMNS FROM `service_requests` LIKE 'submitted_at'")->fetch(PDO::FETCH_ASSOC);
    if (! $submittedAtColumn) {
        $pdo->exec('ALTER TABLE `service_requests` ADD COLUMN `submitted_at` DATETIME DEFAULT NULL AFTER `request_date`');
    }

    // Insert default admin user (admin / admin123)
    $adminCheck = $pdo->prepare("SELECT id FROM users WHERE username = 'admin'");
    $adminCheck->execute();
    if (! $adminCheck->fetch()) {
        $hashedPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (member_id, first_name, last_name, username, password, role, status) VALUES ('ADMIN-001', 'System', 'Admin', 'admin', ?, 'admin', 'active')");
        $stmt->execute([$hashedPassword]);
        echo '<p>✅ Default admin user created: <strong>admin</strong> / <strong>admin123</strong></p>';
    } else {
        // Update existing admin password to ensure it works
        $hashedPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
        $stmt->execute([$hashedPassword]);
        echo '<p>✅ Admin user already exists — password reset to <strong>admin123</strong>.</p>';
    }

    // Insert default settings
    $defaults = [
        ['office_lat', '14.5547'],
        ['office_lng', '121.0244'],
        ['policies', 'Welcome to MemorialLife. Our policies ensure fair and transparent service to all members.'],
        ['monthly_fee', '200'],
        ['gcash_number', '09171234567'],
        ['gcash_name', 'MemorialLife Insurance'],
        ['gcash_qr_path', ''],
    ];
    foreach ($defaults as [$key, $value]) {
        $check = $pdo->prepare('SELECT id FROM settings WHERE setting_key = ?');
        $check->execute([$key]);
        if (! $check->fetch()) {
            $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)')->execute([$key, $value]);
            echo "<p>✅ Setting <strong>$key</strong> = $value</p>";
        } else {
            echo "<p>ℹ️ Setting <strong>$key</strong> already exists, skipped.</p>";
        }
    }

    // Insert sample member (juan@memorial.com / member123)
    $memberCheck = $pdo->prepare("SELECT id FROM users WHERE username = 'juan@memorial.com'");
    $memberCheck->execute();
    if (! $memberCheck->fetch()) {
        $hashedPassword = password_hash('member123', PASSWORD_DEFAULT);
        $membershipDate = date('Y-m-d', strtotime('-2 years'));
        $contestabilityEnd = date('Y-m-d', strtotime('-1 year'));
        $stmt = $pdo->prepare("INSERT INTO users (member_id, first_name, last_name, middle_name, contact, cellphone, date_of_birth, gmail, address, membership_date, contestability_end, insurance_avail_date, beneficiary, membership_type, status, username, password, role) VALUES ('M-001', 'Juan', 'Dela Cruz', 'Santos', '09171234567', '09171234567', '1990-05-15', 'juan.delacruz@gmail.com', 'Manila, Philippines', ?, ?, ?, 'Maria Dela Cruz', 'regular', 'active', 'juan@memorial.com', ?, 'member')");
        $stmt->execute([$membershipDate, $contestabilityEnd, $membershipDate, $hashedPassword]);
        echo '<p>✅ Sample member created: <strong>juan@memorial.com</strong> / <strong>member123</strong></p>';
    } else {
        $hashedPassword = password_hash('member123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = 'juan@memorial.com'");
        $stmt->execute([$hashedPassword]);
        echo '<p>✅ Sample member already exists — password reset to <strong>member123</strong>.</p>';
    }

    echo "<hr><h3>🎉 Setup complete! You can now <a href='index.php'>go to MemorialLife</a>.</h3>";
    echo '<p><strong>Admin login:</strong> admin / admin123</p>';
    echo '<p><strong>Member login:</strong> juan@memorial.com / member123</p>';

} catch (PDOException $e) {
    echo "<p style='color:red;'>❌ Error: ".$e->getMessage().'</p>';
}
