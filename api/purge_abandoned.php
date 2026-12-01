<?php

/**
 * Automated Data Retention & Purge Controller
 * Purges incomplete or abandoned registrations older than 30 days pursuant to RA 10173 data retention rules.
 */

require_once __DIR__.'/../config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo json_encode(['error' => 'This data-retention task is available only through the command line.']);
    exit;
}

try {
    // 1. Identify abandoned pending registrations older than 30 days
    $stmt = $pdo->prepare("SELECT id, member_id, username, valid_id_image, residence_image, created_at
        FROM users
        WHERE status = 'pending'
        AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $stmt->execute();
    $abandoned = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $purgedCount = 0;
    $purgedList = [];

    foreach ($abandoned as $u) {
        // Delete uploaded verification files
        $filesToDelete = [
            $u['valid_id_image'],
            $u['residence_image'],
        ];
        foreach ($filesToDelete as $relPath) {
            if ($relPath) {
                $fullPath = __DIR__.'/../'.$relPath;
                if (file_exists($fullPath) && is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }
        }

        // Delete user record (cascades to beneficiaries)
        $delStmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $delStmt->execute([$u['id']]);

        $purgedCount++;
        $purgedList[] = "User #{$u['id']} ({$u['member_id']} - {$u['username']}, registered: {$u['created_at']})";
    }

    if ($purgedCount > 0) {
        auditLog(
            'DATA_PURGE',
            "Purged {$purgedCount} abandoned registration(s) older than 30 days per data retention policy",
            null,
            $_SESSION['username'] ?? 'system_cron',
            null,
            ['purged_count' => $purgedCount, 'purged_records' => $purgedList],
            'users',
            'high_sensitivity'
        );
    }

    echo json_encode([
        'success' => true,
        'purged_count' => $purgedCount,
        'purged_records' => $purgedList,
        'message' => "Successfully purged {$purgedCount} abandoned registration(s).",
    ]);

} catch (Exception $e) {
    error_log('Purge error: '.$e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Data purge operation failed.']);
}
