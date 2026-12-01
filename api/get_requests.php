<?php

require_once '../config.php';
if (! isAdmin()) {
    http_response_code(403);
    exit;
}
$stmt = $pdo->query('SELECT * FROM service_requests ORDER BY request_date DESC');
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($requests as &$request) {
    if (! empty($request['death_certificate'])) {
        $request['death_certificate_url'] = 'api/view_document.php?file='
            .urlencode(basename($request['death_certificate']))
            .'&user_id='.(int) $request['member_id']
            .'&type=death_certificate';
        unset($request['death_certificate']);
    }
}
unset($request);

echo json_encode($requests);
