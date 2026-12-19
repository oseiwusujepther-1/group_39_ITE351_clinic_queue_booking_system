<?php

declare(strict_types=1);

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
        'driver' => getenv('SMS_DRIVER') ?: 'somame',
        'api_key' => getenv('SOMAME_API_KEY') ?: '',
        'sender_id' => getenv('SOMAME_SENDER_ID') ?: 'Clinic',
        'endpoint' => getenv('SOMAME_SMS_ENDPOINT') ?: 'https://smsapi.somame.net/v1/sms/send',
        'timeout' => (int)(getenv('SOMAME_TIMEOUT') ?: 15),
    ],
];