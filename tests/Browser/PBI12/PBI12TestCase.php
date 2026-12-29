<?php

namespace Tests\Browser\PBI12;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Browser\SitiSupport\TeamDatabase;
use Tests\Browser\SitiSupport\UsesTeamFixtures;
use Tests\DuskTestCase;
use Tests\Support\IsolatesDuskEnvironment;
use Throwable;

abstract class PBI12TestCase extends DuskTestCase
{
    use IsolatesDuskEnvironment;
    use UsesTeamFixtures;

    private static ?Process $testServer = null;

    private static int $driverPort;

    private static array $serverEnvironment;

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
        $port = self::freePort();
        $environment = TeamDatabase::environment($directory, $port);
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori Dusk tidak tersedia.');
        }
        self::$serverEnvironment = $environment;
        self::applyEnvironment($environment);
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);

        try {
            self::$driverPort = self::freePort();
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

        $this->beginRun(__DIR__.'/.runtime');
        $root = dirname(__DIR__, 3);
        $port = (int) parse_url(self::$serverEnvironment['APP_URL'], PHP_URL_PORT);
        try {
            self::$testServer = new Process([
                PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public',
                dirname(__DIR__).'/SitiSupport/router.php',
            ], $root.'/public', ['SITI_FIXTURE_JOURNAL' => $this->journal] + self::$serverEnvironment);
            self::$testServer->setTimeout(null)->disableOutput();
            self::$testServer->start();
            self::waitForPort($port, self::$testServer, 'Laravel TiDB');
            $this->fixture = DB::transaction(fn () => $this->teamFixture());
        } catch (Throwable $error) {
            self::$testServer?->stop();
            self::$testServer = null;
            // Failed transactions roll back. Preserve the journal if commit was ambiguous.
            throw $error;
        }
    }

    private function teamFixture(): array
    {
        $masyarakat = $this->fixtureUser('Masyarakat Uji', 'masyarakat');
        $pemerintah = $this->fixtureUser('Pemerintah Uji', 'pemerintah');
        $this->grantRegionOnly($pemerintah);
        $admin = $this->fixtureUser('Admin Uji', 'admin');

        return compact('masyarakat', 'pemerintah', 'admin');
    }

    protected function tearDown(): void
    {
        try {
            static::closeAll();
        } finally {
            try {
                self::$testServer?->stop();
                self::$testServer = null;
                $this->cleanFixtures();
            } finally {
                parent::tearDown();
            }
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

        self::$serverEnvironment = [];
        self::restoreEnvironment();
    }

    protected function clearBrowserSession(Browser $browser): void
    {
        $browser->visit('/login')->pause(2000);
        $browser->driver->manage()->deleteAllCookies();
    }

    protected function login(Browser $browser, User $user): void
    {
        $this->submitCredentials($browser, $user->email, $this->fixturePasswords[$user->email]);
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

                $this->login($browser, $this->fixture['masyarakat']);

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
