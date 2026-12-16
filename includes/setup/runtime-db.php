<?php
// Chỉ dùng từ bộ khởi động để đặt mật khẩu cho MySQL riêng ở lần đầu.
if (PHP_SAPI !== 'cli' || !getenv('APP_PORTABLE_DB_PORT')) {
    http_response_code(404);
    exit(1);
}
try {
    $config = require dirname(__DIR__, 2) . '/config.php';
    $dsn = preg_replace('/dbname=[^;]+;?/', '', $config['dsn']);
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    try {
        $connection = new PDO($dsn, 'root', $config['password'], $options);
    } catch (PDOException $error) {
        $connection = new PDO($dsn, 'root', '', $options);
        $connection->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY " . $connection->quote($config['password']));
    }
    echo "Ket noi MySQL rieng thanh cong.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Khong ket noi duoc MySQL rieng: " . $error->getMessage() . "\n");
    exit(1);
}
