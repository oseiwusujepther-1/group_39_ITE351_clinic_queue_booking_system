<?php
declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = getenv('LOGOUT_TEST_DB_NAME');
if (!$database) {
    throw new RuntimeException('Set LOGOUT_TEST_DB_NAME to a dedicated database initialized with sql/schema.sql.');
}
putenv('DB_NAME=' . $database);
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../src/Database.php';
$db = Database::connect($config['db']);

$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
check($listener !== false, "Cannot reserve a test port: $error");
$port = (int)substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
fclose($listener);
$baseUrl = "http://127.0.0.1:$port";
putenv('BASE_URL=' . $baseUrl);
$sessionDir = sys_get_temp_dir() . '/clinic-logout-' . bin2hex(random_bytes(8));
check(mkdir($sessionDir, 0700), 'Could not create a temporary session directory.');
$server = null;
$patientId = null;
$staffId = null;

try {
    $suffix = bin2hex(random_bytes(5));
    $phone = '09' . random_int(100000000, 999999999);
    $username = 'logout_' . $suffix;
    $password = bin2hex(random_bytes(16));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $db->prepare('INSERT INTO patients (full_name, phone, password_hash) VALUES (?, ?, ?)')
        ->execute(['Logout Test Patient', $phone, $hash]);
    $patientId = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO staff (full_name, username, password_hash, role) VALUES (?, ?, ?, ?)')
        ->execute(['Logout Test Staff', $username, $hash, 'admin']);
    $staffId = (int)$db->lastInsertId();

    $server = proc_open(
        [PHP_BINARY, '-d', 'session.save_path=' . $sessionDir, '-S', "127.0.0.1:$port", '-t', __DIR__ . '/../public'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes
    );
    check(is_resource($server), 'Could not start the PHP test server.');
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $socket = @fsockopen('127.0.0.1', $port);
        if ($socket) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    check($ready, 'PHP test server did not start.');

    $request = static function (string $path, string &$cookie, ?array $post = null) use ($baseUrl): array {
        $headers = [];
        $curl = curl_init($baseUrl . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $cookie === '' ? [] : ['Cookie: ' . $cookie],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                $headers[] = trim($line);
                return strlen($line);
            },
        ]);
        if ($post !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = curl_exec($curl);
        check($body !== false, 'HTTP request failed: ' . curl_error($curl));
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        foreach ($headers as $header) {
            if (preg_match('/^Set-Cookie:\s*(PHPSESSID=([^;]*))/i', $header, $match)) {
                $cookie = $match[2] === '' || $match[2] === 'deleted' ? '' : $match[1];
            }
        }
        return [$status, $headers, $body];
    };

    foreach ([
        ['patient', '/login.php', ['phone' => $phone, 'password' => $password], '/dashboard.php',
            ['/dashboard.php', '/book.php', '/edit-appointment.php', '/profile.php', '/passport-photo.php', '/patient-photo.php']],
        ['staff', '/staff/login.php', ['username' => $username, 'password' => $password], '/staff/dashboard.php',
            ['/staff/dashboard.php', '/staff/manage.php', '/staff/daily_report.php', '/staff/patient_report.php']],
    ] as [$role, $login, $credentials, $dashboard, $protectedPages]) {
        $cookie = '';
        [$status, , $body] = $request($login, $cookie);
        check($status === 200 && preg_match('/name="csrf" value="([^"]+)"/', $body, $match) === 1, "$role login form failed.");
        [$status, $headers] = $request($login, $cookie, ['csrf' => $match[1]] + $credentials);
        check($status === 302 && in_array('Location: ' . $baseUrl . $dashboard, $headers, true), "$role login failed.");
        [$status, , $body] = $request($dashboard, $cookie);
        check($status === 200 && preg_match('/name="csrf" value="([^"]+)"/', $body, $match) === 1,
            "$role dashboard was not accessible after login.");
        $logoutToken = $match[1];
        $oldCookie = $cookie;

        [$status, $headers] = $request('/logout.php', $cookie);
        check($status === 405 && in_array('Allow: POST', $headers, true), "$role logout accepted a GET request.");
        [$status] = $request('/logout.php', $cookie, []);
        check($status === 419, "$role logout accepted a missing CSRF token.");
        [$status] = $request('/logout.php', $cookie, ['csrf' => 'invalid']);
        check($status === 419, "$role logout accepted an invalid CSRF token.");
        [$status] = $request($dashboard, $cookie);
        check($status === 200, "$role was logged out by a rejected request.");
        [$status, $headers] = $request('/logout.php', $cookie, ['csrf' => $logoutToken]);
        check($status === 302 && in_array('Location: ' . $baseUrl . '/', $headers, true), "$role logout failed.");
        check($cookie !== '' && $cookie !== $oldCookie, "$role logout did not replace the session cookie.");
        [$status, , $body] = $request('/', $cookie);
        check($status === 200 && str_contains($body, 'You have been logged out.'), "$role logout confirmation was not displayed.");

        foreach ([$cookie, $oldCookie] as $sessionCookie) {
            foreach ($protectedPages as $page) {
                [$status, $headers] = $request($page, $sessionCookie);
                check($status === 302 && in_array('Location: ' . $baseUrl . $login, $headers, true),
                    "$role can access $page after logout.");
            }
        }

        [$status, , $body] = $request($login, $cookie);
        check($status === 200 && preg_match('/name="csrf" value="([^"]+)"/', $body, $match) === 1, "$role login form failed after logout.");
        [$status, $headers] = $request($login, $cookie, ['csrf' => $match[1]] + $credentials);
        check($status === 302 && in_array('Location: ' . $baseUrl . $dashboard, $headers, true), "$role could not log in again.");
    }
    $anonymousCookie = '';
    [$status] = $request('/logout.php', $anonymousCookie, []);
    check($status === 419, 'Logout accepted a missing CSRF token in a new session.');
    echo "Logout tests passed.\n";
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($staffId !== null) $db->prepare('DELETE FROM staff WHERE staff_id=?')->execute([$staffId]);
    if ($patientId !== null) $db->prepare('DELETE FROM patients WHERE patient_id=?')->execute([$patientId]);
    foreach (glob($sessionDir . '/*') as $file) unlink($file);
    rmdir($sessionDir);
}
