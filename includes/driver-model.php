<?php
// Nghiệp vụ hồ sơ, xét duyệt và cấp mã người vận chuyển.
function requestReapproval(array $driver, array $actor, string $reason): void
{
    $id = (int) $driver['id'];
    // Bổ sung hồ sơ không được gỡ các quyết định khóa/tạm ngưng/nghỉ của Admin.
    $status = in_array($driver['activity_status'], ['blocked', 'suspended', 'resigned'], true)
        ? $driver['activity_status']
        : 'inactive';
    $admin = $actor['role'] === 'admin' ? $actor['id'] : null;
    $self = $actor['role'] === 'driver' ? $actor['driver_id'] : null;
    query(
        "UPDATE drivers SET profile_status='draft',submitted_at=NULL,activity_status=?,approved_by=NULL,approved_at=NULL WHERE id=?",
        [$status, $id],
    );
    query(
        "INSERT INTO driver_reviews(driver_id,decision,reason,reviewed_by,actor_driver_id) VALUES(?,'draft',?,?,?)",
        [$id, $reason, $admin, $self],
    );
    if ($driver['activity_status'] !== $status) {
        query(
            'INSERT INTO driver_status_history(driver_id,old_status,new_status,reason,changed_by,actor_driver_id) VALUES(?,?,?,?,?,?)',
            [$id, $driver['activity_status'], $status, 'Chờ duyệt lại hồ sơ.', $admin, $self],
        );
    }
}
function profileChecklist(array $driver, array $documents, array $vehicles): array
{
    $personal = [];
    if (
        !query('SELECT id FROM operating_areas WHERE id=? AND is_active=1', [
            $driver['area_id'] ?? 0,
        ])->fetchColumn()
    ) {
        $personal[] = 'Khu vực hoạt động đang sử dụng';
    }
    foreach (
        [
            'full_name' => 'Họ tên',
            'phone' => 'Số điện thoại',
            'date_of_birth' => 'Ngày sinh',
            'address' => 'Địa chỉ',
            'avatar_path' => 'Ảnh đại diện',
        ]
        as $key => $label
    ) {
        if (empty($driver[$key])) {
            $personal[] = $label;
        }
    }
    $steps = [['key' => 'profile', 'title' => 'Thông tin cá nhân', 'missing' => $personal]];
    foreach (
        ['identity' => 'Căn cước công dân', 'license' => 'Giấy phép lái xe']
        as $type => $title
    ) {
        $doc = null;
        foreach ($documents as $item) {
            if ($item['document_type'] === $type) {
                $doc = $item;
            }
        }
        $missing = [];
        if (!$doc) {
            $missing[] = 'Chưa khai báo giấy tờ';
        } else {
            foreach (
                [
                    'document_number' => 'Số giấy tờ',
                    'front_image_path' => 'Ảnh mặt trước',
                    'back_image_path' => 'Ảnh mặt sau',
                    'issued_date' => 'Ngày cấp',
                ]
                as $key => $label
            ) {
                if (empty($doc[$key])) {
                    $missing[] = $label;
                }
            }
            if ($type === 'license' && empty($doc['license_class'])) {
                $missing[] = 'Hạng giấy phép';
            }
            if ($doc['expiry_date'] && $doc['expiry_date'] < date('Y-m-d')) {
                $missing[] = 'Giấy tờ đã hết hạn';
            }
        }
        $steps[] = ['key' => $type, 'title' => $title, 'missing' => $missing];
    }
    $active = array_values(array_filter($vehicles, fn($v) => $v['status'] === 'in_use'));
    $missing = [];
    if (!$active) {
        $missing[] = 'Cần phương tiện đang sử dụng';
    }
    foreach ($active as $v) {
        if (!$v['license_plate']) {
            $missing[] = 'Biển số xe';
        }
        if (!$v['registration_image_path']) {
            $missing[] = 'Ảnh đăng ký xe';
        }
    }
    $steps[] = [
        'key' => 'vehicle',
        'title' => 'Thông tin phương tiện',
        'missing' => array_values(array_unique($missing)),
    ];
    foreach ($steps as &$step) {
        $step['complete'] = count($step['missing']) === 0;
    }
    unset($step);
    $completed = count(array_filter($steps, fn($s) => $s['complete']));
    return [
        'steps' => $steps,
        'completed' => $completed,
        'total' => count($steps),
        'ready' => $completed === count($steps),
    ];
}
// Chỉ cấp mã trong transaction: khóa bộ đếm để hai yêu cầu không nhận cùng mã.
function nextDriverCode(bool $reserve = false): string
{
    if ($reserve && !db()->inTransaction()) {
        throw new LogicException('Cap ma can transaction.');
    }
    $number = (int) query(
        'SELECT next_number FROM driver_code_sequence WHERE id=1' . ($reserve ? ' FOR UPDATE' : ''),
    )->fetchColumn();
    if ($number < 1) {
        throw new RuntimeException('Chua khoi tao bo dem ma tai xe.');
    }
    // Không tái sử dụng mã đang tồn tại, kể cả hồ sơ trong thùng rác.
    while (
        query('SELECT id FROM drivers WHERE driver_code=?', [
            'TX-' . str_pad((string) $number, 6, '0', STR_PAD_LEFT),
        ])->fetchColumn()
    ) {
        $number++;
    }
    if ($reserve) {
        query('UPDATE driver_code_sequence SET next_number=? WHERE id=1', [$number + 1]);
    }
    return 'TX-' . str_pad((string) $number, 6, '0', STR_PAD_LEFT);
}
