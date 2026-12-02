<?php
// Tikai lokālai izstrādei: php -S 127.0.0.1:8099 -t public tests/dev-router.php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($p, '/assets/') && is_file(__DIR__ . '/../public' . $p)) {
    return false;
}
require __DIR__ . '/../public/index.php';
