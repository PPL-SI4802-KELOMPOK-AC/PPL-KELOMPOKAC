<?php

namespace Tests\Browser\PBI17;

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
use Tests\Browser\SitiSupport\UsesEducationFixtures;
use Tests\DuskTestCase;
use Tests\Support\RunsEducationServer;
use Throwable;

abstract class PBI17TestCase extends DuskTestCase
{
    use RunsEducationServer;
    use UsesEducationFixtures;

    use ManagesCategoryFixture {
        createCategory as private buildCategory;
        createArticle as private buildArticle;
    }

    use EducationNavigation;

    protected const TITLE = 'Pengenalan PLTS';

    protected const CATEGORY = 'Dasar PLTS';

    protected const CATEGORY_LIST = 'admin.kategori-edukasi.index';

    protected const IN_USE = 'Kategori tidak dapat dihapus karena masih digunakan oleh artikel.';

    private const STEP_DELAY = 2000;

    protected User $admin;

    protected User $warga;

    private array $servers = [];

    private array $serverEnvironment;

    private ?Process $chrome = null;

    private string $chromeUrl;

    protected string $runtime;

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

        $port = $this->freePort();
        $this->serverEnvironment = $this->educationEnvironment($port);

        try {
            parent::setUp();
            DB::transaction(function () {
                $this->admin = $this->fixtureUser('Admin PBI 17', 'admin');
                $this->warga = $this->fixtureUser('Warga PBI 17', 'masyarakat');
            });
        } catch (Throwable $error) {
            self::restoreEnvironment();
            throw $error;
        }

        Browser::$storeScreenshotsAt = $this->runtime;
        Browser::$storeConsoleLogAt = $this->runtime;
        Browser::$storeSourceAt = $this->runtime;
    }

    protected function serverRouter(): string
    {
        return dirname(__DIR__).'/SitiSupport/router.php';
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
                $this->cleanFixtures();
            } finally {
                try {
                    parent::tearDown();
                } finally {
                    self::restoreEnvironment();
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

    protected function createUser(string $name, string $role): User
    {
        return DB::transaction(fn () => $this->fixtureUser($name.' PBI 17', $role));
    }

    private function submitLogin(Browser $browser, User $user, string $destination): void
    {
        $this->signInFixture($browser, $user, $destination);
    }

    protected function createCategory(string $name = self::CATEGORY): KategoriEdukasi
    {
        return $this->buildCategory($this->label($name));
    }

    protected function createArticle(
        ?KategoriEdukasi $category = null,
        string $title = self::TITLE,
        bool $published = false,
    ): Artikel {
        return $this->buildArticle($category, $this->label($title), $published);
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
        // The team database can already contain more than one page of categories.
        $browser->waitFor('#kategori-edukasi-list-title');
        $this->findOnPages($browser, $row);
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
