<?php
// CLI only. Khởi tạo dữ liệu vận hành ban đầu, không xóa dữ liệu hiện có.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
$count = max(1, min(200, (int) ($argv[1] ?? 40)));
$image = $argv[2] ?? '';
if (!is_file($image)) {
    exit("Can tep hinh tai lieu: php seed-data.php 40 assets/images/document-placeholder.svg\n");
}
$admin = query('SELECT id FROM admins WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();
$areas = query('SELECT id FROM operating_areas WHERE is_active=1')->fetchAll(PDO::FETCH_COLUMN);
if (!$admin || !$areas) {
    exit("Can tai khoan admin va khu vuc hoat dong.\n");
}
$batch = strtoupper(bin2hex(random_bytes(3)));
$name = 'document-placeholder.svg';
if (!is_dir(dirname(__DIR__, 2) . '/storage')) {
    mkdir(dirname(__DIR__, 2) . '/storage', 0700, true);
}
if (!copy($image, dirname(__DIR__, 2) . '/storage/' . $name)) {
    exit("Khong luu duoc anh tai lieu.\n");
}
$surnames = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Võ', 'Đặng', 'Bùi', 'Đỗ'];
$males = [
    'Minh Tuấn',
    'Quốc Bảo',
    'Đức Anh',
    'Hoàng Nam',
    'Thanh Sơn',
    'Gia Huy',
    'Trọng Nhân',
    'Anh Khoa',
    'Văn Long',
    'Hữu Phúc',
];
$females = [
    'Ngọc Anh',
    'Thu Hà',
    'Minh Châu',
    'Thanh Thảo',
    'Bảo Trân',
    'Khánh Linh',
    'Thùy Dương',
    'Mai Chi',
];
$streets = [
    'Nguyễn Văn Linh',
    'Lê Văn Việt',
    'Võ Văn Ngân',
    'Phạm Văn Đồng',
    'Lê Lợi',
    'Nguyễn Trãi',
];
$vehicles = [
    'motorbike' => ['Honda', 'Wave Alpha', 50],
    'car' => ['Suzuki', 'Carry', 500],
    'truck' => ['Isuzu', 'QKR', 1500],
];
$statuses = [
    ['pending', 'inactive'],
    ['approved', 'active'],
    ['approved', 'active'],
    ['approved', 'active'],
    ['approved', 'suspended'],
    ['approved', 'blocked'],
    ['approved', 'resigned'],
    ['rejected', 'inactive'],
];
$summary = ['drivers' => 0, 'documents' => 0, 'vehicles' => 0, 'reviews' => 0, 'history' => 0];
try {
    db()->beginTransaction();
    for ($i = 1; $i <= $count; $i++) {
        $gender = random_int(0, 3) === 0 ? 'female' : 'male';
        $given = $gender === 'female' ? $females : $males;
        $full = $surnames[array_rand($surnames)] . ' ' . $given[array_rand($given)];
        [$profile, $activity] = $statuses[($i - 1) % count($statuses)];
        $type = array_keys($vehicles)[($i - 1) % count($vehicles)];
        [$brand, $model, $capacity] = $vehicles[$type];
        $registered = date('Y-m-d H:i:s', strtotime('-' . random_int(5, 120) . ' days'));
        $reviewed = date('Y-m-d H:i:s', strtotime($registered . ' +1 day'));
        do {
            $phone = '0' . random_int(100000000, 199999999);
        } while (query('SELECT id FROM drivers WHERE phone=?', [$phone])->fetchColumn());
        $reason = $profile === 'rejected' ? 'Ảnh giấy tờ chưa rõ, cần bổ sung.' : null;
        query(
            'INSERT INTO drivers(driver_code,full_name,gender,date_of_birth,phone,email,address,area_id,profile_status,activity_status,registered_at,submitted_at,approved_by,approved_at,rejection_reason) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                nextDriverCode(true),
                $full,
                $gender,
                date(
                    'Y-m-d',
                    strtotime('-' . random_int(22, 50) . ' years -' . random_int(0, 300) . ' days'),
                ),
                $phone,
                "driver.$batch.$i@accounts.invalid",
                random_int(1, 250) . ' ' . $streets[array_rand($streets)],
                $areas[array_rand($areas)],
                $profile,
                $activity,
                $registered,
                $registered,
                $profile === 'pending' ? null : $admin,
                $profile === 'pending' ? null : $reviewed,
                $reason,
            ],
        );
        $id = (int) db()->lastInsertId();
        $summary['drivers']++;
        foreach (['identity', 'license'] as $doc) {
            $expiry = date('Y-m-d', strtotime('+' . random_int(1, 5) . ' years'));
            if ($profile === 'pending' && $i % 3 === 0) {
                $expiry = date('Y-m-d', strtotime('-10 days'));
            } elseif ($profile === 'pending' && $i % 2 === 0) {
                $expiry = date('Y-m-d', strtotime('+15 days'));
            }
            query(
                'INSERT INTO driver_documents(driver_id,document_type,document_number,license_class,issued_date,expiry_date,front_image_path,back_image_path,verification_status,reviewed_by,reviewed_at,review_note) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $id,
                    $doc,
                    ($doc === 'identity' ? 'CC' : 'GPLX') . "-$batch-$i",
                    $doc === 'license'
                        ? ($type === 'motorbike'
                            ? 'A1'
                            : ($type === 'truck'
                                ? 'C'
                                : 'B2'))
                        : null,
                    date('Y-m-d', strtotime('-3 years')),
                    $expiry,
                    $name,
                    $name,
                    $profile,
                    $profile === 'pending' ? null : $admin,
                    $profile === 'pending' ? null : $reviewed,
                    'Đã tiếp nhận tài liệu hồ sơ.',
                ],
            );
            $summary['documents']++;
        }
        $quantity = $i % 7 === 0 ? 2 : 1;
        for ($v = 1; $v <= $quantity; $v++) {
            query(
                'INSERT INTO vehicles(driver_id,vehicle_type,license_plate,brand,model,load_capacity_kg,registration_image_path,status) VALUES(?,?,?,?,?,?,?,?)',
                [
                    $id,
                    $type,
                    "XE-$batch-$i-$v",
                    $brand,
                    $model,
                    $capacity,
                    $name,
                    $v === 1 ? 'in_use' : 'maintenance',
                ],
            );
            $summary['vehicles']++;
        }
        query(
            "INSERT INTO driver_reviews(driver_id,decision,reason,reviewed_by,reviewed_at) VALUES(?,'pending',?,?,?)",
            [$id, 'Tiếp nhận hồ sơ.', $admin, $registered],
        );
        $summary['reviews']++;
        if ($profile !== 'pending') {
            query(
                'INSERT INTO driver_reviews(driver_id,decision,reason,reviewed_by,reviewed_at) VALUES(?,?,?,?,?)',
                [$id, $profile, $reason ?? 'Hoàn tất kiểm tra hồ sơ.', $admin, $reviewed],
            );
            $summary['reviews']++;
        }
        if ($activity !== 'inactive') {
            query(
                "INSERT INTO driver_status_history(driver_id,old_status,new_status,reason,changed_by,changed_at) VALUES(?,'inactive','active',?,?,?)",
                [$id, 'Bắt đầu hợp tác.', $admin, $reviewed],
            );
            $summary['history']++;
            if ($activity !== 'active') {
                query(
                    "INSERT INTO driver_status_history(driver_id,old_status,new_status,reason,changed_by,changed_at) VALUES(?,'active',?,?,?,?)",
                    [
                        $id,
                        $activity,
                        'Thay đổi tình trạng hợp tác.',
                        $admin,
                        date('Y-m-d H:i:s', strtotime($reviewed . ' +1 day')),
                    ],
                );
                $summary['history']++;
            }
        }
    }
    db()->commit();
    echo json_encode(
        ['batch' => $batch, 'inserted' => $summary, 'note' => 'Du lieu khoi tao.'],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE,
    ) . PHP_EOL;
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    throw $e;
}
