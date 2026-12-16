<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageActor = actor();
if (!$pageActor) {
    header('Location: login.php');
    exit();
}
if ($pageActor['role'] !== 'admin') {
    header('Location: driver.php');
    exit();
}
?>
<!doctype html>
<html lang="vi">
    <head>
        <title>Aha Drivers · Quản lý người vận chuyển</title>
        <?php include __DIR__ . '/includes/head.php'; ?>
    </head>
    <body data-role="admin">
        <aside class="sidebar">
            <a class="brand" href="./">
                aha
                <span>drivers</span>
                <i>●</i>
            </a>
            <div class="workspace-switch">
                <span class="workspace-mark">AD</span>
                <span>
                    Quản lý đội ngũ
                    <small>Không gian vận hành</small>
                </span>
                <b>⌄</b>
            </div>
            <span class="nav-caption">QUẢN LÝ</span>
            <nav>
                <button data-view="dashboard" class="nav-item active">
                    <span class="menu-icon">◫</span>
                    <span>Tổng quan</span>
                </button>
                <button data-view="drivers" class="nav-item">
                    <span class="menu-icon">♙</span>
                    <span>Người vận chuyển</span>
                </button>
                <button data-view="pending" class="nav-item">
                    <span class="menu-icon">✓</span>
                    <span>Xét duyệt hồ sơ</span>
                    <b id="pendingCount">0</b>
                </button>
                <button data-view="areas" class="nav-item">
                    <span class="menu-icon" aria-hidden="true">
                        <svg
                            width="19"
                            height="19"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                        >
                            <path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z" />
                            <circle cx="12" cy="10" r="3" />
                        </svg>
                    </span>
                    <span>Khu vực hoạt động</span>
                </button>
            </nav>
            <div class="sidebar-console">
                <span class="console-dot"></span>
                Quản lý hồ sơ tập trung
                <small>Thông tin · Giấy tờ · Phương tiện</small>
            </div>
        </aside>
        <div class="workspace">
            <header class="topbar">
                <span class="topbar-title">Không gian quản lý đội ngũ</span>
                <span class="header-context">Đội ngũ & đối tác</span>
                <div class="dropdown account">
                    <button
                        class="account-toggle"
                        type="button"
                        id="accountMenu"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <span class="avatar">AD</span>
                        <span class="account-text">
                            <strong><?= htmlspecialchars(
    $_SESSION['admin_name'],
    ENT_QUOTES,
) ?></strong>
                            <small>Quản trị viên</small>
                        </span>
                        <span class="account-chevron" aria-hidden="true">⌄</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="accountMenu">
                        <li>
                            <button class="dropdown-item" id="accountButton">
                                Thông tin tài khoản
                            </button>
                        </li>
                        <li>
                            <button class="dropdown-item" id="passwordButton">Đổi mật khẩu</button>
                        </li>
                        <li><button class="dropdown-item" id="settingsButton">Cài đặt</button></li>
                        <li><hr class="dropdown-divider" /></li>
                        <li>
                            <button class="dropdown-item text-danger" id="logoutButton">
                                Đăng xuất
                            </button>
                        </li>
                    </ul>
                </div>
            </header>
            <main>
                <div id="globalError" class="alert alert-danger d-none" role="alert"></div>
                <section class="page-heading">
                    <div>
                        <span class="section-kicker admin-kicker">QUẢN LÝ ĐỘI NGŨ</span>
                        <h1 id="pageTitle">Tổng quan hoạt động</h1>
                        <p id="pageSubtitle">Theo dõi đội ngũ và xử lý hồ sơ tài xế tại một nơi.</p>
                    </div>
                    <div class="heading-actions">
                        <button class="btn btn-light" id="adminExpiryShortcut">
                            ◷ Hạn giấy tờ
                        </button>
                        <button class="btn btn-primary" id="addDriver">
                            + Thêm người vận chuyển
                        </button>
                    </div>
                </section>
                <section id="dashboardView">
                    <div class="stats-grid" id="statsCards"></div>
                    <div class="operations-grid">
                        <section class="panel queue-panel">
                            <div class="panel-heading">
                                <div>
                                    <span class="section-kicker">ƯU TIÊN XỬ LÝ</span>
                                    <h2>Hàng đợi xét duyệt</h2>
                                </div>
                                <button class="btn btn-sm btn-light" id="queueAll">
                                    Xem tất cả →
                                </button>
                            </div>
                            <div id="reviewQueue"></div>
                        </section>
                        <section class="panel activity-panel">
                            <div class="panel-heading">
                                <div>
                                    <span class="section-kicker">CẬP NHẬT GẦN ĐÂY</span>
                                    <h2>Hoạt động hồ sơ</h2>
                                </div>
                                <span class="live-indicator">Đã đồng bộ</span>
                            </div>
                            <div id="activityFeed"></div>
                        </section>
                    </div>
                    <div class="dashboard-grid">
                        <div class="panel">
                            <div class="panel-heading">
                                <h2>Phân bố đội ngũ</h2>
                                <span class="muted">Tỷ trọng theo khu vực</span>
                            </div>
                            <div id="areaChart"></div>
                        </div>
                        <div class="panel attention">
                            <span class="eyebrow">CẦN QUAN TÂM</span>
                            <h2 id="attentionTitle">Cần phê duyệt hồ sơ</h2>
                            <p id="attentionText"></p>
                            <button class="btn btn-dark" id="goPending">
                                Mở hàng đợi xét duyệt →
                            </button>
                            <div class="expiry-action">
                                <p id="expiryNote"></p>
                                <button class="expiry-link" id="goExpiring">
                                    Kiểm tra giấy tờ →
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="panel mt-4">
                        <div class="panel-heading">
                            <div>
                                <span class="section-kicker">DANH BẠ ĐỘI NGŨ</span>
                                <h2>Tài xế mới đăng ký</h2>
                            </div>
                            <button class="btn btn-sm btn-light" id="allDrivers">
                                Xem toàn bộ →
                            </button>
                        </div>
                        <div id="recentDrivers" class="table-responsive"></div>
                    </div>
                </section>
                <section id="driversView" class="d-none">
                    <div class="panel driver-list-panel">
                        <div
                            class="driver-list-tabs"
                            role="group"
                            aria-label="Lọc nhanh trạng thái hồ sơ"
                        >
                            <button type="button" data-profile-tab="" class="selected">
                                Tất cả
                                <b id="countAll">0</b>
                            </button>
                            <button type="button" data-profile-tab="pending">
                                Chờ xét duyệt
                                <b id="countPending">0</b>
                            </button>
                            <button type="button" data-profile-tab="approved">Đã duyệt</button>
                            <button type="button" data-profile-tab="rejected">Cần bổ sung</button>
                            <button type="button" data-profile-tab="draft">Bản nháp</button>
                        </div>
                        <form id="filters" class="filter-grid">
                            <input
                                class="form-control"
                                name="keyword"
                                placeholder="Tìm tên, mã hoặc số điện thoại…"
                                aria-label="Tìm người vận chuyển"
                            />
                            <select
                                name="area_id"
                                class="form-select area-select"
                                aria-label="Khu vực"
                            ></select>
                            <select
                                name="profile_status"
                                class="form-select"
                                aria-label="Trạng thái hồ sơ"
                            >
                                <option value="">Tất cả hồ sơ</option>
                                <option value="draft">Bản nháp</option>
                                <option value="pending">Chờ xét duyệt</option>
                                <option value="approved">Đã duyệt</option>
                                <option value="rejected">Cần bổ sung</option>
                            </select>
                            <button
                                type="button"
                                id="advancedFiltersToggle"
                                class="btn btn-light"
                                aria-expanded="false"
                                aria-controls="advancedFilters"
                            >
                                Bộ lọc nâng cao
                                <span id="advancedFilterCount"></span>
                            </button>
                            <button type="button" id="resetFilters" class="filter-reset d-none">
                                Xóa bộ lọc
                            </button>
                            <div id="advancedFilters" class="advanced-filters d-none">
                                <select
                                    name="trash"
                                    class="form-select"
                                    aria-label="Danh sách hoặc thùng rác"
                                >
                                    <option value="">Tài xế hiện tại</option>
                                    <option value="1">Thùng rác tài xế</option>
                                </select>
                                <select
                                    name="activity_status"
                                    class="form-select"
                                    aria-label="Trạng thái hoạt động"
                                >
                                    <option value="">Mọi hoạt động</option>
                                    <option value="inactive">Chưa hoạt động</option>
                                    <option value="active">Đang hoạt động</option>
                                    <option value="suspended">Tạm ngưng</option>
                                    <option value="blocked">Bị khóa</option>
                                    <option value="resigned">Đã nghỉ</option>
                                </select>
                                <select
                                    name="vehicle_type"
                                    class="form-select"
                                    aria-label="Loại xe"
                                >
                                    <option value="">Mọi loại xe</option>
                                    <option value="motorbike">Xe máy</option>
                                    <option value="car">Ô tô</option>
                                    <option value="truck">Xe tải</option>
                                </select>
                                <select
                                    name="document_expiry"
                                    class="form-select"
                                    aria-label="Hạn giấy tờ"
                                >
                                    <option value="">Mọi hạn giấy tờ</option>
                                    <option value="attention">Hết hạn / sắp hết hạn</option>
                                    <option value="expired">Đã hết hạn</option>
                                    <option value="soon">Hết hạn trong 30 ngày</option>
                                </select>
                            </div>
                        </form>
                        <div class="list-toolbar">
                            <strong id="listSummary">Danh sách người vận chuyển</strong>
                            <button
                                type="button"
                                id="toggleDriverMap"
                                class="btn btn-sm btn-light"
                                aria-expanded="false"
                                aria-controls="adminMapSlot"
                            >
                                Mở rộng bản đồ
                            </button>
                        </div>
                        <div id="adminMapSlot" class="d-none"></div>
                        <div id="driverTable" class="table-responsive"></div>
                        <div class="pagination-bar">
                            <span id="resultCount"></span>
                            <div id="pagination"></div>
                        </div>
                    </div>
                </section>
                <section id="areasView" class="d-none">
                    <div class="panel">
                        <div class="panel-heading">
                            <h2>Danh mục khu vực</h2>
                            <button id="addArea" class="btn btn-primary btn-sm">
                                + Thêm khu vực
                            </button>
                        </div>
                        <div id="areasMapSlot"></div>
                        <div id="areaTable" class="table-responsive"></div>
                    </div>
                </section>
                <section id="settingsView" class="d-none">
                    <div class="panel settings-panel">
                        <h2>Tùy chọn hiển thị</h2>
                        <p class="text-secondary small mt-2">
                            Tùy chọn được lưu trên trình duyệt này.
                        </p>
                        <label class="setting-row" for="compactTables">
                            <span>
                                <strong>Bảng dữ liệu gọn</strong>
                                <small>
                                    Giảm khoảng cách giữa các dòng để xem được nhiều tài xế hơn.
                                </small>
                            </span>
                            <span class="form-check form-switch">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    role="switch"
                                    id="compactTables"
                                />
                            </span>
                        </label>
                        <div class="detail-section">
                            <h3>Thông tin hệ thống</h3>
                            <dl class="settings-info">
                                <dt>Ứng dụng</dt>
                                <dd>Aha Drivers</dd>
                                <dt>Công nghệ</dt>
                                <dd>PHP · MySQL · Bootstrap · AJAX</dd>
                                <dt>Phạm vi</dt>
                                <dd>Quản lý người vận chuyển và duyệt hồ sơ</dd>
                            </dl>
                        </div>
                    </div>
                </section>
                <footer>
                    Aha Drivers
                    <span>Hệ thống quản lý tài xế giao hàng</span>
                </footer>
            </main>
        </div>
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
                                Hủy
                            </button>
                            <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div
            class="modal fade"
            id="detailModal"
            tabindex="-1"
            aria-labelledby="detailTitle"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="detailTitle">Hồ sơ tài xế</h2>
                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Đóng"
                        ></button>
                    </div>
                    <div class="modal-body" id="detailBody"></div>
                </div>
            </div>
        </div>
        <div
            class="modal fade"
            id="accountModal"
            tabindex="-1"
            aria-labelledby="accountTitle"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="accountTitle">Thông tin tài khoản</h2>
                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Đóng"
                        ></button>
                    </div>
                    <div class="modal-body" id="accountBody"></div>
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
    </body>
</html>
