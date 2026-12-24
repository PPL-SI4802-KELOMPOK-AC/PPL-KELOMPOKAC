<?php

namespace Tests\Integration\TiDB;

use App\Models\KandidatPrioritas;
use App\Models\Wilayah;
use RuntimeException;

final class PBI20TiDbTest extends TiDbIntegrationTestCase
{
    public function test_appends_a_reserved_region_and_persists_its_activity(): void
    {
        $actor = $this->dedicatedActor('PBI20');
        $regionId = getenv('TIDB_PBI20_REGION_ID');
        if (! $regionId || ! ctype_digit($regionId)) {
            $this->markTestSkipped('A dedicated unused PBI20 testing region must be provided.');
        }
        $region = Wilayah::query()->find($regionId);
        if (! $region || (string) $region->created_by !== (string) $actor->id
            || ! str_starts_with($region->nama_wilayah, 'AUTO-TC-PBI20-')
            || ! str_starts_with((string) $region->kode_referensi, 'AUTO-TC-PBI20-')
            || KandidatPrioritas::where('wilayah_id', $regionId)->exists()) {
            throw new RuntimeException('The specified region is not an unused dedicated fixture owned by the test actor.');
        }
        $marker = $this->marker('PBI20');
        $url = '/pemerintah/kandidat-prioritas';

        // Only append. A removal or position swap can affect other members of the global list.
        $this->guardWrite();
        $created = $this->actingAs($actor)->postJson($url, [
            'wilayah_id' => $region->id, 'catatan_pertimbangan' => $marker,
        ])->assertCreated();
        $id = $created->json('id');
        $this->reportFixture(['pbi' => 'PBI20', 'marker' => $marker, 'candidate_id' => $id, 'wilayah_id' => $region->id, 'user_id' => $actor->id]);

        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $id, 'wilayah_id' => $region->id, 'catatan_pertimbangan' => $marker]);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', ['kandidat_id' => $id, 'user_id' => $actor->id, 'jenis_aktivitas' => 'ditambahkan']);
        $this->getJson($url.'/'.$id)->assertOk()->assertJsonPath('catatan_pertimbangan', $marker);
    }
}
