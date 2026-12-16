<?php
require_once __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// action trên URL xác định chức năng; dữ liệu form được nhận qua POST.
$action = $_GET['action'] ?? '';
$isPostRequest = $_SERVER['REQUEST_METHOD'] === 'POST';
$requestData = $_POST;
try {
    if ($isPostRequest && !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        fail('Phiên hết hạn. Vui lòng tải lại trang.', 419);
    }
    if ($action === 'public-areas') {
        if ($isPostRequest) {
            fail('Phương thức không hợp lệ.', 405);
        }
        echo json_encode(
            [
                'success' => true,
                'data' => query(
                    'SELECT id,area_code,area_name,description,latitude,longitude FROM operating_areas WHERE is_active=1 ORDER BY area_name',
                )->fetchAll(),
            ],
            JSON_UNESCAPED_UNICODE,
        );
        exit();
    }
    if ($action === 'register') {
        if (!$isPostRequest) {
            fail('Phương thức không hợp lệ.', 405);
        }
        if (actor()) {
            fail('Vui lòng đăng xuất trước khi đăng ký tài khoản mới.', 409);
        }
        if (($_SESSION['register_next'] ?? 0) > time()) {
            fail('Vui lòng thử lại sau vài giây.', 429);
        }
        $_SESSION['register_next'] = time() + 3;
        if (!empty($requestData['website'])) {
            throw new InvalidArgumentException('Không xử lý được yêu cầu đăng ký.');
        }
        $name = required($requestData, 'full_name', 100);
        $phone = required($requestData, 'phone', 20);
        if (!preg_match('/^0[0-9]{9}$/', $phone)) {
            throw new InvalidArgumentException('Số điện thoại cần 10 chữ số, bắt đầu bằng 0.');
        }
        $password = (string) ($requestData['password'] ?? '');
        if (strlen($password) < 10 || strlen($password) > 72) {
            throw new InvalidArgumentException('Mật khẩu cần từ 10 đến 72 byte.');
        }
        if (!hash_equals($password, (string) ($requestData['confirm_password'] ?? ''))) {
            throw new InvalidArgumentException('Xác nhận mật khẩu chưa khớp.');
        }
        $area = areaId($requestData['area_id'] ?? null);
        if (!query('SELECT id FROM operating_areas WHERE id=? AND is_active=1', [$area])->fetch()) {
            throw new InvalidArgumentException('Chọn khu vực đang hoạt động.');
        }
        db()->beginTransaction();
        query(
            "INSERT INTO drivers(driver_code,full_name,phone,area_id,profile_status,activity_status) VALUES(?,?,?,?,'draft','inactive')",
            [nextDriverCode(true), $name, $phone, $area],
        );
        $driverId = (int) db()->lastInsertId();
        query('INSERT INTO driver_accounts(driver_id,username,password_hash) VALUES(?,?,?)', [
            $driverId,
            $phone,
            password_hash($password, PASSWORD_DEFAULT),
        ]);
        $accountId = (int) db()->lastInsertId();
        query(
            "INSERT INTO driver_reviews(driver_id,decision,reason,actor_driver_id) VALUES(?,'draft','Tài xế tự đăng ký tài khoản và bắt đầu hoàn thiện hồ sơ.',?)",
            [$driverId, $driverId],
        );
        db()->commit();
        session_regenerate_id(true);
        unset($_SESSION['admin_id'], $_SESSION['admin_name']);
        $_SESSION['role'] = 'driver';
        $_SESSION['driver_account_id'] = $accountId;
        echo json_encode(
            ['success' => true, 'data' => ['role' => 'driver', 'driver_id' => $driverId]],
            JSON_UNESCAPED_UNICODE,
        );
        exit();
    }
    if ($action === 'login') {
        if (!$isPostRequest) {
            fail('Phương thức không hợp lệ.', 405);
        }
        if (($_SESSION['login_next'] ?? 0) > time()) {
            fail('Vui lòng thử lại sau vài giây.', 429);
        }
        $_SESSION['login_next'] = time() + 2;
        $role = choice(['role' => $requestData['role'] ?? 'admin'], 'role', ['admin', 'driver']);
        $table = $role === 'admin' ? 'admins' : 'driver_accounts';
        $user = query("SELECT * FROM $table WHERE username=? AND is_active=1", [
            required($requestData, 'username', 50),
        ])->fetch();
        if (
            $user &&
            $role === 'driver' &&
            query('SELECT deleted_at FROM drivers WHERE id=?', [$user['driver_id']])->fetchColumn()
        ) {
            $user = false;
        }
        if (!$user || !password_verify($requestData['password'] ?? '', $user['password_hash'])) {
            fail('Tên đăng nhập hoặc mật khẩu chưa đúng.', 401);
        }
        session_regenerate_id(true);
        unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['driver_account_id']);
        $_SESSION['role'] = $role;
        if ($role === 'admin') {
            $_SESSION['admin_id'] = $user['id'];
            $_SESSION['admin_name'] = $user['full_name'];
        } else {
            $_SESSION['driver_account_id'] = $user['id'];
        }
        echo json_encode(['success' => true, 'data' => ['role' => $role]]);
        exit();
    }
    // Các chức năng bên dưới yêu cầu tài khoản đang đăng nhập.
    $actor = actor();
    if (!$actor) {
        fail('Vui lòng đăng nhập bằng tài khoản đang hoạt động.', 401);
    }
    $isDriver = $actor['role'] === 'driver';
    $adminId = $isDriver ? null : (int) $actor['id'];
    if (
        $isDriver &&
        !in_array(
            $action,
            [
                'account',
                'logout',
                'password',
                'areas',
                'detail',
                'driver-save',
                'document-save',
                'vehicle-save',
                'submit-profile',
            ],
            true,
        )
    ) {
        fail('Bạn không có quyền thực hiện chức năng này.', 403);
    }
    $writes = [
        'driver-delete',
        'driver-restore',
        'logout',
        'driver-save',
        'document-save',
        'vehicle-save',
        'review',
        'status',
        'area-save',
        'password',
        'driver-account-save',
        'submit-profile',
    ];
    if (in_array($action, $writes, true) && !$isPostRequest) {
        fail('Phương thức không hợp lệ.', 405);
    }
    if (
        in_array(
            $action,
            [
                'driver-account-save',
                'driver-save',
                'document-save',
                'vehicle-save',
                'submit-profile',
                'review',
                'status',
            ],
            true,
        )
    ) {
        $targetId = (int) ($requestData['driver_id'] ?? ($requestData['id'] ?? 0));
        if (
            $targetId &&
            query('SELECT deleted_at FROM drivers WHERE id=?', [$targetId])->fetchColumn()
        ) {
            fail('Tài xế đã bị xóa. Hãy khôi phục trước khi cập nhật.', 409);
        }
    }
    $result = [];
    switch ($action) {
        // Xóa mềm và khôi phục hồ sơ, chỉ dành cho Admin.
        case 'driver-delete':
        case 'driver-restore':
            $id = (int) ($requestData['driver_id'] ?? 0);
            $reason = required($requestData, 'reason', 500);
            db()->beginTransaction();
            $driver = query('SELECT * FROM drivers WHERE id=? FOR UPDATE', [$id])->fetch();
            if (!$driver) {
                throw new InvalidArgumentException('Không tìm thấy tài xế.');
            }
            $deleting = $action === 'driver-delete';
            if ($deleting && $driver['deleted_at']) {
                throw new InvalidArgumentException('Tài xế đã nằm trong thùng rác.');
            }
            if (!$deleting && !$driver['deleted_at']) {
                throw new InvalidArgumentException('Tài xế chưa bị xóa.');
            }
            if (($requestData['confirm_code'] ?? '') !== $driver['driver_code']) {
                throw new InvalidArgumentException('Nhập đúng mã tài xế để xác nhận.');
            }
            if ($deleting) {
                query('UPDATE drivers SET deleted_at=NOW() WHERE id=?', [$id]);
            } else {
                // Khôi phục hồ sơ nhưng không tự kích hoạt hợp tác hoặc quyền đăng nhập.
                query(
                    "UPDATE drivers SET deleted_at=NULL,activity_status=IF(activity_status='active','inactive',activity_status) WHERE id=?",
                    [$id],
                );
                query('UPDATE driver_accounts SET is_active=0 WHERE driver_id=?', [$id]);
                if ($driver['activity_status'] === 'active') {
                    query(
                        "INSERT INTO driver_status_history(driver_id,old_status,new_status,reason,changed_by) VALUES(?,'active','inactive',?,?)",
                        [
                            $id,
                            'Khôi phục hồ sơ: chờ Admin kiểm tra trước khi kích hoạt lại.',
                            $adminId,
                        ],
                    );
                }
            }
            query(
                'INSERT INTO driver_deletion_history(driver_id,action,reason,admin_id) VALUES(?,?,?,?)',
                [$id, $deleting ? 'delete' : 'restore', $reason, $adminId],
            );
            db()->commit();
            $result = ['id' => $id];
            break;
        // Xem trước mã. Mã chính thức chỉ được cấp trong lúc lưu.
        case 'next-driver-code':
            $result = ['driver_code' => nextDriverCode()];
            break;
        case 'account':
            $result = [
                'username' => $actor['username'],
                'full_name' => $actor['full_name'],
                'role' => $actor['role'],
            ];
            if ($isDriver) {
                $result['driver_id'] = $actor['driver_id'];
            }
            break;
        // Cấp hoặc cập nhật tài khoản đăng nhập của người vận chuyển.
        case 'driver-account-save':
            $driverId = (int) ($requestData['driver_id'] ?? 0);
            if (!query('SELECT id FROM drivers WHERE id=?', [$driverId])->fetch()) {
                fail('Không tìm thấy tài xế.', 404);
            }
            $username = required($requestData, 'username', 50);
            if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
                throw new InvalidArgumentException(
                    'Tên đăng nhập gồm 3–50 ký tự: chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.',
                );
            }
            $existing = query('SELECT id FROM driver_accounts WHERE driver_id=?', [
                $driverId,
            ])->fetchColumn();
            $password = (string) ($requestData['password'] ?? '');
            $enabled = (int) !empty($requestData['is_active']);
            if (
                (!$existing || $password !== '') &&
                (strlen($password) < 10 || strlen($password) > 72)
            ) {
                throw new InvalidArgumentException('Mật khẩu cần từ 10 đến 72 byte.');
            }
            if ($existing) {
                query('UPDATE driver_accounts SET username=?,is_active=? WHERE id=?', [
                    $username,
                    $enabled,
                    $existing,
                ]);
                if ($password !== '') {
                    query('UPDATE driver_accounts SET password_hash=? WHERE id=?', [
                        password_hash($password, PASSWORD_DEFAULT),
                        $existing,
                    ]);
                }
            } else {
                query(
                    'INSERT INTO driver_accounts(driver_id,username,password_hash,is_active) VALUES(?,?,?,?)',
                    [$driverId, $username, password_hash($password, PASSWORD_DEFAULT), $enabled],
                );
            }
            break;
        case 'logout':
            $_SESSION = [];
            session_destroy();
            break;
        case 'password':
            $table = $isDriver ? 'driver_accounts' : 'admins';
            $hash = query("SELECT password_hash FROM $table WHERE id=?", [
                $actor['id'],
            ])->fetchColumn();
            if (!password_verify($requestData['current_password'] ?? '', $hash)) {
                throw new InvalidArgumentException('Mật khẩu hiện tại chưa đúng.');
            }
            $new = required($requestData, 'new_password');
            if (strlen($new) < 10 || strlen($new) > 72) {
                throw new InvalidArgumentException('Mật khẩu mới cần từ 10 đến 72 byte.');
            }
            query("UPDATE $table SET password_hash=? WHERE id=?", [
                password_hash($new, PASSWORD_DEFAULT),
                $actor['id'],
            ]);
            break;
        case 'areas':
            $result = query('SELECT * FROM operating_areas ORDER BY area_name')->fetchAll();
            break;
        case 'area-save':
            $id = (int) ($requestData['id'] ?? 0);
            $values = [
                required($requestData, 'area_code', 20),
                required($requestData, 'area_name', 150),
                trim($requestData['description'] ?? ''),
                coordinate($requestData, 'latitude', 90),
                coordinate($requestData, 'longitude', 180),
                (int) !empty($requestData['is_active']),
            ];
            if ($id) {
                if (!query('SELECT id FROM operating_areas WHERE id=?', [$id])->fetchColumn()) {
                    fail('Không tìm thấy khu vực.', 404);
                }
                query(
                    'UPDATE operating_areas SET area_code=?,area_name=?,description=?,latitude=?,longitude=?,is_active=? WHERE id=?',
                    [...$values, $id],
                );
            } else {
                query(
                    'INSERT INTO operating_areas(area_code,area_name,description,latitude,longitude,is_active) VALUES(?,?,?,?,?,?)',
                    $values,
                );
            }
            break;
        // Số liệu tổng quan, không tính hồ sơ trong thùng rác.
        case 'stats':
            $result = query(
                "SELECT COUNT(*) total, COALESCE(SUM(profile_status='pending'),0) pending, COALESCE(SUM(activity_status='active'),0) active, COALESCE(SUM(activity_status='blocked'),0) blocked FROM drivers WHERE deleted_at IS NULL",
            )->fetch();
            $result['areas'] = query(
                'SELECT a.area_name,COUNT(d.id) total FROM operating_areas a LEFT JOIN drivers d ON d.area_id=a.id AND d.deleted_at IS NULL GROUP BY a.id,a.area_name ORDER BY total DESC',
            )->fetchAll();
            $result['expiring'] = query(
                'SELECT COUNT(*) FROM driver_documents WHERE driver_id IN (SELECT id FROM drivers WHERE deleted_at IS NULL) AND expiry_date IS NOT NULL AND expiry_date<=DATE_ADD(CURDATE(), INTERVAL 30 DAY)',
            )->fetchColumn();
            $result['profiles'] = query(
                'SELECT profile_status,COUNT(*) total FROM drivers WHERE deleted_at IS NULL GROUP BY profile_status',
            )->fetchAll();
            $result['queue'] = query(
                "SELECT d.id,d.driver_code,d.full_name,d.avatar_path,d.submitted_at,a.area_name FROM drivers d JOIN operating_areas a ON a.id=d.area_id WHERE d.deleted_at IS NULL AND d.profile_status='pending' ORDER BY COALESCE(d.submitted_at,d.registered_at),d.id LIMIT 5",
            )->fetchAll();
            $result['activity'] = query(
                'SELECT r.decision,r.reason,r.reviewed_at,d.full_name,d.id driver_id FROM driver_reviews r JOIN drivers d ON d.id=r.driver_id WHERE d.deleted_at IS NULL ORDER BY r.id DESC LIMIT 5',
            )->fetchAll();
            break;
        // Danh sách, bộ lọc, phân trang và dữ liệu bản đồ.
        case 'drivers':
            $trash = ($_GET['trash'] ?? '0') === '1';
            $where = [$trash ? 'd.deleted_at IS NOT NULL' : 'd.deleted_at IS NULL'];
            $args = [];
            $keyword = trim($_GET['keyword'] ?? '');
            $expiryFilter = $_GET['document_expiry'] ?? '';
            if ($expiryFilter !== '') {
                $expiryCondition = match ($expiryFilter) {
                    'attention' => 'dd.expiry_date<=DATE_ADD(CURDATE(), INTERVAL 30 DAY)',
                    'expired' => 'dd.expiry_date<CURDATE()',
                    'soon'
                        => 'dd.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)',
                    default => throw new InvalidArgumentException(
                        'Bộ lọc hạn giấy tờ không hợp lệ.',
                    ),
                };
                $where[] = "EXISTS(SELECT 1 FROM driver_documents dd WHERE dd.driver_id=d.id AND $expiryCondition)";
            }
            if ($keyword !== '') {
                $where[] = '(d.full_name LIKE ? OR d.phone LIKE ? OR d.driver_code LIKE ?)';
                array_push($args, ...array_fill(0, 3, '%' . $keyword . '%'));
            }
            foreach (['area_id', 'profile_status', 'activity_status'] as $key) {
                if (($_GET[$key] ?? '') !== '') {
                    $where[] = "d.$key=?";
                    $args[] = $key === 'area_id' ? areaId($_GET[$key]) : $_GET[$key];
                }
            }
            if (($_GET['vehicle_type'] ?? '') !== '') {
                $where[] =
                    'EXISTS(SELECT 1 FROM vehicles v WHERE v.driver_id=d.id AND v.vehicle_type=?)';
                $args[] = $_GET['vehicle_type'];
            }
            $filter = implode(' AND ', $where);
            $total = (int) query(
                "SELECT COUNT(*) FROM drivers d WHERE $filter",
                $args,
            )->fetchColumn();
            $page = max(1, min((int) ($_GET['page'] ?? 1), max(1, (int) ceil($total / 10))));
            $offset = ($page - 1) * 10;
            $result = [
                'items' => query(
                    "SELECT d.*,a.area_name,a.latitude,a.longitude,(SELECT MIN(dd.expiry_date) FROM driver_documents dd WHERE dd.driver_id=d.id) nearest_expiry FROM drivers d JOIN operating_areas a ON a.id=d.area_id WHERE $filter ORDER BY d.id DESC LIMIT 10 OFFSET $offset",
                    $args,
                )->fetchAll(),
                'page' => $page,
                'total' => $total,
                'pages' => max(1, (int) ceil($total / 10)),
            ];
            $result['map_areas'] = query(
                "SELECT a.id,a.area_code,a.area_name,a.description,a.latitude,a.longitude,a.is_active,COUNT(d.id) driver_count FROM drivers d JOIN operating_areas a ON a.id=d.area_id WHERE $filter GROUP BY a.id,a.area_code,a.area_name,a.description,a.latitude,a.longitude,a.is_active ORDER BY a.area_name",
                $args,
            )->fetchAll();
            $result['selected_area'] = null;
            if (($_GET['area_id'] ?? '') !== '') {
                $selected = query('SELECT * FROM operating_areas WHERE id=?', [
                    areaId($_GET['area_id']),
                ])->fetch();
                if (!$selected) {
                    fail('Không tìm thấy khu vực.', 404);
                }
                $selected['driver_count'] = $total;
                $result['selected_area'] = $selected;
            }
            break;
        // Lấy đầy đủ thông tin của một hồ sơ theo ID.
        case 'detail':
            $id = (int) ($_GET['id'] ?? ($isDriver ? $actor['driver_id'] : 0));
            requireOwner($actor, $id);
            $result = query(
                'SELECT d.*,a.area_name,a.latitude,a.longitude,a.is_active area_is_active FROM drivers d JOIN operating_areas a ON a.id=d.area_id WHERE d.id=? AND d.deleted_at IS NULL',
                [$id],
            )->fetch();
            if (!$result) {
                fail('Không tìm thấy tài xế.', 404);
            }
            $result['deletion_history'] = query(
                'SELECT h.*,a.full_name admin_name FROM driver_deletion_history h JOIN admins a ON a.id=h.admin_id WHERE h.driver_id=? ORDER BY h.id DESC',
                [$id],
            )->fetchAll();
            $result['documents'] = query('SELECT * FROM driver_documents WHERE driver_id=?', [
                $id,
            ])->fetchAll();
            $result['vehicles'] = query('SELECT * FROM vehicles WHERE driver_id=?', [
                $id,
            ])->fetchAll();
            $result['checklist'] = profileChecklist(
                $result,
                $result['documents'],
                $result['vehicles'],
            );
            $result['reviews'] = query(
                "SELECT r.*,COALESCE(a.full_name,CONCAT(d.full_name,' (Tài xế)')) admin_name FROM driver_reviews r LEFT JOIN admins a ON a.id=r.reviewed_by LEFT JOIN drivers d ON d.id=r.actor_driver_id WHERE r.driver_id=? ORDER BY r.id DESC",
                [$id],
            )->fetchAll();
            $result['history'] = query(
                "SELECT h.*,COALESCE(a.full_name,CONCAT(d.full_name,' (Tài xế)')) admin_name FROM driver_status_history h LEFT JOIN admins a ON a.id=h.changed_by LEFT JOIN drivers d ON d.id=h.actor_driver_id WHERE h.driver_id=? ORDER BY h.id DESC",
                [$id],
            )->fetchAll();
            if (!$isDriver) {
                $result['account'] =
                    query('SELECT username,is_active FROM driver_accounts WHERE driver_id=?', [
                        $id,
                    ])->fetch() ?:
                    null;
            }
            break;
        // Thêm và sửa dùng chung kiểm tra dữ liệu, phân biệt bằng ID.
        case 'driver-save':
            $driverId = (int) ($requestData['id'] ?? 0);
            requireOwner($actor, $driverId);
            // Kiểm tra dữ liệu trước khi ghi vào CSDL.
            $phone = required($requestData, 'phone', 20);
            if (!preg_match('/^0[0-9]{9}$/', $phone)) {
                throw new InvalidArgumentException('Số điện thoại cần 10 chữ số, bắt đầu bằng 0.');
            }
            $duplicatePhone = query('SELECT id,deleted_at FROM drivers WHERE phone=? AND id<>?', [
                $phone,
                $driverId,
            ])->fetch();
            if ($duplicatePhone) {
                fail(
                    'Dữ liệu trùng hoặc liên kết không hợp lệ. Vui lòng kiểm tra lại thông tin.',
                    409,
                );
            }
            $email = trim($requestData['email'] ?? '');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Email không hợp lệ.');
            }
            $dateOfBirth = dateValue($requestData['date_of_birth'] ?? null);
            if ($dateOfBirth && $dateOfBirth > date('Y-m-d')) {
                throw new InvalidArgumentException('Ngày sinh không thể ở tương lai.');
            }
            $areaId = areaId($requestData['area_id'] ?? null);
            if (
                !query('SELECT id FROM operating_areas WHERE id=? AND is_active=1', [
                    $areaId,
                ])->fetch()
            ) {
                throw new InvalidArgumentException('Chọn khu vực đang hoạt động.');
            }
            $driverValues = [
                null,
                required($requestData, 'full_name', 100),
                choice($requestData, 'gender', ['male', 'female', 'other']),
                $dateOfBirth,
                $phone,
                $email ?: null,
                trim($requestData['address'] ?? ''),
                $areaId,
            ];
            $avatarPath = imageUpload('avatar');
            // Cấp mã và lưu hồ sơ trong cùng một giao dịch.
            db()->beginTransaction();
            // Có ID: sửa hồ sơ. Chưa có ID: tạo hồ sơ mới.
            if ($driverId) {
                $existingDriver = query(
                    'SELECT * FROM drivers WHERE id=? AND deleted_at IS NULL FOR UPDATE',
                    [$driverId],
                )->fetch();
                if (!$existingDriver) {
                    throw new InvalidArgumentException('Không tìm thấy tài xế.');
                }
                $driverValues[0] = $existingDriver['driver_code'];
                query(
                    'UPDATE drivers SET driver_code=?,full_name=?,gender=?,date_of_birth=?,phone=?,email=?,address=?,area_id=? WHERE id=?',
                    [...$driverValues, $driverId],
                );
            } else {
                $driverValues[0] = nextDriverCode(true);
                query(
                    'INSERT INTO drivers(driver_code,full_name,gender,date_of_birth,phone,email,address,area_id) VALUES(?,?,?,?,?,?,?,?)',
                    $driverValues,
                );
                $driverId = (int) db()->lastInsertId();
            }
            if ($avatarPath) {
                query('UPDATE drivers SET avatar_path=? WHERE id=?', [$avatarPath, $driverId]);
            }
            if ($isDriver) {
                requestReapproval(
                    $existingDriver,
                    $actor,
                    'Tài xế lưu thông tin cá nhân vào bản nháp.',
                );
            }
            db()->commit();
            $result = ['id' => $driverId, 'driver_code' => $driverValues[0]];
            break;
        // Giấy tờ và phương tiện có thể làm hồ sơ cần xét duyệt lại.
        case 'document-save':
        case 'vehicle-save':
            $driver = (int) ($requestData['driver_id'] ?? 0);
            requireOwner($actor, $driver);
            db()->beginTransaction();
            $owner = query('SELECT * FROM drivers WHERE id=? AND deleted_at IS NULL FOR UPDATE', [
                $driver,
            ])->fetch();
            if (!$owner) {
                fail('Không tìm thấy tài xế.', 404);
            }
            if ($action === 'document-save') {
                $type = choice($requestData, 'document_type', ['identity', 'license']);
                $number = required($requestData, 'document_number', 50);
                $issued = dateValue($requestData['issued_date'] ?? null);
                $expiry = dateValue($requestData['expiry_date'] ?? null);
                if ($issued && $issued > date('Y-m-d')) {
                    throw new InvalidArgumentException('Ngày cấp không thể ở tương lai.');
                }
                if ($expiry && $issued && $expiry < $issued) {
                    throw new InvalidArgumentException('Ngày hết hạn phải sau ngày cấp.');
                }
                $front = imageUpload('front_image');
                $back = imageUpload('back_image');
                $existing = query(
                    'SELECT id FROM driver_documents WHERE driver_id=? AND document_type=?',
                    [$driver, $type],
                )->fetchColumn();
                if ($existing) {
                    query(
                        "UPDATE driver_documents SET document_number=?,license_class=?,issued_date=?,expiry_date=?,front_image_path=COALESCE(?,front_image_path),back_image_path=COALESCE(?,back_image_path),verification_status='pending',reviewed_by=NULL,reviewed_at=NULL WHERE id=?",
                        [
                            $number,
                            trim($requestData['license_class'] ?? ''),
                            $issued,
                            $expiry,
                            $front,
                            $back,
                            $existing,
                        ],
                    );
                } else {
                    query(
                        'INSERT INTO driver_documents(driver_id,document_type,document_number,license_class,issued_date,expiry_date,front_image_path,back_image_path) VALUES(?,?,?,?,?,?,?,?)',
                        [
                            $driver,
                            $type,
                            $number,
                            trim($requestData['license_class'] ?? ''),
                            $issued,
                            $expiry,
                            $front,
                            $back,
                        ],
                    );
                }
            } else {
                $id = (int) ($requestData['id'] ?? 0);
                $type = choice($requestData, 'vehicle_type', ['motorbike', 'car', 'truck']);
                $plate = strtoupper(
                    preg_replace('/[\s.\-]+/', '', trim($requestData['license_plate'] ?? '')),
                );
                if ($plate === '') {
                    throw new InvalidArgumentException('Cần nhập biển số xe.');
                }
                $capacity = trim($requestData['load_capacity_kg'] ?? '');
                if (
                    $capacity !== '' &&
                    (!is_numeric($capacity) ||
                        (float) $capacity < 0 ||
                        (float) $capacity > 99999999)
                ) {
                    throw new InvalidArgumentException('Tải trọng không hợp lệ.');
                }
                $photo = imageUpload('registration_image');
                $values = [
                    $type,
                    $plate ?: null,
                    trim($requestData['brand'] ?? ''),
                    trim($requestData['model'] ?? ''),
                    $capacity === '' ? null : $capacity,
                    choice($requestData, 'status', ['in_use', 'maintenance', 'inactive']),
                ];
                if ($id) {
                    if (
                        !query('SELECT id FROM vehicles WHERE id=? AND driver_id=?', [
                            $id,
                            $driver,
                        ])->fetch()
                    ) {
                        fail('Không tìm thấy phương tiện.', 404);
                    }
                    query(
                        'UPDATE vehicles SET vehicle_type=?,license_plate=?,brand=?,model=?,load_capacity_kg=?,status=? WHERE id=? AND driver_id=?',
                        [...$values, $id, $driver],
                    );
                } else {
                    query(
                        'INSERT INTO vehicles(vehicle_type,license_plate,brand,model,load_capacity_kg,status,driver_id) VALUES(?,?,?,?,?,?,?)',
                        [...$values, $driver],
                    );
                    $id = (int) db()->lastInsertId();
                }
                if ($photo) {
                    query('UPDATE vehicles SET registration_image_path=? WHERE id=?', [
                        $photo,
                        $id,
                    ]);
                }
            }
            // Thay đổi giấy tờ/phương tiện yêu cầu duyệt lại và ngừng hoạt động.
            requestReapproval(
                $owner,
                $actor,
                ($isDriver ? 'Tài xế' : 'Quản trị viên') .
                    ' lưu giấy tờ hoặc phương tiện vào bản nháp.',
            );
            db()->commit();
            break;
        // Chỉ gửi xét duyệt khi hồ sơ đã đủ thông tin.
        case 'submit-profile':
            $id = (int) ($requestData['driver_id'] ?? 0);
            requireOwner($actor, $id);
            db()->beginTransaction();
            $driver = query('SELECT * FROM drivers WHERE id=? AND deleted_at IS NULL FOR UPDATE', [
                $id,
            ])->fetch();
            if (!$driver) {
                fail('Không tìm thấy tài xế.', 404);
            }
            if (!in_array($driver['profile_status'], ['draft', 'rejected'], true)) {
                fail('Hồ sơ đã gửi hoặc đã được duyệt.', 409);
            }
            $documents = query('SELECT * FROM driver_documents WHERE driver_id=?', [
                $id,
            ])->fetchAll();
            $vehicles = query('SELECT * FROM vehicles WHERE driver_id=?', [$id])->fetchAll();
            $check = profileChecklist($driver, $documents, $vehicles);
            if (!$check['ready']) {
                throw new InvalidArgumentException(
                    'Hồ sơ chưa đầy đủ: ' .
                        implode(
                            '; ',
                            array_map(
                                fn($s) => $s['title'] . ': ' . implode(', ', $s['missing']),
                                array_filter($check['steps'], fn($s) => !$s['complete']),
                            ),
                        ),
                );
            }
            query(
                "UPDATE drivers SET profile_status='pending',submitted_at=NOW(),rejection_reason=NULL WHERE id=?",
                [$id],
            );
            query(
                "UPDATE driver_documents SET verification_status='pending',reviewed_by=NULL,reviewed_at=NULL WHERE driver_id=?",
                [$id],
            );
            query(
                "INSERT INTO driver_reviews(driver_id,decision,reason,reviewed_by,actor_driver_id) VALUES(?,'pending',?,?,?)",
                [$id, 'Hồ sơ đã hoàn thiện và gửi xét duyệt.', $adminId, $isDriver ? $id : null],
            );
            db()->commit();
            $result = ['profile_status' => 'pending'];
            break;
        // Xét duyệt hồ sơ hoặc cập nhật trạng thái hợp tác.
        case 'review':
        case 'status':
            $id = (int) ($requestData['driver_id'] ?? 0);
            $reason = required($requestData, 'reason', 500);
            db()->beginTransaction();
            $driver = query('SELECT * FROM drivers WHERE id=? FOR UPDATE', [$id])->fetch();
            if (!$driver) {
                fail('Không tìm thấy tài xế.', 404);
            }
            if ($action === 'review') {
                if ($driver['profile_status'] !== 'pending') {
                    throw new InvalidArgumentException(
                        'Chỉ xét duyệt hồ sơ đã được gửi và đang chờ duyệt.',
                    );
                }
                $decision = choice($requestData, 'decision', ['approved', 'rejected']);
                if ($decision === 'approved') {
                    $docs = query('SELECT * FROM driver_documents WHERE driver_id=?', [
                        $id,
                    ])->fetchAll();
                    $vehicles = query(
                        "SELECT * FROM vehicles WHERE driver_id=? AND status='in_use'",
                        [$id],
                    )->fetchAll();
                    $check = profileChecklist($driver, $docs, $vehicles);
                    if (!$check['ready']) {
                        throw new InvalidArgumentException(
                            'Hồ sơ chưa đầy đủ. Vui lòng yêu cầu tài xế bổ sung các mục còn thiếu.',
                        );
                    }
                    if (!$vehicles) {
                        throw new InvalidArgumentException(
                            'Cần ít nhất một phương tiện đang sử dụng.',
                        );
                    }
                    $types = [];
                    foreach ($docs as $doc) {
                        if (!$doc['front_image_path'] || !$doc['back_image_path']) {
                            throw new InvalidArgumentException('Cần ảnh hai mặt của giấy tờ.');
                        }
                        if ($doc['expiry_date'] && $doc['expiry_date'] < date('Y-m-d')) {
                            throw new InvalidArgumentException('Giấy tờ đã hết hạn.');
                        }
                        $types[] = $doc['document_type'];
                    }
                    if (!in_array('identity', $types, true) || !in_array('license', $types, true)) {
                        throw new InvalidArgumentException('Cần CCCD và giấy phép lái xe.');
                    }
                    foreach ($vehicles as $v) {
                        if (!$v['license_plate'] || !$v['registration_image_path']) {
                            throw new InvalidArgumentException('Cần biển số và ảnh đăng ký xe.');
                        }
                    }
                }
                query(
                    'UPDATE drivers SET profile_status=?,approved_by=?,approved_at=NOW(),rejection_reason=? WHERE id=?',
                    [$decision, $adminId, $decision === 'rejected' ? $reason : null, $id],
                );
                query(
                    'UPDATE driver_documents SET verification_status=?,reviewed_by=?,reviewed_at=NOW(),review_note=? WHERE driver_id=?',
                    [$decision, $adminId, $reason, $id],
                );
                query(
                    'INSERT INTO driver_reviews(driver_id,decision,reason,reviewed_by) VALUES(?,?,?,?)',
                    [$id, $decision, $reason, $adminId],
                );
                if ($decision === 'rejected' && $driver['activity_status'] === 'active') {
                    query("UPDATE drivers SET activity_status='inactive' WHERE id=?", [$id]);
                    query(
                        "INSERT INTO driver_status_history(driver_id,old_status,new_status,reason,changed_by) VALUES(?,'active','inactive',?,?)",
                        [$id, 'Hồ sơ bị từ chối: ' . $reason, $adminId],
                    );
                }
            } else {
                $status = choice($requestData, 'activity_status', [
                    'inactive',
                    'active',
                    'suspended',
                    'blocked',
                    'resigned',
                ]);
                if ($status === 'active') {
                    if ($driver['profile_status'] !== 'approved') {
                        throw new InvalidArgumentException(
                            'Chỉ kích hoạt tài xế có hồ sơ đã duyệt.',
                        );
                    }
                    if (
                        query(
                            'SELECT id FROM driver_documents WHERE driver_id=? AND expiry_date<CURDATE()',
                            [$id],
                        )->fetch()
                    ) {
                        throw new InvalidArgumentException(
                            'Giấy tờ đã hết hạn, cần cập nhật và duyệt lại.',
                        );
                    }
                }
                if ($status === $driver['activity_status']) {
                    throw new InvalidArgumentException('Trạng thái chưa thay đổi.');
                }
                query('UPDATE drivers SET activity_status=? WHERE id=?', [$status, $id]);
                query(
                    'INSERT INTO driver_status_history(driver_id,old_status,new_status,reason,changed_by) VALUES(?,?,?,?,?)',
                    [$id, $driver['activity_status'], $status, $reason, $adminId],
                );
            }
            db()->commit();
            break;
        default:
            fail('Chức năng không tồn tại.', 404);
    }
    echo json_encode(['success' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    fail($e->getMessage());
} catch (PDOException $e) {
    try {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    } catch (Throwable $ignored) {
    }
    error_log($e->getMessage());
    fail(
        $e->getCode() === '23000'
            ? 'Dữ liệu trùng hoặc liên kết không hợp lệ. Vui lòng kiểm tra lại thông tin.'
            : 'Không kết nối hoặc xử lý được CSDL. Kiểm tra cấu hình và nhập database.sql.',
        $e->getCode() === '23000' ? 409 : 500,
    );
} catch (Throwable $e) {
    try {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    } catch (Throwable $ignored) {
    }
    error_log($e->getMessage());
    fail('Không xử lý được yêu cầu. Vui lòng kiểm tra cấu hình máy chủ.', 500);
}
