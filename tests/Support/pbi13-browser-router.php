<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

$root = dirname(__DIR__, 2);
$database = getenv('DB_DATABASE');
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite'
    || ! $database || realpath(dirname($database)) !== realpath($root.'/storage/framework/testing')
    || ! preg_match('/^pbi13-dusk-[a-f0-9]+\.sqlite$/', basename($database))) {
    http_response_code(404);

    return;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(getcwd().$path)) {
    return false;
}
if ($path === '/_pbi13-fixture/proof.png') {
    header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6l1sAAAAASUVORK5CYII=');

    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_method'] ?? null) === 'PUT'
    && preg_match('~^/pemerintah/antrean-pemeriksaan/\d+/penugasan$~', $path)
    && is_file($database.'.pbi13-race')) {
    // Both real requests reach their own server before either controller writes.
    $marker = $database.'.pbi13-'.(int) $_SERVER['SERVER_PORT'];
    touch($marker.'.ready');
    $deadline = microtime(true) + 15;
    while (! is_file($marker.'.release') && microtime(true) < $deadline) {
        usleep(20000);
    }
    if (! is_file($marker.'.release')) {
        http_response_code(504);

        return;
    }
}

define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->booted(function () use ($database) {
    config([
        'filesystems.disks.r2.key' => 'pbi13-fixture-key',
        'filesystems.disks.r2.secret' => 'pbi13-fixture-secret',
        'filesystems.disks.r2.bucket' => 'pbi13-fixture',
        'filesystems.disks.r2.endpoint' => 'https://r2.example.test',
    ]);
    $disk = Storage::build(['driver' => 'local', 'root' => dirname($database)]);
    $disk->buildTemporaryUrlsUsing(fn () => url('/_pbi13-fixture/proof.png'));
    Storage::set('r2', $disk);
});
$app->handleRequest(Request::capture());
