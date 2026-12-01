<?php

require_once __DIR__.'/../config.php';

if (! isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$memberId = isset($_GET['id']) ? (int) $_GET['id'] : null;
if (! $memberId) {
    http_response_code(400);
    echo json_encode(['error' => 'Member ID is required']);
    exit;
}

// Fetch member details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'member' LIMIT 1");
$stmt->execute([$memberId]);
$member = $stmt->fetch(PDO::FETCH_ASSOC);

if (! $member) {
    http_response_code(404);
    echo json_encode(['error' => 'Member not found']);
    exit;
}

// Decrypt sensitive fields
$member['contact'] = decryptField($member['contact']);
$member['cellphone'] = decryptField($member['cellphone']);
$member['valid_id_no'] = decryptField($member['valid_id_no']);
$member['date_of_birth'] = decryptField($member['date_of_birth']);
$member['plan_holder_contact'] = decryptField($member['plan_holder_contact']);
$member['beneficiary_contact'] = decryptField($member['beneficiary_contact']);

// Dynamic Screen Masking for Staff Screen
$member['masked_cellphone'] = maskPhone($member['cellphone']);
$member['masked_contact'] = maskPhone($member['contact']);
$member['masked_valid_id_no'] = maskId($member['valid_id_no']);
$member['masked_date_of_birth'] = maskDob($member['date_of_birth']);
$member['masked_plan_holder_contact'] = maskPhone($member['plan_holder_contact']);
$member['masked_beneficiary_contact'] = maskPhone($member['beneficiary_contact']);

// Route document previews through the Authenticated Viewer Gateway
if (! empty($member['valid_id_image'])) {
    $member['valid_id_image_url'] = 'api/view_document.php?file='.urlencode(basename($member['valid_id_image'])).'&user_id='.$memberId.'&type=id';
} else {
    $member['valid_id_image_url'] = null;
}

if (! empty($member['residence_image'])) {
    $member['residence_image_url'] = 'api/view_document.php?file='.urlencode(basename($member['residence_image'])).'&user_id='.$memberId.'&type=residence';
} else {
    $member['residence_image_url'] = null;
}

// Fetch and decrypt beneficiaries
$bStmt = $pdo->prepare('SELECT * FROM beneficiaries WHERE user_id = ? ORDER BY beneficiary_order ASC');
$bStmt->execute([$memberId]);
$beneficiaries = $bStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($beneficiaries as &$b) {
    $b['cellphone'] = decryptField($b['cellphone']);
    $b['date_of_birth'] = decryptField($b['date_of_birth']);
    $b['masked_cellphone'] = maskPhone($b['cellphone']);
    $b['masked_date_of_birth'] = maskDob($b['date_of_birth']);
}
unset($b);

$member['beneficiaries'] = $beneficiaries;

// Strip internal security secrets from response
unset($member['password']);
unset($member['totp_secret']);
unset($member['session_version']);
unset($member['valid_id_image']);
unset($member['residence_image']);

echo json_encode($member);
