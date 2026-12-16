<?php
// Giữ cùng kiểm tra POST, phiên và CSRF với API; trả JSON cho AJAX.
$_GET['action'] = 'logout';
require __DIR__ . '/api.php';
