<?php

declare(strict_types=1);

require __DIR__ . '/../src/Database.php';
$config = require __DIR__ . '/../config/config.php';

try {
    $db = Database::connect($config['db']);
    $database = $db->query('SELECT DATABASE()')->fetchColumn();
    $expectedTables = [
        'patients',
        'staff',
        'services',
        'appointments',
        'queue_entries',
        'notifications',
        'patient_report_links',
    ];
    $placeholders = implode(',', array_fill(0, count($expectedTables), '?'));
    $query = $db->prepare(
        "SELECT table_name FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name IN ($placeholders)"
    );
    $query->execute($expectedTables);
    $tables = $query->fetchAll(PDO::FETCH_COLUMN);
    $missingTables = array_diff($expectedTables, $tables);

    if ($missingTables !== []) {
        fwrite(STDERR, 'Database schema is incomplete; missing tables: ' . implode(', ', $missingTables) . PHP_EOL);
        exit(1);
    }

    echo "Connected to MySQL database '$database'; all required tables are present." . PHP_EOL;
} catch (PDOException $exception) {
    fwrite(STDERR, 'Database check failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
