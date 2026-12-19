<?php
declare(strict_types=1);

$payload = json_decode(file_get_contents('php://input'), true);
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || ($_SERVER['HTTP_API_KEY'] ?? '') !== 'test-key'
    || !is_array($payload)
    || ($payload['sender'] ?? null) !== 'Clinic'
    || ($payload['recipients'] ?? null) !== ['233244000000']
) {
    http_response_code(400);
    echo '{"status":"error"}';
    return;
}

switch ($payload['message'] ?? '') {
    case 'accepted':
        echo '{"status":"success","data":[{"recipient":"233244000000","id":"message-123"}]}';
        break;
    case 'invalid recipient':
        echo '{"status":"success","data":[{"invalid numbers":["233244000000"]}]}';
        break;
    case 'different recipient':
        echo '{"status":"success","data":[{"recipient":"233244000001","id":"message-456"}]}';
        break;
    case 'http error':
        http_response_code(402);
        echo '{"status":"error","message":"Insufficient balance"}';
        break;
    default:
        echo 'not json';
}
