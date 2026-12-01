<?php

require_once '../config.php';
if (! isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$stmt = $pdo->query("SELECT id, member_id, first_name, last_name, contact, profile_image, membership_date, contestability_end, entry_amount, status, beneficiary, address, role FROM users WHERE role='member' ORDER BY created_at DESC");
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($members as &$member) {
    $member['masked_contact'] = maskPhone($member['contact']);
    unset($member['contact']);
}
unset($member);

echo json_encode($members);
