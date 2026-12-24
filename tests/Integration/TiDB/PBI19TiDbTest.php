<?php

namespace Tests\Integration\TiDB;

use App\Services\StaffAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\PBI19TestData;

final class PBI19TiDbTest extends TiDbIntegrationTestCase
{
    private const URL = '/pemerintah/dashboard/tampilan';

    private const PROTECTED_IDS = [30001, 60001];

    public function test_tc01_reads_dashboard_and_filters_selected_live_region(): void
    {
        $actor = $this->actor();
        $filters = PBI19TestData::filters(saved: true);
        $master = PBI19TestData::master();
        $this->actingAs($actor)->get('/pemerintah/dashboard')->assertOk()->assertSee('Gambaran layanan elektrifikasi');
        $this->getJson('/pemerintah/dashboard/administrasi?kabupaten='.$filters['kabupaten'])->assertOk()
            ->assertJsonFragment(['code' => $filters['desa'], 'name' => $master['catalog_name'], 'subdistrict' => $filters['kecamatan']]);
        $this->guardWrite();
        $condition = $filters['kondisi'] === 'unknown' ? null : $filters['kondisi'];
        $this->assertSame($master['kode_referensi'], $filters['desa']);
        $expected = DB::selectOne(<<<'SQL'
            SELECT COUNT(DISTINCT p.id) AS submitted,
                   COUNT(DISTINCT CASE WHEN LOWER(TRIM(p.status_terkini)) = 'selesai' THEN p.id END) AS completed
            FROM pengajuan_plts p
            JOIN wilayah w ON w.id = p.wilayah_id
            JOIN (SELECT pengajuan_id, MIN(created_at) AS submitted_at
                  FROM riwayat_status_pengajuan WHERE jenis_tindakan = 'pengajuan_baru' AND status_baru = 'diajukan'
                  GROUP BY pengajuan_id) d ON d.pengajuan_id = p.id
            WHERE w.kode_referensi = ? AND w.kondisi_listrik <=> ? AND (p.status_terkini <> 'draft' OR p.status_terkini IS NULL)
              AND d.submitted_at >= ? AND d.submitted_at < ?
            SQL, [$filters['desa'], $condition, $filters['year'].'-01-01', ($filters['year'] + 1).'-01-01']);
        // The source ID belongs to production. Only test-schema records contribute to test metrics.
        $start = $filters['year'].'-01-01';
        $end = ($filters['year'] + 1).'-01-01';
        $cohort = DB::selectOne(<<<'SQL'
            SELECT COUNT(*) AS regions, COUNT(*) - COUNT(w.jumlah_kk_terdampak) AS unknown_kk,
                   COALESCE(SUM(w.jumlah_kk_terdampak), 0) AS target_kk
            FROM wilayah w
            WHERE w.kode_referensi = ? AND w.kondisi_listrik <=> ?
              AND (EXISTS (SELECT 1 FROM pengajuan_plts p
                           JOIN (SELECT pengajuan_id, MIN(created_at) AS submitted_at
                                 FROM riwayat_status_pengajuan WHERE jenis_tindakan = 'pengajuan_baru' AND status_baru = 'diajukan'
                                 GROUP BY pengajuan_id) d ON d.pengajuan_id = p.id
                           WHERE p.wilayah_id = w.id AND (p.status_terkini <> 'draft' OR p.status_terkini IS NULL)
                             AND d.submitted_at >= ? AND d.submitted_at < ?)
                   OR EXISTS (SELECT 1 FROM progres_elektrifikasi e WHERE e.wilayah_id = w.id
                              AND e.status = 'final' AND e.tanggal_progres >= ? AND e.tanggal_progres < ?))
            SQL, [$filters['desa'], $condition, $start, $end, $start, $end]);
        $response = $this->getJson('/pemerintah/dashboard/data?'.http_build_query($filters))->assertOk()
            ->assertJsonPath('period.year', $filters['year'])
            ->assertJsonPath('metrics.submitted', (int) $expected->submitted)
            ->assertJsonPath('metrics.completed_plts', (int) $expected->completed)
            ->assertJsonPath('metrics.target_kk', (int) $cohort->unknown_kk > 0 ? null : (int) $cohort->target_kk)
            ->assertJsonPath('follow_up.regions', (int) $cohort->regions);
        $this->assertSame((int) $expected->submitted, array_sum(array_column($response->json('statuses'), 'count')));
        $this->reportFixture(['pbi' => 'PBI19', 'tc' => '01', 'filters' => $filters, 'source_master_id' => $master['source_id'], 'metrics' => $response->json('metrics')]);
    }

    public function test_persists_and_reopens_a_private_dashboard_configuration(): void
    {
        $actor = $this->actor();
        $marker = $this->marker('PBI19');
        $filters = PBI19TestData::filters(saved: true);
        $name = $marker.' '.PBI19TestData::name('create');
        $id = $this->createView($actor, $name, $filters);
        $this->reportFixture(['pbi' => 'PBI19', 'tc' => '02', 'marker' => $marker, 'name' => $name, 'view_id' => $id, 'user_id' => $actor->id]);

        $reopened = $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonPath('data.name', $name)
            ->assertJsonPath('dashboard_url', route('pemerintah.dashboard', $filters));
        foreach ($filters as $field => $value) {
            $reopened->assertJsonPath('data.'.$field, $value);
        }
    }

    public function test_tc03_lists_and_reopens_its_own_saved_configuration(): void
    {
        $actor = $this->actor();
        $filters = PBI19TestData::filters(saved: true);
        $name = $this->marker('PBI19').' '.PBI19TestData::name('read');
        $id = $this->createView($actor, $name, $filters);
        $this->getJson(self::URL)->assertOk()->assertJsonFragment(['id' => $id, 'name' => $name]);
        $response = $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.name', $name)->assertJsonPath('dashboard_url', route('pemerintah.dashboard', $filters));
        foreach ($filters as $field => $value) {
            $response->assertJsonPath('data.'.$field, $value);
        }
        $this->getJson('/pemerintah/dashboard/data?'.http_build_query($filters))->assertOk()->assertJsonPath('period.year', $filters['year']);
        $this->reportFixture(['pbi' => 'PBI19', 'tc' => '03', 'view_id' => $id, 'user_id' => $actor->id, 'name' => $name, 'dashboard_url' => $response->json('dashboard_url')]);
    }

    public function test_updates_and_reopens_only_the_configuration_created_for_tc04(): void
    {
        $actor = $this->actor();
        $marker = $this->marker('PBI19');
        $before = PBI19TestData::filters(saved: true);
        $after = PBI19TestData::updatedFilters();
        $initialName = $marker.' '.PBI19TestData::name('before_update');
        $updatedName = $marker.' '.PBI19TestData::name('after_update');
        $id = $this->createView($actor, $initialName, $before);

        // ID berasal dari POST dalam test ini. Pastikan pemilik dan marker awal sebelum PUT.
        $this->assertDatabaseHas('government_dashboard_views', ['id' => $id, 'user_id' => $actor->id, 'name' => $initialName]);
        $this->guardWrite();
        $this->putJson(self::URL.'/'.$id, ['name' => $updatedName] + $after)->assertOk()
            ->assertJsonPath('data.name', $updatedName);
        $this->assertPersistedView($actor, $id, $updatedName, $after);
        $this->assertDatabaseMissing('government_dashboard_views', ['id' => $id, 'name' => $initialName]);
        $reopened = $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonPath('data.name', $updatedName)
            ->assertJsonPath('dashboard_url', route('pemerintah.dashboard', ['year' => $after['year']]));
        foreach ($after as $field => $value) {
            $reopened->assertJsonPath('data.'.$field, $value);
        }
        $this->reportFixture(['pbi' => 'PBI19', 'tc' => '04', 'marker' => $marker, 'name' => $updatedName, 'view_id' => $id, 'user_id' => $actor->id]);
    }

    public function test_deletes_only_the_configuration_created_for_tc05(): void
    {
        $actor = $this->actor();
        $marker = $this->marker('PBI19');
        $name = $marker.' '.PBI19TestData::name('delete');
        $id = $this->createView($actor, $name, PBI19TestData::filters(saved: true));

        // Tidak mencari target lama. Hapus melalui API hanya baris yang baru dibuat test ini.
        $this->assertDatabaseHas('government_dashboard_views', ['id' => $id, 'user_id' => $actor->id, 'name' => $name]);
        $this->guardWrite();
        $this->deleteJson(self::URL.'/'.$id)->assertNoContent();
        $this->assertDatabaseMissing('government_dashboard_views', ['id' => $id]);
        $this->getJson(self::URL.'/'.$id)->assertNotFound();
        $this->reportFixture(['pbi' => 'PBI19', 'tc' => '05', 'marker' => $marker, 'name' => $name, 'deleted_view_id' => $id, 'user_id' => $actor->id]);
    }

    #[Group('pbi19-ownership')]
    public function test_refuses_another_authorized_government_users_access(): void
    {
        $actor = $this->actor();
        $id = getenv('TIDB_PBI19_SECOND_ACTOR_ID');
        $this->assertTrue(is_string($id) && ctype_digit($id), 'Provide the approved second PBI19 fixture ID.');
        $other = User::query()->findOrFail($id);
        $this->assertNotSame((string) $actor->id, (string) $other->id);
        $this->assertSame('pemerintah', $other->role);
        $this->assertTrue($other->is_active);
        $this->assertStringStartsWith('AUTO-TC-PBI19-', $other->name);
        $this->assertStringEndsWith('@example.test', strtolower($other->email));
        $this->assertTrue(app(StaffAccess::class)->allows($other, 'dashboard.view'));
        $filters = PBI19TestData::filters(saved: true);
        $name = $this->marker('PBI19').' '.PBI19TestData::name('private');
        $viewId = $this->createView($actor, $name, $filters);
        $before = (array) DB::table('government_dashboard_views')->where('id', $viewId)->first();
        $this->actingAs($other)->getJson(self::URL)->assertOk()->assertJsonMissing(['id' => $viewId, 'name' => $name]);
        $this->getJson(self::URL.'/'.$viewId)->assertNotFound();
        $this->guardWrite();
        $this->putJson(self::URL.'/'.$viewId, ['name' => $this->marker('PBI19').' unauthorized'] + PBI19TestData::updatedFilters())->assertNotFound();
        $this->guardWrite();
        $this->deleteJson(self::URL.'/'.$viewId)->assertNotFound();
        $this->assertSame($before, (array) DB::table('government_dashboard_views')->where('id', $viewId)->first());
        $this->actingAs($actor)->getJson(self::URL.'/'.$viewId)->assertOk()->assertJsonPath('data.name', $name);
        $this->reportFixture(['pbi' => 'PBI19', 'regression' => 'ownership', 'view_id' => $viewId, 'owner_id' => $actor->id, 'other_actor_id' => $other->id, 'show_status' => 404, 'update_status' => 404, 'delete_status' => 404]);
    }

    private function actor(): User
    {
        $actor = $this->dedicatedActor('PBI19');
        $this->assertTrue(app(StaffAccess::class)->allows($actor, 'dashboard.view'), 'The test actor requires dashboard.view.');

        return $actor;
    }

    private function createView(User $actor, string $name, array $filters): int
    {
        $this->guardWrite();
        // The selected identity is validated against the read-only source and application catalog.
        // Saving a dashboard view needs no production master ID or test master insertion.
        $master = PBI19TestData::master();
        $this->assertSame($master['kode_referensi'], $filters['desa']);
        $created = $this->actingAs($actor)->postJson(self::URL, ['name' => $name] + $filters)->assertCreated();
        $id = $created->json('data.id');
        $this->assertGreaterThan(0, (int) $id, 'API tidak mengembalikan ID konfigurasi yang valid.');
        $this->assertNotContains((int) $id, self::PROTECTED_IDS, 'ID record sebelumnya dilindungi dari perubahan.');
        $this->reportFixture(['pbi' => 'PBI19', 'operation' => 'created', 'name' => $name, 'view_id' => $id, 'user_id' => $actor->id]);
        foreach ($filters as $field => $value) {
            $created->assertJsonPath('data.'.$field, $value);
        }
        $this->assertPersistedView($actor, (int) $id, $name, $filters);

        return (int) $id;
    }

    private function assertPersistedView(User $actor, int $id, string $name, array $filters): void
    {
        // Gunakan koneksi TiDB terverifikasi sebelum mengambil bukti dari baris yang baru dibuat.
        $this->guardWrite();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame(TiDbTestTarget::DATABASE, DB::connection()->getDatabaseName());
        $this->assertDatabaseHas('government_dashboard_views', [
            'id' => $id, 'user_id' => $actor->id, 'name' => $name,
            'normalized_name' => mb_convert_case($name, MB_CASE_FOLD, 'UTF-8'),
        ] + $filters);
        $row = DB::table('government_dashboard_views')->where('id', $id)->where('user_id', $actor->id)->first();
        $this->assertNotNull($row);
        $this->assertNotEmpty($row->created_at);
        $this->assertNotEmpty($row->updated_at);
        $this->reportFixture(['pbi' => 'PBI19', 'operation' => 'verified', 'driver' => 'mysql', 'saved' => $row]);
    }
}
