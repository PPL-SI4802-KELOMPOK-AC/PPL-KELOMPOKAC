<?php

namespace Tests\Browser\PBI20;

use Illuminate\Container\Container;
use Illuminate\Database\ConnectionResolver;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\TestCase;

class KandidatPrioritasMigrationTest extends TestCase
{
    private SQLiteConnection $connection;

    private Container $previousContainer;

    private ?Container $previousFacadeApplication = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();

        // Use a literal DSN and a standalone container, without booting the application.
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->assertSame('sqlite', $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $databases = $pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame(['main'], array_column($databases, 'name'));
        $this->assertSame([''], array_column($databases, 'file'));
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->assertSame(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn());

        $this->connection = new SQLiteConnection($pdo, ':memory:', '', ['name' => 'pbi20-memory']);
        $resolver = new ConnectionResolver(['pbi20-memory' => $this->connection]);
        $resolver->setDefaultConnection('pbi20-memory');

        $container = new Container;
        $container->instance('db', $resolver);
        $container->instance('db.schema', $this->connection->getSchemaBuilder());
        Container::setInstance($container);
        Facade::clearResolvedInstance('db');
        Facade::setFacadeApplication($container);

        $this->assertSame($this->connection, DB::connection());
        $this->assertSame($this->connection, Schema::getConnection());

        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('nama_wilayah', 150);
            $table->string('kode_referensi', 32)->nullable()->unique();
            $table->unsignedInteger('jumlah_kk_terdampak')->nullable();
        });
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('wilayah_id')->nullable()->constrained('wilayah');
        });

        $migrations = dirname(__DIR__, 3).'/database/migrations/';
        (require $migrations.'2026_12_06_000001_create_kandidat_prioritas_table.php')->up();
        (require $migrations.'2026_12_06_000002_create_riwayat_kandidat_prioritas_table.php')->up();
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            Facade::clearResolvedInstance('db');
            Facade::setFacadeApplication($this->previousFacadeApplication);
            Container::setInstance($this->previousContainer);
            $this->connection->disconnect();
        }

        parent::tearDown();
    }

    public function test_both_migrations_create_their_tables_in_sqlite_memory(): void
    {
        $this->assertTrue(Schema::hasTable('kandidat_prioritas'));
        $this->assertTrue(Schema::hasTable('riwayat_kandidat_prioritas'));
    }

    public function test_candidate_can_be_inserted(): void
    {
        $region = $this->createRegion('UJI-01');
        $candidate = $this->createCandidate($region, 1);

        $saved = $this->connection->table('kandidat_prioritas')->find($candidate);

        $this->assertSame($region, $saved->wilayah_id);
        $this->assertSame(1, $saved->posisi);
        $this->assertSame('Desa UJI-01', $saved->nama_wilayah_snapshot);
        $this->assertSame('UJI-01', $saved->kode_referensi_snapshot);
    }

    public function test_the_same_region_cannot_be_added_at_a_different_position(): void
    {
        $region = $this->createRegion('UJI-01');
        $this->createCandidate($region, 1);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed: kandidat_prioritas.wilayah_id');

        $this->createCandidate($region, 2);
    }

    public function test_a_different_region_cannot_take_an_existing_position(): void
    {
        $this->createCandidate($this->createRegion('UJI-01'), 1);
        $otherRegion = $this->createRegion('UJI-02');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed: kandidat_prioritas.posisi');

        $this->createCandidate($otherRegion, 1);
    }

    public function test_deleting_master_regions_preserves_candidates_and_their_snapshots(): void
    {
        $firstRegion = $this->createRegion('UJI-01');
        $otherRegion = $this->createRegion('UJI-02');
        $firstCandidate = $this->createCandidate($firstRegion, 1);
        $otherCandidate = $this->createCandidate($otherRegion, 2);

        $this->assertSame(2, $this->connection->table('wilayah')->whereIn('id', [$firstRegion, $otherRegion])->delete());
        $saved = $this->connection->table('kandidat_prioritas')->find($firstCandidate);
        $other = $this->connection->table('kandidat_prioritas')->find($otherCandidate);

        $this->assertNull($saved->wilayah_id);
        $this->assertSame('Desa UJI-01', $saved->nama_wilayah_snapshot);
        $this->assertSame('UJI-01', $saved->kode_referensi_snapshot);
        $this->assertNull($other->wilayah_id);
    }

    public function test_deleting_a_candidate_preserves_history_master_region_and_submission(): void
    {
        $actor = $this->connection->table('users')->insertGetId(['id' => 1]);
        $region = $this->createRegion('UJI-01');
        $candidate = $this->createCandidate($region, 1);
        $submission = $this->connection->table('pengajuan_plts')->insertGetId([
            'user_id' => $actor,
            'wilayah_id' => $region,
        ]);
        $activity = $this->connection->table('riwayat_kandidat_prioritas')->insertGetId([
            'kandidat_id' => $candidate,
            'user_id' => $actor,
            'jenis_aktivitas' => 'dikeluarkan',
            'waktu_aktivitas' => '2026-12-06 12:00:00',
            'data_sebelum' => json_encode(['wilayah_id' => $region, 'posisi' => 1], JSON_THROW_ON_ERROR),
            'data_sesudah' => null,
        ]);

        $this->assertSame(1, $this->connection->table('kandidat_prioritas')->where('id', $candidate)->delete());

        $this->assertNull($this->connection->table('kandidat_prioritas')->find($candidate));
        $this->assertSame($region, $this->connection->table('wilayah')->find($region)->id);
        $this->assertSame($region, $this->connection->table('pengajuan_plts')->find($submission)->wilayah_id);
        $savedActivity = $this->connection->table('riwayat_kandidat_prioritas')->find($activity);
        $this->assertSame($candidate, $savedActivity->kandidat_id);
        $this->assertSame($actor, $savedActivity->user_id);
        $this->assertSame(['wilayah_id' => $region, 'posisi' => 1], json_decode($savedActivity->data_sebelum, true, 512, JSON_THROW_ON_ERROR));
        $this->assertNull($savedActivity->data_sesudah);
    }

    public function test_null_and_zero_values_remain_distinct(): void
    {
        $actor = $this->connection->table('users')->insertGetId(['id' => 1]);
        $unknownRegion = $this->createRegion('UJI-01');
        $zeroRegion = $this->createRegion('UJI-02', 0);
        $candidate = $this->createCandidate($unknownRegion, 1);
        $activity = $this->connection->table('riwayat_kandidat_prioritas')->insertGetId([
            'kandidat_id' => $candidate,
            'user_id' => $actor,
            'jenis_aktivitas' => 'dicatat',
            'waktu_aktivitas' => '2026-12-06 12:00:00',
            'data_sebelum' => json_encode(['jumlah_kk_terdampak' => null], JSON_THROW_ON_ERROR),
            'data_sesudah' => json_encode(['jumlah_kk_terdampak' => 0], JSON_THROW_ON_ERROR),
        ]);

        $this->assertNull($this->connection->table('wilayah')->find($unknownRegion)->jumlah_kk_terdampak);
        $this->assertSame(0, $this->connection->table('wilayah')->find($zeroRegion)->jumlah_kk_terdampak);
        $saved = $this->connection->table('riwayat_kandidat_prioritas')->find($activity);
        $this->assertSame(['jumlah_kk_terdampak' => null], json_decode($saved->data_sebelum, true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame(['jumlah_kk_terdampak' => 0], json_decode($saved->data_sesudah, true, 512, JSON_THROW_ON_ERROR));
    }

    private function createRegion(string $code, ?int $affectedHouseholds = null): int
    {
        return $this->connection->table('wilayah')->insertGetId([
            'nama_wilayah' => 'Desa '.$code,
            'kode_referensi' => $code,
            'jumlah_kk_terdampak' => $affectedHouseholds,
        ]);
    }

    private function createCandidate(int $region, int $position): int
    {
        $master = $this->connection->table('wilayah')->find($region);

        return $this->connection->table('kandidat_prioritas')->insertGetId([
            'wilayah_id' => $region,
            'posisi' => $position,
            'nama_wilayah_snapshot' => $master->nama_wilayah,
            'kode_referensi_snapshot' => $master->kode_referensi,
        ]);
    }
}
