<?php

namespace Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\DriverCommand;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;
use Throwable;

// Tile dummy hanya disediakan server uji lokal, tanpa meminta tile dari layanan publik.
if (PHP_SAPI === 'cli-server') {
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if (preg_match('~^/_map-dusk-tiles/\d+/\d+/\d+\.png$~', $uri)) {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $pixels = str_repeat("\0".str_repeat("\xe7\xf0\xf4", 256), 256);
        header('Content-Type: image/png');
        header('Cache-Control: no-store');
        echo "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 256, 256, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($pixels)).$chunk('IEND', '');

        return;
    }

    return require dirname(__DIR__, 2).'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
}

/**
 * Setup bersama Laravel Dusk untuk test browser PBI-03 dan PBI-04.
 * Jalankan seluruh test PBI-03: php artisan dusk --filter=PBI03TC
 * Jalankan seluruh test PBI-04: php artisan dusk --filter=PBI04TC
 * Seluruh fixture dan operasi tulis hanya menggunakan SQLite sementara.
 */
abstract class MapDuskTestCase extends DuskTestCase
{
    use BuildsMapFixture;

    protected array $fixture;

    protected array $extraFixtures = [];

    private static ?Process $testServer = null;

    private static ?string $testDatabase = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 2);
        if (is_file($root.'/public/hot') || ! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Hentikan Vite dev server, hapus public/hot yang usang, lalu jalankan npm.cmd run build.');
        }

        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder database uji tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        self::$testDatabase = $directory.'/map-dusk-'.$token.'.sqlite';
        $file = fopen(self::$testDatabase, 'x');
        if ($file === false) {
            throw new RuntimeException('Database SQLite uji tidak dapat dibuat.');
        }
        fclose($file);
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);

        try {
            $port = self::freePort();
            self::$driverPort = self::freePort();
            $environment = [
                'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
                'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
                'APP_CONFIG_CACHE' => $directory.'/map-dusk-config-'.$token.'.php',
                'APP_ROUTES_CACHE' => $directory.'/map-dusk-routes-'.$token.'.php',
                'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::$testDatabase, 'DB_URL' => '', 'DATABASE_URL' => '',
                'DB_FOREIGN_KEYS' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'cookie',
                'SESSION_COOKIE' => 'map_dusk_'.$token, 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
                'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4',
                'MAP_TILE_URL' => 'http://127.0.0.1:'.$port.'/_map-dusk-tiles/{z}/{x}/{y}.png',
                'MAP_ATTRIBUTION' => 'Tile dummy lokal untuk pengujian otomatis',
            ];
            foreach ($environment as $key => $value) {
                self::$originalEnvironment[$key] = [
                    'env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null, 'process' => getenv($key),
                ];
                $_ENV[$key] = $_SERVER[$key] = $value;
                putenv($key.'='.$value);
            }

            self::$testServer = new Process([
                PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public', __FILE__,
            ], $root.'/public', $environment);
            self::$testServer->setTimeout(null)->disableOutput();
            self::$testServer->start();
            self::waitForPort($port, self::$testServer, 'Server Laravel uji');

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

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--window-size=1920,1080', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling',
        ]);

        if (getenv('PPL_DUSK_HEADLESS') === '1') {
            $options->addArguments(['--headless=new']);
        }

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
        $this->extraFixtures = [];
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

    protected function openMap(Browser $browser, string $query = ''): void
    {
        $browser->resize(1920, 1400)->visit('/peta-wilayah'.$query)
            ->waitUntil('document.querySelector("[data-map-data-state]")?.dataset.mapDataState === "ready"', 20)
            ->waitUntil('document.querySelector("[data-boundary-state]")?.dataset.boundaryState === "ready"', 20)
            ->waitUntil('document.querySelector("[data-map-panel]").dataset.state === "ready"', 20)
            ->assertSee('Peta Wilayah Jawa Barat');
    }

    protected function mapData(Browser $browser): array
    {
        $response = $browser->driver->executeAsyncScript(
            'const done = arguments[arguments.length - 1]; fetch("/peta-wilayah/data?zoom=19", {headers:{Accept:"application/json"}}).then(async r => done({status:r.status, body:await r.json()})).catch(e => done({status:0, error:String(e)}));'
        );
        $this->assertSame(200, $response['status']);

        return $response['body'];
    }

    protected function representedLocations(array $features): int
    {
        return array_sum(array_map(fn ($feature) => $feature['type'] === 'cluster' ? $feature['count'] : 1, $features));
    }

    protected function clickArea(Browser $browser, string $selector): void
    {
        $browser->scrollIntoView('[data-region-map]')->pause(300);
        $point = $browser->driver->executeScript(<<<'JS'
            const path = document.querySelector(arguments[0]);
            if (!path) return null;
            const box = path.getBBox(), matrix = path.getScreenCTM();
            for (let y=.05; y<1; y+=.05) for (let x=.05; x<1; x+=.05) {
                const p = new DOMPoint(box.x+box.width*x, box.y+box.height*y).matrixTransform(matrix);
                const px=Math.round(p.x), py=Math.round(p.y);
                if (document.elementFromPoint(px, py) === path) return {x:px,y:py};
            }
            return null;
            JS, [$selector]);
        $this->assertNotNull($point, 'Area tidak mempunyai titik klik yang terlihat: '.$selector);
        $browser->driver->execute(DriverCommand::ACTIONS, ['actions' => [[
            'type' => 'pointer', 'id' => 'pbi03-mouse', 'parameters' => ['pointerType' => 'mouse'],
            'actions' => [
                ['type' => 'pointerMove', 'duration' => 100, 'origin' => 'viewport', 'x' => $point['x'], 'y' => $point['y']],
                ['type' => 'pointerDown', 'button' => 0], ['type' => 'pointerUp', 'button' => 0],
            ],
        ]]]);
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) throw new RuntimeException('Port uji tidak tersedia: '.$error);
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitForPort(int $port, Process $process, string $label): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) throw new RuntimeException($label.' gagal dimulai.');
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($socket !== false) { fclose($socket); return; }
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
                if (is_file($file)) unlink($file);
            }
            self::$testDatabase = null;
        }
        foreach (self::$originalEnvironment as $key => $original) {
            if ($original['env'] === null) unset($_ENV[$key]); else $_ENV[$key] = $original['env'];
            if ($original['server'] === null) unset($_SERVER[$key]); else $_SERVER[$key] = $original['server'];
            putenv($original['process'] === false ? $key : $key.'='.$original['process']);
        }
        self::$originalEnvironment = [];
    }

    protected function assertUnlocatedRegion(Browser $browser, array $region, int $total): array
    {
        $this->openMap($browser);
        $data = $this->mapData($browser);
        $this->assertSame($total, $data['summary']['total']);
        $this->assertSame($total - 1, $data['summary']['located']);
        $this->assertSame(1, $data['summary']['unlocated']);
        $this->assertSame($total - 1, $this->representedLocations($data['features']));
        $regionRecord = collect($data['list']['data'])->firstWhere('id', $region['id']);
        $this->assertNotNull($regionRecord);
        $this->assertNull($regionRecord['location']);

        return $regionRecord;
    }

    protected function assertUnavailableRow(Browser $browser, array $region, int $total): void
    {
        $browser->assertSeeIn('[data-map-data-status]', '1 lokasi belum tersedia')
            ->assertCount('[data-map-rows] tr', $total)
            ->assertSeeIn('[data-map-rows] tr[data-id="'.$region['id'].'"]', 'Belum tersedia')
            ->assertAttribute('[data-map-panel]', 'data-state', 'ready');
    }
}
