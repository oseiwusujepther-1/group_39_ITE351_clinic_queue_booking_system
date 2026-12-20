<?php
declare(strict_types=1);

require __DIR__ . '/../src/Queueservice.php';
require __DIR__ . '/../src/SmsService.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$public = __DIR__ . '/../public';
foreach ([
    'staff/dashboard.php' => '/staff/daily_report.php',
    'staff/manage.php' => '/staff/patient_report.php?id=',
    'staff/patient_report.php' => '/staff/patient_report.php',
] as $source => $link) {
    check(str_contains(file_get_contents("$public/$source"), $link), "$source must link to $link.");
    check(is_file($public . strtok($link, '?')), "$link must point to an existing page.");
}
check(
    str_contains(file_get_contents(__DIR__ . '/../src/bootstrap.php'), "'/Queueservice.php'"),
    'Bootstrap must load the queue service using the correct filename.'
);

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->sqliteCreateFunction('NOW', fn() => date('Y-m-d H:i:s'));
$db->exec('CREATE TABLE patients (patient_id INTEGER PRIMARY KEY, phone TEXT)');
$db->exec('CREATE TABLE appointments (appointment_id INTEGER PRIMARY KEY, patient_id INTEGER, status TEXT)');
$db->exec('CREATE TABLE queue_entries (queue_id INTEGER PRIMARY KEY, appointment_id INTEGER, status TEXT, served_at TEXT)');
$db->exec('CREATE TABLE patient_report_links (patient_id INTEGER, token_hash TEXT, expires_at TEXT)');
$db->exec('CREATE TABLE notifications (notification_id INTEGER PRIMARY KEY, patient_id INTEGER, queue_id INTEGER, type TEXT, message TEXT, delivery_status TEXT, provider_ref TEXT, sent_at TEXT)');
$db->exec("INSERT INTO patients VALUES (1, '0244000000')");
$db->exec("INSERT INTO appointments VALUES (2, 1, 'checked_in')");
$db->exec("INSERT INTO queue_entries VALUES (3, 2, 'called', NULL)");

$sms = new SmsService($db, ['driver' => 'log']);
$queue = new QueueService($db, $sms, 'https://clinic.example/app/');
check($queue->markServed(3), 'Serving a patient should send a report link.');
$message = $db->query('SELECT message FROM notifications')->fetchColumn();
check(
    (bool)preg_match('~https://clinic\.example/app/staff/patient_report\.php\?token=([a-f0-9]{48})~', $message, $matches),
    'The SMS must link to the patient report with a token.'
);
check(
    hash('sha256', $matches[1]) === $db->query('SELECT token_hash FROM patient_report_links')->fetchColumn(),
    'The SMS token must correspond to the stored report link.'
);

echo "Report link tests passed.\n";
