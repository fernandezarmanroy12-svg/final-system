<?php
/**
 * Quick Fix Script - Diagnose and fix login issues
 * Run this via browser: http://localhost/memorial_life/fix_login.php
*/
header('Content-Type: text/html; charset=utf-8');
echo "<h2>🔧 Login Fix Script</h2>";

$host = '127.0.0.1';
$dbname = 'memorial_db';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<p>✅ Database connection OK</p>";

    // Check if users table exists
    $tables = $pdo->query("SHOW TABLES LIKE 'users'")->fetchAll();
    if (count($tables) === 0) {
        echo "<p style='color:red;'>❌ Users table does NOT exist! Please run <a href='setup_database.php'>setup_database.php</a> first.</p>";
        exit;
    }
    echo "<p>✅ Users table exists</p>";

    // Check columns
    $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    echo "<p>📋 Columns: " . implode(', ', $cols) . "</p>";

    // Add preferred_payment_method if missing
    if (!in_array('preferred_payment_method', $cols)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN `preferred_payment_method` VARCHAR(20) DEFAULT 'cash' AFTER `membership_type`");
        echo "<p>✅ Added missing column: preferred_payment_method</p>";
    } else {
        echo "<p>ℹ️ Column preferred_payment_method already exists</p>";
    }

    // Check admin user
    $stmt = $pdo->prepare("SELECT id, username, role, status, password FROM users WHERE username = 'admin'");
    $stmt->execute();
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        echo "<p style='color:orange;'>⚠️ Admin user NOT found! Creating now...</p>";
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->exec("INSERT INTO users (member_id, first_name, last_name, username, password, role, status) VALUES ('ADMIN-001', 'System', 'Admin', 'admin', '$hash', 'admin', 'active')");
        echo "<p>✅ Admin user created: admin / admin123</p>";
    } else {
        echo "<p>✅ Admin user found (ID: {$admin['id']}, Role: {$admin['role']}, Status: {$admin['status']})</p>";

        // Verify password
        if (password_verify('admin123', $admin['password'])) {
            echo "<p>✅ Password 'admin123' is correct</p>";
        } else {
            echo "<p style='color:orange;'>⚠️ Password 'admin123' does NOT match! Resetting...</p>";
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
            $stmt->execute([$hash]);
            echo "<p>✅ Admin password reset to: admin123</p>";
        }

        // Check if status is not 'active'
        if ($admin['status'] !== 'active') {
            echo "<p style='color:orange;'>⚠️ Admin status is '{$admin['status']}', setting to 'active'...</p>";
            $pdo->exec("UPDATE users SET status = 'active' WHERE username = 'admin'");
            echo "<p>✅ Admin status set to active</p>";
        }
    }

    // Test the login query exactly as the API does it
    echo "<hr><h3>🧪 Testing login query...</h3>";
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute(['admin']);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        echo "<p>✅ SELECT * query works, found user ID: {$user['id']}</p>";
        if (password_verify('admin123', $user['password'])) {
            echo "<p style='color:green;font-weight:bold;'>✅ LOGIN TEST PASSED! admin/admin123 should work.</p>";
        } else {
            echo "<p style='color:red;'>❌ password_verify failed</p>";
        }
    } else {
        echo "<p style='color:red;'>❌ SELECT * returned no user</p>";
    }

    echo "<hr><p><a href='index.php'>👉 Go to MemorialLife Login</a></p>";

} catch (PDOException $e) {
    echo "<p style='color:red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>
