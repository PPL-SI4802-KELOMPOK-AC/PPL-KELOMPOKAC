<?php

namespace Tests\Browser\PBI12;

use Tests\Support\RunsLocalLaravelServer;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;
use Tests\Support\StaffAccessFixture;
use Throwable;

abstract class PBI12TestCase extends DuskTestCase
{
    use RunsLocalLaravelServer;

    private const SERVER_PREFIX = 'pbi12';

    use BuildsLoginFixture;

    use StaffAccessFixture;

    protected const PASSWORD_MASYARAKAT = '1234567890';

    protected const PASSWORD_PEMERINTAH = '1234567890';

    protected const PASSWORD_ADMIN = '123456780123456780';

    private static ?Process $testServer = null;

    private static ?string $testDatabase = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    protected array $fixture = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);

        if (
            is_file($root.'/public/hot')
            || ! is_file($root.'/public/build/manifest.json')
        ) {
            throw new RuntimeException(
                'Hentikan Vite dan pastikan public/build/manifest.json tersedia.'
            );
        }

        $directory = __DIR__.'/.runtime';

        $token = self::createDatabase($directory);

        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);

        try {
            $port = self::freePort();
            self::$driverPort = self::freePort();

            $environment = self::configureEnvironment($directory, $token, $port);
            self::startLaravelServer($root, $port, $environment);

            static::startChromeDriver(['--port='.self::$driverPort]);
            self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver');

            static::afterClass(function () {
                self::cleanUpTestEnvironment();
            });
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();

            throw $exception;
        }
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
        ]);

        if (! $this->hasHeadlessDisabled()) {
            $options->addArguments(['--headless=new']);
        }

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY,
                $options
            ),
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        Browser::$storeScreenshotsAt = __DIR__.'/.runtime';
        Browser::$storeConsoleLogAt = __DIR__.'/.runtime';
        Browser::$storeSourceAt = __DIR__.'/.runtime';

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(
            self::$testDatabase,
            DB::connection()->getDatabaseName()
        );

        $this->fixture = $this->rebuildFixture();
    }

    protected function tearDown(): void
    {
        try {
            static::closeAll();
            DB::disconnect('sqlite');
        } finally {
            parent::tearDown();
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

        if ($socket === false) {
            throw new RuntimeException('Port uji tidak tersedia: '.$error);
        }

        $port = (int) substr(
            strrchr(stream_socket_get_name($socket, false), ':'),
            1
        );

        fclose($socket);

        return $port;
    }

    private static function waitForPort(
        int $port,
        Process $process,
        string $label
    ): void {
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
            foreach ([
                self::$testDatabase,
                self::$testDatabase.'-wal',
                self::$testDatabase.'-shm',
            ] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            self::$testDatabase = null;
        }

        self::restoreEnvironment();
    }

    protected function clearBrowserSession(Browser $browser): void
    {
        $browser->visit('/login')->pause(2000);
        $browser->driver->manage()->deleteAllCookies();
    }

    protected function login(
        Browser $browser,
        string $email,
        string $password
    ): void {
        $this->submitCredentials($browser, $email, $password);
        $browser->waitUntil('window.location.pathname !== "/login"');
    }

    private function submitCredentials(Browser $browser, string $email, string $password): void
    {
        $browser->visit('/login')->pause(2000);
        $browser->type('email', $email)->pause(2000);
        $browser->type('password', $password)->pause(2000);
        $browser->press('Masuk')->pause(2000);
    }

    protected function assertRejectedLogin(string $email, string $password): void
    {
        $this->withFreshSession(function (Browser $browser) use ($email, $password) {
            $this->submitCredentials($browser, $email, $password);
            $browser->waitFor('#email-error');
            $browser->assertPathIs('/login')->assertSee('Email atau kata sandi salah');
        });
    }

    protected function assertForbiddenForResident(string $path): void
    {
        $this->browse(function (Browser $browser) use ($path) {
            try {
                $this->clearBrowserSession($browser);

                $this->login(
                    $browser,
                    'masyarakat.uji@example.test',
                    self::PASSWORD_MASYARAKAT
                );

                $browser->visit($path)->pause(2000);

                $status = $browser->script(
                    'return performance.getEntriesByType("navigation")[0].responseStatus;'
                )[0] ?? null;

                $this->assertSame(403, $status);
            } finally {
                $browser->pause(3000);
            }
        });
    }

    private static function createDatabase(string $directory): string
    {
        if (
            ! is_dir($directory)
            && ! mkdir($directory, 0777, true)
            && ! is_dir($directory)
        ) {
            throw new RuntimeException('Folder database uji tidak dapat dibuat.');
        }

        $token = bin2hex(random_bytes(8));
        self::$testDatabase = $directory.'/pbi12-dusk-'.$token.'.sqlite';

        $file = fopen(self::$testDatabase, 'x');

        if ($file === false) {
            throw new RuntimeException('Database SQLite uji tidak dapat dibuat.');
        }

        fclose($file);

        return $token;
    }

    protected function withFreshSession(callable $scenario): void
    {
        $this->browse(function (Browser $browser) use ($scenario) {
            try {
                $this->clearBrowserSession($browser);
                $scenario($browser);
            } finally {
                $browser->pause(3000);
            }
        });
    }
}
