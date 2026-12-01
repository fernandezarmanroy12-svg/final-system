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

$titleInput = $_POST['title'] ?? '';
$descriptionInput = $_POST['description'] ?? '';
$lat = $_POST['lat'] ?? null;
$lng = $_POST['lng'] ?? null;

if (
    ! is_string($titleInput)
    || trim($titleInput) === ''
    || strlen($titleInput) > 120
    || ! is_string($descriptionInput)
    || strlen($descriptionInput) > 2000
    || ! is_numeric($lat)
    || (float) $lat < -90
    || (float) $lat > 90
    || ! is_numeric($lng)
    || (float) $lng < -180
    || (float) $lng > 180
    || ! isset($_FILES['image'])
    || $_FILES['image']['error'] !== UPLOAD_ERR_OK
    || $_FILES['image']['size'] > 5 * 1024 * 1024
) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid map image details.']);
    exit;
}

$title = trim($titleInput);
$description = trim($descriptionInput);
$imageData = file_get_contents($_FILES['image']['tmp_name']);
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

$uploadDir = __DIR__.'/../uploads/';
if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to create map image storage.']);
    exit;
}

$filename = 'map_'.bin2hex(random_bytes(16)).'.'.$inspection['extension'];
$targetPath = $uploadDir.$filename;
if (file_put_contents($targetPath, $imageData, LOCK_EX) === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to save the uploaded image.']);
    exit;
}

$imageUrl = 'uploads/'.$filename;
$stmt = $pdo->prepare('INSERT INTO map_images (title, description, image_path, lat, lng) VALUES (?, ?, ?, ?, ?)');
try {
    $stmt->execute([$title, $description, $imageUrl, $lat, $lng]);
} catch (PDOException $exception) {
    if (is_file($targetPath) && ! unlink($targetPath)) {
        error_log('Could not remove unreferenced map image: '.$targetPath);
    }

    throw $exception;
}

auditLog('map_image_uploaded', 'Administrator uploaded a map image.', null, $_SESSION['username'] ?? 'admin');
echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
