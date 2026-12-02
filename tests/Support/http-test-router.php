<?php

declare(strict_types=1);

// php -S 127.0.0.1:8001 -t public tests/Support/http-test-router.php
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 2).'/public/index.php';

require $_SERVER['SCRIPT_FILENAME'];
