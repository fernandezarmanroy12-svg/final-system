<?php

require_once __DIR__.'/../config.php';

if (! isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required.']);
    exit;
}

$fileName = $_GET['file'] ?? null;
$ownerUserId = filter_var($_GET['user_id'] ?? null, FILTER_VALIDATE_INT);
$documentType = $_GET['type'] ?? 'id';
$viewerUserId = (int) $_SESSION['user_id'];
$viewerRole = $_SESSION['role'] ?? '';

if (
    ! is_string($fileName)
    || ! preg_match('/^[A-Za-z0-9._-]+$/', $fileName)
    || basename($fileName) !== $fileName
    || $ownerUserId === false
    || $ownerUserId < 1
    || ! in_array($documentType, ['id', 'residence', 'death_certificate', 'payment_receipt'], true)
) {
    http_response_code(404);
    echo json_encode(['error' => 'Document not found.']);
    exit;
}

if ($viewerRole !== 'admin' && $viewerUserId !== $ownerUserId) {
    auditLog('UNAUTHORIZED_DOCUMENT_ACCESS', 'Unauthorized attempt to view a protected document.', $viewerUserId);
    http_response_code(403);
    echo json_encode(['error' => 'Access denied.']);
    exit;
}

if ($documentType === 'death_certificate') {
    $documentQuery = $pdo->prepare('SELECT death_certificate AS document_path FROM service_requests WHERE member_id = ?');
    $documentQuery->execute([$ownerUserId]);
} elseif ($documentType === 'payment_receipt') {
    $documentQuery = $pdo->prepare('SELECT receipt_path AS document_path FROM payments WHERE user_id = ?');
    $documentQuery->execute([$ownerUserId]);
} else {
    $column = $documentType === 'residence' ? 'residence_image' : 'valid_id_image';
    $documentQuery = $pdo->prepare("SELECT {$column} AS document_path FROM users WHERE id = ?");
    $documentQuery->execute([$ownerUserId]);
}

$storedPaths = $documentQuery->fetchAll(PDO::FETCH_COLUMN);
$isAssociatedWithOwner = false;
foreach ($storedPaths as $storedPath) {
    if (is_string($storedPath) && basename($storedPath) === $fileName) {
        $isAssociatedWithOwner = true;
        break;
    }
}

if (! $isAssociatedWithOwner) {
    http_response_code(404);
    echo json_encode(['error' => 'Document not found.']);
    exit;
}

$directoriesByType = [
    'id' => ['storage/private_uploads', 'storage/app/private/registration', 'uploads/registration', 'public/uploads/registration'],
    'residence' => ['storage/private_uploads', 'storage/app/private/registration', 'uploads/registration', 'public/uploads/registration'],
    'death_certificate' => ['storage/app/private/death_certificates', 'uploads/death_certificates', 'public/uploads/death_certificates'],
    'payment_receipt' => ['storage/app/private/receipts', 'uploads/receipts', 'public/uploads/receipts'],
];

$documentPath = null;
foreach ($directoriesByType[$documentType] as $relativeDirectory) {
    $directory = base_path($relativeDirectory);
    $realDirectory = realpath($directory);
    $realCandidate = realpath($directory.DIRECTORY_SEPARATOR.$fileName);

    if (
        $realDirectory
        && $realCandidate
        && is_file($realCandidate)
        && str_starts_with($realCandidate, $realDirectory.DIRECTORY_SEPARATOR)
    ) {
        $documentPath = $realCandidate;
        break;
    }
}

if (! $documentPath) {
    http_response_code(404);
    echo json_encode(['error' => 'Document not found.']);
    exit;
}

$mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($documentPath);
if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(415);
    echo json_encode(['error' => 'Unsupported document format.']);
    exit;
}

auditLog(
    'PROTECTED_DOCUMENT_VIEW',
    "Viewed {$documentType} document for user {$ownerUserId}.",
    $ownerUserId,
    $_SESSION['username'] ?? null,
    null,
    ['document_type' => $documentType],
    "{$documentType}:{$ownerUserId}",
    'high_sensitivity'
);

header('Content-Type: '.$mimeType);
header('Content-Length: '.filesize($documentPath));
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="'.$fileName.'"');

readfile($documentPath);
exit;
