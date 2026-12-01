<?php

require_once __DIR__.'/../config.php';

if (! isLoggedIn() || ! in_array($_SESSION['role'] ?? '', ['admin', 'member'], true)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$targetUserId = (int) $_SESSION['user_id'];
if (isAdmin() && isset($_POST['target_user_id'])) {
    $targetUserId = filter_var($_POST['target_user_id'], FILTER_VALIDATE_INT);
    if ($targetUserId === false || $targetUserId < 1) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Invalid user.']);
        exit;
    }
}

$imageData = null;
if (isset($_FILES['profile_image'])) {
    $file = $_FILES['profile_image'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Image size must be 5 MB or smaller.']);
        exit;
    }

    $imageData = file_get_contents($file['tmp_name']);
} else {
    $data = json_decode(file_get_contents('php://input'), true);
    $dataUrl = is_array($data) ? ($data['profile_image'] ?? $data['image'] ?? null) : null;

    if (
        ! is_string($dataUrl)
        || ! preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=]+)$/i', $dataUrl, $matches)
    ) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Choose a valid JPG, PNG, or WebP image.']);
        exit;
    }

    $imageData = base64_decode($matches[2], true);
}

if (! is_string($imageData)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Could not read the uploaded image.']);
    exit;
}

$inspection = inspectImageBinary($imageData);
if (! $inspection['valid']) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid image content.']);
    exit;
}

$targetDir = __DIR__.'/../uploads/profiles/';
if (! is_dir($targetDir) && ! mkdir($targetDir, 0755, true) && ! is_dir($targetDir)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not create profile image storage.']);
    exit;
}

$filename = 'profile_'.$targetUserId.'_'.bin2hex(random_bytes(16)).'.'.$inspection['extension'];
$targetFile = $targetDir.$filename;
if (file_put_contents($targetFile, $imageData, LOCK_EX) === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save uploaded image.']);
    exit;
}

$imagePath = 'uploads/profiles/'.$filename;
try {
    $stmt = $pdo->prepare('UPDATE users SET profile_image = ? WHERE id = ?');
    $stmt->execute([$imagePath, $targetUserId]);

    if ($stmt->rowCount() !== 1) {
        if (is_file($targetFile) && ! unlink($targetFile)) {
            error_log('Could not remove unreferenced profile image: '.$targetFile);
        }
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found.']);
        exit;
    }

    auditLog('profile_update', 'Profile image updated for user ID: '.$targetUserId, $targetUserId);
} catch (PDOException $exception) {
    if (is_file($targetFile) && ! unlink($targetFile)) {
        error_log('Could not remove unreferenced profile image: '.$targetFile);
    }
    error_log('Profile image database update failed for user ID '.$targetUserId.': '.$exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not save the profile picture. Please try again.']);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Profile picture updated successfully.',
    'path' => $imagePath,
    'profile_image' => $imagePath,
]);
