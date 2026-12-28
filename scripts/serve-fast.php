<?php

use Symfony\Component\Process\Process;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$port = filter_var($argv[1] ?? 8000, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
if ($port === false || $argc > 2) {
    fwrite(STDERR, "Contoh penggunaan: composer serve:fast -- 8001\n");
    exit(1);
}

$existing = @stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 0.5);
if ($existing) {
    fclose($existing);
    $alternative = $port === 8001 ? 8002 : 8001;
    fwrite(STDERR, "Port $port sedang dipakai. Hentikan server lama atau coba composer serve:fast -- $alternative\n");
    exit(1);
}

// Probe the same PHP configuration and working directory used by the server.
$public = $root.'/public';
$php = [PHP_BINARY, '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1',
    '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.revalidate_freq=0'];
$probe = static fn (array $command) => new Process([
    ...$command, '-r', "exit(function_exists('opcache_get_status') && opcache_get_status(false) ? 0 : 1);",
], $public);
if ($probe($php)->run() !== 0) {
    $dll = dirname(PHP_BINARY).'/ext/php_opcache.dll';
    $extension = PHP_OS_FAMILY === 'Windows' && is_file($dll) ? $dll : 'opcache';
    array_push($php, '-d', 'zend_extension='.$extension);
    if ($probe($php)->run() !== 0) {
        fwrite(STDERR, "OPcache tidak tersedia di PHP ini. Periksa modul OPcache atau gunakan php artisan serve.\n");
        exit(1);
    }
}

$router = $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
$server = new Process([...$php, '-S', "127.0.0.1:$port", $router], $public);
$server->setTimeout(null);
echo "OPcache aktif. Tekan Ctrl+C untuk berhenti.\n";
exit($server->run(static function (string $type, string $output): void {
    fwrite($type === Process::ERR ? STDERR : STDOUT, $output);
}));
