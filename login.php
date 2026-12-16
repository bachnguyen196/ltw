<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (actor()) {
    header('Location: index.php');
    exit();
}
$register = isset($_GET['register']);
?>
<!doctype html>
<html lang="vi">
    <head>
        <title>Aha Drivers · <?= $register ? 'Đăng ký tài xế' : 'Đăng nhập' ?></title>
        <?php include __DIR__ . '/includes/head.php'; ?>
    </head>
    <body data-role="public">
        <main class="auth-shell">
            <section class="auth-story">
                <a class="brand" href="./">
                    aha
                    <span>drivers</span>
                    <i>●</i>
                </a>
                <div class="auth-pitch">
                    <span class="auth-kicker">CÙNG BẠN TRÊN MỌI HÀNH TRÌNH</span>
                    <h1>
                        Trở thành đối tác.
                        <br />
                        Bắt đầu hành trình mới.
                    </h1>
                    <p>
                        Đăng ký trực tuyến, hoàn thiện hồ sơ theo từng bước và theo dõi kết quả ngay
                        tại đây.
                    </p>
                    <div class="journey-illustration" aria-hidden="true">
                        <div class="journey-road"></div>
                        <span class="journey-pin start">A</span>
                        <span class="journey-pin finish">B</span>
                        <div class="journey-vehicle">→</div>
                        <div class="journey-note">
                            <span>✓</span>
                            <div>
                                <strong>Hồ sơ trực tuyến</strong>
                                <small>Lưu từng bước · Gửi khi sẵn sàng</small>
                            </div>
                        </div>
                    </div>
                    <div class="auth-benefits">
                        <span>✓ Xe máy</span>
                        <span>✓ Ô tô</span>
                        <span>✓ Xe tải</span>
                    </div>
                </div>
                <small class="auth-footnote">Aha Drivers · Nền tảng quản lý đối tác tài xế</small>
            </section>
            <section class="auth-form-side">
                <div class="auth-form-wrap">
                    <a class="auth-back" href="<?= $register
    ? './'
    : '?register=1' ?>"><?= $register
    ? '← Về đăng nhập'
    : 'Trở thành đối tác tài xế →' ?></a>
                    <span class="auth-kicker text-secondary"><?= $register
    ? 'ĐĂNG KÝ ĐỐI TÁC'
    : 'CHÀO MỪNG TRỞ LẠI' ?></span>
                    <h2><?= $register
    ? 'Tạo tài khoản tài xế'
    : 'Đăng nhập hệ thống' ?></h2>
                    <p class="auth-description"><?= $register
    ? 'Chỉ cần vài thông tin để bắt đầu. Bạn có thể bổ sung giấy tờ sau.'
    : 'Chọn không gian làm việc để tiếp tục.' ?></p>
                    <?php if ($register): ?>
                    <form id="registerForm">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="registerName">Họ và tên</label>
                                <input
                                    class="form-control"
                                    id="registerName"
                                    name="full_name"
                                    autocomplete="name"
                                    maxlength="100"
                                    placeholder="Nguyễn Văn An"
                                    required
                                />
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="registerPhone">Số điện thoại</label>
                                <input
                                    class="form-control"
                                    id="registerPhone"
                                    name="phone"
                                    type="tel"
                                    autocomplete="tel"
                                    pattern="0[0-9]{9}"
                                    maxlength="10"
                                    placeholder="Số điện thoại dùng để đăng nhập"
                                    required
                                />
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="registerArea">
                                    Khu vực hoạt động
                                </label>
                                <select
                                    class="form-select"
                                    id="registerArea"
                                    name="area_id"
                                    required
                                >
                                    <option value="">Đang tải khu vực…</option>
                                </select>
                                <div id="registerMapSlot" class="mt-3"></div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="registerPassword">Mật khẩu</label>
                                <input
                                    class="form-control"
                                    id="registerPassword"
                                    name="password"
                                    type="password"
                                    minlength="10"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    placeholder="Ít nhất 10 ký tự"
                                    required
                                />
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="registerConfirm">
                                    Xác nhận mật khẩu
                                </label>
                                <input
                                    class="form-control"
                                    id="registerConfirm"
                                    name="confirm_password"
                                    type="password"
                                    minlength="10"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    required
                                />
                            </div>
                        </div>
                        <div class="d-none" aria-hidden="true">
                            <input name="website" tabindex="-1" autocomplete="off" />
                        </div>
                        <div class="form-error text-danger mt-3" role="alert"></div>
                        <button class="btn btn-primary w-100 mt-3" type="submit">
                            Tạo tài khoản & hoàn thiện hồ sơ →
                        </button>
                        <p class="auth-help">
                            Tài khoản mới chỉ có quyền tài xế. Hồ sơ cần được quản trị viên xét
                            duyệt trước khi hoạt động.
                        </p>
                    </form>
                    <?php else: ?>
                    <form id="loginForm">
                        <div
                            class="login-role-tabs"
                            role="group"
                            aria-label="Chọn vai trò đăng nhập"
                        >
                            <button
                                type="button"
                                data-login-role="driver"
                                class="selected"
                                aria-pressed="true"
                            >
                                Tài xế
                            </button>
                            <button type="button" data-login-role="admin" aria-pressed="false">
                                Quản trị viên
                            </button>
                        </div>
                        <input type="hidden" id="loginRole" name="role" value="driver" />
                        <label class="form-label" for="loginUsername">
                            Số điện thoại / Tên đăng nhập
                        </label>
                        <input
                            class="form-control mb-3"
                            id="loginUsername"
                            name="username"
                            autocomplete="username"
                            placeholder="Nhập số điện thoại hoặc tên đăng nhập"
                            required
                        />
                        <label class="form-label" for="loginPassword">Mật khẩu</label>
                        <div class="password-wrap">
                            <input
                                class="form-control"
                                id="loginPassword"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                required
                            />
                            <button
                                type="button"
                                class="password-toggle"
                                aria-label="Hiện mật khẩu"
                                aria-pressed="false"
                            >
                                Hiện
                            </button>
                        </div>
                        <div class="form-error text-danger mt-3" role="alert"></div>
                        <button class="btn btn-primary w-100 mt-3" type="submit">
                            Đăng nhập →
                        </button>
                        <div class="auth-register-link">
                            Chưa có tài khoản tài xế?
                            <a href="?register=1">Đăng ký ngay</a>
                        </div>
                    </form>
                    <?php endif; ?>
                    <div class="auth-bottom-note">
                        Hồ sơ đăng ký gồm thông tin cá nhân, CCCD, giấy phép lái xe và phương tiện.
                    </div>
                </div>
            </section>
        </main>
        <script src="assets/vendor/bootstrap.bundle.min.js"></script>
        <script src="assets/vendor/leaflet/leaflet.js"></script>
        <script src="assets/js/area-map.js?v=<?= filemtime(
    __DIR__ . '/assets/js/area-map.js',
) ?>"></script>
        <script src="assets/js/app.js?v=<?= filemtime(
    __DIR__ . '/assets/js/app.js',
) ?>"></script>
        <script src="assets/js/auth.js?v=<?= filemtime(
    __DIR__ . '/assets/js/auth.js',
) ?>"></script>
    </body>
</html>
