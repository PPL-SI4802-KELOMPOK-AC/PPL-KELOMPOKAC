<?php

namespace Tests\Browser\PBI22;

use App\Models\LaporanElektrifikasi;
use App\Models\User;
use App\Services\Pengajuan\LocationCatalog;
use App\Services\StaffAccess;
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

// This router belongs only to the PBI-22 TiDB Dusk server.
if (PHP_SAPI === 'cli-server') {
    return require dirname(__DIR__, 3).'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
}

/**
 * PBI-22 menguji TiDB hanya bila diaktifkan secara eksplisit.
 * Fixture sumber diberi penanda acak dan cleanup hanya menyentuh baris yang dibuat fixture.
 */
abstract class PBI22TestCase extends DuskTestCase
{
    protected const SERVER_ROUTER = __FILE__;

    protected User $owner;

    protected User $otherGovernment;

    protected User $society;

    protected string $runMarker;

    /** @var list<int> */
    protected array $draftIds = [];

    /** @var list<int> */
    protected array $progressFixtureIds = [];

    /** @var list<int> */
    protected array $submissionFixtureIds = [];

    /** @var list<int> */
    protected array $historyFixtureIds = [];

    private static ?Process $testServer = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    private static array $temporaryCacheFiles = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (getenv('PBI22_TIDB_INTEGRATION') !== '1') {
            throw new RuntimeException('PBI-22 memakai TiDB bersama. Set PBI22_TIDB_INTEGRATION=1 dan PBI22_TIDB_EXPECTED_DATABASE sebelum menjalankan suite.');
        }
        if (is_file($root.'/public/hot') || ! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Hentikan Vite dev server, hapus public/hot yang usang, lalu jalankan npm.cmd run build.');
        }

        $driver = self::environmentValue('DB_CONNECTION');
        $database = self::environmentValue('DB_DATABASE');
        $expectedDatabase = self::environmentValue('PBI22_TIDB_EXPECTED_DATABASE');
        if ($driver !== 'mysql' || $database === false || $expectedDatabase === false || $database !== $expectedDatabase) {
            throw new RuntimeException('Mode TiDB PBI-22 dibatalkan: pastikan DB_CONNECTION=mysql dan DB_DATABASE sama dengan PBI22_TIDB_EXPECTED_DATABASE.');
        }

        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder cache server Dusk PBI-22 tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        $port = self::freePort();
        self::$driverPort = self::freePort();
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/pbi22-tidb-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/pbi22-tidb-routes-'.$token.'.php',
            'PBI22_TIDB_INTEGRATION' => '1', 'PBI22_TIDB_EXPECTED_DATABASE' => $expectedDatabase,
            'SESSION_DRIVER' => 'cookie', 'SESSION_COOKIE' => 'pbi22_tidb_dusk_'.$token,
            'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
            'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4', 'MAP_SNAPSHOT_CACHE_STORE' => 'array',
            'MAP_ATTRIBUTION' => 'Tile dummy lokal untuk pengujian otomatis PBI-22',
        ];
        foreach (['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SOCKET', 'DB_URL', 'DATABASE_URL', 'DB_CHARSET', 'DB_COLLATION', 'DB_CONNECT_TIMEOUT', 'MYSQL_ATTR_SSL_CA'] as $key) {
            $value = self::environmentValue($key);
            if ($value !== false) {
                $environment[$key] = $value;
            }
        }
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
            self::waitForPort($port, self::$testServer, 'Server Laravel uji TiDB PBI-22');
            static::startChromeDriver(['--port='.self::$driverPort, '--log-path='.$directory.'/pbi22-tidb-chrome.log']);
            self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver TiDB PBI-22');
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

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
            15000,
            60000,
        );
    }

    public static function cleanUpTestEnvironment(): void
    {
        self::$testServer?->stop();
        self::$testServer = null;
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
        if ($socket === false) throw new RuntimeException('Port uji PBI-22 tidak tersedia: '.$error);
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitForPort(int $port, Process $process, string $label): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) throw new RuntimeException($label.' gagal dimulai.');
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
        if (getenv('PBI22_TIDB_INTEGRATION') !== '1') {
            throw new RuntimeException('PBI-22 hanya berjalan dengan PBI22_TIDB_INTEGRATION=1 dan target TiDB yang dikonfirmasi.');
        }
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame(getenv('PBI22_TIDB_EXPECTED_DATABASE'), DB::connection()->getDatabaseName());
        $this->assertStringContainsString('TiDB', (string) DB::selectOne('SELECT VERSION() AS version')->version);

        $this->runMarker = 'PBI22-TEST-'.strtoupper(bin2hex(random_bytes(6)));
        $this->draftIds = [];
        $this->progressFixtureIds = [];
        $this->submissionFixtureIds = [];
        $this->historyFixtureIds = [];
        $staff = User::query()->where('role', 'pemerintah')->where('is_active', true)->orderBy('id')->get();
        $access = app(StaffAccess::class);
        $permissions = ['laporan.view', 'laporan.create', 'laporan.update', 'laporan.delete'];
        $owner = $staff->first(fn (User $user) => collect($permissions)->every(fn (string $permission) => $access->allows($user, $permission)));
        if (! $owner) {
            throw new RuntimeException('Tidak ditemukan akun Petugas Pemerintah aktif yang memiliki seluruh izin laporan PBI-22.');
        }
        $otherGovernment = $staff->first(fn (User $user) => (int) $user->id !== (int) $owner->id);
        $society = User::query()->where('role', 'masyarakat')->where('is_active', true)->orderBy('id')->first();
        if (! $otherGovernment || ! $society) {
            throw new RuntimeException('Tes PBI-22 memerlukan akun Petugas Pemerintah kedua dan akun Masyarakat aktif yang sudah ada.');
        }
        $this->owner = $owner;
        $this->otherGovernment = $otherGovernment;
        $this->society = $society;
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->owner, $this->runMarker)) {
                DB::purge();
                DB::reconnect();

                // Remove only progress fixtures created by this test run. Corrections
                // reference their original record, so delete corrections first.
                $progressRows = DB::table('progres_elektrifikasi')
                    ->where('dicatat_oleh', $this->owner->id)
                    ->where('catatan_progres', 'like', $this->runMarker.'%')
                    ->get(['id', 'dikoreksi_dari_id']);
                $progressIds = $progressRows->pluck('id')->map(fn ($id) => (int) $id)
                    ->merge($this->progressFixtureIds)->unique()->values();
                $correctionIds = $progressRows->filter(fn ($row) => $row->dikoreksi_dari_id !== null
                    && $progressIds->contains((int) $row->dikoreksi_dari_id))->pluck('id')->map(fn ($id) => (int) $id);
                if ($correctionIds->isNotEmpty()) {
                    DB::table('progres_elektrifikasi')->whereIn('id', $correctionIds)->delete();
                }
                if ($progressIds->isNotEmpty()) {
                    DB::table('progres_elektrifikasi')->whereIn('id', $progressIds)->delete();
                }

                // Submission histories must be removed before their test submission.
                $historyIds = DB::table('riwayat_status_pengajuan')
                    ->where('diubah_oleh', $this->owner->id)
                    ->where('catatan', 'like', $this->runMarker.'%')
                    ->pluck('id')->map(fn ($id) => (int) $id)
                    ->merge($this->historyFixtureIds)->unique()->values();
                if ($historyIds->isNotEmpty()) {
                    DB::table('riwayat_status_pengajuan')->whereIn('id', $historyIds)->delete();
                }

                $submissionIds = DB::table('pengajuan_plts')
                    ->where('user_id', $this->society->id)
                    ->where('ringkasan_pengajuan', 'like', $this->runMarker.'%')
                    ->pluck('id')->map(fn ($id) => (int) $id)
                    ->merge($this->submissionFixtureIds)->unique()->values();
                if ($submissionIds->isNotEmpty()) {
                    DB::table('pengajuan_plts')->whereIn('id', $submissionIds)->delete();
                }

                // Report drafts are the only rows removed from the report-draft table.
                LaporanElektrifikasi::query()->where('user_id', $this->owner->id)
                    ->where('judul', 'like', $this->runMarker.'%')->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function title(string $suffix = ''): string
    {
        return $this->runMarker.($suffix === '' ? '' : ' '.$suffix);
    }

    protected function validFilters(array $overrides = []): array
    {
        $districts = app(LocationCatalog::class)->districts();

        return $overrides + [
            'judul' => $this->title('laporan'),
            'periode_awal' => '2026-01-01',
            'periode_akhir' => '2026-12-31',
            'kabupaten' => (string) array_key_first($districts),
            'status_filter' => '',
        ];
    }

    protected function seedDraft(array $overrides = []): LaporanElektrifikasi
    {
        $draft = new LaporanElektrifikasi($this->validFilters($overrides));
        $draft->user_id = $this->owner->id;
        $draft->save();
        $this->draftIds[] = (int) $draft->id;

        return $draft;
    }

    protected function trackDraftByTitle(string $title): void
    {
        $id = DB::table('laporan_elektrifikasi')->where('user_id', $this->owner->id)->where('judul', $title)->value('id');
        if ($id !== null) {
            $this->draftIds[] = (int) $id;
            $this->draftIds = array_values(array_unique($this->draftIds));
        }
    }

    /**
     * Pick an existing reportable village; fixtures never create or edit a region.
     *
     * @return array{id:int,code:string,district:string}
     */
    protected function fixtureRegion(): array
    {
        $districts = array_keys(app(LocationCatalog::class)->districts());
        shuffle($districts);

        foreach ($districts as $district) {
            $codes = array_column(app(LocationCatalog::class)->villages((string) $district), 'code');
            if ($codes === []) continue;

            $region = DB::table('wilayah')->whereIn('kode_referensi', $codes)->inRandomOrder()
                ->first(['id', 'kode_referensi']);
            if ($region) {
                return ['id' => (int) $region->id, 'code' => (string) $region->kode_referensi, 'district' => (string) $district];
            }
        }

        throw new RuntimeException('Tidak ditemukan wilayah yang cocok dengan cakupan laporan untuk fixture PBI-22.');
    }

    /** Create a draft progress source row for TC-22-04. */
    protected function seedDraftProgressFixture(): array
    {
        $region = $this->fixtureRegion();
        $id = DB::table('progres_elektrifikasi')->insertGetId([
            'wilayah_id' => $region['id'], 'dicatat_oleh' => $this->owner->id,
            'tahap_progres' => 'Survei', 'catatan_progres' => $this->runMarker.' TC2204 draft fixture',
            'tanggal_progres' => '2026-12-15', 'status' => 'draft', 'capaian_kk' => 987654,
        ]);
        $this->progressFixtureIds[] = (int) $id;

        return ['id' => (int) $id, 'region' => $region];
    }

    /** Create an original final progress and its correction for TC-22-05. */
    protected function seedCorrectionProgressFixture(): array
    {
        $region = $this->fixtureRegion();
        $date = '2026-12-30';

        return DB::transaction(function () use ($region, $date) {
            $originalId = DB::table('progres_elektrifikasi')->insertGetId([
                'wilayah_id' => $region['id'], 'dicatat_oleh' => $this->owner->id,
                'tahap_progres' => 'Survei', 'catatan_progres' => $this->runMarker.' TC2205 original fixture',
                'tanggal_progres' => $date, 'status' => 'final', 'capaian_kk' => 111,
                'finalized_by' => $this->owner->id, 'finalized_at' => '2026-12-30 10:00:00',
            ]);
            $this->progressFixtureIds[] = (int) $originalId;

            $correctionId = DB::table('progres_elektrifikasi')->insertGetId([
                'wilayah_id' => $region['id'], 'dicatat_oleh' => $this->owner->id,
                'tahap_progres' => 'Survei', 'catatan_progres' => $this->runMarker.' TC2205 correction fixture',
                'tanggal_progres' => '2026-12-31', 'status' => 'final', 'capaian_kk' => 222,
                'finalized_by' => $this->owner->id, 'finalized_at' => '2026-12-31 10:00:00',
                'dikoreksi_dari_id' => $originalId, 'alasan_koreksi' => $this->runMarker.' fixture correction reason',
            ]);
            $this->progressFixtureIds[] = (int) $correctionId;

            return ['original_id' => (int) $originalId, 'correction_id' => (int) $correctionId, 'region' => $region];
        });
    }

    /** Create one test-owned submission with two status-history rows for TC-22-06. */
    protected function seedMultiHistorySubmissionFixture(): int
    {
        $region = $this->fixtureRegion();
        $ticket = $this->runMarker.'-TC2206';

        return DB::transaction(function () use ($region, $ticket) {
            $submissionId = DB::table('pengajuan_plts')->insertGetId([
                'nomor_tiket' => $ticket, 'user_id' => $this->society->id,
                'wilayah_id' => $region['id'], 'ringkasan_pengajuan' => $this->runMarker.' TC2206 multi-history fixture',
                'status_terkini' => 'diperiksa', 'status_diperbarui_pada' => '2026-12-15 10:01:00',
            ]);
            $this->submissionFixtureIds[] = (int) $submissionId;

            $firstHistoryId = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $submissionId, 'diubah_oleh' => $this->owner->id,
                'status_sebelumnya' => null, 'status_baru' => 'diajukan', 'jenis_tindakan' => 'pengajuan_baru',
                'catatan' => $this->runMarker.' TC2206 initial history fixture', 'created_at' => '2026-12-15 10:00:00',
            ]);
            $this->historyFixtureIds[] = (int) $firstHistoryId;

            $secondHistoryId = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $submissionId, 'diubah_oleh' => $this->owner->id,
                'status_sebelumnya' => 'diajukan', 'status_baru' => 'diperiksa', 'jenis_tindakan' => 'perubahan_status',
                'catatan' => $this->runMarker.' TC2206 second history fixture', 'created_at' => '2026-12-15 10:01:00',
            ]);
            $this->historyFixtureIds[] = (int) $secondHistoryId;

            return (int) $submissionId;
        });
    }

    protected function signIn(Browser $browser, ?User $user = null, string $path = '/pemerintah/laporan'): void
    {
        $browser->loginAs($user ?? $this->owner)->pause($this->stepPauseMs())->visit($path)->pause($this->stepPauseMs());
    }

    protected function openPreview(Browser $browser, array $filters, ?int $draftId = null): void
    {
        if ($draftId !== null) {
            $filters['draft_id'] = $draftId;
        }
        $browser->visit('/pemerintah/laporan/pratinjau?'.http_build_query($filters))->pause($this->stepPauseMs())
            ->waitForText('Pratinjau laporan', 20)->pause($this->stepPauseMs());
    }

    /** Fetch within the authenticated browser session and return the HTTP status and response body. */
    protected function request(Browser $browser, string $method, string $path, array $payload = []): array
    {
        $token = 'document.querySelector("meta[name=csrf-token]")?.content || document.querySelector("input[name=_token]")?.value || decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)||[])[1]||"")';
        $script = 'window.__pbi22Result=null; fetch('.json_encode($path).',{method:'.json_encode(strtoupper($method))
            .',credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-Requested-With":"XMLHttpRequest","X-CSRF-TOKEN":'.$token.'},'
            .(in_array(strtoupper($method), ['GET', 'HEAD'], true) ? '' : 'body:JSON.stringify('.json_encode($payload).'),')
            .'redirect:"manual"}).then(async r=>window.__pbi22Result={status:r.status,body:await r.text()})'
            .'.catch(e=>window.__pbi22Result={status:0,body:String(e)})';
        $browser->script($script);
        $browser->waitUntil('window.__pbi22Result !== null', 15)->pause($this->stepPauseMs());

        return $browser->script('return window.__pbi22Result')[0];
    }

    protected function getFollowingRedirect(Browser $browser, string $path): array
    {
        $browser->script('window.__pbi22Page=null; fetch('.json_encode($path).',{credentials:"same-origin"})'
            .'.then(async r=>window.__pbi22Page={status:r.status,url:r.url,body:await r.text()})'
            .'.catch(e=>window.__pbi22Page={status:0,url:"",body:String(e)})');
        $browser->waitUntil('window.__pbi22Page !== null', 20)->pause($this->stepPauseMs());

        return $browser->script('return window.__pbi22Page')[0];
    }

    protected function stepPauseMs(): int
    {
        $value = getenv('PBI22_STEP_PAUSE_MS');

        return $value === false || $value === '' ? 500 : max(0, (int) $value);
    }
}
