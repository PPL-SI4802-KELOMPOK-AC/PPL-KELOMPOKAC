<?php

namespace Tests\Browser\PBI21;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

trait ProgressEnvironment
{
    private static ?Process $testServer = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    private static array $temporaryCacheFiles = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (is_file($root.'/public/hot') || ! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Hentikan Vite dev server, hapus public/hot yang usang, lalu jalankan npm.cmd run build.');
        }

        self::prepareTiDBEnvironment($root);
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--window-size=1920,1080', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling',
            ...static::CHROME_ARGUMENTS,
        ]);

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
            15000,
            60000,
        );
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) throw new RuntimeException('Port uji PBI-21 tidak tersedia: '.$error);
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitForPort(int $port, Process $process, string $label): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) throw new RuntimeException($label.' gagal dimulai. Periksa PHP/ChromeDriver.');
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
        foreach (self::$temporaryCacheFiles as $file) {
            if (is_file($file)) unlink($file);
        }
        self::$temporaryCacheFiles = [];
        foreach (self::$originalEnvironment as $key => $original) {
            if ($original['env'] === null) unset($_ENV[$key]);
            else $_ENV[$key] = $original['env'];
            if ($original['server'] === null) unset($_SERVER[$key]);
            else $_SERVER[$key] = $original['server'];
            putenv($original['process'] === false ? $key : $key.'='.$original['process']);
        }
        self::$originalEnvironment = [];
    }

    private static function environmentValue(string $key): string|false
    {
        $value = getenv($key);
        if ($value !== false) return $value;

        return $_ENV[$key] ?? $_SERVER[$key] ?? false;
    }

    private static function startTestEnvironment(array $environment, int $port, string $logPath, string $label): void
    {
        $root = dirname(__DIR__, 3);
        foreach ($environment as $key => $value) {
            self::$originalEnvironment[$key] = [
                'env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null, 'process' => getenv($key),
            ];
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }
        self::$temporaryCacheFiles = [$environment['APP_CONFIG_CACHE'], $environment['APP_ROUTES_CACHE']];
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);

        try {
            self::$testServer = new Process([
                PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public', static::SERVER_ROUTER,
            ], $root.'/public', $environment);
            self::$testServer->setTimeout(null)->disableOutput();
            self::$testServer->start();
            self::waitForPort($port, self::$testServer, 'Server Laravel uji '.$label);
            static::startChromeDriver(['--port='.self::$driverPort, '--log-path='.$logPath]);
            self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver '.$label);
            static::afterClass(static function () {
                self::cleanUpTestEnvironment();
            });
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
    }

    private static function prepareTiDBEnvironment(string $root): void
    {
        $settings = \Dotenv\Dotenv::createArrayBacked($root)->safeLoad();
        $database = self::environmentValue('DB_DUSK_DATABASE');
        if ($database === false) {
            $database = $settings['DB_DUSK_DATABASE'] ?? null;
        }
        if ($database !== 'terangdesa_uji_tim') {
            throw new RuntimeException('Dusk dihentikan. DB_DUSK_DATABASE harus terangdesa_uji_tim.');
        }

        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder cache server Dusk PBI-21 tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        $port = self::freePort();
        self::$driverPort = self::freePort();
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/pbi21-tidb-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/pbi21-tidb-routes-'.$token.'.php',
            'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'DB_URL' => '', 'DATABASE_URL' => '',
            'SESSION_DRIVER' => 'cookie', 'SESSION_COOKIE' => 'pbi21_tidb_dusk_'.$token,
            'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
            'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4', 'MAP_SNAPSHOT_CACHE_STORE' => 'array',
            'MAP_TILE_URL' => 'http://127.0.0.1:'.$port.'/_pbi21-tiles/{z}/{x}/{y}.png',
            'MAP_ATTRIBUTION' => 'Tile dummy lokal untuk pengujian otomatis PBI-21',
        ];
        foreach (['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SOCKET', 'DB_CHARSET', 'DB_COLLATION', 'DB_CONNECT_TIMEOUT', 'MYSQL_ATTR_SSL_CA'] as $key) {
            $value = self::environmentValue($key);
            if ($value === false) {
                $value = $settings[$key] ?? false;
            }
            if ($value !== false) $environment[$key] = $value;
        }
        self::startTestEnvironment($environment, $port, $directory.'/pbi21-chrome-'.$token.'.log', 'TiDB PBI-21');
    }
}
