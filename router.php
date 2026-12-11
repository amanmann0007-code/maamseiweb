<?php
// Development server only: php -S 127.0.0.1:8080 -t public router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath(__DIR__ . '/public' . rawurldecode($path));
$public = realpath(__DIR__ . '/public') . DIRECTORY_SEPARATOR;
if ($file && str_starts_with($file, $public) && is_file($file) && !str_contains($path, '..') && !preg_match('/(^|\/)\./', $path)) return false;
require __DIR__ . '/public/index.php';
