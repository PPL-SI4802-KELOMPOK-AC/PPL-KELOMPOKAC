<?php

namespace Tests\Browser\PBI17;

use App\Models\Artikel;
use App\Models\KategoriEdukasi;
use App\Models\User;
use Closure;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Laravel\Dusk\Chrome\ChromeProcess;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;

abstract class PBI17TestCase extends DuskTestCase
{
    protected const TITLE = 'Pengenalan PLTS';

    protected const CATEGORY = 'Dasar PLTS';

    protected const CATEGORY_LIST = 'admin.kategori-edukasi.index';

    protected const IN_USE = 'Kategori tidak dapat dihapus karena masih digunakan oleh artikel.';

    private const PASSWORD = 'Pbi16-test-password!';

    private const STEP_DELAY = 2000;

    protected User $admin;

    protected User $warga;

    private array $servers = [];

    private array $serverEnvironment;

    private ?Process $chrome = null;

    private ?string $database = null;

    private string $chromeUrl;

    protected string $runtime;

    private array $originalEnvironment = [];

    public static function prepare(): void
    {
        // ChromeDriver starts only when a browser case needs it.
    }

    protected function setUp(): void
    {
        $this->runtime = sys_get_temp_dir().'/pbi17-dusk-'.bin2hex(random_bytes(8));
        if (! mkdir($this->runtime, 0700)) {
            throw new RuntimeException('Gagal membuat direktori sementara PBI 17.');
        }

        $this->database = $this->runtime.'/testing.sqlite';
        $file = fopen($this->database, 'x');
        if ($file === false) {
            throw new RuntimeException('Gagal membuat database SQLite PBI 17.');
        }
        fclose($file);

        $port = $this->freePort();
        $this->serverEnvironment = $environment = [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $this->runtime.'/config.php',
            'APP_ROUTES_CACHE' => $this->runtime.'/routes.php',
            'VIEW_COMPILED_PATH' => $this->runtime,
            'LARAVEL_STORAGE_PATH' => $this->runtime,
            'LOG_CHANNEL' => 'stderr',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->database,
            'DB_URL' => '',
            'DB_FOREIGN_KEYS' => 'true',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'cookie',
            'SESSION_COOKIE' => basename($this->runtime),
            'SESSION_DOMAIN' => 'null',
            'SESSION_SECURE_COOKIE' => 'false',
            'QUEUE_CONNECTION' => 'sync',
            'BCRYPT_ROUNDS' => '4',
        ];

        foreach ($environment as $key => $value) {
            $this->originalEnvironment[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        parent::setUp();

        Browser::$storeScreenshotsAt = $this->runtime;
        Browser::$storeConsoleLogAt = $this->runtime;
        Browser::$storeSourceAt = $this->runtime;

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame($this->database, DB::connection()->getDatabaseName());

        foreach ([
            '0001_01_01_000000_create_users_table',
            '2026_11_07_000001_add_is_active_to_users_table',
            '2026_11_30_000001_create_artikel_table',
            '2026_12_01_000001_create_kategori_edukasi_table',
            '2026_12_01_000002_add_kategori_id_to_artikel_table',
        ] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }

        // The project's role column is provisioned outside the Laravel migrations.
        Schema::table('users', fn (Blueprint $table) => $table->string('role'));

        // Warga passes through the map and homepage before opening the article list.
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('kode_referensi')->nullable();
            $table->string('nama_wilayah');
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('kondisi_listrik')->nullable();
            $table->integer('jumlah_kk_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
        });

        $this->admin = $this->createUser('Admin', 'admin');
        $this->warga = $this->createUser('Warga', 'masyarakat');

    }

    protected function serverRouter(): string
    {
        return base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
    }

    protected function startServer(?int $port = null): string
    {
        $port ??= $this->freePort();
        $url = 'http://127.0.0.1:'.$port;
        $environment = ['APP_URL' => $url, 'PBI17_RUNTIME' => $this->runtime] + $this->serverEnvironment;
        $server = new Process([
            PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', public_path(), $this->serverRouter(),
        ], public_path(), $environment);
        $this->servers[] = $server;
        $this->startLocalProcess($server, $port, 'Server Laravel PBI 17');

        return $url;
    }

    protected function tearDown(): void
    {
        try {
            static::closeAll();
        } finally {
            try {
                $this->chrome?->stop();
                foreach ($this->servers as $server) {
                    $server->stop();
                }
                parent::tearDown();
            } finally {
                foreach ([$this->database, $this->database.'-wal', $this->database.'-shm', $this->database.'-journal'] as $file) {
                    if ($file !== null && is_file($file)) {
                        unlink($file);
                    }
                }
                foreach ($this->originalEnvironment as $key => [$env, $server]) {
                    unset($_ENV[$key], $_SERVER[$key]);
                    if ($env !== null) {
                        $_ENV[$key] = $env;
                    }
                    if ($server !== null) {
                        $_SERVER[$key] = $server;
                    }
                }
            }
        }
    }

    protected function driver(): RemoteWebDriver
    {
        if ($this->chrome === null) {
            $port = (int) parse_url($this->baseUrl(), PHP_URL_PORT);
            $this->startServer($port);

            $driverPort = $this->freePort();
            $binary = env('PBI17_CHROMEDRIVER') ?: env('PBI16_CHROMEDRIVER') ?: null;
            $this->chrome = (new ChromeProcess($binary))->toProcess(['--port='.$driverPort]);
            $this->chromeUrl = 'http://127.0.0.1:'.$driverPort;
            $this->startLocalProcess($this->chrome, $driverPort, 'ChromeDriver PBI 17');
        }

        $options = (new ChromeOptions)->addArguments([
            '--window-size=1440,1000',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
            '--no-first-run',
        ]);
        if (! $this->hasHeadlessDisabled()) {
            $options->addArguments(['--headless=new']);
        }

        return RemoteWebDriver::create(
            $this->chromeUrl,
            DesiredCapabilities::chrome()
                ->setCapability(ChromeOptions::CAPABILITY, $options)
                ->setCapability('pageLoadStrategy', $this->pageLoadStrategy()),
        );
    }

    protected function pageLoadStrategy(): string
    {
        return 'eager';
    }

    protected function watch(Closure $scenario): void
    {
        $this->browse(function (Browser $browser) use ($scenario) {
            try {
                $scenario($browser);
            } finally {
                $browser->pause(3000);
            }
        });
    }

    protected function open(Browser $browser, string $url): Browser
    {
        return $browser->visit($url)->pause(self::STEP_DELAY);
    }

    protected function loginAdmin(Browser $browser, ?User $admin = null, ?string $origin = null): void
    {
        $admin ??= $this->admin;
        $path = route(self::CATEGORY_LIST, absolute: false);
        $this->open($browser, ($origin ?? $this->baseUrl()).$path)
            ->waitForLocation(route('login', absolute: false));
        $this->submitLogin($browser, $admin, self::CATEGORY_LIST);
        $browser->waitFor('#kategori-edukasi-list-title')->assertSee($admin->name);
    }

    protected function loginWarga(Browser $browser): void
    {
        $this->open($browser, route('login'));
        $this->submitLogin($browser, $this->warga, 'wilayah.map');
        $browser->assertSee($this->warga->name);
    }

    private function submitLogin(Browser $browser, User $user, string $destination): void
    {
        $browser->waitFor('#email')
            ->type('email', $user->email)
            ->type('password', self::PASSWORD)
            ->pause(self::STEP_DELAY);
        $this->press($browser, 'Masuk')
            ->waitForLocation(route($destination, absolute: false))
            ->pause(self::STEP_DELAY);
    }

    protected function logout(Browser $browser): void
    {
        $browser->pause(self::STEP_DELAY)
            ->click('form[action$="/logout"] button')
            ->waitForLocation(route('login', absolute: false))
            ->pause(self::STEP_DELAY);
    }

    protected function follow(Browser $browser, string $selector, string $destination): Browser
    {
        return $browser->waitFor($selector)->pause(self::STEP_DELAY)
            ->click($selector)->waitForLocation($destination)->pause(self::STEP_DELAY);
    }

    protected function press(Browser $browser, string $button): Browser
    {
        return $browser->pause(self::STEP_DELAY)->press($button)->pause(self::STEP_DELAY);
    }

    protected function confirm(Browser $browser, string $selector, string $dialog): Browser
    {
        return $browser->waitFor($selector)->pause(self::STEP_DELAY)
            ->click($selector)->waitForDialog()->pause(self::STEP_DELAY)
            ->assertDialogOpened($dialog)->acceptDialog()->pause(self::STEP_DELAY);
    }

    protected function openRoute(Browser $browser, string $route, mixed $parameters = []): Browser
    {
        $path = route($route, $parameters, absolute: false);

        return $this->open($browser, $path)->waitForLocation($path);
    }

    protected function followRoute(Browser $browser, string $route, mixed $parameters = []): Browser
    {
        $path = route($route, $parameters, absolute: false);

        return $this->follow($browser, 'a[href$="'.$path.'"]', $path);
    }

    protected function submitCategory(Browser $browser, string $name, string $button): Browser
    {
        $browser->waitFor('#nama')->type('nama', $name)->pause(self::STEP_DELAY);

        return $this->press($browser, $button);
    }

    protected function row(KategoriEdukasi $category): string
    {
        $edit = route('admin.kategori-edukasi.edit', $category, absolute: false);

        return 'tr:has(a[href$="'.$edit.'"])';
    }

    protected function assertCategoryRow(Browser $browser, KategoriEdukasi $category, int $count): void
    {
        $row = $this->row($category);
        $browser->waitFor($row)
            ->assertSeeIn($row.' [role="rowheader"]', $category->nama);
        $this->assertSame((string) $count, $browser->text($row.' [data-label="Jumlah Artikel"]'));
    }

    protected function deleteButton(KategoriEdukasi $category): string
    {
        $action = route('admin.kategori-edukasi.destroy', $category, absolute: false);

        return 'form[action$="'.$action.'"] button';
    }

    protected function openEducation(Browser $browser): void
    {
        $this->follow($browser, 'a.brand[aria-label="TerangDesa, beranda"]', '/')->waitFor('#home-title');
        $path = route('edukasi.index', absolute: false);
        $link = 'a[href$="'.$path.'"]';
        $browser->waitFor($link)->scrollIntoView($link);
        $this->follow($browser, $link, $path)->waitFor('#edukasi-title');
    }

    protected function filterCategory(Browser $browser, KategoriEdukasi $category): void
    {
        $id = (string) $category->id;
        $option = '#kategori option[value="'.$id.'"]';
        $browser->waitFor('#kategori');
        $this->assertSame($category->nama, $browser->element($option)?->getText());
        $browser->select('kategori', $id)->pause(self::STEP_DELAY);
        $this->press($browser, 'Terapkan Filter')
            ->waitFor('#edukasi-title')->assertQueryStringHas('kategori', $id)
            ->assertSelected('kategori', $id);
    }

    protected function createCategory(string $name = self::CATEGORY): KategoriEdukasi
    {
        $this->actingAs($this->admin)
            ->post(route('admin.kategori-edukasi.store'), ['nama' => $name])
            ->assertRedirectToRoute(self::CATEGORY_LIST)
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return KategoriEdukasi::query()->where('nama', $name)->sole();
    }

    protected function createArticle(
        ?KategoriEdukasi $category = null,
        string $title = self::TITLE,
        bool $published = false,
    ): Artikel {
        return Artikel::query()->forceCreate([
            'judul' => $title,
            'slug' => Str::slug($title),
            'ringkasan' => 'Ringkasan artikel uji PBI 17.',
            'isi' => 'Materi edukasi energi surya untuk warga.',
            'penulis_id' => $this->admin->id,
            'kategori_id' => $category?->id,
            'status' => $published ? 'terbit' : 'draft',
            'waktu_terbit' => $published ? now() : null,
            'waktu_terbit_pertama' => $published ? now() : null,
        ]);
    }

    protected function createUser(string $name, string $role): User
    {
        return User::query()->forceCreate([
            'name' => $name.' PBI 17',
            'email' => Str::slug($name).'-pbi17@example.test',
            'password' => self::PASSWORD,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function freePort(): int
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException('Port lokal PBI 17 tidak tersedia: '.$error);
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr(strrchr($address, ':'), 1);
    }

    private function startLocalProcess(Process $process, int $port, string $label): void
    {
        $process->setTimeout(null)->start();
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) {
                throw new RuntimeException($label.' gagal dimulai: '.$process->getErrorOutput());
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
}
