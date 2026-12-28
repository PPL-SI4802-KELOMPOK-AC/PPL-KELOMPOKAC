<?php

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

trait ManagesAdminTestServer
{
    use IsolatesDuskEnvironment;

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException('Port uji tidak tersedia: '.$error);
        }
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitForPort(int $port, Process $process, string $label): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) {
                throw new RuntimeException($label.' gagal dimulai. Periksa PHP/ChromeDriver yang terpasang.');
            }
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }
        throw new RuntimeException($label.' belum siap setelah 10 detik.');
    }

    public static function cleanUpTestEnvironment(): void
    {
        self::$testServer?->stop();
        self::$testServer = null;
        if (self::$testDatabase !== null) {
            foreach ([self::$testDatabase, self::$testDatabase.'-wal', self::$testDatabase.'-shm'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            self::$testDatabase = null;
        }
        self::restoreEnvironment();
    }

    private static function configureEnvironment(string $directory, string $token, int $port): array
    {
        $environment = self::localEnvironment($directory, $token, $port) + [
            // Snapshot peta mempunyai store terpisah. Fixture memakai query builder
            // (tanpa event model), jadi tiap request harus membaca data skenario terbaru.
            'MAP_SNAPSHOT_CACHE_STORE' => 'array',
            'MAP_TILE_URL' => 'http://127.0.0.1:'.$port.'/_'.self::SERVER_PREFIX.'-tiles/{z}/{x}/{y}.png',
            'MAP_ATTRIBUTION' => 'Tile dummy lokal untuk pengujian otomatis',
        ];
        self::applyEnvironment($environment);

        return $environment;
    }

    private static function createDatabase(string $directory, string $token): void
    {
        self::$testDatabase = $directory.'/'.self::SERVER_PREFIX.'-dusk-'.$token.'.sqlite';
        $file = fopen(self::$testDatabase, 'x');
        if ($file === false) {
            throw new RuntimeException('Database SQLite uji tidak dapat dibuat.');
        }
        fclose($file);
    }

    private static function startAdminServer(string $root, string $directory, array $environment): void
    {
        $port = parse_url($environment['APP_URL'], PHP_URL_PORT);
        self::$testServer = new Process([
            PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public',
            static::SERVER_ROUTER,
        ], $root.'/public', $environment);
        self::$testServer->setTimeout(null)->disableOutput();
        self::$testServer->start();
        self::waitForPort($port, self::$testServer, 'Server Laravel uji');

        // Port sendiri agar tidak mengganggu ChromeDriver/PBI lain.
        static::startChromeDriver(['--port='.self::$driverPort, '--log-path='.$directory.'/'.self::SERVER_PREFIX.'-chrome.log']);
        self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver');
    }
}
