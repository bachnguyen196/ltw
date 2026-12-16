<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageActor = actor();
if (!$pageActor) {
    header('Location: login.php');
    exit();
}
if ($pageActor['role'] !== 'driver') {
    header('Location: admin.php');
    exit();
}
?>
<!doctype html>
<html lang="vi">
    <head>
        <title>Aha Drivers · Hồ sơ đối tác</title>
        <?php include __DIR__ . '/includes/head.php'; ?>
    </head>
    <body data-role="driver">
        <header class="driver-topbar">
            <a class="brand" href="./">
                aha
                <span>drivers</span>
                <i>●</i>
            </a>
            <span class="driver-portal-label">HỒ SƠ ĐỐI TÁC</span>
            <div class="dropdown account ms-auto">
                <button
                    class="account-toggle"
                    type="button"
                    id="accountMenu"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                >
                    <span class="avatar">TX</span>
                    <span class="account-text">
                        <strong id="driverAccountName"><?= htmlspecialchars(
    $pageActor['full_name'],
    ENT_QUOTES,
) ?></strong>
                        <small>Đối tác tài xế</small>
                    </span>
                    <span aria-hidden="true">⌄</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="accountMenu">
                    <li><button class="dropdown-item" id="passwordButton">Đổi mật khẩu</button></li>
                    <li><hr class="dropdown-divider" /></li>
                    <li>
                        <button class="dropdown-item text-danger" id="logoutButton">
                            Đăng xuất
                        </button>
                    </li>
                </ul>
            </div>
        </header>
        <main class="driver-main">
            <div id="globalError" class="alert alert-danger d-none" role="alert"></div>
            <section class="driver-welcome">
                <div>
                    <span class="section-kicker">BẮT ĐẦU CÙNG AHA DRIVERS</span>
                    <h1>Hoàn thiện hồ sơ đối tác</h1>
                    <p>Chuẩn bị giấy tờ, lưu thông tin từng bước và gửi hồ sơ khi sẵn sàng.</p>
                </div>
                <button class="btn btn-light" id="refreshProfile">↻ Làm mới</button>
            </section>
            <div id="driverPortalContent" aria-live="polite">
                <div class="panel">Đang tải hồ sơ…</div>
            </div>
            <footer>
                Aha Drivers
                <span>Cổng đăng ký và quản lý hồ sơ tài xế</span>
            </footer>
        </main>
        <div
            class="modal fade"
            id="editorModal"
            tabindex="-1"
            aria-labelledby="editorTitle"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="editorTitle"></h2>
                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Đóng"
                        ></button>
                    </div>
                    <form id="editorForm">
                        <div class="modal-body" id="editorBody"></div>
                        <div class="px-4 text-danger form-error" role="alert"></div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                                Để sau
                            </button>
                            <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="toast-container position-fixed bottom-0 end-0 p-3">
            <div class="toast" id="successToast" role="status">
                <div class="toast-body">Đã lưu thay đổi thành công.</div>
            </div>
        </div>
        <script src="assets/vendor/bootstrap.bundle.min.js"></script>
        <script src="assets/vendor/leaflet/leaflet.js"></script>
        <script src="assets/js/area-map.js?v=<?= filemtime(
    __DIR__ . '/assets/js/area-map.js',
) ?>"></script>
        <script src="assets/js/app.js?v=<?= filemtime(
    __DIR__ . '/assets/js/app.js',
) ?>"></script>
        <script src="assets/js/driver.js?v=<?= filemtime(
    __DIR__ . '/assets/js/driver.js',
) ?>"></script>
    </body>
</html>
