<?php

// This router runs only on TC2207's private Dusk server.
use Illuminate\Database\Connection;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_DATABASE') !== 'terangdesa_uji_tim' || getenv('DB_CONNECTION') !== 'mysql') {
    http_response_code(503);
    return;
}

// Depok can also be naturally empty. Only the explicit fallback title opts into isolation.
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/pemerintah/laporan/pratinjau'
    || ($_GET['kabupaten'] ?? null) !== '3276'
    || ! is_string($_GET['judul'] ?? null)
    || ! preg_match('/^PBI22-TEST-TC2207-[A-F0-9]{12} laporan isolasi$/D', $_GET['judul'])) {
    return require __DIR__.'/PBI22TestCase.php';
}

define('LARAVEL_START', microtime(true));
$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
// Scope only the preview request. Keep the real catalog and report calculations.
// Subqueries use the unfiltered builder so they can still identify Depok IDs.
Connection::resolverFor('mysql', static function ($pdo, $database, $prefix, $config) {
    return new class($pdo, $database, $prefix, $config) extends MySqlConnection {
        public function query()
        {
            return parent::query()->beforeQuery(function (Builder $query) {
                if ($query->from === 'wilayah') {
                    $query->where('kode_referensi', 'not like', '32.76.%');
                } elseif (in_array($query->from, ['pengajuan_plts as p', 'progres_elektrifikasi'], true)) {
                    $column = $query->from === 'pengajuan_plts as p' ? 'p.wilayah_id' : 'wilayah_id';
                    $depok = parent::query()->from('wilayah')->select('id')
                        ->where('kode_referensi', 'like', '32.76.%');
                    $query->whereNotIn($column, $depok);
                }
            });
        }
    };
});
$app->handleRequest(Request::capture());
