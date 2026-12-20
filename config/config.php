<?php

declare(strict_types=1);

$localSettingsPath = __DIR__ . '/config.local.php';
$localSettings = is_file($localSettingsPath) ? require $localSettingsPath : [];
if (!is_array($localSettings)) {
    throw new UnexpectedValueException('The local configuration file must return an array.');
}

$setting = static function (string $name, string $default = '') use ($localSettings): string {
    $environmentValue = getenv($name);
    if ($environmentValue !== false && $environmentValue !== '') {
        return $environmentValue;
    }

    $localValue = $localSettings[$name] ?? null;
    return is_scalar($localValue) ? (string)$localValue : $default;
};

$smsDriver = strtolower($setting('SMS_DRIVER', 'arkesel'));
$smsApiKey = $smsDriver === 'somame'
    ? $setting('SOMAME_API_KEY')
    : ($smsDriver === 'arkesel'
        ? $setting('ARKESEL_API_KEY')
        : '');
$smsSenderId = $smsDriver === 'somame'
    ? $setting('SOMAME_SENDER_ID', 'Clinic')
    : ($smsDriver === 'arkesel'
        ? $setting('ARKESEL_SENDER_ID', 'Clinic')
        : 'Clinic');
$smsEndpoint = $smsDriver === 'somame'
    ? $setting('SOMAME_SMS_ENDPOINT', 'https://smsapi.somame.net/v1/sms/send')
    : ($smsDriver === 'arkesel'
        ? $setting('ARKESEL_SMS_ENDPOINT', 'https://sms.arkesel.com/api/v2/sms/send')
        : '');

return [
    'db' => [
        'host' => $setting('DB_HOST', '127.0.0.1'),
        'port' => $setting('DB_PORT', '3306'),
        'name' => $setting('DB_NAME', 'clinic_queue'),
        'user' => $setting('DB_USER', 'root'),
        'pass' => $setting('DB_PASS'),
        'charset' => $setting('DB_CHARSET', 'utf8mb4'),
    ],
    'base_url' => $setting('BASE_URL', 'http://localhost'),
    'demo_mode' => filter_var($setting('DEMO_MODE', 'false'), FILTER_VALIDATE_BOOLEAN),
    'sms' => [
        'driver' => $smsDriver,
        'api_key' => $smsApiKey,
        'sender_id' => $smsSenderId,
        'endpoint' => $smsEndpoint,
        'timeout' => (int)($setting('SMS_TIMEOUT')
            ?: $setting('SOMAME_TIMEOUT')
            ?: 15),
    ],
];