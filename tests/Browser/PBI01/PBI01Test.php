<?php

namespace Tests\Browser\PBI01;

use App\Models\Wilayah;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;
use Throwable;

/**
 * Jalankan: php artisan dusk --filter=PBI01Test
 * Chrome, server lokal, skema, dan fixture disiapkan di file ini.
 * Seluruh operasi tulis hanya menuju SQLite sementara, bukan MySQL/TiDB.
 */
class PBI01Test extends DuskTestCase
{
    use ManagesRegionFixture;

    use \Tests\Support\StaffAccessFixture;
    private array $fixture;

    private static ?Process $testServer = null;

    private static ?string $testDatabase = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (is_file($root.'/public/hot') || ! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Hentikan Vite dev server, hapus public/hot yang usang, lalu jalankan npm.cmd run build.');
        }
        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder database uji tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        self::$testDatabase = $directory.'/pbi01-dusk-'.$token.'.sqlite';
        $file = fopen(self::$testDatabase, 'x');
        if ($file === false) {
            throw new RuntimeException('Database SQLite uji tidak dapat dibuat.');
        }
        fclose($file);

        // Idempotent: membersihkan proses/berkas milik kelas ini juga saat setup gagal.
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);
        try {
            $port = self::freePort();
            self::$driverPort = self::freePort();
            $environment = self::configureEnvironment($directory, $token, $port);
            self::$testServer = new Process([
                PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public',
                $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
            ], $root.'/public', $environment);
            self::$testServer->setTimeout(null)->disableOutput();
            self::$testServer->start();
            self::waitForPort($port, self::$testServer, 'Server Laravel uji');

            // Port sendiri agar tidak mengganggu ChromeDriver/PBI lain.
            static::startChromeDriver(['--port='.self::$driverPort]);
            self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver');
            static::afterClass(static function () {
                self::cleanUpTestEnvironment();
            });
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
    }

    /** Chrome selalu terlihat untuk PBI-01, tanpa mengubah DuskTestCase PBI lain. */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--window-size=1920,1080', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling',
        ]);

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
        );
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
        $this->fixture = $this->rebuildFixture();
    }

    protected function tearDown(): void
    {
        try {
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

    /** TC-17-01 | Normal: tambah desa dengan koordinat dan KK yang valid. */
    public function test_tc_17_01_tambah_wilayah(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->fillForm($browser);
            $browser->click('[data-save]');
            $browser->waitForText('Wilayah berhasil ditambahkan.')
                ->waitForTextIn('[data-rows]', 'Desa Harapan Uji')
                ->pause($this->stepPause());
            $this->assertDatabaseHas('wilayah', ['nama_wilayah' => 'Desa Harapan Uji',
                'jumlah_kk_terdampak' => 25, 'created_by' => $this->fixture['petugas']->id]);
            $browser->refresh()->waitForTextIn('[data-rows]', 'Desa Harapan Uji');
            $this->capture($browser, 'TC-17-01-tambah-berhasil');
        });
    }

    /** TC-17-02 | Normal: edit KK Mekarjaya; riwayat masyarakat tetap utuh. */
    public function test_tc_17_02_edit_wilayah(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $browser->click('button[aria-label="Edit Mekarjaya"]')
                ->waitUntil('document.querySelector("#nama_wilayah").value === "Mekarjaya" && !document.querySelector("#jumlah_kk_terdampak").disabled')
                ->pause($this->stepPause());
            $browser->typeSlowly('jumlah_kk_terdampak', '42', $this->typingPause())->pause($this->stepPause());
            $browser->click('[data-save]');
            $browser->waitForText('Perubahan wilayah berhasil disimpan.')
                ->waitForTextIn($this->row('mekarjaya'), '42')
                ->pause($this->stepPause());
            $browser->refresh()->waitForTextIn($this->row('mekarjaya'), '42');
            $this->capture($browser, 'TC-17-02-edit-kk-berhasil');
        });
        $this->assertDatabaseHas('wilayah', ['id' => $this->fixture['mekarjaya']->id, 'jumlah_kk_terdampak' => 42,
            'created_by' => $this->fixture['petugas']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }

    /** TC-17-03 | Normal: setujui dialog hapus untuk desa tanpa relasi. */
    public function test_tc_17_03_hapus_wilayah(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $browser->click('button[aria-label="Hapus Desa Uji Hapus"]')->waitForDialog();
            $browser->assertDialogOpened('Hapus wilayah “Desa Uji Hapus”? Tindakan ini tidak dapat dibatalkan.')
                ->pause($this->stepPause());
            $browser->acceptDialog();
            $browser->waitForText('Wilayah berhasil dihapus.')
                ->waitUntilMissing($this->row('hapus'))
                ->assertDontSeeIn('[data-rows]', 'Desa Uji Hapus');
            $browser->refresh()->waitForTextIn('[data-rows]', 'Mekarjaya');
            $browser->assertMissing($this->row('hapus'));
            $this->capture($browser, 'TC-17-03-hapus-berhasil');
        });
        $this->assertDatabaseMissing('wilayah', ['id' => $this->fixture['hapus']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }

    /** TC-17-04 | Pengecualian: nama desa/alamat yang memuat kecamatan kosong. */
    public function test_tc_17_04_kolom_wajib_kosong(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->fillForm($browser);
            $browser->clear('nama_wilayah')->pause($this->stepPause());
            $browser->clear('alamat_deskriptif')->pause($this->stepPause());
            $browser->click('[data-save]');
            $browser->waitForTextIn('#error-nama_wilayah', 'Nama wilayah wajib diisi.');
            $browser->assertSeeIn('#error-alamat_deskriptif', 'Alamat lengkap wajib diisi.')
                ->assertAttribute('#nama_wilayah', 'aria-invalid', 'true')
                ->pause($this->stepPause());
            $this->capture($browser, 'TC-17-04-validasi-wajib');
            $this->confirmCancellation($browser);
        });
        $this->assertDatabaseCount('wilayah', 2);
    }

    /** TC-17-05 | Pengecualian: lintang >90 dan bujur >180 ditolak. */
    public function test_tc_17_05_koordinat_tidak_valid(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->fillForm($browser);
            $browser->typeSlowly('latitude', '91', $this->typingPause())->pause($this->stepPause());
            $browser->typeSlowly('longitude', '181', $this->typingPause())->pause($this->stepPause());
            $browser->click('[data-save]');
            $browser->waitForTextIn('#error-latitude', 'Masukkan angka antara -90 dan 90');
            $browser->assertSeeIn('#error-longitude', 'Masukkan angka antara -180 dan 180')
                ->assertAttribute('#longitude', 'aria-invalid', 'true')
                ->pause($this->stepPause());
            $this->capture($browser, 'TC-17-05-validasi-koordinat');
            $this->confirmCancellation($browser);
        });
        $this->assertDatabaseCount('wilayah', 2);
    }

    /** TC-17-06 | Pengecualian: batalkan dialog native, data tetap ada. */
    public function test_tc_17_06_batal_hapus(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $browser->click('button[aria-label="Hapus Desa Uji Hapus"]')->waitForDialog();
            $browser->assertDialogOpened('Hapus wilayah “Desa Uji Hapus”? Tindakan ini tidak dapat dibatalkan.')
                ->pause($this->stepPause());
            $browser->dismissDialog()->assertSeeIn($this->row('hapus'), 'Desa Uji Hapus');
            $browser->refresh()->waitForTextIn($this->row('hapus'), 'Desa Uji Hapus');
            $this->capture($browser, 'TC-17-06-batal-hapus-data-utuh');
        });
        $this->assertDatabaseHas('wilayah', ['id' => $this->fixture['hapus']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }

    /** TC-17-07 | Pengecualian: akun Masyarakat mendapat HTTP 403. */
    public function test_tc_17_07_akses_masyarakat_ditolak(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1920, 1400)->loginAs($this->fixture['masyarakat']);
            $browser->visit('/pemerintah/wilayah')->waitForText('403');
            $browser->assertSee('HANYA AKUN PEMERINTAH')->assertMissing('[data-region-manager]');
            $status = $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; fetch("/pemerintah/wilayah").then(r => done(r.status)).catch(() => done(0));');
            $this->assertSame(403, $status);
            $this->capture($browser, 'TC-17-07-masyarakat-403');
        });
        $this->assertDatabaseCount('wilayah', 2);
    }

    private function openManager(Browser $browser): void
    {
        $browser->resize(1920, 1400)->loginAs($this->fixture['petugas']);
        $browser->visit('/pemerintah/wilayah')->waitForTextIn('[data-list-status]', '2 wilayah ditemukan');
        $browser->assertSee('Kelola data wilayah')->assertSee('Petugas ESDM Uji')->pause($this->stepPause());
    }

    private function fillForm(Browser $browser): void
    {
        foreach ($this->regionPayload() as $name => $value) {
            if ($name === 'kondisi_listrik') {
                $browser->select($name, $value);
            } else {
                $browser->typeSlowly($name, (string) $value, $this->typingPause());
            }
            $browser->pause($this->stepPause());
        }
    }

    /** Jeda demo per langkah, dalam milidetik. Isi 0 untuk menjalankan tanpa jeda. */
    private function stepPause(): int
    {
        $value = getenv('DUSK_STEP_PAUSE');

        return $value !== false && ctype_digit($value) ? min((int) $value, 10000) : 2000;
    }

    private function typingPause(): int
    {
        return min(100, intdiv($this->stepPause(), 40));
    }

    private function row(string $fixture): string
    {
        return '[data-rows] tr[data-id="'.$this->fixture[$fixture]->id.'"]';
    }

    private function capture(Browser $browser, string $name): void
    {
        $browser->script('window.scrollTo(0, 0);');
        $browser->pause(max($this->stepPause(), (int) (getenv('PBI01_DEMO_PAUSE') ?: 750)))
            ->screenshot('PBI01/'.$name);
        // Rekam halaman utuh, termasuk bagian formulir di bawah viewport desktop.
        $devTools = new ChromeDevToolsDriver($browser->driver);
        $size = $devTools->execute('Page.getLayoutMetrics')['cssContentSize'];
        $image = $devTools->execute('Page.captureScreenshot', [
            'format' => 'png', 'captureBeyondViewport' => true,
            'clip' => ['x' => 0, 'y' => 0, 'width' => $size['width'], 'height' => $size['height'], 'scale' => 1],
        ]);
        file_put_contents(Browser::$storeScreenshotsAt.'/PBI01/'.$name.'-full.png', base64_decode($image['data']));
    }

    private static function configureEnvironment(string $directory, string $token, int $port): array
    {
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/pbi01-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/pbi01-routes-'.$token.'.php',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::$testDatabase, 'DB_URL' => '', 'DATABASE_URL' => '',
            'DB_FOREIGN_KEYS' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'cookie',
            'SESSION_COOKIE' => 'pbi01_dusk_'.$token, 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4',
        ];
        foreach ($environment as $key => $value) {
            self::$originalEnvironment[$key] = [
                'env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null, 'process' => getenv($key),
            ];
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }

        return $environment;
    }

    private function confirmCancellation(Browser $browser): void
    {
        $browser->click('[data-cancel]')->waitForDialog();
        $browser->pause($this->stepPause())->acceptDialog();
    }
}
