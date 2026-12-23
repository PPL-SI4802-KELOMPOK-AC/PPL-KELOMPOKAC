<?php

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'terangdesa_uji_tim') {
    http_response_code(503);
    return;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(getcwd().$path)) {
    return false;
}

define('LARAVEL_START', microtime(true));
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$request = Request::capture();

// TC-15-10 memakai server tersendiri. Gagalkan penulisan hanya pada permintaan
// penerapan di server itu. Struktur dan sesi database pengguna lain tidak diubah.
if (getenv('DUSK_TIM_FAIL_HISTORY') === '1' && $request->isMethod('POST')
    && preg_match('~^pemerintah/tindak-lanjut/\d+/draf/\d+/terapkan$~D', $request->path())) {
    $app->booted(function () use ($app) {
        $db = $app->make('db')->connection();
        if ($db->selectOne('SELECT DATABASE() AS nama')->nama !== 'terangdesa_uji_tim') {
            throw new RuntimeException('Database server uji tidak sesuai.');
        }
        $db->beforeExecuting(function ($sql, $bindings, $connection) {
            if (preg_match('/^insert into .riwayat_status_pengajuan./i', $sql)) {
                throw new QueryException($connection->getName(), $sql, $bindings, new RuntimeException('uji rollback'));
            }
        });
    });
}

$app->handleRequest($request);
