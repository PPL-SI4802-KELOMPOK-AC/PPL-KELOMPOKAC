<?php

namespace Tests\Browser\PBI23;

use Tests\Support\ManagesAdminTestServer;

use App\Models\User;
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
use Tests\Support\PBI24Fixture;
use Throwable;

// Router ini hanya aktif pada server PHP sementara yang dimulai oleh tes ini.
// Tile sintetis membuat tes dapat diulang tanpa membebani layanan pihak ketiga.
if (PHP_SAPI === 'cli-server') {
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if ($uri === '/_pbi23-data-fail') {
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Data dashboard belum dapat dimuat. Periksa koneksi lalu coba kembali.']);

        return;
    }
    if (preg_match('~^/_pbi23-tiles/\d+/\d+/\d+\.png$~', $uri)) {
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
 * Per TC: php artisan dusk --filter=TC2301Test; seluruhnya: php artisan dusk tests/Browser/PBI23
 * Chrome, server lokal, skema, dan fixture disiapkan di file ini.
 * Seluruh operasi tulis hanya menuju SQLite sementara, bukan MySQL/TiDB.
 */
abstract class PBI23TestCase extends DuskTestCase
{
    protected const SERVER_ROUTER = __FILE__;

    private const SERVER_PREFIX = 'pbi23';

    use ManagesAdminTestServer;

    use PBI24Fixture;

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

    /** Chrome selalu terlihat untuk PBI-23, tanpa mengubah DuskTestCase PBI lain. */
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
        $this->assertSame('array', config('map.snapshot_cache_store'));
        $this->fixture = $this->buildAccessFixture();
        $userReferences = [
            'pengajuan_plts' => 'user_id',
            'riwayat_status_pengajuan' => 'diubah_oleh',
            'progres_elektrifikasi' => 'dicatat_oleh',
        ];
        foreach ($userReferences as $tableName => $column) {
            Schema::table($tableName, function (Blueprint $table) use ($column) {
                $table->foreignId($column)->nullable()->constrained('users')->restrictOnDelete();
            });
        }
        (require database_path('migrations/2026_12_12_000001_add_deletion_eligible_to_users.php'))->up();
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            parent::tearDown();
        }
    }

    protected function admin(Browser $b, string $path = '/admin/pengguna'): void
    {
        $b->resize(1440, 1050)->pause($this->stepPause());
        $b->loginAs($this->fixture['admin']);
        $b->visit($path)->pause($this->stepPause());
        $b->waitFor('h1');
    }

    protected function fillAccount(Browser $b, array $overrides = []): void
    {
        $data = $overrides + ['name' => 'Warga Demo Baru', 'email' => 'baru@pbi23.example.test', 'role' => 'masyarakat',
            'password' => 'password-demo-123', 'password_confirmation' => 'password-demo-123'];
        $b->typeSlowly('name', $data['name'], $this->typingPause())->pause($this->stepPause());
        $b->typeSlowly('email', $data['email'], $this->typingPause())->pause($this->stepPause());
        $b->select('role', $data['role'])->pause($this->stepPause());
        $b->select('is_active', '1')->pause($this->stepPause());
        $b->typeSlowly('password', $data['password'], $this->typingPause())->pause($this->stepPause());
        $b->typeSlowly('password_confirmation', $data['password_confirmation'], $this->typingPause())
            ->pause($this->stepPause());
    }

    protected function capture(Browser $b, string $name): void
    {
        $b->pause($this->resultPause())->screenshot('PBI23-'.$name);
    }

    protected function accountPayload(array $changes = []): array
    {
        return $changes + ['name' => 'Warga Demo Baru', 'email' => 'baru@pbi23.example.test',
            'role' => 'masyarakat', 'is_active' => '1', 'password' => 'password-demo-123',
            'password_confirmation' => 'password-demo-123'];
    }

    protected function request(Browser $b, string $method, string $url, array $data): array
    {
        $b->pause($this->stepPause());
        $this->startAccountRequest($b, $method, $url, $data);

        return $this->accountResponse($b);
    }

    protected function startAccountRequest(Browser $b, string $method, string $url, array $data): void
    {
        $token = $data['_token'] ?? null;
        unset($data['_token']);
        $script = 'window.pbi23Response=null;fetch('.json_encode($url).',{method:'.json_encode($method).',headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":'.json_encode($token).' || document.querySelector("input[name=_token]")?.value || ""},body:JSON.stringify('.json_encode($data).')}).then(async r=>{const t=await r.text();let body;try{body=JSON.parse(t)}catch{body={}}window.pbi23Response={status:r.status,body}}).catch(()=>window.pbi23Response={status:0,body:{}})';
        $b->script($script);
    }

    protected function accountResponse(Browser $b): array
    {
        $b->waitUntil('window.pbi23Response !== null', 15)->pause($this->stepPause());

        return $b->script('return window.pbi23Response')[0];
    }

    protected function unusedAccount(string $role = 'masyarakat'): User
    {
        $user = new User([
            'name' => 'Akun Belum Dipakai',
            'email' => 'belum-dipakai@pbi23.example.test',
            'password' => 'password-demo-123',
        ]);
        $user->forceFill(['role' => $role, 'is_active' => true, 'deletion_eligible' => true])->save();

        return $user;
    }

    protected function confirmAccountDeletion(Browser $b): void
    {
        $b->check('confirmed')->pause($this->stepPause());
        $b->press('Hapus akun')->pause($this->stepPause());
    }

    protected function addSubmissionReference(User $user): int
    {
        return DB::table('pengajuan_plts')->insertGetId([
            'user_id' => $user->id,
            'status_terkini' => 'diajukan',
            'status_diperbarui_pada' => now(),
        ]);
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

    protected function attemptPreviousPassword(Browser $b, string $email): Browser
    {
        $b->logout();
        $b->visit('/login')->pause($this->stepPause());
        $b->typeSlowly('email', $email, $this->typingPause())->pause($this->stepPause());
        $b->typeSlowly('password', 'password-khusus-uji', $this->typingPause())->pause($this->stepPause());
        return $b->press('Masuk')->pause($this->stepPause());
    }
}
