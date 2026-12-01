<?php

use App\Services\Pengajuan\FinalVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite') {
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
$app->bind(FinalVerification::class, fn () => new class extends FinalVerification
{
    public function outcomeFor(int $pengajuanId): ?string
    {
        return DB::table('pbi15_test_verifications')->where('pengajuan_id', $pengajuanId)
            ->where('is_final', true)->value('outcome');
    }
});
$app->handleRequest(Request::capture());
