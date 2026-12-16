<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode([
    'app' => 'aha-drivers',
    'instance' => hash('sha256', strtolower(str_replace('\\', '/', __DIR__))),
    'database_mode' => getenv('APP_PORTABLE_DB_PORT') ? 'portable' : 'configured',
    'database_port' => (int) (getenv('APP_PORTABLE_DB_PORT') ?: 0),
]);
