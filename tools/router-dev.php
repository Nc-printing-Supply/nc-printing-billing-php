<?php
// Router for PHP's built-in server (development/testing only):
//   php -S localhost:8080 -t public_html tools/router-dev.php
$file = __DIR__ . '/../public_html' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($_SERVER['REQUEST_URI'] !== '/' && is_file($file) && !str_ends_with($file, 'index.php')) return false;
require __DIR__ . '/../public_html/index.php';
