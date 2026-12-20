<?php
declare(strict_types=1);

require __DIR__ . '/../src/Database.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$base = rtrim((string)getenv('TEST_BASE_URL'), '/');
$dbName = (string)getenv('TEST_DB_NAME');
check($base !== '' && $dbName !== '' && getenv('TEST_WORKFLOW_ALLOW_WRITES') === '1',
    'Set TEST_BASE_URL, TEST_DB_NAME and TEST_WORKFLOW_ALLOW_WRITES=1 for a disposable test instance.');
$config = require __DIR__ . '/../config/config.php';
$config['db']['name'] = $dbName;
$db = Database::connect($config['db']);
check((int)$db->query('SELECT COUNT(*) FROM appointments')->fetchColumn() === 0,
    'Use a freshly imported, disposable database with no appointments.');

function client(): CurlHandle
{
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
    ]);
    return $curl;
}

function request(CurlHandle $client, string $path, ?array $data = null): array
{
    global $base;
    curl_setopt($client, CURLOPT_URL, $base . $path);
    if ($data === null) {
        curl_setopt($client, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($client, CURLOPT_POST, true);
        curl_setopt($client, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    $body = curl_exec($client);
    check($body !== false, 'HTTP request failed: ' . curl_error($client));
    return [(int)curl_getinfo($client, CURLINFO_RESPONSE_CODE), $body, curl_getinfo($client, CURLINFO_REDIRECT_URL)];
}

function token(CurlHandle $client, string $path): string
{
    [$status, $body] = request($client, $path);
    check($status === 200, "Could not load $path (HTTP $status).");
    check((bool)preg_match('/name="csrf" value="([^"]+)"/', $body, $matches), "No CSRF token on $path.");
    return $matches[1];
}

function post(CurlHandle $client, string $path, array $data): array
{
    return request($client, $path, ['csrf' => token($client, $path)] + $data);
}

function redirected(array $response, string $path): void
{
    check($response[0] === 302 && str_ends_with($response[2], $path), "Expected redirect to $path; got HTTP {$response[0]}.");
}

$password = bin2hex(random_bytes(12));
$phones = ['024' . str_pad((string)random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
           '025' . str_pad((string)random_int(0, 9999999), 7, '0', STR_PAD_LEFT)];
$patients = [client(), client()];
redirected(request(client(), '/book.php'), '/login.php');
[$status] = request(client(), '/register.php', ['csrf' => 'invalid']);
check($status === 419, 'Registration must reject an invalid CSRF token.');
[$status, $body] = post(client(), '/register.php', [
    'full_name' => str_repeat('A', 101), 'phone' => $phones[0], 'password' => $password,
]);
check($status === 200 && str_contains($body, '100 characters'), 'Oversized names must be rejected during registration.');
foreach ($patients as $i => $patient) {
    redirected(post($patient, '/register.php', [
        'full_name' => 'Workflow Patient ' . ($i + 1), 'phone' => $phones[$i], 'password' => $password,
    ]), '/dashboard.php');
}
[$status, $body] = post(client(), '/register.php', [
    'full_name' => 'Duplicate', 'phone' => $phones[0], 'password' => $password,
]);
check($status === 200 && str_contains($body, 'already registered'), 'Duplicate phone registration must be rejected.');

redirected(request($patients[0], '/logout.php'), '/');
[$status, $body] = post($patients[0], '/login.php', ['phone' => $phones[0], 'password' => 'incorrect']);
check($status === 200 && str_contains($body, 'Wrong phone number or password'), 'Invalid patient login must be rejected.');
redirected(post($patients[0], '/login.php', ['phone' => $phones[0], 'password' => $password]), '/dashboard.php');

$serviceId = (int)$db->query('SELECT service_id FROM services WHERE is_active=1 ORDER BY service_id LIMIT 1')->fetchColumn();
check($serviceId > 0, 'An active service is required.');
$avgMinutes = (int)$db->query("SELECT avg_minutes FROM services WHERE service_id=$serviceId")->fetchColumn();
$today = date('Y-m-d');
foreach ($patients as $i => $patient) {
    redirected(post($patient, '/book.php', [
        'service_id' => $serviceId, 'appointment_date' => $today, 'slot_time' => '08:00:00',
    ]), '/dashboard.php');
}
[$status, $body] = post($patients[0], '/book.php', [
    'service_id' => $serviceId, 'appointment_date' => $today, 'slot_time' => '08:00:00',
]);
check($status === 200 && str_contains($body, 'already have a booking'), 'Duplicate patient slots must be rejected.');
redirected(post($patients[0], '/book.php', [
    'service_id' => $serviceId, 'appointment_date' => date('Y-m-d', strtotime('+1 day')), 'slot_time' => '08:30:00',
]), '/dashboard.php');
$rows = $db->query('SELECT a.appointment_id, a.patient_id FROM appointments a ORDER BY a.appointment_id')->fetchAll();
check(count($rows) === 3, 'Expected three booked appointments in the test database.');

redirected(post($patients[0], '/dashboard.php', ['action' => 'checkin', 'appointment_id' => $rows[1]['appointment_id']]), '/dashboard.php');
[, $body] = request($patients[0], '/dashboard.php');
check(str_contains($body, 'Appointment not found.'), 'Patients must not check in another patient.');
redirected(post($patients[0], '/dashboard.php', ['action' => 'checkin', 'appointment_id' => $rows[2]['appointment_id']]), '/dashboard.php');
[, $body] = request($patients[0], '/dashboard.php');
check(str_contains($body, 'only check in on the day'), 'Future appointments must not be checked in.');
foreach ($patients as $i => $patient) {
    redirected(post($patient, '/dashboard.php', ['action' => 'checkin', 'appointment_id' => $rows[$i]['appointment_id']]), '/dashboard.php');
    [, $body] = request($patient, '/dashboard.php');
    check(str_contains($body, 'You are checked in'), 'Patient check-in should succeed.');
}
$entries = $db->query('SELECT queue_id, queue_number, status FROM queue_entries ORDER BY queue_number')->fetchAll();
check(count($entries) === 2 && (int)$entries[0]['queue_number'] === 1 && (int)$entries[1]['queue_number'] === 2,
    'Check-ins should create two sequential queue entries.');
[, $body] = request($patients[1], '/dashboard.php');
check(str_contains($body, "1 ahead, about $avgMinutes min"), 'The second patient should see their queue position and estimated wait.');

$username = 'workflow-' . bin2hex(random_bytes(5));
$db->prepare("INSERT INTO staff (full_name, username, password_hash, role) VALUES (?, ?, ?, 'receptionist')")
    ->execute(['Workflow Staff', $username, password_hash($password, PASSWORD_DEFAULT)]);
$staff = client();
[$status, $body] = post($staff, '/staff/login.php', ['username' => $username, 'password' => 'incorrect']);
check($status === 200 && str_contains($body, 'Wrong username or password'), 'Invalid staff login must be rejected.');
redirected(post($staff, '/staff/login.php', ['username' => $username, 'password' => $password]), '/staff/dashboard.php');
redirected(post($staff, '/staff/dashboard.php', ['action' => 'emergency', 'queue_id' => $entries[1]['queue_id']]), '/staff/dashboard.php');
redirected(post($staff, '/staff/dashboard.php', ['action' => 'call_next']), '/staff/dashboard.php');
$statuses = $db->query('SELECT queue_id, status FROM queue_entries ORDER BY queue_number')->fetchAll();
check($statuses[0]['status'] === 'waiting' && $statuses[1]['status'] === 'called', 'Priority patient should be called first.');
redirected(post($staff, '/staff/dashboard.php', ['action' => 'served', 'queue_id' => $entries[1]['queue_id']]), '/staff/dashboard.php');
redirected(post($staff, '/staff/dashboard.php', ['action' => 'no_show', 'queue_id' => $entries[0]['queue_id']]), '/staff/dashboard.php');
$statuses = $db->query('SELECT q.status AS queue_status, a.status AS appointment_status FROM queue_entries q JOIN appointments a ON a.appointment_id=q.appointment_id ORDER BY q.queue_number')->fetchAll();
check($statuses[0]['queue_status'] === 'no_show' && $statuses[0]['appointment_status'] === 'no_show', 'No-show must update queue and appointment.');
check($statuses[1]['queue_status'] === 'served' && $statuses[1]['appointment_status'] === 'completed', 'Serving must update queue and appointment.');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE delivery_status='queued'")->fetchColumn() >= 5,
    'Booking and queue notifications should be queued by the log driver.');
echo "Patient and staff workflow tests passed.\n";
