<?php
declare(strict_types=1);

if (getenv('PATIENT_TEST_DB_DISPOSABLE') !== '1' || !getenv('PATIENT_TEST_BASE_URL')) {
    exit("Use a fresh disposable database and set PATIENT_TEST_DB_DISPOSABLE=1 and PATIENT_TEST_BASE_URL.\n");
}

$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../src/Database.php';
$db = Database::connect($config['db']);
$base = rtrim(getenv('PATIENT_TEST_BASE_URL'), '/');

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function client(): CurlHandle
{
    $curl = curl_init();
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => false]);
    return $curl;
}

function request(CurlHandle $curl, string $path, ?array $post = null): string
{
    global $base;
    curl_setopt($curl, CURLOPT_URL, $base . $path);
    curl_setopt($curl, CURLOPT_POST, $post !== null);
    if ($post !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    $body = curl_exec($curl);
    if ($body === false) throw new RuntimeException(curl_error($curl));
    return $body;
}

function token(CurlHandle $curl, string $path): string
{
    $body = request($curl, $path);
    check((bool)preg_match('/name="csrf" value="([^"]+)"/', $body, $matches), "Missing form token at $path");
    return $matches[1];
}

function post(CurlHandle $curl, string $path, array $data, ?string $formPath = null): string
{
    $data['csrf'] = token($curl, $formPath ?? $path);
    return request($curl, $path, $data);
}

$phone = '0' . random_int(100000000, 999999999);
$otherPhone = '0' . random_int(100000000, 999999999);
$patient = client();
$other = client();
$registration = ['full_name' => 'Test Patient', 'phone' => $phone, 'password' => 'secret1'];
$noToken = client();
request($noToken, '/register.php', $registration);
check(curl_getinfo($noToken, CURLINFO_HTTP_CODE) === 419, 'Missing form tokens must be rejected.');
check((int)$db->query('SELECT COUNT(*) FROM patients WHERE phone=' . $db->quote($phone))->fetchColumn() === 0, 'Registration without a form token must be rejected.');
$body = post($patient, '/register.php', array_merge($registration, ['full_name' => str_repeat('x', 101)]));
check(str_contains($body, 'up to 100 characters'), 'Registration must reject an overlong name.');
post($patient, '/register.php', $registration);
check(curl_getinfo($patient, CURLINFO_HTTP_CODE) === 302, 'Registration should succeed.');
$body = post($other, '/register.php', $registration);
check(str_contains($body, 'already registered'), 'Duplicate phone must be rejected.');
post($other, '/register.php', ['full_name' => 'Other Patient', 'phone' => $otherPhone, 'password' => 'secret2']);
check(curl_getinfo($other, CURLINFO_HTTP_CODE) === 302, 'Second registration should succeed.');

$id = (int)$db->query("SELECT patient_id FROM patients WHERE phone=" . $db->quote($phone))->fetchColumn();
$otherId = (int)$db->query("SELECT patient_id FROM patients WHERE phone=" . $db->quote($otherPhone))->fetchColumn();
$db->prepare('INSERT INTO patients (full_name, phone, password_hash) VALUES (?,?,?)')
    ->execute(['Legacy Patient', '233' . substr($phone, 1), password_hash('legacy1', PASSWORD_DEFAULT)]);
$legacy = client();
post($legacy, '/login.php', ['phone' => $phone, 'password' => 'legacy1']);
check(curl_getinfo($legacy, CURLINFO_HTTP_CODE) === 302, 'Login must check all matching legacy phone formats.');
$badLogin = client();
$body = post($badLogin, '/login.php', ['phone' => $phone, 'password' => 'wrong']);
check(str_contains($body, 'Wrong phone number or password'), 'Invalid credentials must be rejected.');

$body = post($patient, '/profile.php', [
    'action' => 'save', 'full_name' => 'Updated Patient', 'phone' => $phone,
    'email' => 'patient@example.test', 'current_password' => 'wrong', 'new_password' => 'secret3',
]);
check(str_contains($body, 'current password'), 'Password changes must require the current password.');
post($patient, '/profile.php', [
    'action' => 'save', 'full_name' => 'Updated Patient', 'phone' => $phone,
    'email' => 'patient@example.test', 'current_password' => 'secret1', 'new_password' => 'secret3',
]);
check(curl_getinfo($patient, CURLINFO_HTTP_CODE) === 302, 'Profile update should succeed.');
$login = client();
post($login, '/login.php', ['phone' => $phone, 'password' => 'secret3']);
check(curl_getinfo($login, CURLINFO_HTTP_CODE) === 302, 'Login should accept the updated password.');

$date = date('Y-m-d', strtotime('+1 day'));
$booking = ['service_id' => 1, 'appointment_date' => $date, 'slot_time' => '08:00:00', 'reason' => 'Visit'];
$body = post($patient, '/book.php', array_merge($booking, ['appointment_date' => $date . 'x']));
check(str_contains($body, 'Pick a date'), 'Booking must reject malformed dates.');
$body = post($patient, '/book.php', array_merge($booking, ['reason' => str_repeat('x', 256)]));
check(str_contains($body, '255 characters'), 'Booking must reject an overlong reason.');
post($patient, '/book.php', $booking);
check(curl_getinfo($patient, CURLINFO_HTTP_CODE) === 302, 'Booking should succeed.');
$appointmentId = (int)$db->query("SELECT appointment_id FROM appointments WHERE patient_id=$id")->fetchColumn();
$body = post($patient, '/book.php', $booking);
check(str_contains($body, 'already have a booking'), 'Duplicate active slot must be rejected.');

$editPath = '/edit-appointment.php?id=' . $appointmentId;
post($patient, $editPath, [
    'appointment_id' => $appointmentId, 'service_id' => 2, 'appointment_date' => $date,
    'slot_time' => '09:00', 'reason' => 'Updated visit',
]);
check(curl_getinfo($patient, CURLINFO_HTTP_CODE) === 302, 'Editing should succeed.');
$appointment = $db->query("SELECT * FROM appointments WHERE appointment_id=$appointmentId")->fetch();
check((int)$appointment['service_id'] === 2 && $appointment['slot_time'] === '09:00:00', 'Edited values must be saved.');
post($other, '/dashboard.php', ['appointment_id' => $appointmentId, 'action' => 'cancel'], '/profile.php');
check(str_contains(request($other, '/dashboard.php'), 'Booked appointment not found'), 'Another patient cannot cancel the appointment.');
post($patient, '/dashboard.php', ['appointment_id' => $appointmentId, 'action' => 'cancel'], '/profile.php');
check(str_contains(request($patient, '/dashboard.php'), 'Appointment cancelled'), 'Cancellation should succeed.');
post($patient, '/dashboard.php', ['appointment_id' => $appointmentId, 'action' => 'cancel'], '/profile.php');
check(str_contains(request($patient, '/dashboard.php'), 'Booked appointment not found'), 'Repeated cancellation must not report success.');
post($patient, '/book.php', array_merge($booking, ['service_id' => 2, 'slot_time' => '09:00:00']));
check(curl_getinfo($patient, CURLINFO_HTTP_CODE) === 302, 'Cancelled slots must be bookable again.');
check((int)$db->query("SELECT COUNT(*) FROM appointments WHERE patient_id=$id AND appointment_date='$date' AND slot_time='09:00:00'")->fetchColumn() === 2, 'Cancelled appointment history must be retained.');

$db->exec('UPDATE services SET daily_capacity=1 WHERE service_id=1');
$fullDate = date('Y-m-d', strtotime('+2 days'));
post($patient, '/book.php', array_merge($booking, ['appointment_date' => $fullDate]));
$body = post($other, '/book.php', array_merge($booking, ['appointment_date' => $fullDate, 'slot_time' => '09:00:00']));
check(str_contains($body, 'fully booked'), 'Bookings must respect daily capacity.');
$otherAppointment = $db->prepare("INSERT INTO appointments (patient_id, service_id, appointment_date, slot_time) VALUES (?,2,?,'10:00:00')");
$otherAppointment->execute([$otherId, $fullDate]);
$otherAppointmentId = (int)$db->lastInsertId();
$body = post($other, '/edit-appointment.php?id=' . $otherAppointmentId, [
    'appointment_id' => $otherAppointmentId, 'service_id' => 1, 'appointment_date' => $fullDate, 'slot_time' => '10:00',
]);
check(str_contains($body, 'fully booked'), 'Edits must respect daily capacity.');

$raceDate = date('Y-m-d', strtotime('+3 days'));
$requests = [];
foreach ([$patient, $other] as $i => $client) {
    $data = array_merge($booking, [
        'appointment_date' => $raceDate,
        'slot_time' => $i ? '09:00:00' : '08:00:00',
        'csrf' => token($client, '/book.php'),
    ]);
    curl_setopt_array($client, [
        CURLOPT_URL => $base . '/book.php',
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
    ]);
    $requests[] = $client;
}
$multi = curl_multi_init();
foreach ($requests as $client) curl_multi_add_handle($multi, $client);
do {
    curl_multi_exec($multi, $running);
    if ($running) curl_multi_select($multi, 1);
} while ($running);
foreach ($requests as $client) curl_multi_remove_handle($multi, $client);
curl_multi_close($multi);
check((int)$db->query("SELECT COUNT(*) FROM appointments WHERE service_id=1 AND appointment_date='$raceDate' AND status<>'cancelled'")->fetchColumn() === 1, 'Concurrent bookings must not exceed capacity.');

$username = 'test_staff_' . $id;
$db->prepare('INSERT INTO staff (full_name, username, password_hash, role) VALUES (?,?,?,?)')
    ->execute(['Test Staff', $username, password_hash('staffpass', PASSWORD_DEFAULT), 'admin']);
$staff = client();
post($staff, '/staff/login.php', ['username' => $username, 'password' => 'staffpass']);
check(curl_getinfo($staff, CURLINFO_HTTP_CODE) === 302, 'Staff login should succeed.');
$staffPath = '/staff/manage.php?section=appointments';
$staffDate = date('Y-m-d', strtotime('+4 days'));
$patientData = array_merge($booking, ['appointment_date' => $staffDate, 'csrf' => token($patient, '/book.php')]);
$staffData = [
    'action' => 'save', 'patient_id' => $otherId, 'service_id' => 1,
    'appointment_date' => $staffDate, 'slot_time' => '09:00', 'csrf' => token($staff, $staffPath),
];
curl_setopt_array($patient, [CURLOPT_URL => $base . '/book.php', CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($patientData)]);
curl_setopt_array($staff, [CURLOPT_URL => $base . $staffPath, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($staffData)]);
$multi = curl_multi_init();
curl_multi_add_handle($multi, $patient);
curl_multi_add_handle($multi, $staff);
do {
    curl_multi_exec($multi, $running);
    if ($running) curl_multi_select($multi, 1);
} while ($running);
curl_multi_remove_handle($multi, $patient);
curl_multi_remove_handle($multi, $staff);
curl_multi_close($multi);
check((int)$db->query("SELECT COUNT(*) FROM appointments WHERE service_id=1 AND appointment_date='$staffDate' AND status<>'cancelled'")->fetchColumn() === 1, 'Staff and patient bookings must share the capacity limit.');
$body = post($staff, $staffPath, [
    'action' => 'save', 'id' => $otherAppointmentId, 'patient_id' => $otherId,
    'service_id' => 1, 'appointment_date' => $fullDate, 'slot_time' => '10:00',
]);
check(str_contains($body, 'fully booked'), 'Staff edits must respect daily capacity.');

post($patient, '/profile.php', ['action' => 'deactivate', 'current_password' => 'secret3']);
check(curl_getinfo($patient, CURLINFO_HTTP_CODE) === 302, 'Deactivation should succeed.');
$body = post(client(), '/login.php', ['phone' => $phone, 'password' => 'secret3']);
check(str_contains($body, 'Wrong phone number or password'), 'Deactivated patients must not be able to log in.');

echo "Patient workflow tests passed.\n";
