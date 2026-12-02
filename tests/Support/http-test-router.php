<?php

declare(strict_types=1);

// php -S 127.0.0.1:8001 -t public tests/Support/http-test-router.php
$public = dirname(__DIR__, 2).'/public';
$requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = is_string($requestPath) ? realpath($public.rawurldecode($requestPath)) : false;
if ($file !== false && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file) && !str_ends_with($file, '.php')) {
    return false;
}

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 2).'/public/index.php';

require $_SERVER['SCRIPT_FILENAME'];
