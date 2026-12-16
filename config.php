<?php
declare(strict_types=1);
// Có thể đặt biến môi trường hoặc sửa các giá trị mặc định bên dưới.
$config = [
    'dsn' =>
        getenv('DB_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=aha_drivers;charset=utf8mb4',
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') ?: '',
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace($config, require $local);
}
// Bộ khởi động portable chỉ truyền cấu hình cho tiến trình đang chạy.
$portablePort = getenv('APP_PORTABLE_DB_PORT');
if ($portablePort && ctype_digit($portablePort)) {
    $config = [
        'dsn' => "mysql:host=127.0.0.1;port=$portablePort;dbname=aha_drivers;charset=utf8mb4",
        'username' => 'root',
        'password' => getenv('APP_PORTABLE_DB_PASSWORD') ?: '',
    ];
}
return $config;
