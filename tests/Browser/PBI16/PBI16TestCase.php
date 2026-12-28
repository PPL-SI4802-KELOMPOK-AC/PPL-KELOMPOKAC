<?php

namespace Tests\Browser\PBI16;

use Tests\Support\RunsEducationServer;

use App\Models\Artikel;
use App\Models\KategoriEdukasi;
use App\Models\User;
use Closure;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Laravel\Dusk\Chrome\ChromeProcess;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;

abstract class PBI16TestCase extends DuskTestCase
{
    use RunsEducationServer;

    use ManagesArticleFixture;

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
        $environment = $this->configureEducationEnvironment($port);

        parent::setUp();

        Browser::$storeScreenshotsAt = $this->runtime;
        Browser::$storeConsoleLogAt = $this->runtime;
        Browser::$storeSourceAt = $this->runtime;

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame($this->database, DB::connection()->getDatabaseName());

        $this->createEducationTables();

        $this->seedEducationUsersAndCategory();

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
}
