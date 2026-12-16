<?php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (
    preg_match(
        '~^/(includes|storage|\.[^/]*|config(?:\.local)?\.php|database\.sql|README\.md|router\.php|[^/]+\.(?:ps1|bat|cmd))(?:/|$)~i',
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
