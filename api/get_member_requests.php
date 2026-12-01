<?php

require_once '../config.php';
if (! isLoggedIn()) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM service_requests WHERE member_id = ? ORDER BY request_date DESC, submitted_at DESC, id DESC');
$stmt->execute([$userId]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($requests) {
    $latestRequest = &$requests[0];
    $submittedAt = ! empty($latestRequest['submitted_at'])
        ? strtotime($latestRequest['submitted_at'])
        : strtotime($latestRequest['request_date'].' 00:00:00');
    if ($submittedAt === false) {
        $submittedAt = time();
    }
    $responseWaitUntil = $submittedAt + 86400;
    $waitingForResponse = $latestRequest['status'] === 'pending' && time() < $responseWaitUntil;

    $latestRequest['waiting_for_response'] = $waitingForResponse;
    $latestRequest['response_wait_until'] = $waitingForResponse ? date(DATE_ATOM, $responseWaitUntil) : null;
    $latestRequest['can_submit_new_request'] = ! $waitingForResponse;
    unset($latestRequest);
}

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
