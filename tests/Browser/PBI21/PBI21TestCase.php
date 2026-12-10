<?php

namespace Tests\Browser\PBI21;

use App\Models\User;
use App\Models\StaffAccessProfile;
use App\Services\StaffPermissionCatalog;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;
use Tests\Support\StaffAccessFixture;
use Throwable;

// This router and its synthetic tiles are used only by the PBI-21 Dusk server.
if (PHP_SAPI === 'cli-server') {
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if (preg_match('~^/_pbi21-tiles/\d+/\d+/\d+\.png$~', $uri)) {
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
 * Fixture khusus PBI-21. Default-nya memakai SQLite sementara; mode TiDB hanya
 * aktif secara eksplisit dan memilih wilayah acak yang belum memiliki progres.
 */
abstract class PBI21TestCase extends DuskTestCase
{
    use StaffAccessFixture;

    protected const SERVER_ROUTER = __FILE__;

    protected const CHROME_ARGUMENTS = [];

    protected array $fixture;

    protected int $regionA;

    protected int $regionB;

    protected StaffAccessProfile $pbi21Profile;

    protected ?int $submissionA = null;

    protected ?int $submissionB = null;

    protected string $runMarker;

    protected array $createdProgressIds = [];

    protected array $temporaryUserIds = [];

    protected array $temporaryProfileIds = [];

    protected string $regionAName = '';

    protected bool $liveTiDB = false;

    private static ?Process $testServer = null;

    private static ?string $testDatabase = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    private static array $temporaryCacheFiles = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (is_file($root.'/public/hot') || ! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Hentikan Vite dev server, hapus public/hot yang usang, lalu jalankan npm.cmd run build.');
        }

        if (getenv('PBI21_TIDB_INTEGRATION') === '1') {
            self::prepareTiDBEnvironment($root);

            return;
        }

        self::prepareSQLiteEnvironment($root);
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--window-size=1920,1080', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling',
            ...static::CHROME_ARGUMENTS,
        ]);

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
            15000,
            60000,
        );
    }

    private static function prepareSQLiteEnvironment(string $root): void
    {
        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder database uji PBI-21 tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        self::$testDatabase = $directory.'/pbi21-dusk-'.$token.'.sqlite';
        $file = fopen(self::$testDatabase, 'x');
        if ($file === false) throw new RuntimeException('Database SQLite uji PBI-21 tidak dapat dibuat.');
        fclose($file);

        $port = self::freePort();
        self::$driverPort = self::freePort();
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/pbi21-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/pbi21-routes-'.$token.'.php',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::$testDatabase, 'DB_URL' => '', 'DATABASE_URL' => '',
            'DB_FOREIGN_KEYS' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'cookie',
            'SESSION_COOKIE' => 'pbi21_dusk_'.$token, 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4',
            'MAP_SNAPSHOT_CACHE_STORE' => 'array',
            'MAP_TILE_URL' => 'http://127.0.0.1:'.$port.'/_pbi21-tiles/{z}/{x}/{y}.png',
            'MAP_ATTRIBUTION' => 'Tile dummy lokal untuk pengujian otomatis PBI-21',
        ];
        self::startTestEnvironment($root, $directory, $port, $token, $environment, 'SQLite PBI-21');
    }

    private static function prepareTiDBEnvironment(string $root): void
    {
        $driver = self::environmentValue('DB_CONNECTION');
        $database = self::environmentValue('DB_DATABASE');
        $expectedDatabase = self::environmentValue('PBI21_TIDB_EXPECTED_DATABASE');
        if ($driver !== 'mysql' || $database === false || $expectedDatabase === false || $database !== $expectedDatabase) {
            throw new RuntimeException('Mode TiDB dibatalkan: pastikan DB_CONNECTION=mysql dan DB_DATABASE sama dengan PBI21_TIDB_EXPECTED_DATABASE.');
        }

        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder cache server Dusk PBI-21 tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        $port = self::freePort();
        self::$driverPort = self::freePort();
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/pbi21-tidb-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/pbi21-tidb-routes-'.$token.'.php',
            'PBI21_TIDB_INTEGRATION' => '1', 'PBI21_TIDB_EXPECTED_DATABASE' => $expectedDatabase,
            'SESSION_DRIVER' => 'cookie', 'SESSION_COOKIE' => 'pbi21_tidb_dusk_'.$token,
            'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
            'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4', 'MAP_SNAPSHOT_CACHE_STORE' => 'array',
            'MAP_TILE_URL' => 'http://127.0.0.1:'.$port.'/_pbi21-tiles/{z}/{x}/{y}.png',
            'MAP_ATTRIBUTION' => 'Tile dummy lokal untuk pengujian otomatis PBI-21',
        ];
        foreach (['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SOCKET', 'DB_URL', 'DATABASE_URL', 'DB_CHARSET', 'DB_COLLATION', 'DB_CONNECT_TIMEOUT', 'MYSQL_ATTR_SSL_CA'] as $key) {
            $value = self::environmentValue($key);
            if ($value !== false) $environment[$key] = $value;
        }
        self::startTestEnvironment($root, $directory, $port, $token, $environment, 'TiDB PBI-21');
    }

    private static function startTestEnvironment(string $root, string $directory, int $port, string $token, array $environment, string $label): void
    {
        foreach ($environment as $key => $value) {
            self::$originalEnvironment[$key] = [
                'env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null, 'process' => getenv($key),
            ];
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }
        self::$temporaryCacheFiles = [$environment['APP_CONFIG_CACHE'], $environment['APP_ROUTES_CACHE']];
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);

        try {
            self::$testServer = new Process([
                PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public', static::SERVER_ROUTER,
            ], $root.'/public', $environment);
            self::$testServer->setTimeout(null)->disableOutput();
            self::$testServer->start();
            self::waitForPort($port, self::$testServer, 'Server Laravel uji '.$label);
            static::startChromeDriver(['--port='.self::$driverPort, '--log-path='.$directory.'/pbi21-chrome-'.$token.'.log']);
            self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver '.$label);
            static::afterClass(static function () {
                self::cleanUpTestEnvironment();
            });
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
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
        foreach (self::$temporaryCacheFiles as $file) {
            if (is_file($file)) unlink($file);
        }
        self::$temporaryCacheFiles = [];
        foreach (self::$originalEnvironment as $key => $original) {
            if ($original['env'] === null) unset($_ENV[$key]);
            else $_ENV[$key] = $original['env'];
            if ($original['server'] === null) unset($_SERVER[$key]);
            else $_SERVER[$key] = $original['server'];
            putenv($original['process'] === false ? $key : $key.'='.$original['process']);
        }
        self::$originalEnvironment = [];
    }

    private static function environmentValue(string $key): string|false
    {
        $value = getenv($key);
        if ($value !== false) return $value;

        return $_ENV[$key] ?? $_SERVER[$key] ?? false;
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) throw new RuntimeException('Port uji PBI-21 tidak tersedia: '.$error);
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitForPort(int $port, Process $process, string $label): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) throw new RuntimeException($label.' gagal dimulai. Periksa PHP/ChromeDriver.');
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }
        throw new RuntimeException($label.' belum siap setelah 10 detik.');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->liveTiDB = getenv('PBI21_TIDB_INTEGRATION') === '1';
        if ($this->liveTiDB) {
            $connection = DB::connection();
            $this->assertSame('mysql', $connection->getDriverName());
            $this->assertSame(getenv('PBI21_TIDB_EXPECTED_DATABASE'), $connection->getDatabaseName());
            $this->assertStringContainsString('TiDB', (string) DB::selectOne('SELECT VERSION() AS version')->version);
        } else {
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
            $this->fixture = $this->buildPBI21AccessFixture();
        }
        $this->runMarker = 'PBI21-AUTO-'.strtoupper(bin2hex(random_bytes(6)));
        $this->createdProgressIds = [];
        $this->temporaryUserIds = [];
        $this->temporaryProfileIds = [];

        if ($this->liveTiDB) {
            $this->setUpTiDBFixture();

            return;
        }

        if (! Schema::hasColumn('pengajuan_plts', 'nomor_tiket')) {
            Schema::table('pengajuan_plts', fn (Blueprint $table) => $table->string('nomor_tiket')->nullable());
        }

        Schema::dropIfExists('progres_elektrifikasi');
        Schema::create('progres_elektrifikasi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wilayah_id');
            $table->unsignedBigInteger('pengajuan_id')->nullable();
            $table->unsignedBigInteger('dicatat_oleh');
            $table->string('tahap_progres', 50)->nullable();
            $table->text('catatan_progres')->nullable();
            $table->date('tanggal_progres')->nullable();
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('capaian_kk')->nullable();
            $table->unsignedBigInteger('finalized_by')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedBigInteger('dikoreksi_dari_id')->nullable();
            $table->text('alasan_koreksi')->nullable();
        });

        $this->regionA = (int) $this->fixture['region'];
        $this->regionB = (int) DB::table('wilayah')->insertGetId([
            'nama_wilayah' => 'Bojongsoang Uji', 'tingkat_wilayah' => 'desa_kelurahan',
            'alamat_deskriptif' => 'Bojongsoang, Kabupaten Bandung, Jawa Barat',
            'latitude' => -6.98, 'longitude' => 107.63,
        ]);

        // Jangan mewarisi semua izin fixture PBI-24: layout dapat menautkan ke
        // route fitur lain yang tidak ada pada checkout ini.
        $this->pbi21Profile = new StaffAccessProfile;
        $this->pbi21Profile->forceFill([
            'name' => 'Profil Uji PBI21', 'name_key' => StaffPermissionCatalog::key('Profil Uji PBI21'),
            'description' => 'Izin minimum untuk automated test PBI-21', 'is_active' => true,
            'ever_assigned' => true, 'version' => 1,
        ])->save();
        foreach (['wilayah.view', 'progres.view', 'progres.create', 'progres.update', 'progres.delete', 'progres.finalize', 'progres.correct'] as $code) {
            DB::table('staff_profile_permissions')->insert(['profile_id' => $this->pbi21Profile->id, 'permission_code' => $code]);
        }
        $this->assignPbi21Profile($this->fixture['staff']);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->liveTiDB) {
                $this->cleanUpTiDBFixture();
            } else {
                DB::disconnect('sqlite');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function buildPBI21AccessFixture(): array
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Fixture SQLite PBI-21 hanya boleh menulis ke database uji sementara.');
        }

        $this->resetStaffAccessFixture();
        foreach (['progres_elektrifikasi', 'riwayat_status_pengajuan', 'pengajuan_plts', 'wilayah', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('kode_referensi')->nullable()->unique();
            $table->string('nama_wilayah');
            $table->string('tingkat_wilayah');
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
            $table->string('kondisi_listrik')->nullable();
            $table->unsignedInteger('jumlah_kk_terdampak')->nullable();
            $table->unsignedInteger('jumlah_warga_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wilayah_id')->nullable();
            $table->string('status_terkini');
            $table->timestamp('status_diperbarui_pada');
        });
        Schema::create('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->string('status_baru');
            $table->string('jenis_tindakan');
            $table->timestamp('created_at');
        });

        $users = [];
        foreach ([
            'admin' => ['Admin Uji PBI-21', 'admin', true],
            'staff' => ['Petugas Uji PBI-21', 'pemerintah', true],
            'society' => ['Masyarakat Uji PBI-21', 'masyarakat', true],
            'inactive' => ['Petugas Nonaktif Uji PBI-21', 'pemerintah', false],
        ] as $key => [$name, $role, $active]) {
            $user = new User(['name' => $name, 'email' => $key.'@pbi21.example.test', 'password' => 'password-khusus-uji']);
            $user->role = $role;
            $user->is_active = $active;
            $user->save();
            $users[$key] = $user;
        }
        (require database_path('migrations/2026_11_07_000002_create_admin_activity_logs_table.php'))->up();
        (require database_path('migrations/2026_11_27_000001_create_staff_access_profiles.php'))->up();
        $region = DB::table('wilayah')->insertGetId([
            'nama_wilayah' => 'Mekarjaya', 'tingkat_wilayah' => 'desa_kelurahan',
            'alamat_deskriptif' => 'Mekarjaya, Kabupaten Bandung, Jawa Barat',
            'latitude' => -6.9175, 'longitude' => 107.6191, 'jumlah_kk_terdampak' => 25,
        ]);

        return $users + ['region' => $region];
    }

    private function setUpTiDBFixture(): void
    {
        $permissions = ['wilayah.view', 'progres.view', 'progres.create', 'progres.update', 'progres.delete', 'progres.finalize', 'progres.correct'];
        $missing = array_values(array_filter($permissions, fn ($code) => ! DB::table('staff_permissions')->where('code', $code)->exists()));
        if ($missing !== []) {
            throw new RuntimeException('Katalog izin PBI-21 belum tersedia di TiDB: '.implode(', ', $missing));
        }

        $regions = DB::table('wilayah as w')->select(['w.id', 'w.nama_wilayah'])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('progres_elektrifikasi as e')->whereColumn('e.wilayah_id', 'w.id'))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('pengajuan_plts as p')
                ->whereColumn('p.wilayah_id', 'w.id')->where('p.status_terkini', '!=', 'draft'))
            ->inRandomOrder()->limit(2)->get();
        if ($regions->count() !== 2) {
            throw new RuntimeException('Test TiDB memerlukan dua wilayah acak yang punya pengajuan terkirim dan belum memiliki catatan progres. Tidak ada wilayah yang dipilih atau diubah.');
        }
        $this->regionA = (int) $regions[0]->id;
        $this->regionB = (int) $regions[1]->id;
        $this->regionAName = (string) $regions[0]->nama_wilayah;
        $this->submissionA = (int) DB::table('pengajuan_plts')->where('wilayah_id', $this->regionA)
            ->where('status_terkini', '!=', 'draft')->inRandomOrder()->value('id');
        $this->submissionB = (int) DB::table('pengajuan_plts')->where('wilayah_id', $this->regionB)
            ->where('status_terkini', '!=', 'draft')->inRandomOrder()->value('id');

        $this->pbi21Profile = $this->createTemporaryProfile('Profil otomatis PBI-21', $permissions);
        $staff = $this->createTemporaryGovernmentUser('Petugas Uji PBI-21', $this->pbi21Profile);
        $society = User::query()->where('role', 'masyarakat')->where('is_active', true)->inRandomOrder()->first();
        $admin = User::query()->where('role', 'admin')->where('is_active', true)->inRandomOrder()->first();
        if (! $society || ! $admin) {
            throw new RuntimeException('Test TiDB memerlukan minimal satu akun Masyarakat aktif dan satu akun Admin aktif untuk skenario penolakan akses.');
        }

        $this->fixture = ['staff' => $staff, 'society' => $society, 'admin' => $admin, 'region' => $this->regionA];
    }

    private function createTemporaryProfile(string $name, array $permissions): StaffAccessProfile
    {
        $name .= ' '.strtolower(substr($this->runMarker, -8));
        $profile = new StaffAccessProfile;
        $profile->forceFill([
            'name' => $name, 'name_key' => StaffPermissionCatalog::key($name),
            'description' => 'Profil sementara automated test PBI-21', 'is_active' => true,
            'ever_assigned' => false, 'version' => 1,
        ])->save();
        $this->temporaryProfileIds[] = (int) $profile->id;
        foreach ($permissions as $code) {
            DB::table('staff_profile_permissions')->insert(['profile_id' => $profile->id, 'permission_code' => $code]);
        }

        return $profile;
    }

    private function createTemporaryGovernmentUser(string $name, StaffAccessProfile $profile): User
    {
        $user = new User(['name' => $name.' '.strtolower(substr($this->runMarker, -8)),
            'email' => strtolower($this->runMarker).'-'.count($this->temporaryUserIds).'@example.test',
            'password' => bin2hex(random_bytes(16))]);
        $user->role = 'pemerintah';
        $user->is_active = true;
        $user->save();
        $this->temporaryUserIds[] = (int) $user->id;
        DB::table('staff_profile_assignments')->insert([
            'user_id' => $user->id, 'profile_id' => $profile->id, 'assigned_by' => null, 'assigned_at' => now(),
        ]);

        return $user;
    }

    private function cleanUpTiDBFixture(): void
    {
        if (! isset($this->regionA, $this->regionB)) {
            return;
        }
        $regionIds = [$this->regionA, $this->regionB];
        $markedIds = DB::table('progres_elektrifikasi')->whereIn('wilayah_id', $regionIds)
            ->where(fn ($query) => $query->where('catatan_progres', 'like', '%'.$this->runMarker.'%')
                ->orWhere('alasan_koreksi', 'like', '%'.$this->runMarker.'%'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pending = array_values(array_unique(array_merge($this->createdProgressIds, $markedIds)));
        $pending = DB::table('progres_elektrifikasi')->whereIn('id', $pending)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Delete only IDs created/tracked by this run, leaf corrections first.
        while ($pending !== []) {
            $leaves = DB::table('progres_elektrifikasi as progress')->whereIn('progress.id', $pending)
                ->whereNotExists(function ($query) use ($pending) {
                    $query->selectRaw('1')->from('progres_elektrifikasi as child')
                        ->whereColumn('child.dikoreksi_dari_id', 'progress.id')->whereIn('child.id', $pending);
                })->pluck('progress.id')->map(fn ($id) => (int) $id)->all();
            if ($leaves === []) {
                throw new RuntimeException('Cleanup TiDB berhenti: relasi koreksi pada data uji tidak dapat dihapus aman. IDs: '.implode(',', $pending));
            }
            DB::table('progres_elektrifikasi')->whereIn('id', $leaves)->delete();
            $pending = array_values(array_diff($pending, $leaves));
        }

        foreach ($this->temporaryUserIds as $userId) {
            DB::table('staff_profile_assignments')->where('user_id', $userId)->delete();
        }
        foreach ($this->temporaryProfileIds as $profileId) {
            DB::table('staff_profile_permissions')->where('profile_id', $profileId)->delete();
            DB::table('staff_access_profiles')->where('id', $profileId)->delete();
        }
        if ($this->temporaryUserIds !== []) {
            DB::table('users')->whereIn('id', $this->temporaryUserIds)->delete();
        }
    }

    protected function signInAndOpen(Browser $browser, ?User $user = null, ?int $regionId = null): void
    {
        $browser->loginAs($user ?? $this->fixture['staff'])->pause($this->stepPauseMs())
            ->visit('/pemerintah/progres-elektrifikasi')
            ->pause($this->stepPauseMs())
            ->waitFor('[data-progress-page]')->pause($this->stepPauseMs());
        if ($this->liveTiDB) {
            $browser->type('[data-search]', $this->regionAName)->pause($this->stepPauseMs());
        }
        $browser->waitFor('[data-region-id="'.($regionId ?? $this->regionA).'"]', 30);
    }

    protected function selectRegion(Browser $browser, ?int $regionId = null): void
    {
        $regionId ??= $this->regionA;
        $browser->click('[data-region-id="'.$regionId.'"]')->pause($this->stepPauseMs())
            ->waitForText('Kronologi progres', 30)->pause($this->stepPauseMs());
    }

    protected function api(Browser $browser, string $method, string $path, array $payload = []): array
    {
        $script = 'window.__pbi21Result=null; fetch('.json_encode($path).',{method:'.json_encode($method)
            .',credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json",'
            .'"X-Requested-With":"XMLHttpRequest","X-CSRF-TOKEN":document.querySelector("[data-progress-page]")?.dataset.csrf || document.querySelector("input[name=_token]")?.value || decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)||[])[1]||"")},'
            .(in_array(strtoupper($method), ['GET', 'HEAD'], true) ? '' : 'body:JSON.stringify('.json_encode($payload).'),')
            .'redirect:"manual"}).then(async r=>{let body={};try{body=await r.json()}catch(e){}window.__pbi21Result={status:r.status,body}})'
            .'.catch(e=>window.__pbi21Result={status:0,body:{message:String(e)}})';
        $browser->script($script);
        $browser->waitUntil('window.__pbi21Result !== null', 15);
        $browser->pause($this->stepPauseMs());

        $result = $browser->script('return window.__pbi21Result')[0];
        $progressId = $result['body']['progres']['id'] ?? null;
        if ($progressId !== null) {
            $this->trackProgress((int) $progressId);
        }

        return $result;
    }

    protected function draft(array $overrides = [], ?int $creatorId = null): int
    {
        $id = (int) DB::table('progres_elektrifikasi')->insertGetId($overrides + [
            'wilayah_id' => $this->regionA,
            'pengajuan_id' => null,
            'dicatat_oleh' => $creatorId ?? $this->fixture['staff']->id,
            'tahap_progres' => null,
            'catatan_progres' => null,
            'tanggal_progres' => null,
            'status' => 'draft',
            'capaian_kk' => null,
        ]);
        $this->trackProgress($id);

        return $id;
    }

    protected function finalRecord(array $overrides = []): int
    {
        return $this->draft($overrides + [
            'tahap_progres' => 'Survei', 'tanggal_progres' => '2026-12-01',
            'capaian_kk' => 0, 'status' => 'final',
            'finalized_by' => $this->fixture['staff']->id, 'finalized_at' => now(),
        ]);
    }

    protected function payload(array $overrides = []): array
    {
        return $overrides + [
            'wilayah_id' => $this->regionA, 'pengajuan_id' => null,
            'tahap' => 'Survei', 'tanggal_progres' => '2026-12-01',
            'capaian_kk' => 0, 'keterangan' => $this->testNote('Catatan uji PBI-21'),
        ];
    }

    protected function testNote(string $note): string
    {
        if (! $this->liveTiDB) {
            return $note;
        }

        return $note === '' ? '['.$this->runMarker.']' : $note.' ['.$this->runMarker.']';
    }

    protected function trackProgress(int $id): void
    {
        $this->createdProgressIds[] = $id;
        $this->createdProgressIds = array_values(array_unique($this->createdProgressIds));
    }

    protected function trackTemporaryProfile(int $id): void
    {
        $this->temporaryProfileIds[] = $id;
        $this->temporaryProfileIds = array_values(array_unique($this->temporaryProfileIds));
    }

    protected function trackMarkedProgress(): void
    {
        if (! $this->liveTiDB) {
            return;
        }
        $ids = DB::table('progres_elektrifikasi')->whereIn('wilayah_id', [$this->regionA, $this->regionB])
            ->where('catatan_progres', 'like', '%'.$this->runMarker.'%')->pluck('id');
        foreach ($ids as $id) {
            $this->trackProgress((int) $id);
        }
    }

    protected function submissionForRegion(int $regionId, string $localTicket): int
    {
        if ($this->liveTiDB) {
            $submissionId = $regionId === $this->regionA ? $this->submissionA : $this->submissionB;
            if ($submissionId === null || $submissionId < 1) {
                throw new RuntimeException('Pengajuan uji acak tidak tersedia untuk wilayah yang dipilih.');
            }

            return $submissionId;
        }

        return (int) DB::table('pengajuan_plts')->insertGetId([
            'wilayah_id' => $regionId, 'status_terkini' => 'diajukan', 'status_diperbarui_pada' => now(), 'nomor_tiket' => $localTicket,
        ]);
    }

    protected function stepPauseMs(): int
    {
        $value = getenv('PBI21_STEP_PAUSE_MS');

        return $value === false || $value === '' ? 1000 : max(0, (int) $value);
    }

    protected function createGovernmentUser(string $email): User
    {
        if ($this->liveTiDB) {
            return $this->createTemporaryGovernmentUser('Petugas Uji Kedua', $this->pbi21Profile);
        }
        $user = new User(['name' => 'Petugas Uji Kedua', 'email' => $email, 'password' => 'password-khusus-uji']);
        $user->role = 'pemerintah';
        $user->is_active = true;
        $user->save();
        $this->grantStaffFixture($user);
        $this->assignPbi21Profile($user);

        return $user;
    }

    protected function assignPbi21Profile(User $user): void
    {
        DB::table('staff_profile_assignments')->updateOrInsert(['user_id' => $user->id], [
            'profile_id' => $this->pbi21Profile->id, 'assigned_by' => null, 'assigned_at' => now(),
        ]);
    }
}
