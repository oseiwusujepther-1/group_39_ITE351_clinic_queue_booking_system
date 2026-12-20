<?php
declare(strict_types=1);

require __DIR__ . '/../src/Queueservice.php';
require __DIR__ . '/../src/SmsService.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$dsn = getenv('TEST_DB_DSN');
if (!$dsn) throw new RuntimeException('Set TEST_DB_DSN to a dedicated MySQL test database with sql/schema.sql imported.');
$db = new PDO($dsn, getenv('TEST_DB_USER') ?: '', getenv('TEST_DB_PASS') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$suffix = bin2hex(random_bytes(5));
$patientIds = [];
$appointmentIds = [];
$staffId = null;
$serviceId = null;

try {
    $db->prepare('INSERT INTO staff (full_name, username, password_hash) VALUES (?,?,?)')
        ->execute(['Test staff', 'test_' . $suffix, 'unused']);
    $staffId = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO services (service_name, avg_minutes) VALUES (?,?)')->execute(['Test ' . $suffix, 15]);
    $serviceId = (int)$db->lastInsertId();
    for ($i = 0; $i < 3; $i++) {
        $phone = '0' . str_pad(substr((string)hexdec(substr($suffix, 0, 7)), 0, 6), 6, '0', STR_PAD_LEFT) . str_pad((string)$i, 3, '0', STR_PAD_LEFT);
        $db->prepare('INSERT INTO patients (full_name, phone, password_hash) VALUES (?,?,?)')->execute(['Test patient', $phone, 'unused']);
        $patientIds[] = (int)$db->lastInsertId();
        $db->prepare('INSERT INTO appointments (patient_id, service_id, appointment_date, slot_time) VALUES (?,?,?,?)')
            ->execute([end($patientIds), $serviceId, date('Y-m-d'), '08:00:00']);
        $appointmentIds[] = (int)$db->lastInsertId();
    }

    $sms = new SmsService($db, ['driver' => 'log', 'api_key' => '', 'sender_id' => 'Clinic']);
    $queue = new QueueService($db, $sms, 'https://clinic.example');
    try {
        $queue->checkIn($appointmentIds[0], $patientIds[1]);
        throw new RuntimeException('Check-in must reject another patient.');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'Appointment not found.', 'Unexpected ownership error.');
    }
    $db->prepare('UPDATE appointments SET appointment_date=? WHERE appointment_id=?')
        ->execute([date('Y-m-d', strtotime('-1 day')), $appointmentIds[0]]);
    try {
        $queue->checkIn($appointmentIds[0], $patientIds[0]);
        throw new RuntimeException('Check-in on another day must fail.');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'You can only check in on the day of your appointment.', 'Unexpected check-in date error.');
    }
    $db->prepare('UPDATE appointments SET appointment_date=? WHERE appointment_id=?')
        ->execute([date('Y-m-d'), $appointmentIds[0]]);
    $first = $queue->checkIn($appointmentIds[0], $patientIds[0]);
    $second = $queue->checkIn($appointmentIds[1], $patientIds[1]);
    $third = $queue->checkIn($appointmentIds[2], $patientIds[2]);
    try {
        $queue->checkIn($appointmentIds[0], $patientIds[0]);
        throw new RuntimeException('Duplicate check-in must fail.');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'This appointment cannot be checked in.', 'Unexpected duplicate check-in error.');
    }
    check($queue->setEmergency($third, true), 'Waiting patient should become priority.');
    check(!$queue->setEmergency($third, true), 'Already-priority patient should not be updated again.');
    check($queue->positionOf($third)[0] === 0, 'Priority patient should be first.');
    check($queue->callNext($staffId)['queue_id'] == $third, 'Priority patient should be called first.');
    check($queue->markServed($third) === true, 'Served patient should receive a report link.');
    check($queue->markServed($third) === null, 'Already-served patient must not be served again.');
    $st = $db->prepare('SELECT status FROM appointments WHERE appointment_id=?');
    $st->execute([$appointmentIds[2]]);
    check($st->fetchColumn() === 'completed', 'Served appointment should be completed.');
    $st = $db->prepare("SELECT message FROM notifications WHERE queue_id=? AND type='report_link'");
    $st->execute([$third]);
    check(str_contains($st->fetchColumn(), '/staff/patient_report.php?token='), 'Report link should target the existing report page.');
    check($queue->markNoShow($second), 'Waiting patient should be marked no-show.');
    check(!$queue->markNoShow($second), 'No-show must not be updated twice.');
    $status = $db->prepare('SELECT status FROM appointments WHERE appointment_id=?');
    $status->execute([$appointmentIds[1]]);
    check($status->fetchColumn() === 'no_show', 'No-show appointment should match the queue.');
    check($queue->callNext($staffId)['queue_id'] == $first, 'Remaining patient should be called next.');
    echo "Queue service tests passed.\n";
} finally {
    foreach ($patientIds as $patientId) {
        $db->prepare('DELETE FROM notifications WHERE patient_id=?')->execute([$patientId]);
        $db->prepare('DELETE FROM patient_report_links WHERE patient_id=?')->execute([$patientId]);
    }
    foreach ($appointmentIds as $appointmentId) {
        $db->prepare('DELETE FROM queue_entries WHERE appointment_id=?')->execute([$appointmentId]);
        $db->prepare('DELETE FROM appointments WHERE appointment_id=?')->execute([$appointmentId]);
    }
    foreach ($patientIds as $patientId) $db->prepare('DELETE FROM patients WHERE patient_id=?')->execute([$patientId]);
    if ($staffId) $db->prepare('DELETE FROM staff WHERE staff_id=?')->execute([$staffId]);
    if ($serviceId) $db->prepare('DELETE FROM services WHERE service_id=?')->execute([$serviceId]);
}
