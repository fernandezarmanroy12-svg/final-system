<?php
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');
echo json_encode([
    'csrf_token' => getCsrfToken()
]);
