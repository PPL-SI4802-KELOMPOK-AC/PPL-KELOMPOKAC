<?php

namespace Tests\Browser\PBI24;

use Tests\Support\ManagesAdminTestServer;

use App\Models\StaffAccessProfile;
use App\Services\StaffProfileManager;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;
use Tests\Support\PBI24Fixture;
use Throwable;

// Router ini hanya aktif pada server PHP sementara yang dimulai oleh tes ini.
// Tile sintetis membuat tes dapat diulang tanpa membebani layanan pihak ketiga.
if (PHP_SAPI === 'cli-server') {
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if ($uri === '/_pbi24-data-fail') {
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Data dashboard belum dapat dimuat. Periksa koneksi lalu coba kembali.']);

        return;
    }
    if (preg_match('~^/_pbi24-tiles/\d+/\d+/\d+\.png$~', $uri)) {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $pixels = str_repeat("\0".str_repeat("\xe7\xf0\xf4", 256), 256);
        header('Content-Type: image/png');
        header('Cache-Control: no-store');
        echo "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 256, 256, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($pixels)).$chunk('IEND', '');

        return;
    }

    return require dirname(__DIR__, 3).'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
}

/**
 * Per TC: php artisan dusk --filter=TC2401Test; seluruhnya: php artisan dusk tests/Browser/PBI24
 * Chrome, server lokal, skema, dan fixture disiapkan di file ini.
 * Seluruh operasi tulis hanya menuju SQLite sementara, bukan MySQL/TiDB.
 */
abstract class PBI24TestCase extends DuskTestCase
{
    private const SERVER_PREFIX = 'pbi24';

    use ManagesAdminTestServer;

    use PBI24Fixture;

    protected const SERVER_ROUTER = __FILE__;

    protected const CHROME_ARGUMENTS = [];

    protected array $fixture;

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
        self::createDatabase($directory, $token);

        // Idempotent: membersihkan proses/berkas milik kelas ini juga saat setup gagal.
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);
        try {
            $port = self::freePort();
            self::$driverPort = self::freePort();
            $environment = self::configureEnvironment($directory, $token, $port);
            self::startAdminServer($root, $directory, $environment);
            static::afterClass(static function () {
                self::cleanUpTestEnvironment();
            });
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
    }

    /** Chrome selalu terlihat untuk PBI-24, tanpa mengubah DuskTestCase PBI lain. */
    protected function driver(): RemoteWebDriver
    {
        return $this->chromeDriver();
    }

    protected function chromeDriver(array $arguments = []): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--window-size=1920,1080', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling',
            ...static::CHROME_ARGUMENTS,
            ...$arguments,
        ]);

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
            15000,
            60000,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
        $this->assertSame('array', config('map.snapshot_cache_store'));
        $this->fixture = $this->buildAccessFixture();
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            parent::tearDown();
        }
    }

    protected function admin(Browser $b, string $path = '/admin/hak-akses'): void
    {
        $b->resize(1440, 1050)->pause($this->stepPause());
        $b->loginAs($this->fixture['admin']);
        $b->visit($path)->pause($this->stepPause());
        $b->waitFor('h1');
    }

    protected function createViaGui(Browser $b, string $name): StaffAccessProfile
    {
        $this->admin($b);
        $b->visit('/admin/hak-akses/tambah')->pause($this->stepPause());
        $b->typeSlowly('name', $name, $this->typingPause())->pause($this->stepPause());
        $b->typeSlowly('description', 'Profil tugas pendataan', $this->typingPause())->pause($this->stepPause());
        $b->check('permissions[]', 'wilayah.view')->pause($this->stepPause());
        $b->press('Tinjau dampak')->pause($this->stepPause());
        $b->waitForText('Tinjau perubahan profil');
        $this->confirmProfile($b);
        $b->assertSee($name);

        return StaffAccessProfile::where('name', $name)->firstOrFail();
    }

    protected function confirmProfile(Browser $b): void
    {
        $b->check('confirmed')->pause($this->stepPause());
        $b->press('Konfirmasi dan simpan')->pause($this->stepPause());
        $b->waitForLocation('/admin/hak-akses');
    }

    protected function assignViaGui(Browser $b, StaffAccessProfile $profile): void
    {
        $b->select('profile_id', (string) $profile->id)->pause($this->stepPause());
        $b->press('Tinjau penetapan')->pause($this->stepPause());
        $b->waitForText('Tinjau penetapan profil');
        $b->check('confirmed')->pause($this->stepPause());
        $b->press('Konfirmasi penetapan')->pause($this->stepPause());
        $b->waitForLocation('/admin/hak-akses')->assertSee('Profil petugas berhasil ditetapkan.');
    }

    protected function bind(StaffAccessProfile $profile): void
    {
        $data = $this->assignmentInput($this->fixture['staff'], $profile);
        app(StaffProfileManager::class)->assign($this->fixture['admin'], $data);
    }

    protected function request(Browser $b, string $method, string $url, array $data): array
    {
        $script = 'window.pbi24Result=null; fetch('.json_encode($url).',{method:'.json_encode($method).',headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":document.querySelector("input[name=_token]")?.value || ""},body:JSON.stringify('.json_encode($data).')}).then(async r=>window.pbi24Result={status:r.status,body:await r.json()})';
        $b->script($script);
        $b->waitUntil('window.pbi24Result !== null', 15);

        return $b->script('return window.pbi24Result')[0];
    }

    protected function capture(Browser $b, string $name): void
    {
        $b->pause($this->resultPause())->screenshot('PBI24-'.$name);
    }

    protected function stepPause(): int
    {
        $value = getenv('DUSK_STEP_PAUSE');

        return $value === false || $value === '' ? 3000 : max(0, (int) $value);
    }

    protected function typingPause(): int
    {
        $value = getenv('DUSK_TYPING_PAUSE');

        return $value === false || $value === '' ? 80 : max(0, (int) $value);
    }

    protected function resultPause(): int
    {
        $value = getenv('DUSK_RESULT_PAUSE');

        return $value === false || $value === '' ? 5000 : max(0, (int) $value);
    }
}
