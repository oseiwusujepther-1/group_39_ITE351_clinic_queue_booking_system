<?php

declare(strict_types=1);

$smsDriver = strtolower(getenv('SMS_DRIVER') ?: 'arkesel');
$smsApiKey = $smsDriver === 'somame'
    ? (getenv('SOMAME_API_KEY') ?: '')
    : ($smsDriver === 'arkesel'
        ? (getenv('ARKESEL_API_KEY') ?: '')
        : '');
$smsSenderId = $smsDriver === 'somame'
    ? (getenv('SOMAME_SENDER_ID') ?: 'Clinic')
    : ($smsDriver === 'arkesel'
        ? (getenv('ARKESEL_SENDER_ID') ?: 'Clinic')
        : 'Clinic');
$smsEndpoint = $smsDriver === 'somame'
    ? (getenv('SOMAME_SMS_ENDPOINT') ?: 'https://smsapi.somame.net/v1/sms/send')
    : ($smsDriver === 'arkesel'
        ? (getenv('ARKESEL_SMS_ENDPOINT') ?: 'https://sms.arkesel.com/api/v2/sms/send')
        : '');

return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'clinic_queue',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
        'charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
    ],
    'base_url' => getenv('BASE_URL') ?: 'http://localhost',
    'sms' => [
        'driver' => $smsDriver,
        'api_key' => $smsApiKey,
        'sender_id' => $smsSenderId,
        'endpoint' => $smsEndpoint,
        'timeout' => (int)(getenv('SMS_TIMEOUT')
            ?: getenv('SOMAME_TIMEOUT')
            ?: 15),
    ],
];