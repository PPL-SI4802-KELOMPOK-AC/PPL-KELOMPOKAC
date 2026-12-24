<?php

namespace Tests\Browser\PBI10;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\IsolatedDuskApplication;
use Throwable;

trait HistoryEnvironment
{
    private static ?Process $testServer = null;

    private static ?string $testDatabase = null;

    private static ?string $testStorage = null;

    private static array $testCacheFiles = [];

    private static int $driverPort;

    private static string $baseUrl;

    private static array $originalEnvironment = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder database uji PBI10 tidak dapat dibuat.');
        }

        $token = bin2hex(random_bytes(8));
        self::$testDatabase = $directory.'/pbi10-dusk-'.$token.'.sqlite';
        self::$testStorage = $directory.'/pbi10-storage-'.$token;
        $file = fopen(self::$testDatabase, 'x');
        if ($file === false) {
            throw new RuntimeException('Database SQLite uji PBI10 tidak dapat dibuat.');
        }
        fclose($file);

        $filesystem = new Filesystem;
        foreach (['app', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $path) {
            $filesystem->ensureDirectoryExists(self::$testStorage.'/'.$path);
        }

        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);
        try {
            $port = self::freePort();
            self::$driverPort = self::freePort();
            self::$baseUrl = 'http://127.0.0.1:'.$port;
            self::$testCacheFiles = [
                $directory.'/pbi10-config-'.$token.'.php',
                $directory.'/pbi10-routes-'.$token.'.php',
            ];
            $environment = self::configureEnvironment($directory, $token, $port);
            self::$testServer = new Process([
                PHP_BINARY,
                '-S',
                '127.0.0.1:'.$port,
                '-t',
                $root.'/public',
                $root.'/tests/Support/IsolatedDuskRouter.php',
            ], $root.'/public', $environment);
            self::$testServer->setTimeout(null)->disableOutput();
            self::$testServer->start();
            self::waitForPort($port, self::$testServer, 'Server Laravel PBI10');

            static::startChromeDriver(['--port='.self::$driverPort]);
            self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver PBI10');
            static::afterClass(static fn () => self::cleanUpTestEnvironment());
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
    }

    public function createApplication()
    {
        $app = IsolatedDuskApplication::fromEnvironment();
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--disable-gpu',
            '--window-size=1920,1080',
            '--disable-smooth-scrolling',
            '--blink-settings=imagesEnabled=false',
        ]);

        if (getenv('PPL_DUSK_HEADLESS') === '1') {
            $options->addArguments(['--headless=new']);
        }

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
        );
    }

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
                throw new RuntimeException($label.' gagal dimulai.');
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

        if (self::$testStorage !== null) {
            (new Filesystem)->deleteDirectory(self::$testStorage);
            self::$testStorage = null;
        }

        foreach (self::$testCacheFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        self::$testCacheFiles = [];

        foreach (self::$originalEnvironment as $key => $original) {
            if ($original['env'] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $original['env'];
            }
            if ($original['server'] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $original['server'];
            }
            putenv($original['process'] === false ? $key : $key.'='.$original['process']);
        }
        self::$originalEnvironment = [];
    }

    private static function configureEnvironment(string $directory, string $token, int $port): array
    {
        $environment = [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_URL' => self::$baseUrl,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => self::$testCacheFiles[0],
            'APP_ROUTES_CACHE' => self::$testCacheFiles[1],
            'LARAVEL_STORAGE_PATH' => self::$testStorage,
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => self::$testDatabase,
            'DB_URL' => '',
            'DATABASE_URL' => '',
            'DB_FOREIGN_KEYS' => 'true',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'file',
            'SESSION_COOKIE' => 'pbi10_dusk_'.$token,
            'SESSION_SECURE_COOKIE' => 'false',
            'SESSION_DOMAIN' => 'null',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4',
            'FILESYSTEM_DISK' => 'local',
            'R2_ACCESS_KEY_ID' => 'pbi10-test-key',
            'R2_SECRET_ACCESS_KEY' => 'pbi10-test-secret',
            'R2_BUCKET' => 'pbi10-test-bucket',
            'R2_ENDPOINT' => self::$baseUrl,
            'MAP_TILE_URL' => self::$baseUrl.'/_pbi10-tiles/{z}/{x}/{y}.png',
        ];

        foreach ($environment as $key => $value) {
            self::$originalEnvironment[$key] = [
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
                'process' => getenv($key),
            ];
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }

        return $environment;
    }
}
