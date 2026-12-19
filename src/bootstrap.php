<?php

declare(strict_types=1);

require __DIR__ . '/Database.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/QueueService.php';
require __DIR__ . '/SmsService.php';

$config = require __DIR__ . '/../config/config.php';
$db = Database::connect($config['db']);
define('BASE_URL', rtrim((string)$config['base_url'], '/'));
$queue = new QueueService($db);
$sms = new SmsService($db, $config['sms']);

if (!isset($_SESSION)) {
    session_start();
}