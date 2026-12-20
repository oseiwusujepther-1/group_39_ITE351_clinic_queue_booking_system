<?php
declare(strict_types=1);

require __DIR__ . '/../src/SmsService.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

putenv('SMS_DRIVER=log');
putenv('ARKESEL_API_KEY=test-key');
putenv('ARKESEL_SENDER_ID=Clinic');
$config = require __DIR__ . '/../config/config.php';
check($config['sms']['driver'] === 'log', 'SMS_DRIVER=log must select the log driver.');
check($config['sms']['api_key'] === '', 'The log driver must not require a provider key.');

putenv('SMS_DRIVER=arkesel');
$config = require __DIR__ . '/../config/config.php';
check($config['sms']['api_key'] === 'test-key', 'ARKESEL_API_KEY must be loaded.');
check($config['sms']['sender_id'] === 'Clinic', 'ARKESEL_SENDER_ID must be loaded.');

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE notifications (
    notification_id INTEGER PRIMARY KEY,
    patient_id INTEGER,
    queue_id INTEGER,
    type TEXT,
    message TEXT,
    delivery_status TEXT,
    provider_ref TEXT,
    sent_at TEXT
)');

$sms = new SmsService($db, [
    'driver' => 'log',
    'api_key' => '',
    'sender_id' => 'Clinic',
]);
check($sms->send(1, '0244000000', 'queue_update', 'Test message'), 'The log driver should queue a valid message.');
$row = $db->query('SELECT * FROM notifications WHERE notification_id=1')->fetch(PDO::FETCH_ASSOC);
check($row['delivery_status'] === 'queued', 'The log driver should mark the message as queued.');
check(!$sms->send(1, 'invalid', 'queue_update', 'Invalid recipient'), 'Invalid recipients must be rejected.');

echo "SMS service tests passed.\n";
