<?php

namespace Tests\Browser\PBI19;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\HasGuiDemoBrowser;
use Tests\Support\StaffAccessFixture;
use Throwable;

// Router ini hanya aktif pada server PHP sementara yang dimulai oleh tes ini.
// Tile sintetis membuat tes dapat diulang tanpa membebani layanan pihak ketiga.
if (PHP_SAPI === 'cli-server') {
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if ($uri === '/_pbi19-data-fail') {
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Data dashboard belum dapat dimuat. Periksa koneksi lalu coba kembali.']);

        return;
    }
    if (preg_match('~^/_pbi19-tiles/\d+/\d+/\d+\.png$~', $uri)) {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $pixels = str_repeat("\0".str_repeat("\xe7\xf0\xf4", 256), 256);
        header('Content-Type: image/png');
        header('Cache-Control: no-store');
        echo "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 256, 256, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($pixels)).$chunk('IEND', '');

        return;
    }

    $root = dirname(__DIR__, 3);
    $public = $root.'/public';
    $path = rawurldecode($uri);
    if ($path !== '/' && is_file($public.$path)) {
        return false;
    }

    define('LARAVEL_START', microtime(true));
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    // Only the Dusk server ignores the workspace's active Vite dev marker.
    $app->afterResolving(Vite::class, static function (Vite $vite): void {
        $vite->useHotFile(getenv('PBI19_VITE_HOT_FILE'));
    });
    $app->handleRequest(Request::capture());

    return true;
}

/**
 * Jalankan: php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml
 * Chrome, server lokal, skema, dan fixture disiapkan di file ini.
 * Seluruh operasi tulis hanya menuju SQLite sementara, bukan MySQL/TiDB.
 */
trait PBI19TestCase
{
    use HasGuiDemoBrowser;
    use StaffAccessFixture;

    protected array $fixture;

    private static ?Process $testServer = null;

    private static ?string $testDatabase = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Aset Dusk belum tersedia. Jalankan npm.cmd run build, lalu ulangi pengujian.');
        }
        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder database uji tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        self::$testDatabase = $directory.'/pbi19-dusk-'.$token.'.sqlite';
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
            $environment = [
                'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
                'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
                'APP_CONFIG_CACHE' => $directory.'/pbi19-config-'.$token.'.php',
                'APP_ROUTES_CACHE' => $directory.'/pbi19-routes-'.$token.'.php',
                'PBI19_VITE_HOT_FILE' => $directory.'/pbi19-vite-'.$token.'.hot',
                'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::$testDatabase, 'DB_URL' => '', 'DATABASE_URL' => '',
                'DB_FOREIGN_KEYS' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'cookie',
                // Snapshot peta mempunyai store terpisah. Fixture memakai query builder
                // (tanpa event model), jadi tiap request harus membaca data skenario terbaru.
                'MAP_SNAPSHOT_CACHE_STORE' => 'array',
                'SESSION_COOKIE' => 'pbi19_dusk_'.$token, 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
                'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4',
                'MAP_TILE_URL' => 'http://127.0.0.1:'.$port.'/_pbi19-tiles/{z}/{x}/{y}.png',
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
                PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public',
                __FILE__,
            ], $root.'/public', $environment);
            self::$testServer->setTimeout(null)->disableOutput();
            self::$testServer->start();
            self::waitForPort($port, self::$testServer, 'Server Laravel uji');

            // Port sendiri agar tidak mengganggu ChromeDriver/PBI lain.
            static::startChromeDriver(['--port='.self::$driverPort, '--log-path='.$directory.'/pbi19-chrome.log']);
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

    /** Browser terlihat secara default untuk demo. */
    protected function driver(): RemoteWebDriver
    {
        $arguments = ['--window-size=1920,1080', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling'];
        if (getenv('PBI19_HEADLESS') === '1') {
            $arguments[] = '--headless=new';
            $arguments[] = '--disable-gpu';
        }

        $options = (new ChromeOptions)->addArguments($arguments);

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
        $this->fixture = $this->rebuildFixture();
    }

    protected function tearDown(): void
    {
        try {
            $this->holdGuiDemoResult();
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

    protected function ready(Browser $browser): void
    {
        $browser->waitUntil('document.querySelector("[data-government-dashboard]")?.dataset.state === "ready"', 20);
    }

    protected function open(Browser $browser, string $query = ''): void
    {
        $browser->resize(1440, 1050)->loginAs($this->fixture['pemerintah'])->visit('/pemerintah/dashboard'.$query);
        $this->ready($browser);
    }

    protected function dashboardData(Browser $browser): array
    {
        $browser->script('window.pbi19Data=null; fetch("/pemerintah/dashboard/data" + window.location.search, {headers:{Accept:"application/json"}}).then(r=>r.json()).then(d=>window.pbi19Data=d)');
        $browser->waitUntil('window.pbi19Data !== null', 20);

        return $browser->script('return window.pbi19Data')[0];
    }

    private function rebuildFixture(): array
    {
        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== self::$testDatabase) {
            throw new RuntimeException('Fixture PBI-19 hanya boleh memakai SQLite sementara milik tes ini.');
        }
        $this->resetStaffAccessFixture();
        foreach (['government_dashboard_views', 'progres_elektrifikasi', 'riwayat_status_pengajuan', 'lokasi_pengajuan', 'pengajuan_plts', 'wilayah', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->createUserAndRegionTables();
        $this->createDashboardActivityTables();
        $users = [];
        foreach (['pemerintah', 'masyarakat', 'admin'] as $role) {
            $user = new User(['name' => $role === 'pemerintah' ? 'Petugas ESDM Uji' : 'Akun '.$role,
                'email' => $role.'@pbi19.example.test', 'password' => 'password-khusus-uji']);
            $user->role = $role;
            $user->is_active = true;
            $user->save();
            $this->grantStaffFixture($user);
            $users[$role] = $user;
        }
        $region = DB::table('wilayah')->insertGetId(['nama_wilayah' => 'Mekarjaya', 'alamat_deskriptif' => 'Kabupaten Bandung, Jawa Barat', 'latitude' => '-6.9175', 'longitude' => '107.6191', 'jumlah_kk_terdampak' => 25]);
        $missing = DB::table('wilayah')->insertGetId(['nama_wilayah' => 'Desa Tanpa Lokasi', 'alamat_deskriptif' => 'Kabupaten Bandung, Jawa Barat', 'jumlah_kk_terdampak' => 10]);
        DB::table('wilayah')->insert(['nama_wilayah' => 'Desa Lama', 'alamat_deskriptif' => 'Kabupaten Bandung, Jawa Barat', 'latitude' => '-7.05', 'longitude' => '107.7', 'jumlah_kk_terdampak' => 5]);
        foreach ([['diajukan', $region, '2026-01-01'], ['diperiksa', $region, '2026-11-01'], ['selesai', $missing, '2025-12-31'], ['draft', $region, null]] as [$status, $id, $date]) {
            $submission = DB::table('pengajuan_plts')->insertGetId(['wilayah_id' => $id, 'status_terkini' => $status, 'status_diperbarui_pada' => '2030-01-01 00:00:00']);
            if ($date) {
                DB::table('riwayat_status_pengajuan')->insert(['pengajuan_id' => $submission, 'status_baru' => 'diajukan', 'jenis_tindakan' => 'pengajuan_baru', 'created_at' => $date.' 00:00:00']);
            }
        }

        return $users + compact('region');
    }

    protected function savedView(string $name, array $filters = [], ?User $owner = null): int
    {
        return ($owner ?? $this->fixture['pemerintah'])->governmentDashboardViews()
            ->create(['name' => $name, 'normalized_name' => strtolower($name)] + $filters)->id;
    }

    protected function secondGovernmentUser(): User
    {
        $user = new User(['name' => 'Petugas Kedua', 'email' => 'second@pbi19.example.test', 'password' => 'password-khusus-uji']);
        $user->role = 'pemerintah';
        $user->is_active = true;
        $user->save();
        $this->grantStaffFixture($user);

        return $user;
    }

    private function createDashboardActivityTables(): void
    {
        Schema::create('pengajuan_plts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('wilayah_id')->nullable();
            $t->string('status_terkini');
            $t->timestamp('status_diperbarui_pada');
        });
        Schema::create('lokasi_pengajuan', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pengajuan_id')->unique();
            $t->text('alamat_deskriptif')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 11, 7)->nullable();
        });
        Schema::create('riwayat_status_pengajuan', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pengajuan_id');
            $t->string('status_baru');
            $t->string('jenis_tindakan');
            $t->timestamp('created_at');
        });
        Schema::create('progres_elektrifikasi', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('wilayah_id');
            $t->unsignedBigInteger('pengajuan_id')->nullable();
            $t->unsignedBigInteger('dicatat_oleh');
            $t->string('status');
            $t->string('tahap_progres');
            $t->text('catatan_progres')->nullable();
            $t->date('tanggal_progres');
        });
    }

    private function createUserAndRegionTables(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        (require database_path('migrations/2026_11_28_000001_create_government_dashboard_views_table.php'))->up();
        Schema::create('wilayah', function (Blueprint $t) {
            $t->id();
            $t->string('kode_referensi')->nullable();
            $t->string('nama_wilayah');
            $t->text('alamat_deskriptif');
            $t->text('latitude')->nullable();
            $t->text('longitude')->nullable();
            $t->integer('jumlah_kk_terdampak')->nullable();
            $t->string('kondisi_listrik')->nullable();
        });
    }
}
