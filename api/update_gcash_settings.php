<?php

require_once __DIR__.'/../config.php';

if (! isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden.']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$data = isset($_FILES['gcash_qr'])
    ? $_POST
    : (json_decode(file_get_contents('php://input'), true) ?: []);
if (! is_array($data)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid settings payload.']);
    exit;
}

foreach (['gcash_number' => 32, 'gcash_name' => 120] as $field => $maxLength) {
    if (isset($data[$field]) && (! is_string($data[$field]) || strlen($data[$field]) > $maxLength)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Invalid GCash settings.']);
        exit;
    }
}

if (isset($data['monthly_fee']) && (! is_numeric($data['monthly_fee']) || (float) $data['monthly_fee'] < 0 || (float) $data['monthly_fee'] > 10000000)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid monthly fee.']);
    exit;
}

$savePath = null;
if (isset($_FILES['gcash_qr'])) {
    $file = $_FILES['gcash_qr'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'QR image must be 5 MB or smaller.']);
        exit;
    }

    $imageData = file_get_contents($file['tmp_name']);
    if (! is_string($imageData)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Could not read the QR image.']);
        exit;
    }

    $inspection = inspectImageBinary($imageData);
    if (! $inspection['valid']) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Invalid QR image content.']);
        exit;
    }

    $uploadDir = __DIR__.'/../uploads/';
    if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to create QR image storage.']);
        exit;
    }

    $filename = 'gcash_qr_'.bin2hex(random_bytes(16)).'.'.$inspection['extension'];
    $targetPath = $uploadDir.$filename;
    if (file_put_contents($targetPath, $imageData, LOCK_EX) === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to save the QR image.']);
        exit;
    }

    $savePath = 'uploads/'.$filename;
}

$pdo->beginTransaction();
try {
    if ($savePath !== null) {
        $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'gcash_qr_path'")->execute([$savePath]);
    }
    foreach (['gcash_number', 'gcash_name', 'monthly_fee'] as $field) {
        if (array_key_exists($field, $data)) {
            $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?')->execute([$data[$field], $field]);
        }
    }
    $pdo->commit();
} catch (PDOException $exception) {
    $pdo->rollBack();
    if ($savePath !== null && isset($targetPath) && is_file($targetPath) && ! unlink($targetPath)) {
        error_log('Could not remove unreferenced GCash QR image: '.$targetPath);
    }
    throw $exception;
}

echo json_encode([
    'success' => true,
    'message' => $savePath === null ? 'GCash settings updated.' : 'GCash QR code uploaded.',
    'path' => $savePath,
]);
