<?php
require_once __DIR__ . '/includes/bootstrap.php';
$viewer = actor();
if (!$viewer) {
    http_response_code(403);
    exit();
}
$name = $_GET['name'] ?? '';
if (
    $name !== 'document-placeholder.svg' &&
    !preg_match('/^[a-f0-9]{40}\.(jpg|png|webp)$/', $name)
) {
    http_response_code(404);
    exit();
}
if ($viewer['role'] === 'driver') {
    $id = (int) $viewer['driver_id'];
    $allowed = query(
        'SELECT id FROM drivers WHERE id=? AND avatar_path=? UNION ALL SELECT driver_id FROM driver_documents WHERE driver_id=? AND (front_image_path=? OR back_image_path=?) UNION ALL SELECT driver_id FROM vehicles WHERE driver_id=? AND registration_image_path=? LIMIT 1',
        [$id, $name, $id, $name, $name, $id, $name],
    )->fetchColumn();
    if (!$allowed) {
        http_response_code(403);
        exit();
    }
}
$path = __DIR__ . '/storage/' . $name;
if (!is_file($path)) {
    http_response_code(404);
    exit();
}
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
