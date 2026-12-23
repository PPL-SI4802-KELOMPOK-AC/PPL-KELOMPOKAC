<?php

namespace Tests\Browser\PBI22;

use App\Models\LaporanElektrifikasi;
use App\Models\User;
use App\Services\Pengajuan\LocationCatalog;
use App\Models\StaffAccessProfile;
use App\Services\StaffPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

// This router belongs only to the PBI-22 TiDB Dusk server.
if (PHP_SAPI === 'cli-server') {
    if (getenv('DB_DATABASE') !== 'terangdesa_uji_tim' || getenv('DB_CONNECTION') !== 'mysql') {
        http_response_code(503);
        return;
    }
    return require dirname(__DIR__, 3).'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
}

abstract class PBI22TestCase extends DuskTestCase
{
    use ManagesReportFixture;

    use ReportEnvironment;

    protected const SERVER_ROUTER = __FILE__;

    protected User $owner;

    protected const PERMISSIONS = ['laporan.view', 'laporan.create', 'laporan.update', 'laporan.delete'];

    private StaffAccessProfile $profile;
    private array $userIds = [];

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
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('terangdesa_uji_tim', DB::connection()->getDatabaseName());
        $server = DB::selectOne('SELECT DATABASE() AS db, VERSION() AS version');
        $this->assertSame('terangdesa_uji_tim', $server->db);
        $this->assertStringContainsString('TiDB', (string) $server->version);

        $this->runMarker = 'PBI22-TEST-'.substr(class_basename(static::class), 0, 6).'-'.strtoupper(bin2hex(random_bytes(6)));
        $missing = array_diff(static::PERMISSIONS, DB::table('staff_permissions')->pluck('code')->all());
        if ($missing) {
            throw new \RuntimeException('Izin belum tersedia di database uji: '.implode(', ', $missing));
        }
        $this->society = User::where('role', 'masyarakat')->where('is_active', true)->firstOrFail();
        $this->owner = DB::transaction(function () {
            $this->profile = new StaffAccessProfile();
            $this->profile->forceFill([
                'name' => $this->runMarker, 'name_key' => StaffPermissionCatalog::key($this->runMarker),
                'description' => 'Uji laporan PBI-22', 'is_active' => true,
                'ever_assigned' => true, 'version' => 1,
            ])->save();
            foreach (static::PERMISSIONS as $code) {
                DB::table('staff_profile_permissions')->insert([
                    'profile_id' => $this->profile->id, 'permission_code' => $code,
                ]);
            }

            return $this->createOfficer();
        });
    }

    protected function createOfficer(): User
    {
        $user = new User([
            'name' => $this->runMarker, 'email' => strtolower($this->runMarker).'-'.count($this->userIds).'@example.test',
            'password' => bin2hex(random_bytes(24)),
        ]);
        $user->role = 'pemerintah';
        $user->is_active = true;
        $user->save();
        $this->userIds[] = (int) $user->id;
        DB::table('staff_profile_assignments')->insert([
            'user_id' => $user->id, 'profile_id' => $this->profile->id,
            'assigned_by' => null, 'assigned_at' => now(),
        ]);

        return $user;
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->owner)) {
                DB::transaction(function () {
                    if ($this->status()->isSuccess()) {
                        DB::table('users')->whereIn('id', $this->userIds)->update(['is_active' => false]);
                        $this->profile->forceFill(['description' => 'PASS '.$this->runMarker, 'is_active' => false])->save();

                        return;
                    }

                    $this->removeProgressFixtures();
                    $this->removeSubmissionFixtures();
                    LaporanElektrifikasi::whereIn('user_id', $this->userIds)->where('judul', 'like', $this->runMarker.'%')->delete();
                    $this->removeUnusedCatalogRegions();
                    DB::table('staff_profile_assignments')->whereIn('user_id', $this->userIds)->where('profile_id', $this->profile->id)->delete();
                    DB::table('staff_profile_permissions')->where('profile_id', $this->profile->id)->delete();
                    $this->profile->delete();
                    DB::table('users')->whereIn('id', $this->userIds)->delete();
                });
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
        if (! array_key_exists('kabupaten', $overrides)) {
            $this->defaultDistrict ??= $this->fixtureRegion(forWrite: false)['district'];
        }

        return $overrides + [
            'judul' => $this->title('laporan'),
            'periode_awal' => '2026-01-01',
            'periode_akhir' => '2026-12-31',
            'kabupaten' => $this->defaultDistrict,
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
        $codes = array_column(app(LocationCatalog::class)->villages($filters['kabupaten']), 'code');
        $regionIds = DB::table('wilayah')->whereIn('kode_referensi', $codes)->pluck('id')->all();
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
