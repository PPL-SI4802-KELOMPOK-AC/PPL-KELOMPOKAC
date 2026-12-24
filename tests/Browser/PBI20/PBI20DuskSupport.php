<?php

namespace Tests\Browser\PBI20;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\HasGuiDemoBrowser;
use Tests\Integration\TiDB\TiDbTestTarget;
use Throwable;

final class PBI20ProtectedMutation extends RuntimeException {}

if (PHP_SAPI === 'cli-server') {
    $root = dirname(__DIR__, 3);
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if (($path === '/favicon.svg' || preg_match('~^/(?:build/assets|pbi20|data/map-boundaries)/[\w.-]+$~D', $path)) && is_file($root.'/public'.$path)) {
        return false;
    }

    require $root.'/vendor/autoload.php';
    if (TiDbTestTarget::guiEnabled()) {
        $allowed = preg_match('~^/pemerintah/kandidat-prioritas(?:/kelola|/wilayah|/riwayat|/[0-9]+(?:/dokumentasi(?:/[0-9]+)?)?)?$~D', $path)
            || $path === '/_dusk/login/'.TiDbTestTarget::guiActorId();
        $allowed = $allowed || $path === '/login' || $path === '/_pbi20/database'
            || preg_match('~^/pemerintah/(?:dashboard|verifikasi|tindak-lanjut)(?:/[^?]*)?$~D', $path);
        $artifacts = getenv('PBI20_DUSK_DATABASE').'-artifacts';
        $started = microtime(true);
        register_shutdown_function(static function () use ($artifacts, $path, $started) {
            file_put_contents($artifacts.'/requests.jsonl', json_encode([
                'method' => $_SERVER['REQUEST_METHOD'], 'path' => $path, 'status' => http_response_code(),
                'ms' => (int) round((microtime(true) - $started) * 1000),
            ]).PHP_EOL, FILE_APPEND | LOCK_EX);
        });
        $mutations = $artifacts.'/allowed-mutations.json';
        $testConfig = is_file($mutations) ? json_decode(file_get_contents($mutations), true) : [];
        $loginIds = array_map('strval', is_array($testConfig['login_ids'] ?? null) ? $testConfig['login_ids'] : []);
        $loginRoute = preg_match('~^/_dusk/login/([0-9]+)$~D', $path, $loginMatch)
            && ((string) $loginMatch[1] === (string) TiDbTestTarget::guiActorId()
                || in_array((string) $loginMatch[1], $loginIds, true));
        $sessionRoute = TiDbTestTarget::guiEnabled()
            && (($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/logout') || $loginRoute);
        $mutationAllowed = false;
        $fixtureCandidateIds = [];
        if (is_file($mutations)) {
            $rules = is_array($testConfig['rules'] ?? null) ? $testConfig['rules'] : [];
            foreach (is_array($rules) ? $rules : [] as $rule) {
                if (($rule['method'] ?? null) !== $_SERVER['REQUEST_METHOD'] || ($rule['path'] ?? null) !== $path) {
                    continue;
                }
                if (isset($rule['wilayah_id']) || isset($rule['candidate_ids'])) {
                    $payload = json_decode(file_get_contents('php://input'), true);
                    if (! is_array($payload)) {
                        continue;
                    }
                }
                if (isset($rule['wilayah_id'])) {
                    if ((string) ($payload['wilayah_id'] ?? '') !== (string) $rule['wilayah_id']) {
                        continue;
                    }
                }
                if (isset($rule['candidate_ids'])) {
                    preg_match('~/([0-9]+)(?:/urutan)?$~D', $path, $match);
                    $fixtureIds = array_map('strval', $rule['candidate_ids']);
                    if (! isset($match[1]) || ! in_array((string) $match[1], $fixtureIds, true)
                        || (str_ends_with($path, '/urutan') && ! in_array((string) ($payload['tetangga_id'] ?? ''), $fixtureIds, true))) {
                        continue;
                    }
                }
                $mutationAllowed = true;
                $fixtureCandidateIds = array_map('intval', $rule['candidate_ids'] ?? $rule['removal_fixture_ids'] ?? []);
                break;
            }
        }
        if (! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true) && ! $mutationAllowed && ! $sessionRoute) {
            http_response_code(403);
            return true;
        }
        if (! $mutationAllowed && ! $sessionRoute && ! $allowed && ! $loginRoute) {
            http_response_code(403);
            return true;
        }
        $app = PBI20TiDbApplication::create($artifacts, getenv('PBI20_DUSK_URL'), getenv('PBI20_DUSK_KEY'));
        $request = Request::capture();
        if ($path === '/_pbi20/database') {
            $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            header('Content-Type: application/json');
            echo json_encode(PBI20TiDbApplication::identity($app['db']->connection()->getPdo()), JSON_THROW_ON_ERROR);
            return true;
        }
        if ($mutationAllowed) {
            $kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
            $kernel->bootstrap();
            $connection = $app['db']->connection();
            try {
                $response = $connection->transaction(function () use ($connection, $kernel, $request, $fixtureCandidateIds, $path) {
                    if ($request->isMethod('DELETE') && ! in_array((int) basename($path), $fixtureCandidateIds, true)) {
                        throw new PBI20ProtectedMutation('DELETE requires a test-owned candidate.');
                    }
                    $allBefore = $connection->table('kandidat_prioritas')->orderBy('id')->get(['id', 'posisi']);
                    $protectedBefore = $allBefore->reject(fn ($row) => in_array((int) $row->id, $fixtureCandidateIds, true));
                    $protectedIds = $protectedBefore->pluck('id')->map(fn ($id) => (int) $id)->all();
                    $before = $protectedBefore->mapWithKeys(fn ($row) => [(int) $row->id => (int) $row->posisi])->all();
                    $response = $kernel->handle($request);
                    $after = $protectedIds === [] ? [] : $connection->table('kandidat_prioritas')->whereIn('id', $protectedIds)
                        ->orderBy('id')->get(['id', 'posisi'])
                        ->mapWithKeys(fn ($row) => [(int) $row->id => (int) $row->posisi])->all();
                    if ($before !== $after) {
                        throw new PBI20ProtectedMutation('A GUI mutation would change a candidate outside this test fixture.');
                    }

                    return $response;
                });
            } catch (PBI20ProtectedMutation) {
                $response = new \Illuminate\Http\JsonResponse(['message' => 'Mutasi fixture dibatalkan untuk melindungi kandidat bersama.'], 409);
            }
            if ($request->isMethod('POST') && $response->getStatusCode() === 201 && $path === '/pemerintah/kandidat-prioritas') {
                $created = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
                file_put_contents($artifacts.'/created-candidates.jsonl', json_encode((int) $created['id']).PHP_EOL, FILE_APPEND | LOCK_EX);
            }
            $response->send();
            $kernel->terminate($request, $response);
        } else {
            $app->handleRequest($request);
        }
        return true;
    }
    http_response_code(403);
    return true;
}

trait PBI20DuskSupport
{
    use BuildsCandidateFixture;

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
        if (! TiDbTestTarget::guiEnabled()) {
            throw new RuntimeException('PBI-20 GUI tests require PBI20_GUI_TIDB=1; SQLite is not an accepted GUI target.');
        }
        if (getenv('DB_DUSK_DATABASE') !== TiDbTestTarget::DATABASE || getenv('DB_DATABASE') !== TiDbTestTarget::DATABASE) {
            throw new RuntimeException('DB_DATABASE and DB_DUSK_DATABASE must be terangdesa_uji_tim.');
        }
        if (getenv('PBI_GUI_DEMO') === false) {
            putenv('PBI_GUI_DEMO=0');
        }
        if (TiDbTestTarget::guiActorId() === false || ! ctype_digit((string) TiDbTestTarget::guiActorId())) {
            throw new RuntimeException('Set TIDB_PBI20_ACTOR_ID to the approved active Government test account.');
        }
        $root = dirname(__DIR__, 3);
        if (! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Aset Vite belum tersedia. Jalankan build proyek sebelum tes Dusk.');
        }
        $database = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pbi20-dusk-'.bin2hex(random_bytes(12));
        $pdo = PBI20TiDbApplication::connect(TiDbTestTarget::configuration());
        TiDbTestTarget::verifySchema($pdo);
        $identity = PBI20TiDbApplication::identity($pdo);
        fwrite(STDOUT, PHP_EOL.'PBI20_PREFLIGHT '.json_encode($identity, JSON_THROW_ON_ERROR).PHP_EOL);
        $actor = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ? AND role = ? AND is_active = 1 AND name LIKE ? AND email LIKE ?');
        $actor->execute([TiDbTestTarget::guiActorId(), 'pemerintah', 'AUTO-TC-PBI20-%', '%@example.test']);
        if ((int) $actor->fetchColumn() !== 1) {
            throw new RuntimeException('The configured PBI-20 Government fixture account is not valid.');
        }
        $pdo = null;
        self::$database = $database;
        register_shutdown_function(static fn () => self::cleanUpTestEnvironment());

        try {
            mkdir($database.'-artifacts');
            fwrite(STDOUT, 'PBI20_ARTIFACTS '.$database.'-artifacts'.PHP_EOL);
            $port = self::freePort();
            self::$url = 'http://127.0.0.1:'.$port;
            self::$key = 'base64:'.base64_encode(random_bytes(32));
            self::startDetailServer($port, $root, $database);

            self::startDetailDriver();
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
    }

    public function createApplication()
    {
        $app = PBI20TiDbApplication::create(self::$database.'-artifacts', self::$url, self::$key);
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

        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame(TiDbTestTarget::DATABASE, DB::connection()->getDatabaseName());
        $this->assertSame([TiDbTestTarget::CONNECTION], array_keys(config('database.connections')));
        $identity = PBI20TiDbApplication::identity(DB::connection()->getPdo());
        fwrite(STDOUT, PHP_EOL.'PBI20_RUNNER '.json_encode($identity, JSON_THROW_ON_ERROR).PHP_EOL);
        $this->beginFixtureEvidence();
    }

    protected function open(Browser $browser, ?User $actor = null): void
    {
        $browser->visit('/_pbi20/database')
            ->assertSee(TiDbTestTarget::DATABASE)->assertSee('TiDB')->assertSee('TLS_');
        fwrite(STDOUT, 'PBI20_BROWSER '.json_encode($browser->script('return document.body.innerText')[0], JSON_THROW_ON_ERROR).PHP_EOL);
        $browser->loginAs($actor ?? $this->fixtureGovernmentActor())->visit(self::URL.'/kelola');
        try {
            $this->ready($browser);
            $browser
                ->assertPathIs(self::URL.'/kelola');
        } finally {
            if (getenv('PBI20_TRACE_LIST') === '1') {
                $requests = $browser->script(<<<'JS'
                    return performance.getEntriesByType('resource')
                        .filter(entry => entry.initiatorType === 'fetch')
                        .map(entry => [new URL(entry.name).pathname, entry.responseStatus, Math.round(entry.duration)]);
                    JS);
                fwrite(STDOUT, PHP_EOL.'PBI20_LIST_NETWORK '.json_encode($requests).PHP_EOL);
            }
        }
    }

    protected function tearDown(): void
    {
        try {
            $hadRules = is_file(self::$database.'-artifacts/allowed-mutations.json');
            $this->clearTiDbMutations();
            if ($hadRules) {
                // The loopback PHP server processes one request at a time.
                // Drain any mutation already in progress before reading its receipt.
                $identity = json_decode(file_get_contents(self::$url.'/_pbi20/database', false,
                    stream_context_create(['http' => ['timeout' => 120]])), true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame(TiDbTestTarget::DATABASE, $identity['db']);
            }
            $this->finishFixtureEvidence();
            $this->holdGuiDemoResult();
            DB::purge(TiDbTestTarget::CONNECTION);
        } finally {
            parent::tearDown();
        }
    }

    protected function ready(Browser $browser): void
    {
        $browser->waitUntil('["ready", "error"].includes(document.querySelector("[data-pbi20]")?.dataset.listState)', 90)
            ->assertAttribute('[data-pbi20]', 'data-list-state', 'ready');
    }

    protected function searchReady(Browser $browser, string $term, int $page = 1): Browser
    {
        $browser->waitUntil('(() => { const d = document.querySelector("[data-add-dialog]"); return d?.dataset.searchState === "error" || (d?.dataset.searchState === "ready" && d.dataset.searchTerm === '.json_encode($term).' && d.dataset.searchPage === '.json_encode((string) $page).'); })()', 45)
            ->assertAttribute('[data-add-dialog]', 'data-search-state', 'ready');
        return $browser;
    }

    protected function openDetail(Browser $browser, int $id): void
    {
        $row = '[data-candidate-id="'.$id.'"]';
        $this->showCandidateRow($browser, $id);
        $browser->waitFor($row, 45);
        $browser->within($row, fn (Browser $row) => $row->press('Lihat detail'))
            ->waitFor('[data-detail-dialog][open] [data-detail-content]:not([hidden])', 45);
    }

    protected function showCandidateRow(Browser $browser, int $id): void
    {
        $this->ready($browser);
        $row = '[data-candidate-id="'.$id.'"]';
        if (! $browser->element($row)) {
            $rank = DB::table('kandidat_prioritas')->where('posisi', '<=', function ($query) use ($id) {
                $query->select('posisi')->from('kandidat_prioritas')->where('id', $id);
            })->count();
            if ($rank < 1) {
                throw new RuntimeException('Fixture kandidat tidak lagi memiliki posisi valid.');
            }
            $target = (int) ceil($rank / 20);
            $browser->visit(self::URL.'/kelola?page='.$target);
            $this->ready($browser);
        }
        $browser->waitFor($row, 45);
    }

    protected function allowTiDbMutations(array $rules, array $loginIds = []): void
    {
        foreach ($rules as $rule) {
            if (! isset($rule['method'], $rule['path']) || ! in_array($rule['method'], ['POST', 'PATCH', 'DELETE', 'PUT'], true)
                || ! str_starts_with($rule['path'], '/pemerintah/')) {
                throw new RuntimeException('Invalid or out-of-scope PBI-20 GUI mutation rule.');
            }
        }
        $path = self::$database.'-artifacts/allowed-mutations.json';
        if (file_put_contents($path, json_encode([
            'rules' => $rules, 'login_ids' => array_values(array_unique(array_map('intval', $loginIds))),
        ], JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('Could not write the PBI-20 mutation allowlist.');
        }
    }

    protected function clearTiDbMutations(): void
    {
        $path = self::$database.'-artifacts/allowed-mutations.json';
        if (is_file($path)) {
            unlink($path);
        }
    }

    protected function fixtureGovernmentActor(): User
    {
        $id = TiDbTestTarget::guiActorId();
        $this->assertTrue(is_string($id) && ctype_digit($id));
        $actor = User::query()->findOrFail($id);
        $this->assertSame('pemerintah', $actor->role);
        $this->assertTrue($actor->is_active);
        $this->assertStringStartsWith('AUTO-TC-PBI20-', $actor->name);
        $this->assertStringEndsWith('@example.test', strtolower($actor->email));

        return $actor;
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

    private static function startDetailServer(int $port, string $root, string $database): void
    {
        self::$server = new Process([
            PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public', __FILE__,
        ], $root.'/public', [
            'PBI20_DUSK_DATABASE' => $database,
            'PBI20_DUSK_URL' => self::$url,
            'PBI20_DUSK_KEY' => self::$key,
            'DB_DUSK_DATABASE' => getenv('DB_DUSK_DATABASE') ?: '',
            'DB_DATABASE' => TiDbTestTarget::DATABASE,
            'GUI_TIDB_ENABLED' => TiDbTestTarget::guiEnabled() ? '1' : '0',
            'PBI20_GUI_TIDB' => getenv('PBI20_GUI_TIDB') ?: '',
            'TIDB_GUI_ACTOR_ID' => (string) TiDbTestTarget::guiActorId(),
            'TIDB_PBI20_ACTOR_ID' => getenv('TIDB_PBI20_ACTOR_ID') ?: '',
        ]);
        self::$server->setTimeout(null)->disableOutput()->start();
        self::waitForPort(self::$server, $port);
    }

    private static function startDetailDriver(): void
    {
        self::$driverPort = self::freePort();
        if ($driver = getenv('PBI20_CHROMEDRIVER')) {
            static::useChromedriver($driver);
        }
        static::startChromeDriver(['--port='.self::$driverPort]);
        self::waitForPort(static::$chromeProcess, self::$driverPort);
    }
}
