<?php

require_once __DIR__.'/../config.php';

if (! isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT id, member_id, first_name, last_name, middle_name, nickname, sex, civil_status, contact, cellphone, date_of_birth, gmail, address, residence_purok, residence_barangay, residence_mun_city, residence_province, religion, occupation, valid_id_type, valid_id_no, valid_id_image, residence_image, profile_image, membership_date, contestability_end, insurance_avail_date, beneficiary, membership_type, entry_amount, status, username, role FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user) {
    // Decrypt sensitive personal fields for the owner member
    $user['contact'] = decryptField($user['contact']);
    $user['cellphone'] = decryptField($user['cellphone']);
    $user['valid_id_no'] = decryptField($user['valid_id_no']);
    $user['date_of_birth'] = decryptField($user['date_of_birth']);

    $contestabilityEndTimestamp = $user['contestability_end'] ? strtotime($user['contestability_end']) : 0;
    $user['eligible'] = ($user['status'] === 'active' && $contestabilityEndTimestamp <= time() && $contestabilityEndTimestamp > 0);
    $user['server_timestamp'] = time();
    $user['contestability_end_timestamp'] = $contestabilityEndTimestamp;
    $user['contestability_end_iso'] = $user['contestability_end'] ? date('c', $contestabilityEndTimestamp) : null;

    // Secure document URL through gateway
    if (! empty($user['valid_id_image'])) {
        $user['valid_id_image_url'] = 'api/view_document.php?file='.urlencode(basename($user['valid_id_image'])).'&user_id='.$userId.'&type=id';
    }
    if (! empty($user['residence_image'])) {
        $user['residence_image_url'] = 'api/view_document.php?file='.urlencode(basename($user['residence_image'])).'&user_id='.$userId.'&type=residence';
    }
    unset($user['valid_id_image'], $user['residence_image']);

    // Fetch and decrypt beneficiaries
    $bStmt = $pdo->prepare('SELECT * FROM beneficiaries WHERE user_id = ? ORDER BY beneficiary_order');
    $bStmt->execute([$userId]);
    $beneficiaries = $bStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($beneficiaries as &$b) {
        $b['cellphone'] = decryptField($b['cellphone']);
        $b['date_of_birth'] = decryptField($b['date_of_birth']);
    }
    unset($b);
    $user['beneficiaries'] = $beneficiaries;

    echo json_encode($user);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'User not found']);
}
