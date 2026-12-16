<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Bangkok');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
// Dùng chung một kết nối PDO trong mỗi yêu cầu.
function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $config = require dirname(__DIR__) . '/config.php';
        $pdo = new PDO($config['dsn'], $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}
// Truyền giá trị riêng qua tham số, không ghép trực tiếp vào SQL.
function query(string $sql, array $parameters = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}
// Đọc lại tài khoản từ CSDL để phát hiện tài khoản bị khóa hoặc hồ sơ bị xóa.
function actor(): ?array
{
    if (($_SESSION['role'] ?? 'admin') === 'driver' && !empty($_SESSION['driver_account_id'])) {
        $user = query(
            'SELECT a.id,a.username,a.driver_id,d.full_name FROM driver_accounts a JOIN drivers d ON d.id=a.driver_id WHERE a.id=? AND a.is_active=1 AND d.deleted_at IS NULL',
            [$_SESSION['driver_account_id']],
        )->fetch();
        return $user ? ['role' => 'driver', ...$user] : null;
    }
    if (!empty($_SESSION['admin_id'])) {
        $user = query('SELECT id,username,full_name FROM admins WHERE id=? AND is_active=1', [
            $_SESSION['admin_id'],
        ])->fetch();
        return $user ? ['role' => 'admin', ...$user] : null;
    }
    return null;
}
function requireOwner(array $actor, int $driverId): void
{
    if ($actor['role'] === 'driver' && (int) $actor['driver_id'] !== $driverId) {
        fail('Bạn chỉ được truy cập hồ sơ của mình.', 403);
    }
}
function fail(string $message, int $status = 422): never
{
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit();
}

require_once __DIR__ . '/fields.php';
require_once __DIR__ . '/driver-model.php';
