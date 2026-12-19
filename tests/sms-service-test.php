<?php
declare(strict_types=1);

require __DIR__ . '/../src/SmsService.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

putenv('SMS_API_KEY');
putenv('SMS_SENDER_ID');
putenv('ARKESEL_API_KEY=arkesel-test-key');
putenv('SOMAME_API_KEY=somame-test-key');
putenv('SMS_DRIVER=arkesel');
$config = require __DIR__ . '/../config/config.php';
check($config['sms']['api_key'] === 'arkesel-test-key', 'Arkesel must use its own key.');
putenv('SMS_DRIVER=somame');
$config = require __DIR__ . '/../config/config.php';
check($config['sms']['api_key'] === 'somame-test-key', 'SOMAME must use its own key.');
putenv('ARKESEL_API_KEY');
putenv('SMS_DRIVER=arkesel');
$config = require __DIR__ . '/../config/config.php';
check($config['sms']['api_key'] === '', 'An unset Arkesel key must not fall back to the SOMAME key.');

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) {
    throw new RuntimeException('Could not reserve a local test port: ' . $error);
}
$address = stream_socket_get_name($socket, false);
fclose($socket);
$process = proc_open(
    [PHP_BINARY, '-S', $address, __DIR__ . '/arkesel-stub.php'],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
    $pipes
);
if (!is_resource($process)) {
    throw new RuntimeException('Could not start the local Arkesel stub.');
}

try {
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($connection !== false) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    check($ready, 'The local Arkesel stub did not start.');

    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE notifications (
        notification_id INTEGER PRIMARY KEY,
        patient_id INTEGER, queue_id INTEGER, type TEXT, message TEXT,
        delivery_status TEXT, provider_ref TEXT, sent_at TEXT
    )');
    $config = [
        'driver' => 'arkesel',
        'api_key' => 'test-key',
        'sender_id' => 'Clinic',
        'arkesel_endpoint' => 'http://' . $address,
    ];
    $sms = new SmsService($db, $config);
    foreach ([
        'accepted' => true,
        'invalid recipient' => false,
        'different recipient' => false,
        'http error' => false,
        'malformed response' => false,
    ] as $message => $expected) {
        check($sms->send(1, '0244000000', 'queue_update', $message) === $expected, $message . ': incorrect result');
        $row = $db->query('SELECT * FROM notifications ORDER BY notification_id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        check($row['delivery_status'] === ($expected ? 'queued' : 'failed'), $message . ': incorrect status');
        check($row['provider_ref'] === ($expected ? 'message-123' : null), $message . ': incorrect reference');
        check(($row['sent_at'] !== null) === $expected, $message . ': incorrect sent time');
    }
    check(!$sms->send(1, 'invalid', 'queue_update', 'accepted'), 'Invalid phone should fail.');
    $config['sender_id'] = '';
    check(!(new SmsService($db, $config))->send(1, '0244000000', 'queue_update', 'accepted'), 'Missing sender should fail.');
    echo "SMS service tests passed.\n";
} finally {
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    proc_terminate($process);
    proc_close($process);
}
