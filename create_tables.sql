-- MemorialLife Database Setup SQL
-- Import this file via phpMyAdmin or MySQL CLI

CREATE DATABASE IF NOT EXISTS `finalsiaproject` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `finalsiaproject`;

-- Create users table
CREATE TABLE IF NOT EXISTS `users` (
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
    `profile_image` VARCHAR(500) DEFAULT '',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add columns if they don't exist (for existing installations)
-- These use ALTER IGNORE to skip if column already exists

-- Create beneficiaries table
CREATE TABLE IF NOT EXISTS `beneficiaries` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create payments table
CREATE TABLE IF NOT EXISTS `payments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 375.00,
    `payment_method` ENUM('cash', 'gcash', 'other') NOT NULL DEFAULT 'cash',
    `payment_method_details` VARCHAR(100) DEFAULT NULL,
    `payment_mode` ENUM('face_to_face', 'online') NOT NULL DEFAULT 'face_to_face',
    `payment_date` DATE NOT NULL,
    `month_covered` VARCHAR(7) NOT NULL,
    `status` ENUM('paid', 'pending', 'verified', 'rejected') DEFAULT 'paid',
    `recorded_by` INT DEFAULT NULL,
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `payments_user_id_month_covered_unique` (`user_id`, `month_covered`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create settings table
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(100) NOT NULL UNIQUE,
    `setting_value` TEXT,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT DEFAULT NULL,
    `actor_username` VARCHAR(100) DEFAULT '',
    `event_type` VARCHAR(50) NOT NULL,
    `description` VARCHAR(500) NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT '',
    `user_agent` VARCHAR(500) DEFAULT '',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (`created_at`),
    INDEX (`event_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create map_images table
CREATE TABLE IF NOT EXISTS `map_images` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT,
    `image_path` VARCHAR(500) NOT NULL,
    `lat` DOUBLE NOT NULL,
    `lng` DOUBLE NOT NULL,
    `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create service_requests table
CREATE TABLE IF NOT EXISTS `service_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `request_id` VARCHAR(50) NOT NULL UNIQUE,
    `member_id` INT DEFAULT NULL,
    `member_name` VARCHAR(200) DEFAULT '',
    `service_type` VARCHAR(200) DEFAULT '',
    `request_date` DATE DEFAULT NULL,
    `submitted_at` DATETIME DEFAULT NULL,
    `status` VARCHAR(30) DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert default settings (ignore if already exist)
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
    ('office_lat', '14.5547'),
    ('office_lng', '121.0244'),
    ('policies', 'Welcome to MemorialLife. Our policies ensure fair and transparent service to all members.'),
    ('monthly_fee', '375'),
    ('gcash_number', '09171234567'),
    ('gcash_name', 'MemorialLife Insurance'),
    ('gcash_qr_path', '');

-- Insert default admin user (admin / admin123)
-- Password hash for 'admin123'
INSERT INTO `users` (`member_id`, `first_name`, `last_name`, `username`, `password`, `role`, `status`)
SELECT 'ADMIN-001', 'System', 'Admin', 'admin', '$2y$10$YourHashHere', 'admin', 'active'
WHERE NOT EXISTS (SELECT 1 FROM `users` WHERE `username` = 'admin');
