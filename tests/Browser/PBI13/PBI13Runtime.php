<?php

namespace Tests\Browser\PBI13;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Laravel\Dusk\OperatingSystem;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Throwable;

trait PBI13Runtime
{
    private static ?string $database = null;

    private static int $driverPort;

    private static array $processes = [];

    private static array $environment = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (is_file($root.'/public/hot') || ! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Hentikan Vite dev server lalu jalankan npm run build untuk pengujian Dusk.');
        }

        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori SQLite uji tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        self::$database = $directory.'/pbi13-dusk-'.$token.'.sqlite';
        $file = fopen(self::$database, 'x');
        if ($file === false) {
            throw new RuntimeException('Database SQLite uji tidak dapat dibuat.');
        }
        fclose($file);

        try {
            $port = self::testPort();
            $origin = 'http://127.0.0.1:'.$port;
            self::configureInspectionEnvironment($directory, $token, $origin);
            self::startTestServer($port, $root.'/public');

            self::startInspectionDriver($root);
        } catch (Throwable $error) {
            self::stopTestEnvironment();
            throw $error;
        }
    }

    #[AfterClass]
    public static function tearDownDuskClass(): void
    {
        try {
            parent::tearDownDuskClass();
        } finally {
            self::stopTestEnvironment();
        }
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(['--window-size=1440,1000', '--disable-gpu', '--no-sandbox']);
        if (! $this->hasHeadlessDisabled()) {
            $options->addArguments(['--headless=new']);
        }

        return RemoteWebDriver::create('http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options), 15000, 30000);
    }

    protected static function testPort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('Port untuk proses uji tidak tersedia.');
        }
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    protected static function startTestServer(int $port, string $public): void
    {
        self::startLocalProcess([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $public, static::SERVER_ROUTER], $public, $port);
    }

    private static function startLocalProcess(array $command, string $directory, int $port): void
    {
        $log = self::$database.'.'.$port.'.log';
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $directory);
        if (! is_resource($process)) {
            throw new RuntimeException('Proses uji gagal dimulai pada port '.$port.'.');
        }
        fclose($pipes[0]);
        self::$processes[] = [$process, $log];

        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! proc_get_status($process)['running']) {
                break;
            }
            $connection = @fsockopen('127.0.0.1', $port, timeout: 0.1);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(100000);
        }

        throw new RuntimeException('Proses uji belum siap pada port '.$port.'. '.trim((string) file_get_contents($log)));
    }

    private static function stopTestEnvironment(): void
    {
        foreach (array_reverse(self::$processes) as [$process, $log]) {
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            proc_close($process);
            unlink($log);
        }
        self::$processes = [];

        if (self::$database !== null) {
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                $file = self::$database.$suffix;
                if (is_file($file)) {
                    unlink($file);
                }
            }
            self::$database = null;
        }
        foreach (self::$environment as $key => [$env, $server, $process]) {
            unset($_ENV[$key], $_SERVER[$key]);
            if ($env !== null) {
                $_ENV[$key] = $env;
            }
            if ($server !== null) {
                $_SERVER[$key] = $server;
            }
            putenv($process === false ? $key : $key.'='.$process);
        }
        self::$environment = [];
    }

    private static function startInspectionDriver(string $root): void
    {
        self::$driverPort = self::testPort();
        $driver = getenv('PBI13_CHROMEDRIVER') ?: $root.'/vendor/laravel/dusk/bin/chromedriver-'.OperatingSystem::id();
        if (! getenv('PBI13_CHROMEDRIVER') && OperatingSystem::onWindows()) {
            $driver .= '.exe';
        }
        if (! is_file($driver)) {
            throw new RuntimeException('Jalankan php artisan dusk:chrome-driver dengan versi Chrome yang terpasang.');
        }
        self::startLocalProcess([$driver, '--port='.self::$driverPort], $root, self::$driverPort);
    }

    private static function configureInspectionEnvironment(string $directory, string $token, string $origin): void
    {
        foreach ([
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => $origin,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/pbi13-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/pbi13-routes-'.$token.'.php',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::$database, 'DB_URL' => '', 'DATABASE_URL' => '',
            'DB_FOREIGN_KEYS' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'cookie',
            'SESSION_COOKIE' => 'pbi13_dusk_'.$token, 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
            'QUEUE_CONNECTION' => 'sync', 'BCRYPT_ROUNDS' => '4',
        ] as $key => $value) {
            self::$environment[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }
    }
}
