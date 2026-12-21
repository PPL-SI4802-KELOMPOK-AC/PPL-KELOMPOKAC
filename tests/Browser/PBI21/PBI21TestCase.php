<?php

namespace Tests\Browser\PBI21;

use App\Models\StaffAccessProfile;
use App\Models\User;
use App\Services\StaffPermissionCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\StaffAccessFixture;

// This router and its synthetic tiles are used only by the PBI-21 Dusk server.
if (PHP_SAPI === 'cli-server') {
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

/**
 * Fixture khusus PBI-21. Default-nya memakai SQLite sementara; mode TiDB hanya
 * aktif secara eksplisit dan memilih wilayah acak yang belum memiliki progres.
 */
abstract class PBI21TestCase extends DuskTestCase
{
    use ManagesLiveProgressFixture;

    use ProgressFixture;

    use ProgressEnvironment;

    use StaffAccessFixture;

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

    protected bool $liveTiDB = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->liveTiDB = getenv('PBI21_TIDB_INTEGRATION') === '1';
        if ($this->liveTiDB) {
            $connection = DB::connection();
            $this->assertSame('mysql', $connection->getDriverName());
            $this->assertSame(getenv('PBI21_TIDB_EXPECTED_DATABASE'), $connection->getDatabaseName());
            $this->assertStringContainsString('TiDB', (string) DB::selectOne('SELECT VERSION() AS version')->version);
        } else {
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
            $this->fixture = $this->buildPBI21AccessFixture();
        }
        $this->runMarker = 'PBI21-AUTO-'.strtoupper(bin2hex(random_bytes(6)));
        $this->createdProgressIds = [];
        $this->temporaryUserIds = [];
        $this->temporaryProfileIds = [];

        if ($this->liveTiDB) {
            $this->setUpTiDBFixture();

            return;
        }

        $this->setUpLocalProgressFixture();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->liveTiDB) {
                $this->cleanUpTiDBFixture();
            } else {
                DB::disconnect('sqlite');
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
        if ($this->liveTiDB) {
            // Wait for the page's initial asynchronous list request before
            // applying the fixture search, so its response cannot overwrite it.
            $browser->waitFor('[data-region-list] [data-region-id]', 30);
            $browser->type('[data-search]', $this->regionASearch)->pause($this->stepPauseMs());
        }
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
            'catatan_progres' => null,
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
        if (! $this->liveTiDB) {
            return $note;
        }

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
        if (! $this->liveTiDB) {
            return;
        }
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

    private function setUpLocalProgressFixture(): void
    {
        if (! Schema::hasColumn('pengajuan_plts', 'nomor_tiket')) {
            Schema::table('pengajuan_plts', fn (Blueprint $table) => $table->string('nomor_tiket')->nullable());
        }

        Schema::dropIfExists('progres_elektrifikasi');
        $this->createProgressTable();
        $this->regionA = (int) $this->fixture['region'];
        $this->regionB = (int) DB::table('wilayah')->insertGetId([
            'nama_wilayah' => 'Bojongsoang Uji', 'tingkat_wilayah' => 'desa_kelurahan',
            'alamat_deskriptif' => 'Bojongsoang, Kabupaten Bandung, Jawa Barat',
            'latitude' => -6.98, 'longitude' => 107.63,
        ]);

        // Jangan mewarisi semua izin fixture PBI-24: layout dapat menautkan ke
        // route fitur lain yang tidak ada pada checkout ini.
        $this->pbi21Profile = new StaffAccessProfile;
        $this->pbi21Profile->forceFill([
            'name' => 'Profil Uji PBI21', 'name_key' => StaffPermissionCatalog::key('Profil Uji PBI21'),
            'description' => 'Izin minimum untuk automated test PBI-21', 'is_active' => true,
            'ever_assigned' => true, 'version' => 1,
        ])->save();
        foreach (['wilayah.view', 'progres.view', 'progres.create', 'progres.update', 'progres.delete', 'progres.finalize', 'progres.correct'] as $code) {
            DB::table('staff_profile_permissions')->insert(['profile_id' => $this->pbi21Profile->id, 'permission_code' => $code]);
        }
        $this->assignPbi21Profile($this->fixture['staff']);
    }

    protected function fillSurvey(Browser $browser, string $note): Browser
    {
        $browser->select('tahap', 'Survei')->pause($this->stepPauseMs());
        $browser->typeSlowly('tanggal_progres', '2026-12-02', 120)->pause($this->stepPauseMs());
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
