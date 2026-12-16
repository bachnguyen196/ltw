<?php
// Thành phần head dùng chung cho các trang ở thư mục gốc.
?>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>" />
<link href="assets/vendor/bootstrap.min.css" rel="stylesheet" />
<link href="assets/css/style.css?v=<?= filemtime(
    dirname(__DIR__) . '/assets/css/style.css',
) ?>" rel="stylesheet" />
<link href="assets/vendor/leaflet/leaflet.css" rel="stylesheet" />
