<?php
// Điểm vào chung: hiển thị trang theo tài khoản hiện tại.
require_once __DIR__ . '/includes/bootstrap.php';
$pageActor = actor();
if (!$pageActor) {
    require __DIR__ . '/login.php';
    exit();
}
require __DIR__ . ($pageActor['role'] === 'admin' ? '/admin.php' : '/driver.php');
