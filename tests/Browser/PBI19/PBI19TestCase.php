<?php

namespace Tests\Browser\PBI19;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\HasGuiDemoBrowser;
use Tests\Support\IsolatedDuskApplication;
use Tests\Support\StaffAccessFixture;
use Tests\Support\TiDbGuiConnection;
use Tests\Integration\TiDB\TiDbTestTarget;
use Throwable;

// Router ini hanya aktif pada server PHP sementara yang dimulai oleh tes ini.
// Tile sintetis membuat tes dapat diulang tanpa membebani layanan pihak ketiga.
if (PHP_SAPI === 'cli-server') {
    $root = dirname(__DIR__, 3);
    require $root.'/vendor/autoload.php';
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

    if (TiDbTestTarget::guiEnabled()) {
        $public = realpath($root.'/public');
        $file = realpath($public.rawurldecode($uri));
        if ($file !== false && is_file($file) && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && ! str_ends_with(strtolower($file), '.php')) {
            return false;
        }
        $method = $_SERVER['REQUEST_METHOD'];
        $marker = getenv('PBI19_GUI_MARKER');
        if (! is_string($marker) || ! preg_match('/\AAUTO-TC-PBI19-GUI-[a-f0-9]{16} \z/', $marker)) {
            http_response_code(403);
            return true;
        }
        if (str_starts_with($uri, '/_dusk/login/') && (explode('/', $uri)[3] ?? '') !== (string) TiDbTestTarget::guiActorId()) {
            http_response_code(403);
            return true;
        }
        if (! in_array($method, ['GET', 'HEAD'], true)) {
            $body = json_decode(file_get_contents('php://input'), true);
            $allow = false;
            if ($method === 'POST' && $uri === '/pemerintah/dashboard/tampilan') {
                $allow = is_string($body['name'] ?? null) && str_starts_with(mb_strtolower(preg_replace('/\s+/u', ' ', $body['name'])), mb_strtolower($marker));
            } elseif (in_array($method, ['PUT', 'DELETE'], true) && preg_match('~^/pemerintah/dashboard/tampilan/(\d+)$~D', $uri, $match)) {
                $pdo = PBI19TiDbGuiApplication::connect(TiDbTestTarget::configuration());
                $query = $pdo->prepare('SELECT name FROM government_dashboard_views WHERE id = ? AND user_id = ?');
                $query->execute([$match[1], TiDbTestTarget::guiActorId()]);
                $name = $query->fetchColumn();
                $deletableMarker = is_string($name)
                    && preg_match('/\AAUTO-TC-PBI19-GUI-[a-f0-9]{16} /', $name) === 1;
                $selectedId = trim((string) (getenv('PBI19_GUI_VIEW_ID') ?: getenv('PBI19_GUI_DELETE_VIEW_ID')));
                $selectedName = trim((string) (getenv('PBI19_GUI_VIEW_NAME') ?: getenv('PBI19_GUI_DELETE_VIEW_NAME')));
                $explicitSelection = ($selectedId !== '' && (string) $match[1] === $selectedId)
                    || ($selectedName !== '' && is_string($name) && $name === $selectedName);
                $allow = $method === 'DELETE'
                    ? ($deletableMarker || $explicitSelection)
                    : is_string($name) && (str_starts_with($name, $marker) || $explicitSelection)
                        && is_string($body['name'] ?? null) && (str_starts_with($body['name'], $marker) || $explicitSelection);
            }
            if (! $allow) {
                http_response_code(403);
                return true;
            }
        }
        if ($uri === '/_pbi19/database') {
            $app = PBI19TiDbGuiApplication::create();
            $app->make(Kernel::class)->bootstrap();
            header('Content-Type: application/json');
            echo json_encode(TiDbGuiConnection::identity($app['db']->connection()->getPdo()), JSON_THROW_ON_ERROR);
            return true;
        }
        PBI19TiDbGuiApplication::create()->handleRequest(\Illuminate\Http\Request::capture());

        return true;
    }

    return require dirname(__DIR__, 3).'/tests/Support/IsolatedDuskRouter.php';
}

/**
 * Jalankan: php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml
 * Chrome dan server lokal disiapkan di file ini. Regresi memakai SQLite;
 * TC02–TC05 dapat menggunakan TiDB uji melalui opt-in PBI19_GUI_TIDB.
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
    private static ?int $originalWaitSeconds = null;

    protected static function usesTiDbGui(): bool
    {
        return TiDbTestTarget::guiEnabled() && preg_match('/TC_PBI19_0[2-5]_/', static::class) === 1;
    }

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
        $live = self::usesTiDbGui();
        if ($live) {
            self::$originalWaitSeconds = Browser::$waitSeconds;
            Browser::$waitSeconds = 45;
            $pdo = TiDbGuiConnection::connect(TiDbTestTarget::duskConfiguration());
            TiDbTestTarget::verifySchema($pdo);
            fwrite(STDOUT, PHP_EOL.'PBI19_PREFLIGHT '.json_encode(TiDbGuiConnection::identity($pdo), JSON_THROW_ON_ERROR).PHP_EOL);
            $id = TiDbTestTarget::guiActorId();
            if (! is_string($id) || ! ctype_digit($id)) {
                throw new RuntimeException('ID akun fixture PBI-19 wajib disediakan.');
            }
            TiDbTestTarget::verifyGovernmentActor($pdo, $id);
            $pdo = null;
        } else {
            self::$testDatabase = $directory.'/pbi19-dusk-'.$token.'.sqlite';
            $file = fopen(self::$testDatabase, 'x');
            if ($file === false) {
                throw new RuntimeException('Database SQLite uji tidak dapat dibuat.');
            }
            fclose($file);
        }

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
                'DB_CONNECTION' => $live ? 'mysql' : 'sqlite', 'DB_DATABASE' => $live ? TiDbTestTarget::DATABASE : self::$testDatabase, 'DB_URL' => '', 'DATABASE_URL' => '',
                'GUI_TIDB_ENABLED' => $live ? '1' : '0',
                'PBI19_GUI_TIDB' => $live ? '1' : '0',
                'PBI20_GUI_TIDB' => $live ? '1' : '0',
                'TIDB_GUI_ACTOR_ID' => $live ? (string) TiDbTestTarget::guiActorId() : '',
                'TIDB_PBI19_ACTOR_ID' => $live ? (string) TiDbTestTarget::guiActorId() : '',
                'DB_DUSK_DATABASE' => $live ? TiDbTestTarget::DATABASE : '',
                // Keep the PBI-19 browser flow visible and slow enough for a presentation.
                'PBI_GUI_DEMO' => '1',
                'PBI_GUI_DEMO_STEP_MS' => '3000',
                'PBI_GUI_DEMO_TYPING_MS' => '220',
                'PBI_GUI_DEMO_PAGE_MS' => '4000',
                'PBI_GUI_DEMO_CHANGE_MS' => '5000',
                'PBI_GUI_DEMO_RESULT_MS' => '8000',
                'PBI19_GUI_MARKER' => 'AUTO-TC-PBI19-GUI-'.$token.' ',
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
            if ($live) {
                $identity = json_decode(file_get_contents(
                    'http://127.0.0.1:'.$port.'/_pbi19/database',
                    false,
                    stream_context_create(['http' => ['timeout' => 30]]),
                ), true, flags: JSON_THROW_ON_ERROR);
                if (($identity['db'] ?? null) !== TiDbTestTarget::DATABASE || empty($identity['tls'])) {
                    throw new RuntimeException('PBI-19 browser server target or TLS identity is invalid.');
                }
                fwrite(STDOUT, 'PBI19_BROWSER '.json_encode($identity, JSON_THROW_ON_ERROR).PHP_EOL);
            }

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

    public function createApplication()
    {
        $app = self::usesTiDbGui() ? PBI19TiDbGuiApplication::create() : IsolatedDuskApplication::fromEnvironment();
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));
        $app->make(Kernel::class)->bootstrap();

        return $app;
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
        if (self::usesTiDbGui()) {
            $this->assertSame('mysql', DB::connection()->getDriverName());
            $this->assertSame(TiDbTestTarget::DATABASE, DB::connection()->getDatabaseName());
            TiDbGuiConnection::identity(DB::connection()->getPdo());
            $id = TiDbTestTarget::guiActorId();
            $this->assertTrue(is_string($id) && ctype_digit($id));
            $actor = User::query()->findOrFail($id);
            $this->assertSame('pemerintah', $actor->role);
            $this->assertTrue($actor->is_active);
            $this->assertStringEndsWith('@example.test', strtolower($actor->email));
            $this->assertTrue(app(\App\Services\StaffAccess::class)->allows($actor, 'dashboard.view'));
            $this->fixture = ['pemerintah' => $actor];

            return;
        }
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->assertSame('array', config('map.snapshot_cache_store'));
        $this->fixture = $this->rebuildFixture();
    }

    protected function tearDown(): void
    {
        try {
            $this->holdGuiDemoResult();
            DB::disconnect(self::usesTiDbGui() ? TiDbTestTarget::CONNECTION : 'sqlite');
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
        if (self::$originalWaitSeconds !== null) {
            Browser::$waitSeconds = self::$originalWaitSeconds;
            self::$originalWaitSeconds = null;
        }
    }

    protected function ready(Browser $browser): void
    {
        $browser->waitUntil('document.querySelector("[data-government-dashboard]")?.dataset.state === "ready"', self::usesTiDbGui() ? 45 : 20);
    }

    protected function open(Browser $browser, string $query = ''): void
    {
        $browser->resize(1440, 1050)->loginAs($this->fixture['pemerintah'])->visit('/pemerintah/dashboard'.$query);
        $this->ready($browser);
    }

    /**
     * Open the dashboard shell for saved-view scenarios without requiring the
     * read-only map/data request to finish first.
     */
    protected function openSavedViews(Browser $browser): void
    {
        $browser->resize(1440, 1050)->loginAs($this->fixture['pemerintah'])->visit('/pemerintah/dashboard')
            ->waitFor('[data-saved-list] summary');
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
        if (self::usesTiDbGui()) {
            $filters = \Tests\Support\PBI19TestData::filters();
            $id = null;
            $this->browse(function (Browser $browser) use ($name, $filters, &$id) {
                $this->open($browser);
                $browser->select('kabupaten', $filters['kabupaten'])->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled')
                    ->select('kecamatan', $filters['kecamatan'])->select('desa', $filters['desa'])
                    ->select('year', (string) $filters['year'])->select('kondisi', $filters['kondisi'])->pressForNavigation('Terapkan');
                $this->ready($browser);
                $browser->press('Simpan Tampilan')->waitFor('[data-saved-form]')->type('#gov-saved-name', $name)
                    ->pressForChange('[data-saved-form] [type=submit]')->waitForTextIn('[data-saved-items]', $name)
                    ->assertSeeIn('[data-saved-status]', 'Tampilan disimpan.');
                $id = DB::table('government_dashboard_views')->where('user_id', $this->fixture['pemerintah']->id)->where('name', $name)->value('id');
                $this->assertNotNull($id);
                $this->assertDatabaseHas('government_dashboard_views', ['id' => $id, 'user_id' => $this->fixture['pemerintah']->id, 'name' => $name] + $filters);
                $this->reportGuiRecord('created', (int) $id);
            });

            return (int) $id;
        }
        return ($owner ?? $this->fixture['pemerintah'])->governmentDashboardViews()
            ->create(['name' => $name, 'normalized_name' => strtolower($name)] + $filters)->id;
    }

    protected function selectedGuiView(?string $automaticNameLike = null): object
    {
        $this->assertTrue(self::usesTiDbGui(), 'GUI view selection requires TiDB GUI mode.');
        $selectedId = trim((string) (getenv('PBI19_GUI_VIEW_ID') ?: getenv('PBI19_GUI_DELETE_VIEW_ID')));
        $selectedName = trim((string) (getenv('PBI19_GUI_VIEW_NAME') ?: getenv('PBI19_GUI_DELETE_VIEW_NAME')));
        $this->assertFalse($selectedId !== '' && $selectedName !== '', 'Use only one PBI-19 GUI view selector.');
        if ($selectedId !== '') {
            $this->assertTrue(ctype_digit($selectedId), 'PBI19_GUI_VIEW_ID must be numeric.');
        }

        $query = DB::table('government_dashboard_views')
            ->where('user_id', $this->fixture['pemerintah']->id);
        if ($selectedId !== '') {
            $query->where('id', (int) $selectedId);
        } elseif ($selectedName !== '') {
            $query->where('name', $selectedName);
        } else {
            $query->where('name', 'like', 'AUTO-TC-PBI19-GUI-%');
            if ($automaticNameLike !== null) {
                $query->where('name', 'like', $automaticNameLike)
                    ->whereNotNull('kabupaten')
                    ->whereNotNull('kecamatan')
                    ->whereNotNull('desa');
            }
            $query->orderByDesc('id');
        }
        $view = $query->first();
        $this->assertNotNull($view, $selectedId !== '' || $selectedName !== ''
            ? 'Selected dashboard configuration was not found for the active Government actor.'
            : 'No marked PBI-19 dashboard configuration is available for automatic selection.');

        return $view;
    }

    protected function demoName(string $scenario): string
    {
        $name = \Tests\Support\PBI19TestData::name($scenario);

        return self::usesTiDbGui() ? getenv('PBI19_GUI_MARKER').$name : $name;
    }

    protected function reportGuiRecord(string $operation, int $id): void
    {
        if (self::usesTiDbGui()) {
            TiDbGuiConnection::identity(DB::connection()->getPdo());
            fwrite(STDOUT, PHP_EOL.'PBI19_GUI_TIDB '.json_encode(['operation' => $operation, 'id' => $id, 'record' => DB::table('government_dashboard_views')->where('id', $id)->first()], JSON_THROW_ON_ERROR).PHP_EOL);
        }
    }

    protected function expectedSubmitted(array $filters): int
    {
        $query = DB::table('pengajuan_plts as p')->where('p.status_terkini', '<>', 'draft')
            ->joinSub(DB::table('riwayat_status_pengajuan')->selectRaw('pengajuan_id, MIN(created_at) AS submitted_at')->where('jenis_tindakan', 'pengajuan_baru')->where('status_baru', 'diajukan')->groupBy('pengajuan_id'), 'd', 'd.pengajuan_id', '=', 'p.id');
        if (isset($filters['year'])) {
            $query->where('d.submitted_at', '>=', $filters['year'].'-01-01')->where('d.submitted_at', '<', ($filters['year'] + 1).'-01-01');
        }
        if (isset($filters['desa'])) {
            $query->join('wilayah as w', 'w.id', '=', 'p.wilayah_id')->where('w.kode_referensi', $filters['desa']);
            if ($filters['kondisi'] === 'unknown') {
                $query->whereNull('w.kondisi_listrik');
            } else {
                $query->where('w.kondisi_listrik', $filters['kondisi']);
            }
        }

        return $query->distinct()->count('p.id');
    }

    /** Sesuaikan fixture SQLite khusus lima TC demo dengan data filter yang dipilih. */
    protected function prepareDemoFixture(array $filters, bool $linkRegion = false): void
    {
        if (self::usesTiDbGui()) {
            TiDbGuiConnection::identity(DB::connection()->getPdo());
            return;
        }
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
        if ($linkRegion) {
            $master = \Tests\Support\PBI19TestData::master();
            $district = app(\App\Services\Pengajuan\LocationCatalog::class)->districts()[$filters['kabupaten']];
            DB::table('wilayah')->where('id', $this->fixture['region'])->update([
                'kode_referensi' => $filters['desa'],
                'nama_wilayah' => $master['nama_wilayah'],
                'alamat_deskriptif' => $master['nama_wilayah'].', '.$district.', Jawa Barat',
                'latitude' => $master['latitude'],
                'longitude' => $master['longitude'],
                'jumlah_kk_terdampak' => $master['jumlah_kk_terdampak'],
                'kondisi_listrik' => $filters['kondisi'] === 'unknown' ? null : $filters['kondisi'],
            ]);
        }
        // Dua pengajuan terkirim pada tahun pilihan, satu pada tahun sebelumnya. Draft tetap dikecualikan.
        foreach (DB::table('riwayat_status_pengajuan')->get(['id', 'created_at']) as $history) {
            $year = (int) substr($history->created_at, 0, 4) === 2026 ? $filters['year'] : $filters['year'] - 1;
            DB::table('riwayat_status_pengajuan')->where('id', $history->id)->update([
                'created_at' => $year.substr($history->created_at, 4),
            ]);
        }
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
