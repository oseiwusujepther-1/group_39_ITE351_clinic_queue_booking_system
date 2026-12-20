<?php

declare(strict_types=1);

require __DIR__ . '/Database.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/Queueservice.php';
require __DIR__ . '/AppointmentCapacity.php';
require __DIR__ . '/SmsService.php';

$config = require __DIR__ . '/../config/config.php';
$db = Database::connect($config['db']);
define('BASE_URL', rtrim((string)$config['base_url'], '/'));
$sms = new SmsService($db, $config['sms']);
$queue = new QueueService($db, $sms, BASE_URL);

if (!isset($_SESSION)) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'samesite' => 'Lax',
    ]);
    session_start();
}