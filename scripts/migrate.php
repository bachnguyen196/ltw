<?php
// Gọi từ bộ khởi tạo CLI, không chạy migration qua HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
foreach (['latitude', 'longitude'] as $column) {
    if (
        !query(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='operating_areas' AND COLUMN_NAME=?",
            [$column],
        )->fetchColumn()
    ) {
        query("ALTER TABLE operating_areas ADD $column DECIMAL(10,7) NULL");
    }
}
foreach (
    [
        'HCM01' => [10.776889, 106.700806],
        'HCM02' => [10.8493, 106.7537],
        'HN01' => [21.028511, 105.804817],
    ]
    as $code => $center
) {
    query(
        'UPDATE operating_areas SET latitude=?,longitude=? WHERE area_code=? AND latitude IS NULL AND longitude IS NULL',
        [...$center, $code],
    );
}
$profileType = query(
    "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='drivers' AND COLUMN_NAME='profile_status'",
)->fetchColumn();
if (!str_contains((string) $profileType, 'draft')) {
    query(
        "ALTER TABLE drivers MODIFY profile_status ENUM('draft','pending','approved','rejected') NOT NULL DEFAULT 'draft'",
    );
}
$decisionType = query(
    "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='driver_reviews' AND COLUMN_NAME='decision'",
)->fetchColumn();
if (!str_contains((string) $decisionType, 'draft')) {
    query(
        "ALTER TABLE driver_reviews MODIFY decision ENUM('draft','approved','rejected','pending') NOT NULL",
    );
}
if (
    !query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='drivers' AND COLUMN_NAME='submitted_at'",
    )->fetchColumn()
) {
    query('ALTER TABLE drivers ADD submitted_at DATETIME NULL');
    query(
        "UPDATE drivers SET submitted_at=COALESCE(approved_at,registered_at) WHERE profile_status<>'draft'",
    );
}
foreach (
    ['driver_reviews' => 'reviewed_by', 'driver_status_history' => 'changed_by']
    as $table => $column
) {
    $info = query(
        'SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',
        [$table, $column],
    )->fetchColumn();
    if ($info === 'NO') {
        query("ALTER TABLE $table MODIFY $column INT UNSIGNED NULL");
    }
    $exists = query(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',
        [$table, 'actor_driver_id'],
    )->fetchColumn();
    if (!$exists) {
        query(
            "ALTER TABLE $table ADD actor_driver_id INT UNSIGNED NULL, ADD CONSTRAINT fk_{$table}_actor FOREIGN KEY(actor_driver_id) REFERENCES drivers(id)",
        );
    }
}
$legacy = query(
    "SELECT v.id vehicle_id,d.* FROM vehicles v JOIN drivers d ON d.id=v.driver_id WHERE v.vehicle_type='bicycle'",
)->fetchAll();
if ($legacy) {
    $admin = query('SELECT id FROM admins ORDER BY id LIMIT 1')->fetchColumn();
    if (!$admin) {
        throw new RuntimeException('Can tai khoan admin de chuyen doi phuong tien cu.');
    }
    db()->beginTransaction();
    try {
        $handled = [];
        foreach ($legacy as $driver) {
            $id = (int) $driver['id'];
            $vehicle = (int) $driver['vehicle_id'];
            query("UPDATE vehicles SET vehicle_type='motorbike' WHERE id=?", [$vehicle]);
            if (!isset($handled[$id])) {
                requestReapproval(
                    $driver,
                    ['role' => 'admin', 'id' => $admin],
                    'Thay đổi danh mục phương tiện; cần kiểm tra biển số, GPLX và đăng ký xe.',
                );
            }
            $handled[$id] = true;
        }
        db()->commit();
        echo 'Da chuyen ' . count($legacy) . " phuong tien cu sang xe may.\n";
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}
$vehicleColumn = query(
    "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vehicles' AND COLUMN_NAME='vehicle_type'",
)->fetchColumn();
if (str_contains((string) $vehicleColumn, 'bicycle')) {
    query("ALTER TABLE vehicles MODIFY vehicle_type ENUM('motorbike','car','truck') NOT NULL");
}

if (
    !query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='drivers' AND COLUMN_NAME='deleted_at'",
    )->fetchColumn()
) {
    query('ALTER TABLE drivers ADD deleted_at DATETIME NULL');
}
query(
    "CREATE TABLE IF NOT EXISTS driver_deletion_history (\n id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,\n driver_id INT UNSIGNED NOT NULL,\n action ENUM('delete','restore') NOT NULL,\n reason VARCHAR(500) NOT NULL,\n admin_id INT UNSIGNED NOT NULL,\n created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n FOREIGN KEY(driver_id) REFERENCES drivers(id),\n FOREIGN KEY(admin_id) REFERENCES admins(id)\n) ENGINE=InnoDB;",
);

query(
    'CREATE TABLE IF NOT EXISTS driver_code_sequence (id TINYINT UNSIGNED PRIMARY KEY,next_number BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB',
);
query(
    "INSERT IGNORE INTO driver_code_sequence(id,next_number) SELECT 1,COALESCE(MAX(CAST(SUBSTRING(driver_code,4) AS UNSIGNED)),0)+1 FROM drivers WHERE driver_code REGEXP '^TX-[0-9]{6}$'",
);
