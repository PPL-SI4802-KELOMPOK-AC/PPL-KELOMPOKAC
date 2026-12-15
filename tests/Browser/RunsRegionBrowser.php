<?php

namespace Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\ManagesAdminTestServer;
use Throwable;

/** Satu server, ChromeDriver, dan berkas SQLite sementara untuk setiap kelas TC. */
trait RunsRegionBrowser
{
    use ManagesAdminTestServer;

    private static ?string $testDatabase = null;

    private static ?Process $testServer = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 2);
        $directory = self::testingDirectory($root);
        $token = bin2hex(random_bytes(8));
        self::createDatabase($directory, $token);
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);

        try {
            self::$driverPort = self::freePort();
            $environment = self::configureEnvironment($directory, $token, self::freePort());
            self::startAdminServer($root, $directory, $environment);
            // Pakai driver bawaan DuskTestCase dengan port khusus tes ini.
            self::applyEnvironment(['DUSK_DRIVER_URL' => 'http://127.0.0.1:'.self::$driverPort]);
            static::afterClass(static fn () => self::cleanUpTestEnvironment());
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
    }

    private static function testingDirectory(string $root): string
    {
        $build = $root.'/public/build/manifest.json';
        if (! is_file($build) || is_file($root.'/public/hot')) {
            throw new RuntimeException('Hentikan Vite dan jalankan npm run build sebelum menjalankan Dusk.');
        }

        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Tidak dapat membuat direktori SQLite untuk tes wilayah.');
        }

        return $directory;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(self::$testDatabase, $connection->getDatabaseName());
        $this->beforeApplicationDestroyed(static fn () => DB::disconnect('sqlite'));
        $this->assertSame('array', config('map.snapshot_cache_store'));
        $this->fixture = $this->rebuildFixture();
    }

    /** Jeda demo per langkah, dalam milidetik. Isi 0 untuk menjalankan tanpa jeda. */
    protected function stepPause(): int
    {
        $value = getenv('DUSK_STEP_PAUSE');

        return $value !== false && ctype_digit($value) ? min((int) $value, 10000) : 2000;
    }

    protected function captureRegion(Browser $browser, string $name): void
    {
        $folder = strtoupper(self::SERVER_PREFIX);
        $delay = (int) (getenv($folder.'_DEMO_PAUSE') ?: self::CAPTURE_PAUSE);
        $browser->pause(max($this->stepPause(), $delay))->screenshot($folder.'/'.$name);

        // Rekam halaman utuh, termasuk bagian formulir di bawah viewport desktop.
        $devTools = new ChromeDevToolsDriver($browser->driver);
        $size = $devTools->execute('Page.getLayoutMetrics')['cssContentSize'];
        $image = $devTools->execute('Page.captureScreenshot', [
            'format' => 'png', 'captureBeyondViewport' => true,
            'clip' => ['x' => 0, 'y' => 0, 'width' => $size['width'], 'height' => $size['height'], 'scale' => 1],
        ]);
        file_put_contents(Browser::$storeScreenshotsAt.'/'.$folder.'/'.$name.'-full.png', base64_decode($image['data']));
    }
}
