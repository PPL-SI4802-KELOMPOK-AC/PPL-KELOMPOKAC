<?php

namespace Tests\Browser\PBI21;

use App\Models\StaffAccessProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

// This router and its synthetic tiles are used only by the PBI-21 Dusk server.
if (PHP_SAPI === 'cli-server') {
    if (getenv('DB_DATABASE') !== 'terangdesa_uji_tim' || getenv('DB_CONNECTION') !== 'mysql') {
        http_response_code(503);
        return;
    }
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if (preg_match('~^/_pbi21-tiles/\d+/\d+/\d+\.png$~', $uri)) {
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

abstract class PBI21TestCase extends DuskTestCase
{
    use ManagesLiveProgressFixture;

    use ProgressFixture;

    use ProgressEnvironment;

    protected const SERVER_ROUTER = __FILE__;

    protected const CHROME_ARGUMENTS = [];

    protected array $fixture;

    protected int $regionA;

    protected ?int $regionB = null;

    protected const NEEDS_LOCAL_SUBMISSION = false;
    protected const NEEDS_OTHER_REGION_SUBMISSION = false;

    protected StaffAccessProfile $pbi21Profile;

    protected ?int $submissionA = null;

    protected ?int $submissionB = null;

    protected string $runMarker;

    protected array $createdProgressIds = [];

    protected array $temporaryUserIds = [];

    protected array $temporaryProfileIds = [];

    protected string $regionASearch = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('terangdesa_uji_tim', DB::connection()->getDatabaseName());
        $server = DB::selectOne('SELECT DATABASE() AS db, VERSION() AS version');
        $this->assertSame('terangdesa_uji_tim', $server->db);
        $this->assertStringContainsString('TiDB', (string) $server->version);

        $this->runMarker = 'PBI21-AUTO-'.substr(class_basename(static::class), 0, 6).'-'.strtoupper(bin2hex(random_bytes(6)));
        DB::transaction(fn () => $this->setUpTiDBFixture());
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->fixture)) {
                if ($this->status()->isSuccess()) {
                    DB::transaction(function () {
                        DB::table('users')->whereIn('id', $this->temporaryUserIds)->update(['is_active' => false]);
                        DB::table('staff_access_profiles')->whereIn('id', $this->temporaryProfileIds)
                            ->where('id', '!=', $this->pbi21Profile->id)->update(['is_active' => false]);
                        $this->pbi21Profile->forceFill(['description' => 'PASS '.$this->runMarker, 'is_active' => false])->save();
                    });
                } else {
                    DB::transaction(fn () => $this->cleanUpTiDBFixture());
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function signInAndOpen(Browser $browser, ?User $user = null, ?int $regionId = null): void
    {
        $browser->loginAs($user ?? $this->fixture['staff'])->pause($this->stepPauseMs());
        $browser->visit('/pemerintah/progres-elektrifikasi')->pause($this->stepPauseMs());
        $browser->waitFor('[data-progress-page]')->pause($this->stepPauseMs());
        // Wait for the page's initial asynchronous list request before
        // applying the fixture search, so its response cannot overwrite it.
        $browser->waitFor('[data-region-list] [data-region-id]', 30);
        $browser->type('[data-search]', $this->regionASearch)->pause($this->stepPauseMs());
        $browser->waitFor('[data-region-id="'.($regionId ?? $this->regionA).'"]', 30);
    }

    protected function selectRegion(Browser $browser, ?int $regionId = null): void
    {
        $regionId ??= $this->regionA;
        $browser->click('[data-region-id="'.$regionId.'"]')->pause($this->stepPauseMs());
        $browser->waitForText('Kronologi progres', 30)->pause($this->stepPauseMs());
    }

    protected function api(Browser $browser, string $method, string $path, array $payload = []): array
    {
        $script = 'window.__pbi21Result=null; fetch('.json_encode($path).',{method:'.json_encode($method)
            .',credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json",'
            .'"X-Requested-With":"XMLHttpRequest","X-CSRF-TOKEN":document.querySelector("[data-progress-page]")?.dataset.csrf || document.querySelector("input[name=_token]")?.value || decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)||[])[1]||"")},'
            .(in_array(strtoupper($method), ['GET', 'HEAD'], true) ? '' : 'body:JSON.stringify('.json_encode($payload).'),')
            .'redirect:"manual"}).then(async r=>{let body={};try{body=await r.json()}catch(e){}window.__pbi21Result={status:r.status,body}})'
            .'.catch(e=>window.__pbi21Result={status:0,body:{message:String(e)}})';
        $browser->script($script);
        $browser->waitUntil('window.__pbi21Result !== null', 15);
        $browser->pause($this->stepPauseMs());

        $result = $browser->script('return window.__pbi21Result')[0];
        $progressId = $result['body']['progres']['id'] ?? null;
        if ($progressId !== null) {
            $this->trackProgress((int) $progressId);
        }

        return $result;
    }

    protected function draft(array $overrides = [], ?int $creatorId = null): int
    {
        $id = (int) DB::table('progres_elektrifikasi')->insertGetId($overrides + [
            'wilayah_id' => $this->regionA,
            'pengajuan_id' => null,
            'dicatat_oleh' => $creatorId ?? $this->fixture['staff']->id,
            'tahap_progres' => null,
            'catatan_progres' => $this->testNote(''),
            'tanggal_progres' => null,
            'status' => 'draft',
            'capaian_kk' => null,
        ]);
        $this->trackProgress($id);

        return $id;
    }

    protected function finalRecord(array $overrides = []): int
    {
        return $this->draft($overrides + [
            'tahap_progres' => 'Survei', 'tanggal_progres' => '2026-12-01',
            'capaian_kk' => 0, 'status' => 'final',
            'finalized_by' => $this->fixture['staff']->id, 'finalized_at' => now(),
        ]);
    }

    protected function payload(array $overrides = []): array
    {
        return $overrides + [
            'wilayah_id' => $this->regionA, 'pengajuan_id' => null,
            'tahap' => 'Survei', 'tanggal_progres' => '2026-12-01',
            'capaian_kk' => 0, 'keterangan' => $this->testNote('Catatan uji PBI-21'),
        ];
    }

    protected function testNote(string $note): string
    {
        return $note === '' ? '['.$this->runMarker.']' : $note.' ['.$this->runMarker.']';
    }

    protected function trackProgress(int $id): void
    {
        $this->createdProgressIds[] = $id;
        $this->createdProgressIds = array_values(array_unique($this->createdProgressIds));
    }

    protected function trackTemporaryProfile(int $id): void
    {
        $this->temporaryProfileIds[] = $id;
        $this->temporaryProfileIds = array_values(array_unique($this->temporaryProfileIds));
    }

    protected function trackMarkedProgress(): void
    {
        $ids = DB::table('progres_elektrifikasi')->whereIn('wilayah_id', [$this->regionA, $this->regionB])
            ->where('catatan_progres', 'like', '%'.$this->runMarker.'%')->pluck('id');
        foreach ($ids as $id) {
            $this->trackProgress((int) $id);
        }
    }

    protected function stepPauseMs(): int
    {
        $value = getenv('PBI21_STEP_PAUSE_MS');

        return $value === false || $value === '' ? 1000 : max(0, (int) $value);
    }

    protected function openNewProgress(Browser $browser): Browser
    {
        $this->signInAndOpen($browser);
        $this->selectRegion($browser);
        $browser->click('[data-detail-new]')->pause($this->stepPauseMs());
        return $browser->waitFor('[data-editor]');
    }

    protected function assertChangesForbidden(Browser $browser, int $id, array $payload): void
    {
        $update = $this->api($browser, 'PUT', '/pemerintah/progres-elektrifikasi/'.$id, $payload);
        $delete = $this->api($browser, 'DELETE', '/pemerintah/progres-elektrifikasi/'.$id);
        $this->assertSame(403, $update['status']);
        $this->assertSame(403, $delete['status']);
    }

    protected function fillProgressDate(Browser $browser): void
    {
        // Native date inputs interpret keystrokes according to the browser locale.
        $browser->waitFor('#progress-date')->script(<<<'JS'
            const field = document.querySelector('#progress-date');
            field.value = '2026-12-02';
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
            JS);
        $browser->assertInputValue('tanggal_progres', '2026-12-02')->pause($this->stepPauseMs());
    }

    protected function fillSurvey(Browser $browser, string $note): Browser
    {
        $browser->select('tahap', 'Survei')->pause($this->stepPauseMs());
        $this->fillProgressDate($browser);
        $browser->typeSlowly('capaian_kk', '0', 120)->pause($this->stepPauseMs());
        return $browser->typeSlowly('keterangan', $this->testNote($note), 80)->pause($this->stepPauseMs());
    }

    protected function openProgressEditor(Browser $browser, string $action, int $id): Browser
    {
        $this->signInAndOpen($browser);
        $this->selectRegion($browser);

        $browser->click('[data-action="'.$action.'"][data-id="'.$id.'"]')->pause($this->stepPauseMs());
        return $browser->waitFor('[data-editor]');
    }
}
