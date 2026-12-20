<?php
declare(strict_types=1);

require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/AppointmentCapacity.php';

function connectTestDb(): PDO
{
    $config = require __DIR__ . '/../config/config.php';
    return Database::connect($config['db']);
}

function checkCapacityTest(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

if (($argv[1] ?? '') === 'worker') {
    $db = connectTestDb();
    echo "ready\n";
    fflush(STDOUT);
    fgets(STDIN);
    echo "starting\n";
    fflush(STDOUT);
    try {
        withAppointmentCapacity($db, (int)$argv[2], $argv[3], 0, function () use ($db, $argv): void {
            $db->prepare('INSERT INTO appointments (patient_id, service_id, appointment_date, slot_time) VALUES (?,?,?,?)')
                ->execute([(int)$argv[4], (int)$argv[2], $argv[3], '08:00:00']);
        });
        echo "booked\n";
    } catch (PDOException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'That service is fully booked on this date.') throw $e;
        echo "full\n";
    }
    exit;
}

$db = connectTestDb();
$date = date('Y-m-d', strtotime('+1 day'));
$serviceId = 0;
$patientIds = [];
$workers = [];
try {
    $db->prepare('INSERT INTO services (service_name, daily_capacity) VALUES (?, 2)')
        ->execute(['Capacity test ' . bin2hex(random_bytes(8))]);
    $serviceId = (int)$db->lastInsertId();
    for ($i = 0; $i < 8; $i++) {
        $db->prepare('INSERT INTO patients (full_name, phone, password_hash) VALUES (?, ?, ?)')
            ->execute(['Capacity test', 'T' . bin2hex(random_bytes(7)), 'unused']);
        $patientIds[] = (int)$db->lastInsertId();
    }

    $db->beginTransaction();
    $lock = $db->prepare('SELECT service_id FROM services WHERE service_id=? FOR UPDATE');
    $lock->execute([$serviceId]);
    $lock->fetch();
    foreach ($patientIds as $patientId) {
        $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string)$serviceId, $date, (string)$patientId], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        checkCapacityTest(is_resource($process), 'Could not start booking worker.');
        $workers[] = [$process, $pipes];
    }
    foreach ($workers as [, $pipes]) {
        checkCapacityTest(trim((string)fgets($pipes[1])) === 'ready', 'Booking worker did not start.');
    }
    foreach ($workers as [, $pipes]) {
        fwrite($pipes[0], "go\n");
        fclose($pipes[0]);
    }
    foreach ($workers as [, $pipes]) {
        checkCapacityTest(trim((string)fgets($pipes[1])) === 'starting', 'Booking worker did not start its attempt.');
    }
    usleep(300000);
    $db->commit();

    $results = [];
    foreach ($workers as $index => [$process, $pipes]) {
        $results[] = trim(stream_get_contents($pipes[1]));
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        unset($workers[$index]);
        checkCapacityTest($exitCode === 0, 'Booking worker failed: ' . $error);
    }
    $workers = [];
    checkCapacityTest(count(array_filter($results, fn($result) => $result === 'booked')) === 2, 'Exactly two bookings should succeed.');
    checkCapacityTest(count(array_filter($results, fn($result) => $result === 'full')) === 6, 'Remaining bookings should be rejected as full.');
    $count = $db->prepare("SELECT COUNT(*) FROM appointments WHERE service_id=? AND appointment_date=? AND status<>'cancelled'");
    $count->execute([$serviceId, $date]);
    checkCapacityTest((int)$count->fetchColumn() === 2, 'Bookings exceeded daily capacity.');

    $appointment = $db->prepare('SELECT MIN(appointment_id) FROM appointments WHERE service_id=?');
    $appointment->execute([$serviceId]);
    $appointmentId = (int)$appointment->fetchColumn();
    withAppointmentCapacity($db, $serviceId, $date, $appointmentId, function () use ($db, $appointmentId): void {
        $db->prepare("UPDATE appointments SET reason='updated' WHERE appointment_id=?")->execute([$appointmentId]);
    });
    $db->prepare("UPDATE appointments SET status='cancelled' WHERE appointment_id=?")->execute([$appointmentId]);
    withAppointmentCapacity($db, $serviceId, $date, 0, function () use ($db, $patientIds, $serviceId, $date): void {
        $db->prepare('INSERT INTO appointments (patient_id, service_id, appointment_date, slot_time) VALUES (?,?,?,?)')
            ->execute([$patientIds[7], $serviceId, $date, '09:00:00']);
    });
    $otherDate = date('Y-m-d', strtotime('+2 days'));
    try {
        withAppointmentCapacity($db, $serviceId, $otherDate, 0, function () use ($db, $patientIds, $serviceId, $otherDate): void {
            $db->prepare('INSERT INTO appointments (patient_id, service_id, appointment_date, slot_time) VALUES (?,?,?,?)')
                ->execute([$patientIds[0], $serviceId, $otherDate, '08:00:00']);
            throw new RuntimeException('Simulated save failure.');
        });
        throw new RuntimeException('The save failure should propagate.');
    } catch (RuntimeException $e) {
        checkCapacityTest($e->getMessage() === 'Simulated save failure.', 'Unexpected save failure.');
        checkCapacityTest(!$db->inTransaction(), 'A failed save must roll back.');
    }
    $count->execute([$serviceId, $otherDate]);
    checkCapacityTest((int)$count->fetchColumn() === 0, 'A failed save must not leave an appointment.');
    withAppointmentCapacity($db, $serviceId, $otherDate, 0, function (): void {});
    echo "Appointment capacity tests passed.\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    foreach ($workers as [$process, $pipes]) {
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        proc_terminate($process);
        proc_close($process);
    }
    if ($serviceId) {
        $db->prepare('DELETE FROM appointments WHERE service_id=?')->execute([$serviceId]);
        $db->prepare('DELETE FROM services WHERE service_id=?')->execute([$serviceId]);
    }
    foreach ($patientIds as $patientId) {
        $db->prepare('DELETE FROM patients WHERE patient_id=?')->execute([$patientId]);
    }
}
