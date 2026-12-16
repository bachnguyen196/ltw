<?php
// Nhập dữ liệu ban đầu từ bản mang đi. Không thay thế dữ liệu đã có.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
$dataFile = __DIR__ . '/data.json';
if (
    is_file($dataFile) &&
    (int) query('SELECT COUNT(*) FROM drivers')->fetchColumn() === 0 &&
    (int) query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0
) {
    $snapshot = json_decode(file_get_contents($dataFile), true, 512, JSON_THROW_ON_ERROR);
    $tables = [
        'admins',
        'operating_areas',
        'drivers',
        'driver_documents',
        'vehicles',
        'driver_reviews',
        'driver_status_history',
        'driver_accounts',
        'driver_deletion_history',
        'driver_code_sequence',
    ];
    db()->beginTransaction();
    try {
        query('DELETE FROM driver_code_sequence');
        query('DELETE FROM operating_areas');
        foreach ($tables as $table) {
            foreach ($snapshot['tables'][$table] as $row) {
                $columns = array_keys($row);
                foreach ($columns as $column) {
                    if (!preg_match('/^[a-z_]+$/', $column)) {
                        throw new RuntimeException('Cot khong hop le.');
                    }
                }
                query(
                    'INSERT INTO `' .
                        $table .
                        '` (`' .
                        implode('`,`', $columns) .
                        '`) VALUES(' .
                        implode(',', array_fill(0, count($columns), '?')) .
                        ')',
                    array_values($row),
                );
            }
        }
        db()->commit();
        echo "Da nhap du lieu mang sang may moi.\n";
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}
