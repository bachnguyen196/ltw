<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
try {
    if (PHP_VERSION_ID < 80100) {
        throw new RuntimeException('Can PHP 8.1 tro len.');
    }
    foreach (['pdo_mysql', 'mbstring', 'fileinfo'] as $ext) {
        if (!extension_loaded($ext)) {
            throw new RuntimeException("Thieu PHP extension: $ext");
        }
    }
    $config = require dirname(__DIR__, 2) . '/config.php';
    if (!preg_match('/dbname=([a-zA-Z0-9_]+)/', $config['dsn'], $m)) {
        throw new RuntimeException('DB_DSN can co dbname hop le.');
    }
    $database = $m[1];
    $serverDsn = preg_replace('/dbname=[^;]+;?/', '', $config['dsn']);
    $server = new PDO($serverDsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $server->exec(
        str_replace(
            'aha_drivers',
            '`' . $database . '`',
            file_get_contents(dirname(__DIR__, 2) . '/database.sql'),
        ),
    );
    require __DIR__ . '/restore.php';
    require __DIR__ . '/migrate.php';
    $runtime = dirname(__DIR__, 2) . '/.runtime';
    if (!is_dir($runtime)) {
        mkdir($runtime, 0700, true);
    }
    $admin = query('SELECT * FROM admins WHERE username=?', ['admin'])->fetch();
    if (!$admin) {
        $password = getenv('APP_INITIAL_ADMIN_PASSWORD') ?: 'admin123';
        query('INSERT INTO admins(username,password_hash,full_name) VALUES(?,?,?)', [
            'admin',
            password_hash($password, PASSWORD_DEFAULT),
            'Quản trị viên',
        ]);
        file_put_contents(
            $runtime . '/login.txt',
            "Tai khoan: admin\nMat khau: $password\nDoi mat khau trong website neu can.\n",
        );
        echo "Da tao tai khoan admin.\n";
    } elseif (!is_file($runtime . '/login.txt')) {
        $old = sys_get_temp_dir() . '/aha-local-admin.txt';
        if (
            is_file($old) &&
            password_verify(trim(file_get_contents($old)), $admin['password_hash'])
        ) {
            file_put_contents(
                $runtime . '/login.txt',
                "Tai khoan: admin\nMat khau: " . trim(file_get_contents($old)) . "\n",
            );
        }
    }
    if ((int) query('SELECT COUNT(*) FROM drivers')->fetchColumn() === 0) {
        $argv = [
            __DIR__ . '/seed-data.php',
            '40',
            dirname(__DIR__, 2) . '/assets/images/document-placeholder.svg',
        ];
        require __DIR__ . '/seed-data.php';
    } else {
        echo "Da co du lieu tai xe. Giu nguyen du lieu hien tai.\n";
    }
    echo 'Tai xe: ' . query('SELECT COUNT(*) FROM drivers')->fetchColumn() . PHP_EOL;
    $initialDriver = query(
        "SELECT id FROM drivers WHERE driver_code LIKE 'TX-%' ORDER BY id LIMIT 1",
    )->fetchColumn();
    if (
        $initialDriver &&
        !query('SELECT id FROM driver_accounts WHERE driver_id=?', [
            $initialDriver,
        ])->fetchColumn() &&
        !query("SELECT id FROM driver_accounts WHERE username='taixe'")->fetchColumn()
    ) {
        $initialPassword = getenv('APP_INITIAL_DRIVER_PASSWORD') ?: 'taixe123';
        query('INSERT INTO driver_accounts(driver_id,username,password_hash) VALUES(?,?,?)', [
            $initialDriver,
            'taixe',
            password_hash($initialPassword, PASSWORD_DEFAULT),
        ]);
        file_put_contents(
            $runtime . '/driver-login.txt',
            "Vai tro: Tai xe\nTai khoan: taixe\nMat khau: $initialPassword\n",
        );
        echo "Da tao tai khoan tai xe. Xem .runtime/driver-login.txt\n";
    }
    echo "Cau hinh va CSDL san sang.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Khoi tao that bai: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
