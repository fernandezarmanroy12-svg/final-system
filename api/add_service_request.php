<?php

require_once '../config.php';
if (! isLoggedIn() || $_SESSION['role'] !== 'member') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$memberId = $_SESSION['user_id'];
$memberName = $data['memberName'] ?? $_SESSION['username'];
$serviceType = 'Complete Memorial Package';
$requestId = 'SR-'.time();
$deathCertBase64 = $data['deathCertificate'] ?? '';

// Check eligibility before accepting or storing private documents.
$stmt = $pdo->prepare('SELECT contestability_end, status FROM users WHERE id = ?');
$stmt->execute([$memberId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (! $user || $user['status'] !== 'active') {
    echo json_encode(['success' => false, 'message' => 'Your account must be active to request services.']);
    exit;
}

$contestabilityEndTimestamp = $user['contestability_end']
    ? strtotime($user['contestability_end'])
    : false;

if ($contestabilityEndTimestamp === false) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'Your contestability end date is missing. Please contact the office before requesting services.',
    ]);
    exit;
}

if ($contestabilityEndTimestamp > time()) {
    $daysLeft = ceil(($contestabilityEndTimestamp - time()) / 86400);
    echo json_encode(['success' => false, 'message' => 'You must complete the 1-year contestability period before requesting services. '.$daysLeft.' days remaining.']);
    exit;
}

$stmt = $pdo->prepare('SELECT request_date, submitted_at, status FROM service_requests WHERE member_id = ? ORDER BY request_date DESC, submitted_at DESC, id DESC LIMIT 1');
$stmt->execute([$memberId]);
$latestRequest = $stmt->fetch(PDO::FETCH_ASSOC);

if ($latestRequest && $latestRequest['status'] === 'pending') {
    $submittedAt = ! empty($latestRequest['submitted_at'])
        ? strtotime($latestRequest['submitted_at'])
        : strtotime($latestRequest['request_date'].' 00:00:00');
    if ($submittedAt === false) {
        $submittedAt = time();
    }
    $responseWaitUntil = $submittedAt + 86400;

    if (time() < $responseWaitUntil) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'waiting_for_response' => true,
            'response_wait_until' => date(DATE_ATOM, $responseWaitUntil),
            'message' => 'Your service request is waiting for a response. If no response is received within 24 hours, you can submit another request.',
        ]);
        exit;
    }
}

if (empty($deathCertBase64)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Proof of death (Death Certificate) is required to submit a service request.']);
    exit;
}

// Save the document outside the web root and validate its binary contents.
$certPath = '';
if (preg_match('/^data:image\/(jpeg|png|webp);base64,([A-Za-z0-9+\/=]+)$/', $deathCertBase64, $type)) {
    $dataStr = substr($deathCertBase64, strpos($deathCertBase64, ',') + 1);
    $imgData = base64_decode($dataStr, true);

    if ($imgData !== false) {
        $inspection = inspectImageBinary($imgData);
        $expectedMime = $type[1] === 'jpeg' ? 'image/jpeg' : 'image/'.$type[1];

        if (! $inspection['valid'] || $inspection['mime'] !== $expectedMime) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid death certificate image content.']);
            exit;
        }

        $filename = 'death_cert_'.bin2hex(random_bytes(12)).'.'.$inspection['extension'];
        $targetDir = __DIR__.'/../storage/app/private/death_certificates/';

        if (! is_dir($targetDir) && ! mkdir($targetDir, 0700, true) && ! is_dir($targetDir)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Unable to save the death certificate.']);
            exit;
        }

        if (file_put_contents($targetDir.$filename, $imgData, LOCK_EX) !== false) {
            $certPath = 'private/death_certificates/'.$filename;
        }
    }
}

if (empty($certPath)) {
    echo json_encode(['success' => false, 'message' => 'Failed to process death certificate image.']);
    exit;
}

$stmt = $pdo->prepare("INSERT INTO service_requests (request_id, member_id, member_name, service_type, request_date, submitted_at, death_certificate, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')");
$stmt->execute([$requestId, $memberId, $memberName, $serviceType, date('Y-m-d'), date('Y-m-d H:i:s'), $certPath]);

auditLog('service_request', "Service request $requestId submitted with death certificate proof", $memberId, $_SESSION['username'] ?? '');

echo json_encode(['success' => true, 'message' => 'Service request submitted successfully with death certificate proof!']);
