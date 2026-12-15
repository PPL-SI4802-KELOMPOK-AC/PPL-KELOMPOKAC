<?php

namespace Tests\Browser\PBI17;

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

abstract class PBI17TestCase extends DuskTestCase
{
    use RunsEducationServer;

    use ManagesCategoryFixture;

    use EducationNavigation;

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
        $this->serverEnvironment = $this->configureEducationEnvironment($port);

        parent::setUp();

        Browser::$storeScreenshotsAt = $this->runtime;
        Browser::$storeConsoleLogAt = $this->runtime;
        Browser::$storeSourceAt = $this->runtime;

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame($this->database, DB::connection()->getDatabaseName());

        $this->createEducationFixture();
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
}
