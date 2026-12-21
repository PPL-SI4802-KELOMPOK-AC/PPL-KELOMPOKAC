<?php

namespace Tests\Browser\PBI22;

use App\Models\LaporanElektrifikasi;
use App\Models\User;
use App\Services\Pengajuan\LocationCatalog;
use App\Services\StaffAccess;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use RuntimeException;
use Tests\DuskTestCase;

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
    use ManagesReportFixture;

    use ReportEnvironment;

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

                $this->removeProgressFixtures();

                $this->removeSubmissionFixtures();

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

    protected function assertPreviewTotal(array $filters, $effective): void
    {
        $regionIds = DB::table('wilayah')->where('kode_referensi', 'like', substr($filters['kabupaten'], 0, 2).'.'.substr($filters['kabupaten'], 2, 2).'.%')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $expectedKk = $effective->whereIn('wilayah_id', $regionIds)->sum(fn ($row) => (int) ($row->capaian_kk ?? 0));

        $this->browse(function (Browser $browser) use ($filters, $expectedKk) {
            $this->signIn($browser);
            $this->openPreview($browser, $filters);
            $this->assertSame((int) $expectedKk, (int) str_replace('.', '', $browser->text('[data-report-total="kk-terlayani"]')));
        });
    }

    protected function reportNumber(Browser $browser, string $section, string $metric): int
    {
        $text = $browser->text('[data-report-'.$section.'="'.$metric.'"]');
        $this->assertMatchesRegularExpression('/^[0-9.]+$/', $text);

        return (int) str_replace('.', '', $text);
    }

    protected function assertInvalidWrites(array $filters, array $fields): void
    {
        $draft = $this->seedDraft(['judul' => $this->title('valid-'.count($this->draftIds))]);
        $before = $draft->fresh()->getRawOriginal();
        $this->browse(function (Browser $browser) use ($draft, $filters, $fields) {
            $this->signIn($browser);
            $path = '/pemerintah/laporan';
            foreach (['POST' => $path, 'PUT' => $path.'/'.$draft->id] as $method => $url) {
                $response = $this->request($browser, $method, $url, $filters);
                $this->assertSame(422, (int) $response['status']);
                $errors = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR)['errors'];
                foreach ($fields as $field) {
                    $this->assertArrayHasKey($field, $errors);
                }
            }
        });
        $this->assertSame($before, $draft->fresh()->getRawOriginal());
    }

    protected function invalidPreview(Browser $browser, array $filters): array
    {
        $this->signIn($browser, path: '/pemerintah/laporan/buat');
        $result = $this->getFollowingRedirect($browser, '/pemerintah/laporan/pratinjau?'.http_build_query($filters));
        $this->assertSame(200, (int) $result['status']);

        return $result;
    }

    protected function assertPreviewErrors(array $filters, array $messages): void
    {
        $this->browse(function (Browser $browser) use ($filters, $messages) {
            $result = $this->invalidPreview($browser, $filters);
            foreach ($messages as $message) {
                $this->assertStringContainsString($message, $result['body']);
            }
        });
    }
}
