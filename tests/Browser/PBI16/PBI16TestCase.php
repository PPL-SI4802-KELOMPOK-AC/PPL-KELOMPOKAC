<?php

namespace Tests\Browser\PBI16;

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

abstract class PBI16TestCase extends DuskTestCase
{
    protected const TITLE = 'Pengenalan PLTS';

    protected const CATEGORY = 'Dasar PLTS';

    protected const SUMMARY = 'Ringkasan edukasi energi surya PBI 16.';

    protected const REVISED = 'Revisi PBI 16: panel mengubah cahaya menjadi listrik.';

    protected const PREVIEW_CONTENT = 'article[aria-labelledby="artikel-preview-title"] > p:last-child';

    protected const PUBLIC_CONTENT = 'article[aria-labelledby="artikel-title"] .panel > div:last-of-type > p';

    private const PASSWORD = 'Pbi16-test-password!';

    private const STEP_DELAY = 2000;

    protected User $admin;

    protected User $warga;

    protected KategoriEdukasi $category;

    private ?Process $server = null;

    private ?Process $chrome = null;

    private ?string $database = null;

    private string $chromeUrl;

    private string $runtime;

    private array $originalEnvironment = [];

    public static function prepare(): void
    {
        // ChromeDriver starts only when a browser case needs it.
    }

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 3);
        $this->runtime = sys_get_temp_dir().'/pbi16-dusk-'.bin2hex(random_bytes(8));
        if (! mkdir($this->runtime, 0700)) {
            throw new RuntimeException('Gagal membuat direktori sementara PBI 16.');
        }

        $this->database = $this->runtime.'/testing.sqlite';
        $file = fopen($this->database, 'x');
        if ($file === false) {
            throw new RuntimeException('Gagal membuat database SQLite PBI 16.');
        }
        fclose($file);

        $port = $this->freePort();
        $environment = [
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

        $this->actingAs($this->admin)
            ->post(route('admin.kategori-edukasi.store'), ['nama' => self::CATEGORY])
            ->assertRedirectToRoute('admin.kategori-edukasi.index')
            ->assertSessionHasNoErrors();
        $this->category = KategoriEdukasi::query()->where('nama', self::CATEGORY)->sole();
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->server = new Process([
            PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public',
            $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        ], $root.'/public', $environment);
    }

    protected function tearDown(): void
    {
        try {
            static::closeAll();
        } finally {
            try {
                $this->chrome?->stop();
                $this->server?->stop();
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
            $this->startLocalProcess($this->server, $port, 'Server Laravel PBI 16');

            $driverPort = $this->freePort();
            $binary = env('PBI16_CHROMEDRIVER') ?: null;
            $this->chrome = (new ChromeProcess($binary))->toProcess(['--port='.$driverPort]);
            $this->chromeUrl = 'http://127.0.0.1:'.$driverPort;
            $this->startLocalProcess($this->chrome, $driverPort, 'ChromeDriver PBI 16');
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
                ->setCapability('pageLoadStrategy', 'eager'),
        );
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

    protected function loginAdmin(Browser $browser): void
    {
        // Open a protected article page so the normal login returns to the article list.
        $this->open($browser, route('admin.artikel.index'))
            ->waitForLocation(route('login', absolute: false));
        $this->submitLogin($browser, $this->admin, 'admin.artikel.index');
        $browser->waitFor('#artikel-list-title')->assertSee($this->admin->name);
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

    protected function openCreate(Browser $browser): void
    {
        $path = route('admin.artikel.create', absolute: false);
        $this->follow($browser, 'a[href$="'.$path.'"]', $path)->waitFor('#judul');
    }

    protected function fillDraft(Browser $browser, string $title, string $content): void
    {
        if ($title !== '') {
            $browser->type('judul', $title);
        }

        $browser->type('ringkasan', self::SUMMARY)
            ->type('isi', $content)
            ->select('kategori_id', (string) $this->category->id)
            ->pause(self::STEP_DELAY)
            ->assertSelected('kategori_id', (string) $this->category->id);
    }

    protected function edit(Browser $browser, Artikel $article): void
    {
        $path = route('admin.artikel.edit', $article, absolute: false);
        $this->follow($browser, 'a[href$="'.$path.'"]', $path)->waitFor('#isi');
    }

    protected function preview(Browser $browser, Artikel $article): void
    {
        $path = route('admin.artikel.preview', $article, absolute: false);
        $this->follow($browser, 'a[href$="'.$path.'"]', $path)->waitFor('#artikel-preview-title');
    }

    protected function adminList(Browser $browser): void
    {
        $path = route('admin.artikel.index', absolute: false);
        $selector = 'a[href$="'.$path.'"]';
        if ($browser->element($selector)?->isDisplayed()) {
            $this->follow($browser, $selector, $path);
        } else {
            $this->open($browser, route('admin.artikel.index'));
        }
        $browser->waitFor('#artikel-list-title');
    }

    protected function publish(Browser $browser, Artikel $article): void
    {
        $path = route('admin.artikel.publish', $article, absolute: false);
        $this->confirm($browser, 'form[action$="'.$path.'"] button', 'Terbitkan artikel ini?')
            ->waitForText('Artikel berhasil diterbitkan.')->pause(self::STEP_DELAY);
    }

    protected function openEducation(Browser $browser): void
    {
        $this->follow($browser, 'a.brand[aria-label="TerangDesa, beranda"]', '/')->waitFor('#home-title');
        $path = route('edukasi.index', absolute: false);
        $link = 'a[href$="'.$path.'"]';
        $browser->waitFor($link)->scrollIntoView($link);
        $this->follow($browser, $link, $path)->waitFor('#edukasi-title');
    }

    protected function filterCategory(Browser $browser): void
    {
        $id = (string) $this->category->id;
        $browser->waitFor('#kategori')
            ->assertSeeIn('#kategori', self::CATEGORY)
            ->select('kategori', $id)->pause(self::STEP_DELAY);
        $this->press($browser, 'Terapkan Filter')
            ->waitFor('#edukasi-title')->assertQueryStringHas('kategori', $id)
            ->assertSelected('kategori', $id);
    }

    protected function readArticle(Browser $browser, Artikel $article): void
    {
        $path = route('edukasi.show', $article->slug, absolute: false);
        $this->follow($browser, 'a[href$="'.$path.'"]', $path)->waitFor('#artikel-title');
    }

    protected function createArticle(string $content = self::REVISED, array $attributes = []): Artikel
    {
        $attributes += ['judul' => self::TITLE];

        return Artikel::query()->forceCreate($attributes + [
            'slug' => Str::slug($attributes['judul']),
            'ringkasan' => self::SUMMARY,
            'isi' => $content,
            'penulis_id' => $this->admin->id,
            'kategori_id' => $this->category->id,
            'status' => 'draft',
        ]);
    }

    private function createUser(string $name, string $role): User
    {
        return User::query()->forceCreate([
            'name' => $name.' PBI 16',
            'email' => $role.'-pbi16@example.test',
            'password' => self::PASSWORD,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function freePort(): int
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException('Port lokal PBI 16 tidak tersedia: '.$error);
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
