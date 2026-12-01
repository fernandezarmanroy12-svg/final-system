<?php
require_once 'config.php';

echo "<h2>Migrating Schema...</h2>";

try {
    // 1. Ensure contact field has DEFAULT ''
    $pdo->exec("ALTER TABLE `users` MODIFY `contact` VARCHAR(20) DEFAULT ''");
    echo "<p>✅ Users contact default set.</p>";

    // 2. Add profile_image column to users
    try {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `profile_image` VARCHAR(500) DEFAULT '' AFTER `residence_image`");
        echo "<p>✅ Added column profile_image to users table.</p>";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column') !== false) {
            echo "<p>ℹ️ Column profile_image already exists in users.</p>";
        } else {
            throw $e;
        }
    }

    // 3. Add death_certificate column to service_requests
    try {
        $pdo->exec("ALTER TABLE `service_requests` ADD COLUMN `death_certificate` VARCHAR(500) DEFAULT '' AFTER `request_date`");
        echo "<p>✅ Added column death_certificate to service_requests table.</p>";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column') !== false) {
            echo "<p>ℹ️ Column death_certificate already exists in service_requests.</p>";
        } else {
            throw $e;
        }
    }

    // 4. Ensure uploads directories exist
    $dirs = ['uploads', 'uploads/profiles', 'uploads/death_certificates'];
    foreach ($dirs as $dir) {
        if (!file_exists($dir)) {
            mkdir($dir, 0777, true);
            echo "<p>✅ Created directory $dir.</p>";
        }
    }

    echo "<p>🎉 Schema Migration Complete!</p>";

} catch (Exception $e) {
    echo "<p style='color:red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>
