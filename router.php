<?php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (
    preg_match(
        '~^/(includes|scripts|storage|ho-tro|tests|\.[^/]*|config(?:\.local)?\.php|app\.php|setup\.php|migrate\.php|auth-page\.php|driver-page\.php|bootstrap-local\.php|seed-data\.php|database\.sql|README\.md|router\.php|[^/]+\.(?:ps1|cmd))(?:/|$)~i',
        $path,
    )
) {
    http_response_code(404);
    exit();
}
if (is_file(__DIR__ . $path)) {
    return false;
}
require __DIR__ . '/index.php';
