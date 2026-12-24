<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Integration\TiDB\TiDbTestTarget;

class TC_PBI20_05_MengelolaCatatanPertimbanganTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_05(): void
    {
        $actor = $this->actingOfficer();
        TiDbTestTarget::verify(DB::connection()->getPdo());
        $region = $this->region('TC05');
        $code = $this->fixtureRegionMetadata('TC05')['code'];
        $id = $this->candidateForRegion($region);
        $position = (int) DB::table('kandidat_prioritas')->where('id', $id)->value('posisi');
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $id, 'wilayah_id' => $region, 'posisi' => $position]);

        $this->allowTiDbMutations([[
            'method' => 'PATCH', 'path' => '/pemerintah/kandidat-prioritas/'.$id, 'candidate_ids' => [$id],
        ]]);
        $this->exerciseNote($actor, $id);
        $changes = DB::table('riwayat_kandidat_prioritas')->where('kandidat_id', $id)
            ->where('jenis_aktivitas', 'catatan_diubah')->orderBy('id')->pluck('data_sesudah')
            ->map(fn ($value) => json_decode($value, true)['catatan_pertimbangan'])->all();
        $this->assertSame(['Perlu peninjauan', 'Peninjauan telah dijadwalkan'], $changes);
        $this->assertDatabaseHas('kandidat_prioritas', [
            'id' => $id, 'wilayah_id' => $region, 'catatan_pertimbangan' => 'Peninjauan telah dijadwalkan',
        ]);
        $this->assertDatabaseHas('wilayah', ['id' => $region, 'kode_referensi' => $code]);
        fwrite(STDOUT, PHP_EOL.'PBI20_TIDB_NOTE '.json_encode([
            'database' => DB::connection()->getDatabaseName(), 'candidate_id' => $id, 'region_id' => $region, 'notes' => $changes,
        ], JSON_THROW_ON_ERROR).PHP_EOL);
    }

    private function exerciseNote(\App\Models\User $actor, int $id): void
    {
        $wait = 45;

        $this->browse(function (Browser $browser) use ($actor, $id, $wait) {
            $this->open($browser, $actor);
            $this->openDetail($browser, $id);
            $browser->assertSeeIn('[data-note-text]', 'Belum ada catatan.')
                ->click('[data-switch-edit]')->type('#pbi20-edit-note', 'Perlu peninjauan')
                ->pressForChange('Simpan catatan')->waitForTextIn('[data-note-text]', 'Perlu peninjauan', $wait);
            $this->ready($browser);
            $browser->click('[data-switch-edit]')
                ->waitUntil('document.querySelector("#pbi20-edit-note").disabled === false', $wait)
                ->assertInputValue('#pbi20-edit-note', 'Perlu peninjauan')
                ->type('#pbi20-edit-note', 'Peninjauan telah dijadwalkan')
                ->pressForChange('Simpan catatan')->waitForTextIn('[data-note-text]', 'Peninjauan telah dijadwalkan', $wait);

            $this->ready($browser);
            $this->open($browser, $actor);
            $this->openDetail($browser, $id);
            $browser->assertSeeIn('[data-note-text]', 'Peninjauan telah dijadwalkan');
        });

        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $id, 'catatan_pertimbangan' => 'Peninjauan telah dijadwalkan']);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', ['kandidat_id' => $id, 'user_id' => $actor->id, 'jenis_aktivitas' => 'catatan_diubah']);
    }
}
