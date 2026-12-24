<?php

namespace Tests\Browser\PBI20;

use App\Models\KandidatPrioritas;
use App\Models\RiwayatKandidatPrioritas;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

class KandidatPrioritasBackendTest extends TestCase
{
    private const URL = '/pemerintah/kandidat-prioritas';

    public function createApplication()
    {
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));

        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            public function bootstrap(Application $app): void
            {
                // Keep this suite independent of the project's .env file.
            }
        });

        $app->afterBootstrapping(LoadConfiguration::class, static function ($app) {
            $app->detectEnvironment(static fn () => 'testing');
            $app['config']->set([
                'app.env' => 'testing',
                'app.debug' => true,
                'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
                'database.default' => 'pbi20-memory',
                'database.connections' => [
                    'pbi20-memory' => [
                        'driver' => 'sqlite',
                        'database' => ':memory:',
                        'foreign_key_constraints' => true,
                    ],
                ],
                'cache.default' => 'array',
                'session.driver' => 'array',
                'logging.default' => 'null',
            ]);
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame([''], $connection->getPdo()->query('PRAGMA database_list')->fetchAll(PDO::FETCH_COLUMN, 2));
        $this->assertSame(1, (int) $connection->getPdo()->query('PRAGMA foreign_keys')->fetchColumn());

        CandidateSchema::createUserAndRegionTables(withLocation: false);
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wilayah_id')->nullable()->constrained('wilayah');
            $table->string('status_terkini');
        });

        (require database_path('migrations/2026_12_06_000001_create_kandidat_prioritas_table.php'))->up();
        (require database_path('migrations/2026_12_06_000002_create_riwayat_kandidat_prioritas_table.php'))->up();
    }

    public function test_removal_compacts_existing_gaps_across_the_whole_list(): void
    {
        $this->actingAs($this->user());
        $first = $this->candidate('A');
        $second = $this->candidate('B');
        $last = $this->candidate('C');
        KandidatPrioritas::whereKey($first)->update(['posisi' => 4]);
        KandidatPrioritas::whereKey($second)->update(['posisi' => 7]);
        KandidatPrioritas::whereKey($last)->update(['posisi' => 10]);

        $this->deleteJson(self::URL.'/'.$last)->assertNoContent();

        $this->assertSame([$first => 1, $second => 2], KandidatPrioritas::orderBy('posisi')->pluck('posisi', 'id')->all());
    }

    public function test_failed_history_write_rolls_back_all_candidate_mutations_without_leaking_sql(): void
    {
        $this->actingAs($this->user());
        $a = $this->candidate('A');
        $b = $this->candidate('B');
        $newRegion = $this->region('C');
        // Reject the second activity in a swap, after the first activity has been written.
        DB::unprepared(<<<SQL
            CREATE TRIGGER reject_history BEFORE INSERT ON riwayat_kandidat_prioritas
            WHEN NEW.jenis_aktivitas <> 'urutan_diubah' OR NEW.kandidat_id = {$a}
            BEGIN SELECT RAISE(ABORT, 'internal audit failure'); END
            SQL);

        $this->postJson(self::URL, ['wilayah_id' => $newRegion])->assertStatus(503)
            ->assertExactJson(['message' => 'Data kandidat prioritas belum dapat diproses.']);
        $this->patchJson(self::URL.'/'.$a, ['catatan_pertimbangan' => 'Batal'])->assertStatus(503);
        $this->patchJson(self::URL.'/'.$b.'/urutan', [
            'arah' => 'naik', 'posisi' => 2, 'tetangga_id' => $a, 'posisi_tetangga' => 1,
        ])->assertStatus(503);
        $this->deleteJson(self::URL.'/'.$a)->assertStatus(503);

        $this->assertDatabaseCount('kandidat_prioritas', 2);
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $a, 'posisi' => 1, 'catatan_pertimbangan' => null]);
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $b, 'posisi' => 2]);
        $this->assertDatabaseCount('riwayat_kandidat_prioritas', 2);
    }

    public function test_failed_compaction_history_rolls_back_the_removal_and_all_position_changes(): void
    {
        $this->actingAs($this->user());
        $a = $this->candidate('A');
        $b = $this->candidate('B');
        $c = $this->candidate('C');
        DB::unprepared(<<<SQL
            CREATE TRIGGER reject_compaction_history BEFORE INSERT ON riwayat_kandidat_prioritas
            WHEN NEW.jenis_aktivitas = 'urutan_diubah' AND NEW.kandidat_id = {$c}
            BEGIN SELECT RAISE(ABORT, 'internal audit failure'); END
            SQL);

        $this->deleteJson(self::URL.'/'.$a)->assertStatus(503)
            ->assertExactJson(['message' => 'Data kandidat prioritas belum dapat diproses.']);

        $this->assertSame([$a => 1, $b => 2, $c => 3], KandidatPrioritas::orderBy('posisi')->pluck('posisi', 'id')->all());
        $this->assertSame(['ditambahkan', 'ditambahkan', 'ditambahkan'], RiwayatKandidatPrioritas::orderBy('id')->pluck('jenis_aktivitas')->all());
    }

    public function test_detail_resolves_kabupaten_or_kota_only_for_exact_catalog_codes(): void
    {
        $this->actingAs($this->user());
        foreach ([
            '32.05.30.2010' => 'Kabupaten Garut',
            '32.78.01.1004' => 'Kota Tasikmalaya',
            '32.05.30.9999' => null,
            '32.05.30.2010-extra' => null,
        ] as $code => $district) {
            $candidate = $this->candidate($code);
            $this->getJson(self::URL.'/'.$candidate)->assertOk()
                ->assertJsonPath('indikator.kabupaten', $district);
        }
    }

    public function test_access_and_missing_master_snapshot_are_preserved(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->get(self::URL.'/kelola')->assertRedirect('/login');
        $this->actingAs($this->user('masyarakat'))->getJson(self::URL)->assertForbidden();
        $this->get(self::URL.'/kelola')->assertForbidden();
        $this->actingAs($this->user(active: false))->getJson(self::URL)->assertUnauthorized();
        $this->actingAs($this->user(active: false))->get(self::URL.'/kelola')->assertRedirect('/login');

        $actor = $this->user();
        $this->actingAs($actor);
        $region = $this->region('PBI20-SNAPSHOT');
        $id = $this->postJson(self::URL, ['wilayah_id' => $region])->assertCreated()->json('id');
        KandidatPrioritas::whereKey($id)->update(['wilayah_id' => null]);
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.wilayah_tersedia', false)
            ->assertJsonPath('data.0.nama_wilayah', 'Desa PBI20-SNAPSHOT');
        $this->getJson(self::URL.'/'.$id)->assertOk()
            ->assertJsonPath('wilayah_tersedia', false)
            ->assertJsonPath('nama_wilayah', 'Desa PBI20-SNAPSHOT')
            ->assertJsonPath('kode_referensi', 'PBI20-SNAPSHOT')
            ->assertJsonPath('indikator', null);
        $this->patchJson(self::URL.'/'.$id, ['catatan_pertimbangan' => 'Tindak lanjuti master'])->assertOk();
        $this->assertDatabaseHas('kandidat_prioritas', [
            'id' => $id, 'wilayah_id' => null, 'catatan_pertimbangan' => 'Tindak lanjuti master',
        ]);
        $this->assertDatabaseHas('wilayah', ['id' => $region]);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', [
            'kandidat_id' => $id, 'user_id' => $actor->id, 'jenis_aktivitas' => 'catatan_diubah',
        ]);
    }

    private function user(string $role = 'pemerintah', bool $active = true): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'Petugas uji', 'role' => $role, 'is_active' => $active]);

        return User::findOrFail($id);
    }

    private function region(string $code): int
    {
        return DB::table('wilayah')->insertGetId(['nama_wilayah' => 'Desa '.$code, 'kode_referensi' => $code]);
    }

    private function candidate(string $code): int
    {
        return $this->postJson(self::URL, ['wilayah_id' => $this->region($code)])->assertCreated()->json('id');
    }
}
