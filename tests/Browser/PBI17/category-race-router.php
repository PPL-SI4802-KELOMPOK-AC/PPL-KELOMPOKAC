<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 3);
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if ($uri !== '/' && is_file($root.'/public'.$uri)) {
    return false;
}

$runtime = getenv('PBI17_RUNTIME');
if (getenv('APP_ENV') !== 'testing' || ! $runtime || ! str_starts_with(basename($runtime), 'pbi17-dusk-')) {
    throw new RuntimeException('Router ini hanya untuk pengujian PBI 17.');
}

define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->booted(function () use ($runtime) {
    $connection = DB::connection();
    if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== $runtime.'/testing.sqlite') {
        throw new RuntimeException('Pengujian bersamaan memerlukan SQLite sementara PBI 17.');
    }

    $connection->beforeExecuting(function (string $sql) use ($runtime) {
        // Both controllers reach their real write after completing their reads.
        $action = match (true) {
            str_starts_with($sql, 'delete from "kategori_edukasi" ') => 'delete',
            str_starts_with($sql, 'update "artikel" set ') => 'assign',
            default => null,
        };
        if ($action === null) {
            return;
        }

        touch($runtime.'/'.$action.'.ready');
        $deadline = microtime(true) + 30;
        do {
            if (is_file($runtime.'/'.$action.'.release')) {
                return;
            }

            usleep(20000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException('Operasi kategori belum dilepas oleh pengujian: '.$action);
    });
});

$app->handleRequest(Request::capture());
