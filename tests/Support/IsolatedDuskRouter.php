<?php

use Illuminate\Http\Request;
use Tests\Support\IsolatedDuskApplication;

$root = dirname(__DIR__, 2);
$public = realpath($root.'/public');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$file = realpath($public.$path);
if ($file !== false && is_file($file) && str_starts_with($file, $public.DIRECTORY_SEPARATOR)
    && ! str_ends_with(strtolower($file), '.php')) {
    return false;
}

define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
IsolatedDuskApplication::fromEnvironment()->handleRequest(Request::capture());

return true;
