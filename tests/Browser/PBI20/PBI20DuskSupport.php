<?php

namespace Tests\Browser\PBI20;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\HasGuiDemoBrowser;
use Throwable;

function pbi20Application(string $database, string $url, string $key): Application
{
    $root = dirname(__DIR__, 3);
    if (! is_file($database) || ! str_starts_with(basename($database), 'pbi20-dusk-')) {
        throw new RuntimeException('PBI-20 requires its own temporary SQLite file.');
    }

    $app = require $root.'/bootstrap/app.php';
    $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
    {
        public function bootstrap(Application $app): void {}
    });
    $app->useConfigPath($root.'/config');
    $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($database, $url, $key) {
        $app->detectEnvironment(static fn () => 'testing');
        $app['config']->set([
            'app.env' => 'testing',
            'app.url' => $url,
            'app.key' => $key,
            'app.debug' => false,
            'database.default' => 'pbi20',
            'database.connections' => ['pbi20' => [
                'driver' => 'sqlite', 'database' => $database, 'foreign_key_constraints' => true,
            ]],
            'filesystems.disks.r2' => ['driver' => 'local', 'root' => $database.'-artifacts/evidence', 'throw' => true],
            'cache.default' => 'array',
            'session.driver' => 'cookie',
            'session.cookie' => 'pbi20_dusk_'.hash('sha256', $database),
            'session.domain' => null,
            'session.secure' => false,
            'logging.default' => 'null',
            'view.compiled' => $database.'-artifacts',
            'hashing.bcrypt.rounds' => 4,
        ]);
    });
    $app->afterResolving(Vite::class, static fn (Vite $vite) => $vite->useHotFile($database.'-unused.hot'));

    return $app;
}

if (PHP_SAPI === 'cli-server') {
    $root = dirname(__DIR__, 3);
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if (preg_match('~^/(?:build/assets|pbi20)/[\w.-]+$~D', $path) && is_file($root.'/public'.$path)) {
        return false;
    }

    require $root.'/vendor/autoload.php';
    pbi20Application(getenv('PBI20_DUSK_DATABASE'), getenv('PBI20_DUSK_URL'), getenv('PBI20_DUSK_KEY'))
        ->handleRequest(Request::capture());

    return true;
}

trait PBI20DuskSupport
{
    use HasGuiDemoBrowser;
    protected const URL = '/pemerintah/kandidat-prioritas';

    private static ?Process $server = null;

    private static string $database;

    private static string $url;

    private static string $key;

    private static int $driverPort;

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Aset Vite belum tersedia. Jalankan build proyek sebelum tes Dusk.');
        }
        $database = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pbi20-dusk-'.bin2hex(random_bytes(12)).'.sqlite';
        $file = fopen($database, 'x');
        if ($file === false) {
            throw new RuntimeException('Tidak dapat membuat SQLite sementara PBI-20.');
        }
        fclose($file);
        self::$database = $database;
        register_shutdown_function(static fn () => self::cleanUpTestEnvironment());

        try {
            mkdir($database.'-artifacts');
            $port = self::freePort();
            self::$url = 'http://127.0.0.1:'.$port;
            self::$key = 'base64:'.base64_encode(random_bytes(32));
            self::$server = new Process([
                PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public', __FILE__,
            ], $root.'/public', [
                'PBI20_DUSK_DATABASE' => $database,
                'PBI20_DUSK_URL' => self::$url,
                'PBI20_DUSK_KEY' => self::$key,
            ]);
            self::$server->setTimeout(null)->disableOutput()->start();
            self::waitForPort(self::$server, $port);

            self::$driverPort = self::freePort();
            if ($driver = getenv('PBI20_CHROMEDRIVER')) {
                static::useChromedriver($driver);
            }
            static::startChromeDriver(['--port='.self::$driverPort]);
            self::waitForPort(static::$chromeProcess, self::$driverPort);
            static::afterClass(static fn () => self::cleanUpTestEnvironment());
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
    }

    private static function cleanUpTestEnvironment(): void
    {
        self::$server?->stop();
        self::$server = null;
        foreach (['', '-wal', '-shm'] as $suffix) {
            $file = self::$database.$suffix;
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function createApplication()
    {
        $app = pbi20Application(self::$database, self::$url, self::$key);
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function driver(): RemoteWebDriver
    {
        $arguments = ['--window-size=1440,1000', '--disable-gpu', '--no-sandbox'];
        if (getenv('PBI20_HEADLESS') === '1') {
            $arguments[] = '--headless=new';
        }
        $options = (new ChromeOptions)->addArguments($arguments);

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
        );
    }

    protected function setUp(): void
    {
        parent::setUp();
        Browser::$storeScreenshotsAt = Browser::$storeConsoleLogAt = Browser::$storeSourceAt = self::$database.'-artifacts';

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$database, DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::connection()->getPdo()->query('PRAGMA foreign_keys')->fetchColumn());
        foreach (['riwayat_kandidat_prioritas', 'kandidat_prioritas', 'progres_elektrifikasi', 'bukti_pengajuan', 'riwayat_status_pengajuan',
            'verification_results', 'inspection_assignments',
            'pengajuan_plts', 'wilayah', 'staff_profile_assignments',
            'staff_profile_permissions', 'staff_permissions', 'staff_access_profiles', 'admin_activity_logs', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role');
            $table->boolean('is_active');
        });
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('nama_wilayah', 150);
            $table->string('kode_referensi', 32)->nullable()->unique();
            $table->string('tingkat_wilayah', 50)->default('desa_kelurahan');
            $table->text('alamat_deskriptif')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
            $table->string('kondisi_listrik')->nullable();
            $table->unsignedInteger('jumlah_kk_terdampak')->nullable();
            $table->unsignedInteger('jumlah_warga_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
        });
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wilayah_id')->nullable()->constrained('wilayah');
            $table->string('status_terkini')->nullable();
            $table->timestamp('status_diperbarui_pada')->nullable();
            $table->string('nomor_tiket')->nullable();
        });
        Schema::create('bukti_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->string('path_file');
            $table->string('mime_type');
            $table->text('keterangan')->nullable();
        });
        Schema::create('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->foreignId('diubah_oleh')->nullable()->constrained('users');
            $table->string('jenis_tindakan');
            $table->string('status_sebelumnya')->nullable();
            $table->string('status_baru');
            $table->string('hasil_verifikasi')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('created_at');
        });
        foreach ([
            '2026_11_07_000002_create_admin_activity_logs_table.php',
            '2026_11_27_000001_create_staff_access_profiles.php',
            '2026_12_06_000001_create_kandidat_prioritas_table.php',
            '2026_12_06_000002_create_riwayat_kandidat_prioritas_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
    }

    protected function open(Browser $browser, ?User $actor = null): void
    {
        $browser->loginAs($actor ?? $this->user())->visit(self::URL.'/kelola')
            ->waitUntil('document.querySelector("[data-reload]")?.disabled === false')
            ->assertPathIs(self::URL.'/kelola');
    }

    protected function tearDown(): void
    {
        try {
            $this->holdGuiDemoResult();
            DB::purge('pbi20');
        } finally {
            parent::tearDown();
        }
    }

    protected function openDetail(Browser $browser, int $id): void
    {
        $row = '[data-candidate-id="'.$id.'"]';
        $browser->waitFor($row)->within($row, fn (Browser $row) => $row->press('Lihat detail'))
            ->waitFor('[data-detail-dialog][open] [data-detail-content]:not([hidden])');
    }

    protected function user(string $role = 'pemerintah', bool $active = true): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'Petugas uji', 'role' => $role, 'is_active' => $active]);

        return User::findOrFail($id);
    }

    protected function region(string $code): int
    {
        return DB::table('wilayah')->insertGetId(['nama_wilayah' => 'Desa '.$code, 'kode_referensi' => $code]);
    }

    protected function candidate(string $code): int
    {
        return $this->postJson(self::URL, ['wilayah_id' => $this->region($code)])->assertCreated()->json('id');
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('Tidak dapat menyiapkan port lokal PBI-20.');
        }
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitForPort(Process $process, int $port): void
    {
        for ($attempt = 0; $attempt < 100 && $process->isRunning(); $attempt++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $message, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }

        throw new RuntimeException('Server atau ChromeDriver PBI-20 tidak siap pada port '.$port.'.');
    }
}
