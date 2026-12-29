<?php

namespace Tests\Browser\PBI11;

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

abstract class PBI11TestCase extends DuskTestCase
{
    use IsolatesDuskEnvironment;
    use UsesTeamFixtures;
    use BuildsHistoryFixture;
    use SubmissionHistoryFixture;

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

            self::waitForPort(
                self::$driverPort,
                static::$chromeProcess,
                'ChromeDriver'
            );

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
        $owner = $this->fixtureUser('Pemohon PBI11', 'masyarakat');
        $other = $this->fixtureUser('Pemohon Lain PBI11', 'masyarakat');
        $ticket = 'P11-'.$this->runId;
        $pengajuan = $this->createHistorySubmission($owner->id, [
            'nomor_tiket' => $ticket, 'ringkasan_pengajuan' => 'Pengajuan PLTS Desa Uji',
            'status_terkini' => 'diperiksa', 'status_diperbarui_pada' => '2026-11-17 09:00:00',
        ]);
        $pengajuanLain = $this->createHistorySubmission($other->id, [
            'nomor_tiket' => $ticket.'-2', 'ringkasan_pengajuan' => 'Pengajuan PLTS Desa Lain',
            'status_terkini' => 'diajukan', 'status_diperbarui_pada' => '2026-11-17 08:00:00',
        ]);
        $this->remember('pengajuan_plts', $pengajuan, ['user_id' => $owner->id, 'nomor_tiket' => $ticket]);
        $this->remember('pengajuan_plts', $pengajuanLain, ['user_id' => $other->id, 'nomor_tiket' => $ticket.'-2']);

        // Reuse only the data builders. Both parent IDs are still private to this transaction.
        $this->seedLocations($pengajuan, $pengajuanLain);
        $this->seedHistory([$pengajuan, $pengajuanLain], [$owner, $other]);
        foreach (['lokasi_pengajuan', 'riwayat_status_pengajuan'] as $table) {
            $children = DB::table($table)->whereIn('pengajuan_id', [$pengajuan, $pengajuanLain]);
            foreach ($children->pluck('pengajuan_id', 'id') as $id => $parent) {
                $this->remember($table, $id, ['pengajuan_id' => $parent]);
            }
        }

        return compact('owner', 'other', 'ticket', 'pengajuan', 'pengajuanLain');
    }

    protected function appendHistory(array $entry): void
    {
        $this->insertOwned('riwayat_status_pengajuan', $entry, [
            'pengajuan_id' => $this->fixture['pengajuan'], 'diubah_oleh' => $this->fixture['owner']->id,
        ]);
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
        $socket = stream_socket_server(
            'tcp://127.0.0.1:0',
            $errno,
            $error
        );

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

            $socket = @fsockopen(
                '127.0.0.1',
                $port,
                $errno,
                $error,
                0.1
            );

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

    protected function login(Browser $browser, string $email): void
    {
        $this->clearBrowserSession($browser);
        $browser->visit('/login')->pause(2000)
            ->type('email', $email)->pause(2000)
            ->type('password', $this->fixturePasswords[$email])->pause(2000)
            ->press('Masuk')->pause(2000)
            ->waitUntil('window.location.pathname !== "/login"');
    }

    protected function navigationStatus(Browser $browser): ?int
    {
        return $browser->script(
            'return performance.getEntriesByType("navigation")[0].responseStatus;'
        )[0] ?? null;
    }

    protected function asApplicant(callable $scenario): void
    {
        $this->browse(function (Browser $browser) use ($scenario) {
            try {
                $this->login($browser, $this->fixture['owner']->email);
                $scenario($browser);
            } finally {
                $browser->pause(3000);
            }
        });
    }
}
