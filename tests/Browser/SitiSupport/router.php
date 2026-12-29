<?php

use Illuminate\Http\Request;
use Tests\Browser\SitiSupport\TeamDatabase;

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing') {
    throw new RuntimeException('Router hanya untuk server uji lokal.');
}
$root = dirname(__DIR__, 3);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
$file = realpath($root.'/public'.$path);
if ($file && str_starts_with($file, $root.'/public/') && is_file($file) && ! str_ends_with($file, '.php')) {
    return false;
}

define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
TeamDatabase::protect($app);
if (isset($raceBarrier)) {
    $app->booted($raceBarrier);
}
$app->handleRequest(Request::capture());
